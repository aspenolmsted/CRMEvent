<?php

define('_JEXEC', 1);
require __DIR__ . '/../joomla/com_crmevent/site/src/Helper/RenewalPayment.php';

class JoomlaRenewalCrmFake
{
    public array $calls = [];
    public array $quote = ['subtotal' => '20.00', 'fee' => '1.50', 'total' => '21.50', 'quantity' => 2];
    public array $claim;
    public array $status;
    public array $complete = ['status' => 'Confirmed'];
    public bool $failComplete = false;

    public function __construct()
    {
        $this->claim = $this->quote + ['attempt_id' => 'attempt-1', 'currency' => 'USD'];
        $this->status = $this->claim + ['status' => 'RenewalProcessing'];
    }

    public function renewalOperation($email, $subscription, $operation, $details = [])
    {
        $this->calls[] = [$email, $subscription, $operation, $details];
        if ($operation === 'complete' && $this->failComplete) {
            throw new RuntimeException('CRM write failed');
        }
        return $this->$operation;
    }
}

class JoomlaRenewalStripeFake
{
    public array $session = [
        'object' => 'checkout.session', 'id' => 'cs_test_123', 'mode' => 'payment', 'payment_method_types' => ['card'],
        'livemode' => false, 'currency' => 'usd', 'amount_total' => 2150,
        'client_reference_id' => 'attempt-1',
        'metadata' => ['subscription_id' => 'sub-1', 'attempt_id' => 'attempt-1'],
        'url' => 'https://checkout.stripe.com/c/pay/abc', 'status' => 'open',
        'payment_status' => 'unpaid', 'payment_intent' => 'pi_123',
    ];
    public int $creates = 0;
    public int $fetches = 0;
    public bool $throwOnCreate = false;
    public function isLive() { return false; }
    public function createSession($sub, $attempt, $total, $currency, $success, $cancel)
    {
        $this->creates++;
        if ($this->throwOnCreate) throw new RuntimeException('Ambiguous network error');
        if ($sub !== 'sub-1' || $attempt !== 'attempt-1' || $total !== 2150 || $currency !== 'USD') {
            throw new RuntimeException('Wrong checkout parameters');
        }
        return $this->session;
    }
    public function fetchSession($id)
    {
        $this->fetches++;
        return $this->session;
    }
}

function assertJoomlaRenewal($condition, $message)
{
    if (!$condition) throw new RuntimeException($message);
}

function expectJoomlaRenewalFailure(callable $fn)
{
    try {
        $fn();
    } catch (RuntimeException $error) {
        return;
    }
    throw new RuntimeException('Expected renewal failure');
}

function joomlaRenewalService($crm, $stripe)
{
    return new \Alliance\Component\Crmevent\Site\Helper\RenewalPayment($crm, $stripe, 'USD');
}

$crm = new JoomlaRenewalCrmFake();
$stripe = new JoomlaRenewalStripeFake();
$payment = joomlaRenewalService($crm, $stripe);
$url = $payment->begin('user@example.invalid', 'sub-1', 'https://site.invalid/success', 'https://site.invalid/cancel');
assertJoomlaRenewal($url === $stripe->session['url'] && $stripe->creates === 1, 'Expected one hosted checkout');
assertJoomlaRenewal(array_column($crm->calls, 2) === ['quote', 'claim'], 'Quote must precede claim');
assertJoomlaRenewal($crm->calls[1][3]['expected_total'] === '21.50', 'Claim must use the server quote, including fees');
assertJoomlaRenewal($crm->calls[1][3]['currency'] === 'USD', 'Claim must persist the server-configured currency');

$stripe->session['status'] = 'complete';
$stripe->session['payment_status'] = 'paid';
$payment->complete('user@example.invalid', 'sub-1', 'cs_test_123');
assertJoomlaRenewal(array_column($crm->calls, 2) === ['quote', 'claim', 'status', 'complete'], 'Completion must read CRM status first');
assertJoomlaRenewal($crm->calls[3][3]['transaction_id'] === 'pi_123'
    && $crm->calls[3][3]['attempt_id'] === 'attempt-1', 'Completion must use the verified Stripe intent and CRM attempt');

