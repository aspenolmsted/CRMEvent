<?php

/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\Component\Crmevent\Site\Helper;

defined('_JEXEC') or die;

require_once __DIR__ . '/CrmPaymentsBootstrap.php';

use Alliance\Library\CrmPayments\PaymentGatewayService;
use Joomla\Registry\Registry;

class StripeRenewalIntentGateway
{
    private const API_VERSION = '2026-09-30.endive';
    private $gateway;
    private bool $live;

    public function __construct(Registry $params)
    {
        $key = trim((string) $params->get('stripe_secret_key', ''));
        $this->live = !(bool) ((int) $params->get('gateway_test_mode', 1));
        $prefix = $this->live ? '(?:sk|rk)_live_' : '(?:sk|rk)_test_';
        if ($params->get('payment_gateway', 'none') !== 'stripe'
            || !preg_match('/^' . $prefix . '[A-Za-z0-9]+$/D', $key)) {
            throw new \RuntimeException('Stripe is not configured for the selected mode.');
        }
        $this->gateway = (new PaymentGatewayService())->createGateway($params);
    }

    public function isLive(): bool
    {
        return $this->live;
    }

    public static function publishableKey(Registry $params): string
    {
        $key = trim((string) $params->get('stripe_publishable_key', ''));
        $test = (bool) ((int) $params->get('gateway_test_mode', 1));
        if (!preg_match('/^pk_' . ($test ? 'test' : 'live') . '_[A-Za-z0-9]+$/D', $key)) {
            throw new \RuntimeException('Stripe is not configured for the selected mode.');
        }
        return $key;
    }

    private function send($request): array
    {
        $request->setStripeVersion(self::API_VERSION);
        $data = $request->send()->getData();
        if (!is_array($data) || !empty($data['error'])) {
            throw new \RuntimeException('Stripe could not process the renewal payment.');
        }
        return $data;
    }

    public function checkCard(string $id): void
    {
        if (!preg_match('/^pm_[A-Za-z0-9]+$/D', $id)) {
            throw new \RuntimeException('Invalid payment method.');
        }
        $card = $this->send($this->gateway->fetchCard(['paymentMethod' => $id]));
        if (($card['object'] ?? '') !== 'payment_method' || ($card['id'] ?? '') !== $id
            || ($card['type'] ?? '') !== 'card' || ($card['livemode'] ?? null) !== $this->live) {
            throw new \RuntimeException('Invalid payment method.');
        }
    }

    public function create(string $subscriptionId, string $attemptId, string $amount, string $currency, string $paymentMethod, string $returnUrl): array
    {
        $request = $this->gateway->purchase([
            'amount' => $amount,
            'currency' => $currency,
            'description' => 'Package subscription renewal',
            'paymentMethod' => $paymentMethod,
            'returnUrl' => $returnUrl,
            'confirm' => true,
            'metadata' => [
                'subscription_id' => $subscriptionId,
                'attempt_id' => $attemptId,
                'payment_method_id' => $paymentMethod,
            ],
        ]);
        $request->setIdempotencyKeyHeader('crmevent-renewal-' . $attemptId);
        return $this->send($request);
    }

    public function fetch(string $id): array
    {
        return $this->send($this->gateway->fetchPaymentIntent(['paymentIntentReference' => $id]));
    }

    public function confirm(string $id, string $attemptId, string $returnUrl): array
    {
        $request = $this->gateway->confirm(['paymentIntentReference' => $id, 'returnUrl' => $returnUrl]);
        $request->setIdempotencyKeyHeader('crmevent-renewal-confirm-' . $attemptId);
        return $this->send($request);
    }
}
