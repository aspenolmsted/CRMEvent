<?php

define('_JEXEC', 1);
$autoload = getenv('CRMEVENT_OMNIPAY_AUTOLOAD') ?: __DIR__ . '/../../CRMPayments/joomla/lib_crmpayments/vendor/autoload.php';
if (!is_file($autoload)) {
    echo "Stripe Checkout request test skipped: CRMPayments vendor autoloader unavailable\n";
    exit(0);
}
require $autoload;
require __DIR__ . '/../joomla/com_crmevent/site/src/Helper/RenewalCheckoutRequest.php';
require __DIR__ . '/../joomla/com_crmevent/site/src/Helper/RenewalCheckoutGateway.php';
require __DIR__ . '/../joomla/com_crmevent/site/src/Helper/StripeRenewalGateway.php';
require __DIR__ . '/../joomla/com_crmevent/site/src/Helper/StripeRenewalIntentGateway.php';

class RenewalCheckoutHttpFake implements \Omnipay\Common\Http\ClientInterface
{
    public array $requests = [];
    public function request($method, $uri, array $headers = [], $body = null, $protocolVersion = '1.1')
    {
        $this->requests[] = [$method, (string) $uri, $headers, $body];
        return new \GuzzleHttp\Psr7\Response(200, [], '{"object":"checkout.session","id":"cs_test_123"}');
    }
}

$gateway = new \Alliance\Component\Crmevent\Site\Helper\RenewalCheckoutGateway();
$gateway->initialize(['apiKey' => 'sk_test_example']);
$request = $gateway->purchase([
    'successUrl' => 'https://example.invalid/success',
    'cancelUrl' => 'https://example.invalid/cancel',
    'paymentMethodTypes' => ['card'],
    'mode' => 'payment',
    'lineItems' => [['price_data' => ['currency' => 'usd', 'unit_amount' => 2150,
        'product_data' => ['name' => 'Renewal']], 'quantity' => 1]],
    'metadata' => ['attempt_id' => 'attempt-1', 'subscription_id' => 'sub-1'],
    'clientReferenceId' => 'attempt-1',
]);
$request->setIdempotencyKeyHeader('crmevent-renewal-attempt-1');
$data = $request->getData();
if (($data['metadata']['attempt_id'] ?? '') !== 'attempt-1'
    || ($data['metadata']['subscription_id'] ?? '') !== 'sub-1'
    || ($data['client_reference_id'] ?? '') !== 'attempt-1'
    || ($data['line_items'][0]['price_data']['unit_amount'] ?? null) !== 2150
    || ($data['allowed_payment_method_types'] ?? null) !== ['card']
    || array_key_exists('payment_method_types', $data)
    || ($request->getHeaders()['Idempotency-Key'] ?? '') !== 'crmevent-renewal-attempt-1') {
    throw new RuntimeException('The actual Checkout request lost renewal binding or card-only data.');
}
$fetch = $gateway->fetchTransaction(['transactionReference' => 'cs_test_123']);
if ($fetch->getHttpMethod() !== 'GET' || substr($fetch->getEndpoint(), -strlen('/checkout/sessions/cs_test_123')) !== '/checkout/sessions/cs_test_123') {
    throw new RuntimeException('The bundled gateway cannot fetch the Checkout session.');
}

$http = new RenewalCheckoutHttpFake();
$gateway = new \Alliance\Component\Crmevent\Site\Helper\RenewalCheckoutGateway($http);
$gateway->initialize(['apiKey' => 'sk_test_example']);
$class = new ReflectionClass(\Alliance\Component\Crmevent\Site\Helper\StripeRenewalGateway::class);
$wrapper = $class->newInstanceWithoutConstructor();
$class->getProperty('gateway')->setValue($wrapper, $gateway);
$class->getProperty('live')->setValue($wrapper, false);
$wrapper->createSession('sub-1', 'attempt-1', 2150, 'USD', 'https://example.invalid/success', 'https://example.invalid/cancel');
$wrapper->fetchSession('cs_test_123');
parse_str($http->requests[0][3], $body);
if (($body['metadata']['attempt_id'] ?? '') !== 'attempt-1'
    || ($body['metadata']['subscription_id'] ?? '') !== 'sub-1'
    || ($body['client_reference_id'] ?? '') !== 'attempt-1'
    || ($body['line_items'][0]['price_data']['unit_amount'] ?? '') !== '2150'
    || ($body['allowed_payment_method_types'] ?? null) !== ['card']
    || array_key_exists('payment_method_types', $body)
    || ($http->requests[0][2]['Stripe-Version'] ?? '') !== '2026-09-30.endive'
    || ($http->requests[1][2]['Stripe-Version'] ?? '') !== '2026-09-30.endive'
    || ($http->requests[0][2]['Idempotency-Key'] ?? '') !== 'crmevent-renewal-attempt-1'
    || $http->requests[1][0] !== 'GET'
    || strpos($http->requests[1][1], '/checkout/sessions/cs_test_123') === false) {
    throw new RuntimeException('The production gateway wrapper sent the wrong Checkout request.');
}
echo "Stripe Checkout request test passed\n";

