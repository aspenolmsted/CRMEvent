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

class StripeRenewalGateway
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

        // The library loads Omnipay before the Checkout subclass is instantiated.
        (new PaymentGatewayService())->createGateway($params);
        $this->gateway = new RenewalCheckoutGateway();
        $this->gateway->initialize(array('apiKey' => $key));
    }

    public function createSession(string $subscriptionId, string $attemptId, int $cents, string $currency, string $successUrl, string $cancelUrl): array
    {
        $request = $this->gateway->purchase(array(
            'successUrl' => $successUrl,
            'cancelUrl' => $cancelUrl,
            'paymentMethodTypes' => array('card'),
            'mode' => 'payment',
            'lineItems' => array(array(
                'price_data' => array(
                    'currency' => strtolower($currency),
                    'product_data' => array('name' => 'Package subscription renewal, including fees'),
                    'unit_amount' => $cents,
                ),
                'quantity' => 1,
            )),
            'metadata' => array('subscription_id' => $subscriptionId, 'attempt_id' => $attemptId),
            'clientReferenceId' => $attemptId,
        ));
        $request->setStripeVersion(self::API_VERSION);
        $request->setIdempotencyKeyHeader('crmevent-renewal-' . $attemptId);
        $response = $request->send();
        $data = $response->getData();
        if (!is_array($data) || !empty($data['error'])) {
            throw new \RuntimeException('Stripe checkout could not be created.');
        }
        return $data;
    }

    public function fetchSession(string $sessionId): array
    {
        $request = $this->gateway->fetchTransaction(array('transactionReference' => $sessionId));
        $request->setStripeVersion(self::API_VERSION);
        $response = $request->send();
        $data = $response->getData();
        if (!is_array($data) || !empty($data['error'])) {
            throw new \RuntimeException('Stripe checkout could not be verified.');
        }
        return $data;
    }

    public function isLive(): bool
    {
        return $this->live;
    }
}
