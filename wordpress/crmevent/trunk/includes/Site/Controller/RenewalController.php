<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\CrmEvent\Site\Controller;

defined('ABSPATH') || exit;

use Alliance\CrmEvent\Compat\BaseController;
use Alliance\CrmEvent\Compat\ComponentHelper;
use Alliance\CrmEvent\Compat\Session;
use Alliance\CrmEvent\Compat\Route;
use Alliance\CrmEvent\Site\Helper\EmbeddedRenewalPayment;
use Alliance\CrmEvent\Site\Helper\StripeRenewalIntentGateway;
use Alliance\CrmEvent\Site\Helper\SuiteCrmClient;

class RenewalController extends BaseController
{
    private function identityEmail(): string
    {
        $identity = $this->app->getIdentity();
        $email = trim((string) $identity->email);
        if ($identity->guest || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException('A valid authenticated account is required.');
        }

        return $email;
    }

    private function payment(bool $requireEnabled = true): EmbeddedRenewalPayment
    {
        $params = ComponentHelper::getParams('com_crmevent');
        if ($params->get('payment_gateway', 'none') !== 'stripe'
            || ($requireEnabled && !(int) $params->get('enable_renewals', 0))) {
            throw new \RuntimeException('Online renewals are unavailable.');
        }

        return new EmbeddedRenewalPayment(
            new SuiteCrmClient($params),
            new StripeRenewalIntentGateway($params),
            (string) $params->get('currency', 'USD')
        );
    }