class RenewalIntentHttpFake implements \Omnipay\Common\Http\ClientInterface
{
    public array $requests = [];
    public function request($method, $uri, array $headers = [], $body = null, $protocolVersion = '1.1')
    {
        $this->requests[] = [$method, (string) $uri, $headers, $body];
        if (strpos((string) $uri, '/payment_methods/') !== false) {
            return new \GuzzleHttp\Psr7\Response(200, [], '{"object":"payment_method","id":"pm_123","type":"card","livemode":false}');
        }
        return new \GuzzleHttp\Psr7\Response(200, [], '{"object":"payment_intent","id":"pi_123","status":"succeeded"}');
    }
}
$http = new RenewalIntentHttpFake();
$gateway = new \Omnipay\Stripe\PaymentIntentsGateway($http);
$gateway->initialize(['apiKey' => 'sk_test_example']);
$class = new ReflectionClass(\Alliance\Component\Crmevent\Site\Helper\StripeRenewalIntentGateway::class);
$wrapper = $class->newInstanceWithoutConstructor();
$class->getProperty('gateway')->setValue($wrapper, $gateway);
$class->getProperty('live')->setValue($wrapper, false);
$wrapper->checkCard('pm_123');
$wrapper->create('sub-1', 'attempt-1', '21.50', 'USD', 'pm_123', 'https://example.invalid/return');
$wrapper->fetch('pi_123');
$wrapper->confirm('pi_123', 'attempt-1', 'https://example.invalid/return');
parse_str($http->requests[1][3], $body);
if (($body['amount'] ?? '') !== '2150' || ($body['currency'] ?? '') !== 'usd'
    || ($body['payment_method'] ?? '') !== 'pm_123' || ($body['confirm'] ?? '') !== 'true'
    || ($body['confirmation_method'] ?? '') !== 'manual' || ($body['capture_method'] ?? '') !== 'automatic'
    || ($body['return_url'] ?? '') !== 'https://example.invalid/return'
    || ($body['metadata']['attempt_id'] ?? '') !== 'attempt-1'
    || ($body['metadata']['subscription_id'] ?? '') !== 'sub-1'
    || ($body['metadata']['payment_method_id'] ?? '') !== 'pm_123'
    || ($http->requests[1][2]['Idempotency-Key'] ?? '') !== 'crmevent-renewal-attempt-1'
    || ($http->requests[3][2]['Idempotency-Key'] ?? '') !== 'crmevent-renewal-confirm-attempt-1'
    || strpos($http->requests[0][1], '/payment_methods/pm_123') === false
    || strpos($http->requests[2][1], '/payment_intents/pi_123') === false
    || strpos($http->requests[3][1], '/payment_intents/pi_123/confirm') === false
    || ($http->requests[0][2]['Stripe-Version'] ?? '') !== '2026-09-30.endive'
    || ($http->requests[1][2]['Stripe-Version'] ?? '') !== '2026-09-30.endive'
    || ($http->requests[2][2]['Stripe-Version'] ?? '') !== '2026-09-30.endive'
    || ($http->requests[3][2]['Stripe-Version'] ?? '') !== '2026-09-30.endive') {
    throw new RuntimeException('The shared gateway sent an invalid embedded renewal request.');
}
echo "Stripe Payment Intents renewal request test passed\n";