foreach (['GBP', 'JPY'] as $changedCurrency) {
    $crm = new JoomlaRenewalCrmFake();
    $stripe = new JoomlaRenewalStripeFake();
    $stripe->session['status'] = 'complete';
    $stripe->session['payment_status'] = 'paid';
    $changedConfig = new \Alliance\Component\Crmevent\Site\Helper\RenewalPayment($crm, $stripe, $changedCurrency);
    $changedConfig->complete('user@example.invalid', 'sub-1', 'cs_test_123');
    assertJoomlaRenewal(array_column($crm->calls, 2) === ['status', 'complete'],
        'Callback must use the currency persisted by CRM, not a changed Joomla setting');
}

foreach (['JPY', 'KWD', 'INVALID'] as $currency) {
    $crm = new JoomlaRenewalCrmFake();
    $stripe = new JoomlaRenewalStripeFake();
    expectJoomlaRenewalFailure(static function () use ($crm, $stripe, $currency) {
        (new \Alliance\Component\Crmevent\Site\Helper\RenewalPayment($crm, $stripe, $currency))
            ->begin('user@example.invalid', 'sub-1', 'https://site.invalid/ok', 'https://site.invalid/cancel');
    });
    assertJoomlaRenewal(empty($crm->calls) && $stripe->creates === 0,
        'Unsupported zero/three-decimal currency must be rejected before claim');
}

$crm = new JoomlaRenewalCrmFake();
$stripe = new JoomlaRenewalStripeFake();
$crm->claim['currency'] = 'EUR';
$payment = joomlaRenewalService($crm, $stripe);
expectJoomlaRenewalFailure(static function () use ($payment) {
    $payment->begin('user@example.invalid', 'sub-1', 'https://site.invalid/ok', 'https://site.invalid/cancel');
});
assertJoomlaRenewal($stripe->creates === 0, 'Mismatched claimed currency must not create checkout');
assertJoomlaRenewal($payment->getDiagnosticStage() === 'validate_claim', 'Claim validation failure must be distinguishable from Stripe failures');

$crm = new JoomlaRenewalCrmFake();
$stripe = new JoomlaRenewalStripeFake();
$crm->status['currency'] = 'EUR';
$stripe->session['status'] = 'complete';
$stripe->session['payment_status'] = 'paid';
expectJoomlaRenewalFailure(static function () use ($crm, $stripe) {
    joomlaRenewalService($crm, $stripe)->complete('user@example.invalid', 'sub-1', 'cs_test_123');
});
assertJoomlaRenewal(!in_array('complete', array_column($crm->calls, 2), true),
    'Stripe currency must match the persisted attempt currency');

$crm = new JoomlaRenewalCrmFake();
$stripe = new JoomlaRenewalStripeFake();
unset($crm->status['currency']);
expectJoomlaRenewalFailure(static function () use ($crm, $stripe) {
    joomlaRenewalService($crm, $stripe)->complete('user@example.invalid', 'sub-1', 'cs_test_123');
});
assertJoomlaRenewal($stripe->fetches === 0 && !in_array('complete', array_column($crm->calls, 2), true),
    'Missing persisted currency must fail closed');