    private function returnUrl(string $subscriptionId, string $token): string
    {
        if (!preg_match('/^[a-zA-Z0-9\-]{1,64}$/D', $subscriptionId)
            || !wp_verify_nonce($token, Session::ACTION)) {
            throw new \RuntimeException('Invalid renewal return request.');
        }

        $url = add_query_arg(Session::FIELD, $token, Route::_('index.php?option=com_crmevent&task=renewal.embeddedComplete&subscription_id=' . rawurlencode($subscriptionId)));
        $parts = wp_parse_url($url);
        $site = wp_parse_url(home_url('/'));
        if (!is_array($parts) || !is_array($site) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || strtolower((string) ($parts['host'] ?? '')) !== strtolower((string) ($site['host'] ?? ''))
            || (int) ($parts['port'] ?? 443) !== (int) ($site['port'] ?? 443)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {
            throw new \RuntimeException('A canonical HTTPS return URL is required.');
        }

        return $url;
    }

    private function returnToSubscriptions(): void
    {
        $this->setRedirect(Route::_('index.php?option=com_crmevent&view=subscriptions'));
    }

    private function logFailure(string $operation, string $stage, \Throwable $error): void
    {
        $message = 'CRMEvent renewal ' . preg_replace('/[^a-z_]/', '', $operation)
            . ' failed at ' . preg_replace('/[^a-z_]/', '', $stage)
            . '; exception=' . preg_replace('/[^A-Za-z0-9_\\\\]/', '', get_class($error))
            . '; source=' . preg_replace('/[^A-Za-z0-9_.-]/', '', basename($error->getFile()))
            . ':' . $error->getLine();
        error_log($message);
    }

    private function showActionVerification(string $publishableKey, string $clientSecret, string $subscriptionId, string $intentId, string $token, string $returnUrl): void
    {
        nocache_headers();
        header('Cache-Control: private, no-store, no-cache, must-revalidate');
        header('Referrer-Policy: no-referrer');
        $h = static function ($value): string {
            return esc_attr((string) $value);
        };
        $json = static function ($value): string {
            return wp_json_encode($value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        };

        echo '<!doctype html><html><head><meta charset="utf-8"><title>'
            . esc_html__('Verify renewal payment', 'crmevent') . '</title></head><body>';
        echo '<p id="crmevent-renewal-status" role="status">'
            . esc_html__('Verifying your payment. Please wait.', 'crmevent') . '</p>';
        echo '<form id="crmevent-renewal-complete" method="post" action="' . esc_url($returnUrl) . '">'
            . '<input type="hidden" name="subscription_id" value="' . $h($subscriptionId) . '">'
            . '<input type="hidden" name="payment_intent" value="' . $h($intentId) . '">'
            . '<input type="hidden" name="' . esc_attr(Session::FIELD) . '" value="' . $h($token) . '">'
            . '</form><script src="https://js.stripe.com/v3/"></script><script>'
            . 'if(typeof Stripe!=="function"){document.getElementById("crmevent-renewal-status").textContent='
            . $json(__('Verification unavailable. Contact the organizer; do not retry.', 'crmevent')) . ';}'
            . 'else{Stripe(' . $json($publishableKey) . ').handleCardAction(' . $json($clientSecret) . ')'
            . '.then(function(result){if(result.error){document.getElementById("crmevent-renewal-status").textContent='
            . $json(__('Payment could not be verified. Contact the organizer; do not retry.', 'crmevent'))
            . ';}else{document.getElementById("crmevent-renewal-complete").submit();}})'
            . '.catch(function(){document.getElementById("crmevent-renewal-status").textContent='
            . $json(__('Payment could not be verified. Contact the organizer; do not retry.', 'crmevent')) . ';});}'
            . '</script></body></html>';
    }

    public function embeddedStart(): bool
    {
        if ($this->app->input->getMethod() !== 'POST' || !Session::checkToken()) {
            $this->app->enqueueMessage(__('Invalid security token. Please try again.', 'crmevent'), 'error');
            $this->returnToSubscriptions();

            return false;
        }

        $payment = null;
        try {
            $email = $this->identityEmail();
            $post = $this->app->input->post;
            $subscriptionId = $post->getString('subscription_id', '');
            $token = wp_create_nonce(Session::ACTION);
            $returnUrl = $this->returnUrl($subscriptionId, $token);
            $params = ComponentHelper::getParams('com_crmevent');
            $publishableKey = StripeRenewalIntentGateway::publishableKey($params);
            $payment = $this->payment();
            $result = $payment->startEmbedded(
                $email,
                $subscriptionId,
                $post->getString('expected_total', ''),
                $post->getString('expected_fee', ''),
                $post->getString('expected_currency', ''),
                $post->getString('payment_method_token', ''),
                $returnUrl
            );
            if ($result['status'] === 'confirmed') {
                $this->app->enqueueMessage(__('The subscription renewal is confirmed.', 'crmevent'), 'success');
                $this->returnToSubscriptions();

                return true;
            }
            if ($result['status'] === 'redirect') {
                $this->setRedirect((string) $result['url']);

                return true;
            }
            if ($result['status'] === 'requires_action') {
                $this->showActionVerification(
                    $publishableKey,
                    (string) $result['client_secret'],
                    $subscriptionId,
                    (string) $result['id'],
                    $token,
                    $returnUrl
                );
                exit;
            }

            throw new \RuntimeException('Unexpected renewal payment result.');
        } catch (\Throwable $e) {
            $this->logFailure('start', $payment ? $payment->getDiagnosticStage() : 'payment_initialization', $e);
            $this->app->enqueueMessage(__('The renewal could not be verified. Contact the event organizer; do not retry.', 'crmevent'), 'error');
            $this->returnToSubscriptions();

            return false;
        }
    }

    public function embeddedComplete(): bool
    {
        if (!in_array($this->app->input->getMethod(), array('GET', 'POST'), true) || !Session::checkToken()) {
            $this->app->enqueueMessage(__('The renewal could not be verified. Contact the event organizer; do not retry.', 'crmevent'), 'error');
            $this->returnToSubscriptions();

            return false;
        }

        $payment = null;
        try {
            $email = $this->identityEmail();
            $subscriptionId = $this->app->input->getString('subscription_id', '');
            $intentId = $this->app->input->getString('payment_intent', '');
            $token = $this->app->input->getString(Session::FIELD, '');
            $returnUrl = $this->returnUrl($subscriptionId, $token);
            $payment = $this->payment(false);
            $payment->completeEmbedded($email, $subscriptionId, $intentId, $returnUrl);
            $this->app->enqueueMessage(__('The subscription renewal is confirmed.', 'crmevent'), 'success');
            $this->returnToSubscriptions();

            return true;
        } catch (\Throwable $e) {
            $this->logFailure('complete', $payment ? $payment->getDiagnosticStage() : 'payment_initialization', $e);
            $this->app->enqueueMessage(__('The renewal could not be verified. Contact the event organizer; do not retry.', 'crmevent'), 'error');
            $this->returnToSubscriptions();

            return false;
        }
    }
}
