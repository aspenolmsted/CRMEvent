<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\CrmEvent\Site\Helper;

defined('ABSPATH') || exit;

class EmbeddedRenewalPayment
{
    private $crm;
    private $stripe;
    private string $currency;
    private string $diagnosticStage = 'initializing';

    public function __construct($crm, $stripe, string $currency)
    {
        $this->crm = $crm;
        $this->stripe = $stripe;
        $this->currency = strtoupper(trim($currency));
    }

    public function getDiagnosticStage(): string
    {
        return $this->diagnosticStage;
    }

    private function currency($currency): string
    {
        if (!is_string($currency)
            || !in_array($currency, array('USD', 'CAD', 'EUR', 'GBP', 'AUD', 'NZD'), true)) {
            throw new \RuntimeException('This currency is not supported for online renewal.');
        }

        return $currency;
    }

    private function cents($amount): int
    {
        $value = (string) $amount;
        if (!preg_match('/^(0|[1-9][0-9]{0,6})(?:\.([0-9]{1,2}))?$/D', $value, $match)) {
            throw new \RuntimeException('The renewal service returned an invalid amount.');
        }

        return ((int) $match[1] * 100) + (int) str_pad($match[2] ?? '', 2, '0');
    }

    private function quote(array $quote): array
    {
        foreach (array('subtotal', 'fee', 'total', 'quantity') as $field) {
            if (!array_key_exists($field, $quote)) {
                throw new \RuntimeException('The renewal service returned an incomplete quote.');
            }
        }
        $subtotal = $this->cents($quote['subtotal']);
        $fee = $this->cents($quote['fee']);
        $total = $this->cents($quote['total']);
        $quantity = (string) $quote['quantity'];
        if ($total < 1 || $subtotal + $fee !== $total || !preg_match('/^[1-9][0-9]{0,6}$/D', $quantity)) {
            throw new \RuntimeException('The renewal total or quantity is invalid for card payment.');
        }

        return array('subtotal' => $subtotal, 'fee' => $fee, 'total' => $total, 'quantity' => (int) $quantity);
    }

    private function attempt(array $data): string
    {
        $id = (string) ($data['attempt_id'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_\-]{1,100}$/D', $id)) {
            throw new \RuntimeException('The renewal attempt is invalid.');
        }

        return $id;
    }

    private function amount(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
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

    public function displayQuote(string $email, string $subscriptionId): array
    {
        $this->diagnosticStage = 'crm_quote';
        $quote = $this->quote($this->crm->renewalOperation($email, $subscriptionId, 'quote'));
        $currency = $this->currency($this->currency);

        return array('total' => $this->amount($quote['total']), 'fee' => $this->amount($quote['fee']), 'currency' => $currency);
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
        $claimed = $this->crm->renewalOperation($email, $subscriptionId, 'claim', array(
            'expected_total' => $expectedTotal,
            'currency' => $currency,
        ));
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

            return array('status' => 'confirmed');
        }
        $redirect = (string) ($intent['next_action']['redirect_to_url']['url'] ?? '');
        $parts = parse_url($redirect);
        if (($intent['status'] ?? '') === 'requires_action'
            && ($intent['next_action']['type'] ?? '') === 'redirect_to_url'
            && is_array($parts) && ($parts['scheme'] ?? '') === 'https' && !empty($parts['host'])
            && !isset($parts['user']) && !isset($parts['pass'])) {
            return array('status' => 'redirect', 'url' => $redirect);
        }
        $secret = (string) ($intent['client_secret'] ?? '');
        if (($intent['status'] ?? '') !== 'requires_action'
            || ($intent['next_action']['type'] ?? '') !== 'use_stripe_sdk'
            || !preg_match('/^' . preg_quote($id, '/') . '_secret_[A-Za-z0-9]+$/D', $secret)) {
            throw new \RuntimeException('The renewal payment requires organizer review.');
        }

        return array('status' => 'requires_action', 'id' => $id, 'client_secret' => $secret);
    }

    private function finish(string $email, string $subscriptionId, array $intent, string $id, string $attempt, array $quote, string $currency): void
    {
        $this->diagnosticStage = 'validate_payment';
        $this->checkIntent($intent, $id, $subscriptionId, $attempt, $quote['total'], $currency);
        if (($intent['status'] ?? '') !== 'succeeded' || ($intent['amount_received'] ?? null) !== $quote['total']) {
            throw new \RuntimeException('Stripe has not verified a completed payment.');
        }
        $this->diagnosticStage = 'crm_complete';
        $result = $this->crm->renewalOperation($email, $subscriptionId, 'complete', array(
            'attempt_id' => $attempt,
            'transaction_id' => $id,
            'expected_total' => $this->amount($quote['total']),
        ));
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
        if (!in_array($status['status'] ?? '', array('RenewalProcessing', 'Confirmed'), true)) {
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
