<?php

define('sugarEntry', true);

class RenewalBean extends stdClass
{
    public $id;
    public $deleted = 0;
    public $saveFails = false;

    public function __construct(array $values)
    {
        foreach ($values as $key => $value) {
            $this->$key = $value;
        }
    }

    public function ACLAccess($action) { return true; }
    public function save() { return !$this->saveFails; }
}

class RenewalAdministration
{
    public $settings = [];
    public function retrieveSettings($category) { return $this; }
}

class BeanFactory
{
    public static $beans = [];
    public static function getBean($module, $id = '')
    {
        return $module === 'Administration' ? new RenewalAdministration() : (self::$beans[$module][$id] ?? null);
    }
}

class RenewalDatabase
{
    public $affected = 0;
    public function quote($value) { return addslashes($value); }
    public function getAffectedRowCount($result) { return $this->affected; }
    public function query($sql, $dieOnError = false)
    {
        $this->affected = 0;
        $subscription = BeanFactory::$beans['ev_PackageSubscriptions']['sub-1'];
        if (strpos($sql, 'SELECT id FROM ev_registrations') !== false) {
            return (object) ['rows' => [['id' => 'reg-1']]];
        }
        if (strpos($sql, 'SELECT id FROM ev_event_seats') !== false) {
            return (object) ['rows' => [['id' => 'seat-1']]];
        }
        if (strpos($sql, "SET subscription_status = 'RenewalProcessing'") !== false) {
            if ($subscription->subscription_status !== 'Pending') {
                return true;
            }
            preg_match("/renewal_attempt_id = '([a-f0-9]+)'/", $sql, $attempt);
            preg_match('/checkout_fee = ([0-9.]+), checkout_total = ([0-9.]+)/', $sql, $amounts);
            $subscription->subscription_status = 'RenewalProcessing';
            $subscription->renewal_attempt_id = $attempt[1];
            preg_match("/renewal_currency = '([A-Z]+)'/", $sql, $currency);
            $subscription->renewal_currency = $currency[1];
            $subscription->checkout_fee = $amounts[1];
            $subscription->checkout_total = $amounts[2];
            $this->affected = 1;
            return true;
        }
        if (strpos($sql, "SET transaction_id = ") !== false) {
            preg_match("/SET transaction_id = '([^']+)'/", $sql, $reference);
            if ($subscription->subscription_status === 'RenewalProcessing'
                && (!$subscription->transaction_id || $subscription->transaction_id === $reference[1])) {
                $this->affected = $subscription->transaction_id === $reference[1] ? 0 : 1;
                $subscription->transaction_id = $reference[1];
            }
            return true;
        }
        throw new RuntimeException('Unexpected SQL: ' . $sql);
    }
    public function fetchByAssoc($result)
    {
        return array_shift($result->rows);
    }
}

class DBManagerFactory
{
    public static $db;
    public static function getInstance() { return self::$db; }
}

require_once __DIR__ . '/../modules/ev_PackageSubscriptions/CRMEventRenewal.php';

$sugar_config = ['crmevent_fees' => [
    'ticket' => ['type' => 'fixed', 'value' => 2],
    'transaction' => ['type' => 'fixed', 'value' => 3],
]];
DBManagerFactory::$db = new RenewalDatabase();
$subscription = new RenewalBean([
    'id' => 'sub-1', 'contact_id' => 'contact-1', 'package_id' => 'package-1',
    'rolled_over_from_id' => 'old-1', 'subscription_status' => 'Pending', 'quantity' => 1,
    'checkout_total' => '50.00', 'checkout_fee' => 0, 'amount_paid' => 0,
    'transaction_id' => '', 'renewal_attempt_id' => '',
]);
$registration = new RenewalBean([
    'id' => 'reg-1', 'event_id' => 'event-1', 'registration_status' => 'Pending',
    'quantity' => 1, 'selected_seat_ids' => '["seat-1"]',
    'selected_ticket_price_map' => '{"seat-1":50}',
]);
BeanFactory::$beans = [
    'ev_PackageSubscriptions' => ['sub-1' => $subscription],
    'ev_Registrations' => ['reg-1' => $registration],
    'ev_Packages' => ['package-1' => new RenewalBean(['id' => 'package-1', 'exclude_fees' => 0])],
];

function expectRenewalFailure(callable $fn): void
{
    try {
        $fn();
    } catch (RuntimeException $e) {
        return;
    }
    throw new RuntimeException('Expected renewal to fail.');
}

$quote = CRMEventRenewal::quote('sub-1', 'contact-1');
if ($quote['subtotal'] !== 50.0 || $quote['fee'] !== 5.0 || $quote['total'] !== 55.0) {
    throw new RuntimeException('Renewal quote did not include package fees.');
}
expectRenewalFailure(function () { CRMEventRenewal::quote('sub-1', 'other'); });
expectRenewalFailure(function () { CRMEventRenewal::claim('sub-1', 'contact-1', 50, 'USD'); });
$subscription->subscription_status = 'RenewalReleasing';
expectRenewalFailure(function () { CRMEventRenewal::claim('sub-1', 'contact-1', 55, 'USD'); });
$subscription->subscription_status = 'Pending';
$registration->registration_status = 'Confirmed';
expectRenewalFailure(function () { CRMEventRenewal::quote('sub-1', 'contact-1'); });
$registration->registration_status = 'Pending';
$claim = CRMEventRenewal::claim('sub-1', 'contact-1', 55, 'USD');
if ($claim['currency'] !== 'USD' || CRMEventRenewal::status('sub-1', 'contact-1')['currency'] !== 'USD') {
    throw new RuntimeException('The claimed currency was not preserved.');
}
expectRenewalFailure(function () { CRMEventRenewal::claim('sub-1', 'contact-1', 55, 'USD'); });
expectRenewalFailure(function () use ($claim) {
    CRMEventRenewal::complete('sub-1', 'contact-1', str_repeat('f', 64), 'pi_test');
});
$registration->saveFails = true;
expectRenewalFailure(function () use ($claim) {
    CRMEventRenewal::complete('sub-1', 'contact-1', $claim['attempt_id'], 'pi_test');
});
if ($subscription->subscription_status !== 'RenewalProcessing' || $subscription->transaction_id !== 'pi_test') {
    throw new RuntimeException('Failed confirmation did not preserve the payment for reconciliation.');
}
$registration->saveFails = false;
$result = CRMEventRenewal::complete('sub-1', 'contact-1', $claim['attempt_id'], 'pi_test');
if ($result['status'] !== 'Confirmed' || $registration->amount_paid !== 50.0
    || $subscription->amount_paid !== 55.0) {
    throw new RuntimeException('Paid renewal was not confirmed correctly.');
}
CRMEventRenewal::complete('sub-1', 'contact-1', $claim['attempt_id'], 'pi_test');
echo "Renewal payment tests passed\n";
