<?php

/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\Component\Crmevent\Site\Controller;

defined('_JEXEC') or die;

use Alliance\Component\Crmevent\Site\Helper\RenewalPayment;
use Alliance\Component\Crmevent\Site\Helper\EmbeddedRenewalPayment;
use Alliance\Component\Crmevent\Site\Helper\StripeRenewalIntentGateway;
use Alliance\Component\Crmevent\Site\Helper\StripeRenewalGateway;
use Alliance\Component\Crmevent\Site\Helper\SuiteCrmClient;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;

class RenewalController extends BaseController
{
    private function logFailure(string $operation, string $stage, \Throwable $error): void
    {
        $safeMessages = [
            'A valid authenticated account is required.',
            'Renewals are disabled.',
            'A canonical HTTPS return URL is required.',
            'Stripe is not configured for the selected mode.',
            'This currency is not supported for online renewal.',
            'The renewal service returned an invalid amount.',
            'The renewal service returned an incomplete quote.',
            'The renewal total or quantity is invalid for card payment.',
            'The renewal attempt is invalid.',
            'The claimed renewal differs from its quote.',
            'Stripe checkout could not be created.',
            'Stripe checkout does not match the claimed renewal.',
            'Stripe returned an invalid checkout URL.',
            'The renewal service could not complete the request.',
            'Renewals require an HTTPS SuiteCRM connection.',
            'This subscription does not belong to your account.',
            'This subscription is not eligible for online renewal.',
            'Invalid Stripe checkout reference.',
            'The renewal attempt status is unavailable.',
            'Stripe checkout could not be verified.',
            'Stripe has not verified a completed payment.',
            'The renewal could not be confirmed.',
            'Invalid payment method.',
            'Stripe could not process the renewal payment.',
            'Stripe payment does not match the claimed renewal.',
            'The renewal total changed. Review it before paying.',
            'The renewal payment requires organizer review.',
            'Invalid Stripe payment reference.',
        ];
        $message = 'Renewal ' . $operation . ' failed at ' . $stage
            . '; exception=' . preg_replace('/[^A-Za-z0-9_\\\\]/', '', get_class($error))
            . '; source=' . preg_replace('/[^A-Za-z0-9_.-]/', '', basename($error->getFile()))
            . ':' . $error->getLine();
        if (in_array($error->getMessage(), $safeMessages, true)) {
            $message .= '; reason=' . $error->getMessage();
        }
        try {
            Log::addLogger(['text_file' => 'com_crmevent.renewal.php'], Log::ALL, ['com_crmevent.renewal']);
            Log::add($message, Log::ERROR, 'com_crmevent.renewal');
        } catch (\Throwable $loggingError) {
            error_log('CRMEvent renewal log unavailable: ' . $message);
        }
    }

    private function returnToSubscriptions(): void
    {
        $this->setRedirect(Uri::base() . 'index.php?option=com_crmevent&view=subscriptions');
    }

    private function identityEmail(): string
    {
        $identity = $this->app->getIdentity();
        $email = trim((string) $identity->email);
        if ($identity->guest || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException('A valid authenticated account is required.');
        }
        return $email;
    }

    private function payment(): RenewalPayment
    {
        $params = ComponentHelper::getParams('com_crmevent');
        return new RenewalPayment(
            new SuiteCrmClient($params),
            new StripeRenewalGateway($params),
            (string) $params->get('currency', 'USD')
        );
    }

    private function embeddedPayment(bool $requireEnabled = true): EmbeddedRenewalPayment
    {
        $params = ComponentHelper::getParams('com_crmevent');
        if ($requireEnabled && !(int) $params->get('enable_renewals', 0)) {
            throw new \RuntimeException('Renewals are disabled.');
        }
        return new EmbeddedRenewalPayment(new SuiteCrmClient($params), new StripeRenewalIntentGateway($params), (string) $params->get('currency', 'USD'));
    }

