<?php

/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\Component\Crmevent\Site\Helper;

defined('_JEXEC') or die;

class EmbeddedRenewalPayment extends RenewalPayment
{
    public function displayQuote(string $email, string $subscriptionId): array
    {
        $this->diagnosticStage = 'crm_quote';
        $quote = $this->quote($this->crm->renewalOperation($email, $subscriptionId, 'quote'));
        $currency = $this->currency($this->currency);
        return ['total' => $this->amount($quote['total']), 'fee' => $this->amount($quote['fee']), 'currency' => $currency];
    }

    private function checkIntent(array $intent, string $id, string $subscriptionId, string $attemptId, int $total, string $currency): void
    {
        if (!preg_match('/^pi_[A-Za-z0-9]+$/D', $id)
            || ($intent['id'] ?? '') !== $id || ($intent['object'] ?? '') !== 'payment_intent'
            || ($intent['livemode'] ?? null) !== $this->stripe->isLive()
            || ($intent['currency'] ?? '') !== strtolower($currency)
            || ($intent['amount'] ?? null) !== $total
            || ($intent['capture_method'] ?? '') !== 'automatic'
            || ($intent['metadata']['subscription_id'] ?? '') !== $subscriptionId
            || ($intent['metadata']['attempt_id'] ?? '') !== $attemptId
            || !is_string($intent['payment_method'] ?? null)
            || !preg_match('/^pm_[A-Za-z0-9]+$/D', $intent['payment_method'])
            || ($intent['metadata']['payment_method_id'] ?? '') !== $intent['payment_method']) {
            throw new \RuntimeException('Stripe payment does not match the claimed renewal.');
        }
    }

    public function startEmbedded(string $email, string $subscriptionId, string $expectedTotal, string $expectedFee, string $expectedCurrency, string $paymentMethod, string $returnUrl): array
    {
        $this->diagnosticStage = 'stripe_check_card';
        $this->stripe->checkCard($paymentMethod);
        $this->diagnosticStage = 'crm_quote';
        $quote = $this->quote($this->crm->renewalOperation($email, $subscriptionId, 'quote'));
        $currency = $this->currency($this->currency);
        if ($expectedTotal !== $this->amount($quote['total'])
            || $expectedFee !== $this->amount($quote['fee']) || $expectedCurrency !== $currency) {
            throw new \RuntimeException('The renewal total changed. Review it before paying.');
        }
        $this->diagnosticStage = 'crm_claim';
        $claimed = $this->crm->renewalOperation($email, $subscriptionId, 'claim', [
            'expected_total' => $expectedTotal, 'currency' => $currency,
        ]);
        $this->diagnosticStage = 'validate_claim';
        $attempt = $this->attempt($claimed);
        if ($this->quote($claimed) !== $quote || $this->currency($claimed['currency'] ?? null) !== $currency) {
            throw new \RuntimeException('The claimed renewal differs from its quote.');
        }
        $this->diagnosticStage = 'stripe_create_intent';
        $intent = $this->stripe->create($subscriptionId, $attempt, $expectedTotal, $currency, $paymentMethod, $returnUrl);
        $this->diagnosticStage = 'validate_intent';
        $id = (string) ($intent['id'] ?? '');
        $this->checkIntent($intent, $id, $subscriptionId, $attempt, $quote['total'], $currency);
        if (($intent['status'] ?? '') === 'succeeded') {
            $this->finish($email, $subscriptionId, $intent, $id, $attempt, $quote, $currency);
            return ['status' => 'confirmed'];
        }
        $redirect = (string) ($intent['next_action']['redirect_to_url']['url'] ?? '');
        $parts = parse_url($redirect);
        if (($intent['status'] ?? '') === 'requires_action'
            && ($intent['next_action']['type'] ?? '') === 'redirect_to_url'
            && is_array($parts) && ($parts['scheme'] ?? '') === 'https' && !empty($parts['host'])
            && !isset($parts['user']) && !isset($parts['pass'])) {
            return ['status' => 'redirect', 'url' => $redirect];
        }
        $secret = (string) ($intent['client_secret'] ?? '');
        if (($intent['status'] ?? '') !== 'requires_action'
            || ($intent['next_action']['type'] ?? '') !== 'use_stripe_sdk'
            || !preg_match('/^' . preg_quote($id, '/') . '_secret_[A-Za-z0-9]+$/D', $secret)) {
            throw new \RuntimeException('The renewal payment requires organizer review.');
        }
        return ['status' => 'requires_action', 'id' => $id, 'client_secret' => $secret];
    }

    private function finish(string $email, string $subscriptionId, array $intent, string $id, string $attempt, array $quote, string $currency): void
    {
        $this->diagnosticStage = 'validate_payment';
        $this->checkIntent($intent, $id, $subscriptionId, $attempt, $quote['total'], $currency);
        if (($intent['status'] ?? '') !== 'succeeded' || ($intent['amount_received'] ?? null) !== $quote['total']) {
            throw new \RuntimeException('Stripe has not verified a completed payment.');
        }
        $this->diagnosticStage = 'crm_complete';
        $result = $this->crm->renewalOperation($email, $subscriptionId, 'complete', [
            'attempt_id' => $attempt, 'transaction_id' => $id, 'expected_total' => $this->amount($quote['total']),
        ]);
        if (($result['status'] ?? '') !== 'Confirmed') {
            throw new \RuntimeException('The renewal could not be confirmed.');
        }
    }

    public function completeEmbedded(string $email, string $subscriptionId, string $id, string $returnUrl): void
    {
        if (!preg_match('/^pi_[A-Za-z0-9]+$/D', $id)) {
            throw new \RuntimeException('Invalid Stripe payment reference.');
        }
        $this->diagnosticStage = 'crm_status';
        $status = $this->crm->renewalOperation($email, $subscriptionId, 'status');
        $attempt = $this->attempt($status);
        $quote = $this->quote($status);
        $currency = $this->currency($status['currency'] ?? null);
        if (!in_array($status['status'] ?? '', ['RenewalProcessing', 'Confirmed'], true)) {
            throw new \RuntimeException('The renewal attempt status is unavailable.');
        }
        $this->diagnosticStage = 'stripe_fetch_intent';
        $intent = $this->stripe->fetch($id);
        $this->checkIntent($intent, $id, $subscriptionId, $attempt, $quote['total'], $currency);
        if (($intent['status'] ?? '') === 'requires_confirmation' && $status['status'] === 'RenewalProcessing') {
            $this->diagnosticStage = 'stripe_confirm_intent';
            $intent = $this->stripe->confirm($id, $attempt, $returnUrl);
        }
        $this->finish($email, $subscriptionId, $intent, $id, $attempt, $quote, $currency);
    }
}
