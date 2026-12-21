<?php

define('ABSPATH', __DIR__);
require __DIR__ . '/../wordpress/crmevent/trunk/includes/Site/Helper/EmbeddedRenewalPayment.php';

class WordPressRenewalCrmFake
{
    public array $calls = array();

    public function renewalOperation($email, $id, $operation, $details = array())
    {
        $this->calls[] = array($operation, $details);
        $quote = array('subtotal' => '20.00', 'fee' => '1.50', 'total' => '21.50', 'quantity' => 1);
        if ($operation === 'quote') return $quote;
        if ($operation === 'claim') return $quote + array('attempt_id' => 'attempt-1', 'currency' => 'USD');
        if ($operation === 'status') return $quote + array('attempt_id' => 'attempt-1', 'currency' => 'USD', 'status' => 'RenewalProcessing');
        if ($operation === 'complete') return array('status' => 'Confirmed');
        throw new RuntimeException('Unexpected renewal operation.');
    }
}

class WordPressRenewalStripeFake
{
    public array $calls = array();
    public array $intent = array(
        'object' => 'payment_intent',
        'id' => 'pi_123',
        'livemode' => false,
        'currency' => 'usd',
        'amount' => 2150,
        'amount_received' => 2150,
        'capture_method' => 'automatic',
        'payment_method' => 'pm_123',
        'status' => 'succeeded',
        'metadata' => array('subscription_id' => 'sub-1', 'attempt_id' => 'attempt-1', 'payment_method_id' => 'pm_123'),
    );

    public function isLive() { return false; }
    public function checkCard($id) { $this->calls[] = 'checkCard'; if ($id !== 'pm_123') throw new RuntimeException('Invalid payment method.'); }
    public function create($sub, $attempt, $amount, $currency, $pm, $url) { $this->calls[] = 'create'; return $this->intent; }
    public function fetch($id) { $this->calls[] = 'fetch'; return $this->intent; }
    public function confirm($id, $attempt, $url) { $this->calls[] = 'confirm'; $this->intent['status'] = 'succeeded'; return $this->intent; }
}

function checkWordPressRenewal($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function expectWordPressRenewalFailure(callable $callback)
{
    try {
        $callback();
    } catch (RuntimeException $error) {
        return;
    }
    throw new RuntimeException('Expected renewal failure.');
}

function wordpressRenewalService($crm, $stripe)
{
    return new \Alliance\CrmEvent\Site\Helper\EmbeddedRenewalPayment($crm, $stripe, 'USD');
}

$crm = new WordPressRenewalCrmFake();
$stripe = new WordPressRenewalStripeFake();
$payment = wordpressRenewalService($crm, $stripe);
checkWordPressRenewal($payment->displayQuote('u@example.invalid', 'sub-1')['total'] === '21.50', 'Renewal quote total missing.');
expectWordPressRenewalFailure(function () use ($payment) {
    $payment->startEmbedded('u@example.invalid', 'sub-1', '20.00', '1.50', 'USD', 'pm_123', 'https://site.invalid/return');
});
checkWordPressRenewal(!in_array('claim', array_column($crm->calls, 0), true), 'Outdated quote must not claim a renewal.');

$result = $payment->startEmbedded('u@example.invalid', 'sub-1', '21.50', '1.50', 'USD', 'pm_123', 'https://site.invalid/return');
checkWordPressRenewal($result['status'] === 'confirmed' && end($crm->calls)[0] === 'complete', 'Verified Stripe payment must confirm with SuiteCRM.');

$crm = new WordPressRenewalCrmFake();
$stripe = new WordPressRenewalStripeFake();
$stripe->intent['amount_received'] = 1;
expectWordPressRenewalFailure(function () use ($crm, $stripe) {
    wordpressRenewalService($crm, $stripe)->completeEmbedded('u@example.invalid', 'sub-1', 'pi_123', 'https://site.invalid/return');
});
checkWordPressRenewal(!in_array('complete', array_column($crm->calls, 0), true), 'Unverified payment must never confirm in SuiteCRM.');

$crm = new WordPressRenewalCrmFake();
$stripe = new WordPressRenewalStripeFake();
$stripe->intent['status'] = 'requires_action';
$stripe->intent['next_action'] = array('type' => 'redirect_to_url', 'redirect_to_url' => array('url' => 'https://bank.invalid/challenge'));
$result = wordpressRenewalService($crm, $stripe)->startEmbedded('u@example.invalid', 'sub-1', '21.50', '1.50', 'USD', 'pm_123', 'https://site.invalid/return');
checkWordPressRenewal($result['status'] === 'redirect' && !in_array('complete', array_column($crm->calls, 0), true), '3-D Secure redirect must not prematurely confirm the renewal.');

echo "WordPress renewal payment tests passed\n";