    private function embeddedReturnUrl(string $subscriptionId): string
    {
        $site = trim((string) ComponentHelper::getParams('com_crmevent')->get('renewal_return_base_url', ''));
        $parts = parse_url($site);
        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || preg_match('/[\x00-\x20\x7f]/', $site)) {
            throw new \RuntimeException('A canonical HTTPS return URL is required.');
        }
        return rtrim($site, '/') . '/index.php?option=com_crmevent&task=renewal.embeddedComplete&subscription_id='
            . rawurlencode($subscriptionId) . '&' . rawurlencode(Session::getFormToken()) . '=1';
    }

    public function embeddedStart(): bool
    {
        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_CRMEVENT_INVALID_SECURITY'), 'error');
            $this->returnToSubscriptions();
            return false;
        }
        $payment = null;
        try {
            $email = $this->identityEmail();
            $id = $this->app->input->post->getString('subscription_id', '');
            $returnUrl = $this->embeddedReturnUrl($id);
            $key = StripeRenewalIntentGateway::publishableKey(ComponentHelper::getParams('com_crmevent'));
            $payment = $this->embeddedPayment();
            $result = $payment->startEmbedded($email, $id,
                $this->app->input->post->getString('expected_total', ''),
                $this->app->input->post->getString('expected_fee', ''),
                $this->app->input->post->getString('expected_currency', ''),
                $this->app->input->post->getString('payment_method_token', ''), $returnUrl);
            if ($result['status'] === 'confirmed') {
                $this->app->enqueueMessage(Text::_('COM_CRMEVENT_RENEWAL_CONFIRMED'), 'success');
                $this->returnToSubscriptions();
                return true;
            }
            if ($result['status'] === 'redirect') {
                $this->setRedirect($result['url']);
                return true;
            }
            $this->app->setHeader('Cache-Control', 'private, no-store, no-cache, must-revalidate', true);
            $this->app->setHeader('Referrer-Policy', 'no-referrer', true);
            $h = static function ($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); };
            $json = static function ($value) { return json_encode($value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); };
            echo '<!doctype html><html><head><meta charset="utf-8"><title>Verify renewal payment</title></head><body>';
            echo '<p id="status" role="status">Verifying your payment. Please wait.</p>';
            echo '<form id="complete" method="post" action="' . $h($returnUrl) . '">'
                . '<input type="hidden" name="subscription_id" value="' . $h($id) . '">'
                . '<input type="hidden" name="payment_intent" value="' . $h($result['id']) . '">'
                . '<input type="hidden" name="' . $h(Session::getFormToken()) . '" value="1"></form>';
            echo '<script src="https://js.stripe.com/v3/"></script><script>'
                . 'if(typeof Stripe!=="function"){document.getElementById("status").textContent="Verification unavailable. Contact the organizer; do not retry.";}else{'
                . 'Stripe(' . $json($key) . ').handleCardAction(' . $json($result['client_secret']) . ').then(function(result){'
                . 'if(result.error){document.getElementById("status").textContent="Payment could not be verified. Contact the organizer; do not retry.";}'
                . 'else{document.getElementById("complete").submit();}}).catch(function(){document.getElementById("status").textContent="Payment could not be verified. Contact the organizer; do not retry.";});}'
                . '</script></body></html>';
            $this->app->close();
            return true;
        } catch (\Throwable $e) {
            $this->logFailure('start', $payment ? $payment->getDiagnosticStage() : 'payment_initialization', $e);
            $this->app->enqueueMessage(Text::_('COM_CRMEVENT_RENEWAL_NEEDS_SUPPORT'), 'error');
            $this->returnToSubscriptions();
            return false;
        }
    }

    public function embeddedComplete(): bool
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? ''));
        if (($method !== 'POST' && $method !== 'GET') || !Session::checkToken($method === 'GET' ? 'get' : 'post')) {
            $this->app->enqueueMessage(Text::_('COM_CRMEVENT_RENEWAL_NEEDS_SUPPORT'), 'error');
            $this->returnToSubscriptions();
            return false;
        }
        $payment = null;
        try {
            $email = $this->identityEmail();
            $input = $method === 'GET' ? $this->app->input->get : $this->app->input->post;
            $id = $input->getString('subscription_id', '');
            $intentId = $input->getString('payment_intent', '');
            $payment = $this->embeddedPayment(false);
            $payment->completeEmbedded($email, $id, $intentId, $this->embeddedReturnUrl($id));
            $this->app->enqueueMessage(Text::_('COM_CRMEVENT_RENEWAL_CONFIRMED'), 'success');
            $this->returnToSubscriptions();
            return true;
        } catch (\Throwable $e) {
            $this->logFailure('complete', $payment ? $payment->getDiagnosticStage() : 'payment_initialization', $e);
            $this->app->enqueueMessage(Text::_('COM_CRMEVENT_RENEWAL_NEEDS_SUPPORT'), 'error');
            $this->returnToSubscriptions();
            return false;
        }
    }

    public function start(): bool
    {
        if (!Session::checkToken()) {
            $this->app->enqueueMessage(Text::_('COM_CRMEVENT_INVALID_SECURITY'), 'error');
            $this->returnToSubscriptions();
            return false;
        }
        $stage = 'identity';
        $payment = null;
        try {
            $email = $this->identityEmail();
            $stage = 'configuration';
            $params = ComponentHelper::getParams('com_crmevent');
            if (!(bool) ((int) $params->get('enable_renewals', 0))) {
                throw new \RuntimeException('Renewals are disabled.');
            }
            $subscriptionId = $this->app->input->post->getString('subscription_id', '');
            $stage = 'return_url';
            $site = trim((string) $params->get('renewal_return_base_url', ''));
            $parts = parse_url($site);
            if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])
                || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
                || preg_match('/[\x00-\x20\x7f]/', $site)) {
                throw new \RuntimeException('A canonical HTTPS return URL is required.');
            }
            $base = rtrim($site, '/') . '/index.php?option=com_crmevent';
            $success = $base . '&task=renewal.complete&subscription_id=' . rawurlencode($subscriptionId)
                . '&' . rawurlencode(Session::getFormToken()) . '=1&session_id={CHECKOUT_SESSION_ID}';
            $cancel = $base . '&view=subscriptions';
            $stage = 'payment_initialization';
            $payment = $this->payment();
            $url = $payment->begin($email, $subscriptionId, $success, $cancel);
            $this->setRedirect($url);
            return true;
        } catch (\Throwable $e) {
            $this->logFailure('start', $payment ? $payment->getDiagnosticStage() : $stage, $e);
            $this->app->enqueueMessage(Text::_('COM_CRMEVENT_RENEWAL_NEEDS_SUPPORT'), 'error');
            $this->returnToSubscriptions();
            return false;
        }
    }

    public function complete(): bool
    {
        if (!Session::checkToken('get')) {
            $this->logFailure('complete', 'security_token', new \RuntimeException('Invalid security token.'));
            $this->app->enqueueMessage(Text::_('COM_CRMEVENT_RENEWAL_NEEDS_SUPPORT'), 'error');
            $this->returnToSubscriptions();
            return false;
        }
        $stage = 'identity';
        $payment = null;
        try {
            $email = $this->identityEmail();
            $subscriptionId = $this->app->input->get->getString('subscription_id', '');
            $sessionId = $this->app->input->get->getString('session_id', '');
            $stage = 'payment_initialization';
            $payment = $this->payment();
            $payment->complete($email, $subscriptionId, $sessionId);
            $this->app->enqueueMessage(Text::_('COM_CRMEVENT_RENEWAL_CONFIRMED'), 'success');
            $this->returnToSubscriptions();
            return true;
        } catch (\Throwable $e) {
            $this->logFailure('complete', $payment ? $payment->getDiagnosticStage() : $stage, $e);
            $this->app->enqueueMessage(Text::_('COM_CRMEVENT_RENEWAL_NEEDS_SUPPORT'), 'error');
            $this->returnToSubscriptions();
            return false;
        }
    }
}
