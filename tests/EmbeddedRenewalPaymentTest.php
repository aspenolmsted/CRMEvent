<?php

define('_JEXEC', 1);
require __DIR__ . '/../joomla/com_crmevent/site/src/Helper/RenewalPayment.php';
require __DIR__ . '/../joomla/com_crmevent/site/src/Helper/EmbeddedRenewalPayment.php';

class EmbeddedCrm
{
    public array $calls = [];
    public array $quote = ['subtotal' => '20.00', 'fee' => '1.50', 'total' => '21.50', 'quantity' => 1];
    public function renewalOperation($email, $id, $operation, $details = [])
    {
        $this->calls[] = [$operation, $details];
        if ($operation === 'quote') return $this->quote;
        if ($operation === 'claim') return $this->quote + ['attempt_id' => 'attempt-1', 'currency' => 'USD'];
        if ($operation === 'status') return $this->quote + ['attempt_id' => 'attempt-1', 'currency' => 'USD', 'status' => 'RenewalProcessing'];
        if ($operation === 'complete') return ['status' => 'Confirmed'];
        throw new RuntimeException('Unexpected operation');
    }
}

class EmbeddedStripe
{
    public array $calls = [];
    public array $intent = [
        'object' => 'payment_intent', 'id' => 'pi_123', 'livemode' => false, 'currency' => 'usd',
        'amount' => 2150, 'amount_received' => 2150, 'capture_method' => 'automatic',
        'payment_method' => 'pm_123', 'status' => 'succeeded',
        'metadata' => ['subscription_id' => 'sub-1', 'attempt_id' => 'attempt-1', 'payment_method_id' => 'pm_123'],
    ];
    public function isLive() { return false; }
    public function checkCard($id) { $this->calls[] = 'checkCard'; if ($id !== 'pm_123') throw new RuntimeException('Bad card'); }
    public function create($sub, $attempt, $amount, $currency, $pm, $url) { $this->calls[] = 'create'; return $this->intent; }
    public function fetch($id) { $this->calls[] = 'fetch'; return $this->intent; }
    public function confirm($id, $attempt, $url) { $this->calls[] = 'confirm'; $this->intent['status'] = 'succeeded'; return $this->intent; }
}

function embeddedAssert($value, $message) { if (!$value) throw new RuntimeException($message); }
function embeddedFails(callable $fn) {
    try { $fn(); } catch (RuntimeException $error) { return; }
    throw new RuntimeException('Expected failure');
}
function embeddedService($crm, $stripe) {
    return new \Alliance\Component\Crmevent\Site\Helper\EmbeddedRenewalPayment($crm, $stripe, 'USD');
}

$crm = new EmbeddedCrm(); $stripe = new EmbeddedStripe(); $payment = embeddedService($crm, $stripe);
embeddedAssert($payment->displayQuote('u@example.invalid', 'sub-1')['total'] === '21.50', 'Quote total missing');
embeddedFails(function () use ($payment) { $payment->startEmbedded('u@example.invalid', 'sub-1', '20.00', '1.50', 'USD', 'pm_123', 'https://site.invalid/return'); });
embeddedFails(function () use ($payment) { $payment->startEmbedded('u@example.invalid', 'sub-1', '21.50', '1.50', 'EUR', 'pm_123', 'https://site.invalid/return'); });
embeddedFails(function () use ($payment) { $payment->startEmbedded('u@example.invalid', 'sub-1', '21.50', '2.00', 'USD', 'pm_123', 'https://site.invalid/return'); });
embeddedAssert(!in_array('claim', array_column($crm->calls, 0), true), 'Outdated quote must not claim');
embeddedFails(function () use ($payment) { $payment->startEmbedded('u@example.invalid', 'sub-1', '21.50', '1.50', 'USD', 'not-a-card', 'https://site.invalid/return'); });
embeddedAssert(!in_array('claim', array_column($crm->calls, 0), true), 'Invalid card must not claim');
$result = $payment->startEmbedded('u@example.invalid', 'sub-1', '21.50', '1.50', 'USD', 'pm_123', 'https://site.invalid/return');
embeddedAssert($result['status'] === 'confirmed' && end($crm->calls)[0] === 'complete', 'Succeeded intent must confirm');

foreach (['amount', 'currency', 'livemode', 'payment_method', 'metadata', 'amount_received', 'status'] as $field) {
    $crm = new EmbeddedCrm(); $stripe = new EmbeddedStripe();
    $stripe->intent[$field] = $field === 'amount' || $field === 'amount_received' ? 1 : 'wrong';
    $payment = embeddedService($crm, $stripe);
    embeddedFails(function () use ($payment) { $payment->completeEmbedded('u@example.invalid', 'sub-1', 'pi_123', 'https://site.invalid/return'); });
    embeddedAssert(!in_array('complete', array_column($crm->calls, 0), true), 'Unverified payment must not confirm CRM');
}

$crm = new EmbeddedCrm(); $stripe = new EmbeddedStripe();
$stripe->intent['status'] = 'requires_action';
$stripe->intent['next_action'] = ['type' => 'redirect_to_url', 'redirect_to_url' => ['url' => 'https://bank.invalid/challenge']];
$payment = embeddedService($crm, $stripe);
$result = $payment->startEmbedded('u@example.invalid', 'sub-1', '21.50', '1.50', 'USD', 'pm_123', 'https://site.invalid/return');
embeddedAssert($result['status'] === 'redirect' && !in_array('complete', array_column($crm->calls, 0), true), '3DS must not prematurely confirm');
$stripe->intent['status'] = 'requires_confirmation';
$payment->completeEmbedded('u@example.invalid', 'sub-1', 'pi_123', 'https://site.invalid/return');
embeddedAssert(in_array('confirm', $stripe->calls, true) && end($crm->calls)[0] === 'complete', 'Authenticated payment must be confirmed and verified');

$crm = new EmbeddedCrm(); $stripe = new EmbeddedStripe();
$stripe->intent['status'] = 'requires_action';
$stripe->intent['next_action'] = ['type' => 'use_stripe_sdk'];
$stripe->intent['client_secret'] = 'pi_123_secret_abc';
$result = embeddedService($crm, $stripe)->startEmbedded('u@example.invalid', 'sub-1', '21.50', '1.50', 'USD', 'pm_123', 'https://site.invalid/return');
embeddedAssert($result['status'] === 'requires_action' && $result['id'] === 'pi_123', 'Stripe.js authentication must use the bound intent');
$stripe->intent['client_secret'] = 'pi_other_secret_abc';
embeddedFails(function () use ($crm, $stripe) {
    embeddedService($crm, $stripe)->startEmbedded('u@example.invalid', 'sub-1', '21.50', '1.50', 'USD', 'pm_123', 'https://site.invalid/return');
});
embeddedAssert(!in_array('complete', array_column($crm->calls, 0), true), 'Invalid action secret must not confirm CRM');

$crm = new EmbeddedCrm(); $stripe = new EmbeddedStripe(); $stripe->intent['status'] = 'requires_confirmation';
$stripe->intent['metadata']['attempt_id'] = 'another-attempt';
embeddedFails(function () use ($crm, $stripe) { embeddedService($crm, $stripe)->completeEmbedded('u@example.invalid', 'sub-1', 'pi_123', 'https://site.invalid/return'); });
embeddedAssert(!in_array('confirm', $stripe->calls, true), 'Another attempt must never be confirmed');
echo "Embedded renewal payment tests passed\n";