foreach ([
    ['status', 'open'], ['payment_status', 'unpaid'], ['amount_total', 2149],
    ['currency', 'eur'], ['client_reference_id', 'other'], ['livemode', true],
    ['payment_method_types', ['card', 'cashapp']],
    ['metadata', ['subscription_id' => 'other', 'attempt_id' => 'attempt-1']],
    ['metadata', ['subscription_id' => 'sub-1', 'attempt_id' => 'other']],
    ['payment_intent', 'invalid'], ['id', 'cs_test_other'],
] as [$field, $value]) {
    $crm = new JoomlaRenewalCrmFake();
    $stripe = new JoomlaRenewalStripeFake();
    $stripe->session['status'] = 'complete';
    $stripe->session['payment_status'] = 'paid';
    $stripe->session[$field] = $value;
    expectJoomlaRenewalFailure(static function () use ($crm, $stripe) {
        joomlaRenewalService($crm, $stripe)->complete('user@example.invalid', 'sub-1', 'cs_test_123');
    });
    assertJoomlaRenewal(!in_array('complete', array_column($crm->calls, 2), true), 'Unverified payment must not reach CRM complete');
}

$crm = new JoomlaRenewalCrmFake();
$stripe = new JoomlaRenewalStripeFake();
$crm->claim['total'] = '21.51';
expectJoomlaRenewalFailure(static function () use ($crm, $stripe) {
    joomlaRenewalService($crm, $stripe)->begin('user@example.invalid', 'sub-1', 'https://site.invalid/ok', 'https://site.invalid/cancel');
});
assertJoomlaRenewal($stripe->creates === 0, 'Changed claim must never create checkout');

$crm = new JoomlaRenewalCrmFake();
$stripe = new JoomlaRenewalStripeFake();
$crm->quote = ['subtotal' => 0, 'fee' => 0, 'total' => 0, 'quantity' => 2];
expectJoomlaRenewalFailure(static function () use ($crm, $stripe) {
    joomlaRenewalService($crm, $stripe)->begin('user@example.invalid', 'sub-1', 'https://site.invalid/ok', 'https://site.invalid/cancel');
});
assertJoomlaRenewal(array_column($crm->calls, 2) === ['quote'] && $stripe->creates === 0, 'Zero total must not be claimed or charged');

$crm = new JoomlaRenewalCrmFake();
$stripe = new JoomlaRenewalStripeFake();
$stripe->throwOnCreate = true;
$payment = joomlaRenewalService($crm, $stripe);
expectJoomlaRenewalFailure(static function () use ($payment) {
    $payment->begin('user@example.invalid', 'sub-1', 'https://site.invalid/ok', 'https://site.invalid/cancel');
});
assertJoomlaRenewal($stripe->creates === 1 && array_column($crm->calls, 2) === ['quote', 'claim'], 'Ambiguous creation must not be retried or unlocked');
assertJoomlaRenewal($payment->getDiagnosticStage() === 'stripe_create_session', 'Stripe creation failure must identify its stage');

$crm = new JoomlaRenewalCrmFake();
$stripe = new JoomlaRenewalStripeFake();
$crm->failComplete = true;
$stripe->session['status'] = 'complete';
$stripe->session['payment_status'] = 'paid';
expectJoomlaRenewalFailure(static function () use ($crm, $stripe) {
    joomlaRenewalService($crm, $stripe)->complete('user@example.invalid', 'sub-1', 'cs_test_123');
});
assertJoomlaRenewal(array_column($crm->calls, 2) === ['status', 'complete']
    && $stripe->creates === 0, 'A failed CRM confirmation must not retry or create another charge');

$crm = new JoomlaRenewalCrmFake();
$stripe = new JoomlaRenewalStripeFake();
$stripe->session['url'] = 'https://checkout.stripe.com.attacker.invalid/path';
$payment = joomlaRenewalService($crm, $stripe);
expectJoomlaRenewalFailure(static function () use ($payment) {
    $payment->begin('user@example.invalid', 'sub-1', 'https://site.invalid/ok', 'https://site.invalid/cancel');
});
assertJoomlaRenewal($stripe->creates === 1, 'Invalid checkout redirect must remain an unresolved attempt');
assertJoomlaRenewal($payment->getDiagnosticStage() === 'validate_checkout_session', 'Checkout validation failure must identify its stage');

echo "Joomla renewal payment tests passed\n";
