<?php

/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\Component\Crmevent\Site\Helper;

defined('_JEXEC') or die;

class RenewalPayment
{
    protected $crm;
    protected $stripe;
    protected string $currency;
    protected string $diagnosticStage = 'initializing';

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

    protected function currency($currency): string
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

    protected function quote(array $quote): array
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

    protected function attempt(array $data): string
    {
        $id = (string) ($data['attempt_id'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_\-]{1,100}$/D', $id)) {
            throw new \RuntimeException('The renewal attempt is invalid.');
        }
        return $id;
    }

    protected function amount(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function validSessionId(string $id): bool
    {
        return (bool) preg_match('/^cs_(test|live)_[A-Za-z0-9]{1,240}$/D', $id);
    }

    private function checkSession(array $session, string $sessionId, string $subscriptionId, string $attemptId, int $total, string $currency): void
    {
        if (!$this->validSessionId($sessionId)
            || ($session['object'] ?? '') !== 'checkout.session'
            || ($session['id'] ?? '') !== $sessionId
            || ($session['mode'] ?? '') !== 'payment'
            || ($session['payment_method_types'] ?? null) !== array('card')
            || !isset($session['livemode']) || $session['livemode'] !== $this->stripe->isLive()
            || ($session['currency'] ?? '') !== strtolower($currency)
            || !isset($session['amount_total']) || !is_int($session['amount_total']) || $session['amount_total'] !== $total
            || ($session['client_reference_id'] ?? '') !== $attemptId
            || ($session['metadata']['subscription_id'] ?? '') !== $subscriptionId
            || ($session['metadata']['attempt_id'] ?? '') !== $attemptId) {
            throw new \RuntimeException('Stripe checkout does not match the claimed renewal.');
        }
    }

    public function begin(string $email, string $subscriptionId, string $successUrl, string $cancelUrl): string
    {
        $this->diagnosticStage = 'validate_start_configuration';
        if (stripos($successUrl, 'https://') !== 0 || stripos($cancelUrl, 'https://') !== 0) {
            throw new \RuntimeException('Online renewal requires HTTPS.');
        }
        $currency = $this->currency($this->currency);
        $this->diagnosticStage = 'crm_quote';
        $quoteResponse = $this->crm->renewalOperation($email, $subscriptionId, 'quote');
        $this->diagnosticStage = 'validate_quote';
        $quote = $this->quote($quoteResponse);
        $this->diagnosticStage = 'crm_claim';
        $claimed = $this->crm->renewalOperation($email, $subscriptionId, 'claim', array(
            'expected_total' => $this->amount($quote['total']),
            'currency' => $currency,
        ));
        $this->diagnosticStage = 'validate_claim';
        $attemptId = $this->attempt($claimed);
        if ($this->quote($claimed) !== $quote || $this->currency($claimed['currency'] ?? null) !== $currency) {
            throw new \RuntimeException('The claimed renewal differs from its quote.');
        }
        $this->diagnosticStage = 'stripe_create_session';
        $session = $this->stripe->createSession($subscriptionId, $attemptId, $quote['total'], $currency, $successUrl, $cancelUrl);
        $this->diagnosticStage = 'validate_checkout_session';
        $sessionId = (string) ($session['id'] ?? '');
        $this->checkSession($session, $sessionId, $subscriptionId, $attemptId, $quote['total'], $currency);
        $url = (string) ($session['url'] ?? '');
        $parts = parse_url($url);
        if (($session['status'] ?? '') !== 'open' || !is_array($parts)
            || ($parts['scheme'] ?? '') !== 'https' || ($parts['host'] ?? '') !== 'checkout.stripe.com'
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            throw new \RuntimeException('Stripe returned an invalid checkout URL.');
        }
        return $url;
    }

    public function complete(string $email, string $subscriptionId, string $sessionId): void
    {
        $this->diagnosticStage = 'validate_checkout_reference';
        if (!$this->validSessionId($sessionId)) {
            throw new \RuntimeException('Invalid Stripe checkout reference.');
        }
        $this->diagnosticStage = 'crm_status';
        $status = $this->crm->renewalOperation($email, $subscriptionId, 'status');
        $this->diagnosticStage = 'validate_crm_status';
        $attemptId = $this->attempt($status);
        $quote = $this->quote($status);
        $currency = $this->currency($status['currency'] ?? null);
        if (!in_array($status['status'] ?? '', array('RenewalProcessing', 'Confirmed'), true)) {
            throw new \RuntimeException('The renewal attempt status is unavailable.');
        }
        $this->diagnosticStage = 'stripe_fetch_session';
        $session = $this->stripe->fetchSession($sessionId);
        $this->diagnosticStage = 'validate_payment';
        $this->checkSession($session, $sessionId, $subscriptionId, $attemptId, $quote['total'], $currency);
        $transactionId = (string) ($session['payment_intent'] ?? '');
        if (($session['status'] ?? '') !== 'complete' || ($session['payment_status'] ?? '') !== 'paid'
            || !preg_match('/^pi_[A-Za-z0-9]{1,240}$/D', $transactionId)) {
            throw new \RuntimeException('Stripe has not verified a completed payment.');
        }
        $this->diagnosticStage = 'crm_complete';
        $result = $this->crm->renewalOperation($email, $subscriptionId, 'complete', array(
            'attempt_id' => $attemptId,
            'transaction_id' => $transactionId,
            'expected_total' => $this->amount($quote['total']),
        ));
        $this->diagnosticStage = 'validate_confirmation';
        if (($result['status'] ?? '') !== 'Confirmed') {
            throw new \RuntimeException('The renewal could not be confirmed.');
        }
    }
}
