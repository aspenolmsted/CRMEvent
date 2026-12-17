<?php

define('sugarEntry', true);
error_reporting(E_ALL);
require __DIR__ . '/../modules/ev_Registrations/CRMEventStaffReturnService.php';

class StaffReturnDb
{
    public $registrations = [];
    public $subscriptions = [];
    public $events = [];
    public $donations = [];
    public $seats = [];
    public $locks = [];
    public $snapshot;
    public $badEngine = false;
    public $badRollup = false;
    public $badDonorRollup = false;
    public $hasContactCstm = false;
    public $failRegistration = '';
    public $failDonation = false;
    public $skipSeatUpdate = false;
    public $transaction = false;
    public $ambiguousCommit = false;
    public function tableExists($name) { return $name === 'contacts_cstm' && $this->hasContactCstm; }
    public function quote($value) { return addslashes($value); }
    public function query($sql)
    {
        if (preg_match("/GET_LOCK\\('([^']+)'/", $sql, $match)) {
            $this->locks[$match[1]] = ($this->locks[$match[1]] ?? 0) + 1;
            return (object) ['rows' => [['acquired' => 1]]];
        }
        if (preg_match("/RELEASE_LOCK\\('([^']+)'/", $sql, $match)) {
            if (empty($this->locks[$match[1]])) return (object) ['rows' => [['released' => 0]]];
            if (--$this->locks[$match[1]] === 0) unset($this->locks[$match[1]]);
            return (object) ['rows' => [['released' => 1]]];
        }
        if ($sql === 'START TRANSACTION') {
            $this->snapshot = unserialize(serialize([$this->registrations, $this->subscriptions, $this->donations, $this->seats]));
            $this->transaction = true;
            return true;
        }
        if ($sql === 'ROLLBACK') {
            if ($this->transaction) {
                [$this->registrations, $this->subscriptions, $this->donations, $this->seats] = $this->snapshot;
            }
            $this->transaction = false;
            return true;
        }
        if ($sql === 'COMMIT') {
            $this->transaction = false;
            if ($this->ambiguousCommit) throw new RuntimeException('Injected commit connection failure.');
            return true;
        }
        if (strpos($sql, 'information_schema.TABLES') !== false) {
            $tables = ['ev_registrations', 'ev_event_seats', 'ev_event_ticket_types', 'ev_package_subscriptions', 'fr_donations', 'fr_funds'];
            return (object) ['rows' => array_map(function ($table) {
                return ['table_name' => $table, 'engine' => $this->badEngine && $table === 'ev_registrations' ? 'MyISAM' : 'InnoDB'];
            }, $tables)];
        }
        if (strpos($sql, 'FROM fp_events WHERE') !== false) {
            preg_match("/id = '([^']+)'/", $sql, $m);
            return (object) ['rows' => isset($this->events[$m[1]]) ? [$this->events[$m[1]]] : []];
        }
        if (strpos($sql, 'SELECT total_received FROM fr_funds') !== false) {
            return (object) ['rows' => [['total_received' => ($this->badRollup ? 1 : 0) + array_sum(array_map(static function ($donation) {
                return $donation->amount;
            }, $this->donations))]]];
        }
        if (strpos($sql, 'SELECT COALESCE(SUM(amount), 0) AS total FROM fr_donations') !== false) {
            return (object) ['rows' => [['total' => array_sum(array_map(static function ($donation) {
                return $donation->amount;
            }, $this->donations))]]];
        }
        if (strpos($sql, 'FROM contacts_cstm WHERE') !== false) {
            $amounts = array_map(static function ($donation) { return $donation->amount; }, $this->donations);
            return (object) ['rows' => [[
                'lifetime_giving_c' => array_sum($amounts) + ($this->badDonorRollup ? 1 : 0),
                'largest_gift_c' => max($amounts),
                'last_gift_date_c' => gmdate('Y-m-d'),
                'donor_status_c' => 'Active',
            ]]];
        }
        if (strpos($sql, 'AS largest,') !== false && strpos($sql, 'FROM fr_donations') !== false) {
            $amounts = array_map(static function ($donation) { return $donation->amount; }, $this->donations);
            return (object) ['rows' => [['total' => array_sum($amounts), 'largest' => max($amounts),
                'last_date' => gmdate('Y-m-d'), 'gift_count' => count($amounts)]]];
        }
        if (strpos($sql, 'SELECT r.*, e.date_start AS event_start') !== false) {
            preg_match("/WHERE r.id = '([^']+)'/", $sql, $m);
            $reg = $this->registrations[$m[1]] ?? null;
            if (!$reg) return (object) ['rows' => []];
            return (object) ['rows' => [array_merge((array) $reg, ['event_start' => $this->events[$reg->event_id]['date_start']])]];
        }
        if (strpos($sql, 'SELECT ticket_action_data FROM ev_registrations') !== false) {
            return (object) ['rows' => array_values(array_map(static function ($reg) {
                return ['ticket_action_data' => $reg->ticket_action_data ?? ''];
            }, $this->registrations))];
        }
        if (strpos($sql, 'FROM ev_registrations WHERE package_subscription_id') !== false) {
            preg_match("/package_subscription_id = '([^']+)'/", $sql, $m);
            $rows = [];
            foreach ($this->registrations as $reg) {
                if ($reg->package_subscription_id === $m[1]) $rows[] = ['id' => $reg->id, 'event_id' => $reg->event_id];
            }
            usort($rows, static function ($a, $b) { return strcmp($a['id'], $b['id']); });
            return (object) ['rows' => $rows];
        }
        if (strpos($sql, 'FROM ev_registrations WHERE id') !== false) {
            preg_match("/WHERE id = '([^']+)'/", $sql, $m);
            $reg = $this->registrations[$m[1]] ?? null;
            return (object) ['rows' => $reg ? [(array) $reg] : []];
        }
        if (strpos($sql, 'FROM ev_package_subscriptions WHERE id') !== false) {
            preg_match("/WHERE id = '([^']+)'/", $sql, $m);
            $sub = $this->subscriptions[$m[1]] ?? null;
            return (object) ['rows' => $sub ? [(array) $sub] : []];
        }
        if (strpos($sql, 'FROM fr_donations WHERE id') !== false) {
            preg_match("/WHERE id = '([^']+)'/", $sql, $m);
            $donation = $this->donations[$m[1]] ?? null;
            return (object) ['rows' => $donation ? [(array) $donation] : []];
        }
        if (strpos($sql, 'FROM ev_event_seats') !== false) {
            preg_match("/(?:es\\.)?registration_id = '([^']+)'/", $sql, $m);
            $rows = [];
            foreach ($this->seats as $seat) {
                if ($seat['registration_id'] === ($m[1] ?? '')) $rows[] = $seat + ['ticket_type_name' => 'Standard'];
            }
            return (object) ['rows' => $rows];
        }
        throw new RuntimeException('Unexpected SQL: ' . $sql);
    }
    public function fetchByAssoc($result) { return array_shift($result->rows) ?: false; }
}
class DBManagerFactory
{
    public static $db;
    public static function getInstance() { return self::$db; }
}
class ACLController
{
    public static $denied = [];
    public static function checkAccess($module, $action, $owner) { return !in_array($module, self::$denied, true); }
}
#[AllowDynamicProperties]
class StaffReturnBean
{
    public $module;
    public function __construct($module) { $this->module = $module; }
    public function ACLAccess($action) { return !in_array($this->module, ACLController::$denied, true); }
    public function retrieve($id)
    {
        $db = DBManagerFactory::$db;
        $items = $this->module === 'ev_Registrations' ? $db->registrations
            : ($this->module === 'ev_PackageSubscriptions' ? $db->subscriptions : []);
        if (in_array($this->module, ['fr_Funds', 'Contacts'], true)) {
            $this->id = $id;
            $this->deleted = 0;
            return $this;
        }
        if (!isset($items[$id])) return false;
        foreach (get_object_vars($items[$id]) as $key => $value) $this->$key = $value;
        return $this;
    }
    public function save()
    {
        $db = DBManagerFactory::$db;
        if (!$db->transaction) throw new RuntimeException('Save occurred outside the transaction.');
        if ($this->module === 'fr_Donations') {
            if ($db->failDonation) throw new RuntimeException('Injected donation failure.');
            $this->id = 'donation-' . (count($db->donations) + 1);
            $db->donations[$this->id] = clone $this;
        } elseif ($this->module === 'ev_Registrations') {
            if ($db->failRegistration === $this->id) throw new RuntimeException('Injected registration save failure.');
            $db->registrations[$this->id] = clone $this;
            if (!$db->skipSeatUpdate) {
                $selected = json_decode($this->selected_seat_ids, true);
                foreach ($db->seats as &$seat) {
                    if ($seat['registration_id'] === $this->id && !in_array($seat['id'], $selected, true)) {
                        $seat['registration_id'] = '';
                        $seat['seat_status'] = 'Available';
                    }
                }
                unset($seat);
            }
        } else {
            $db->subscriptions[$this->id] = clone $this;
        }
        return $this->id;
    }
}
class StaffReturnAdmin
{
    public static $storedFund = 'fund-1';
    public $settings = ['crmevent_return_fund_id' => 'fund-1'];
    public function retrieveSettings($category, $refresh = false)
    {
        $this->settings['crmevent_return_fund_id'] = self::$storedFund;
        return $this;
    }
    public function saveSetting($category, $key, $value) { self::$storedFund = $value; }
}
class BeanFactory
{
    public static function newBean($module) { return new StaffReturnBean($module); }
    public static function getBean($module, $id = null)
    {
        if ($module === 'Administration') return new StaffReturnAdmin();
        $bean = new StaffReturnBean($module);
        return $bean->retrieve($id) ? $bean : null;
    }
}
class LoggerManager
{
    public static function getLogger() { return new self(); }
    public function error($message) { fwrite(STDERR, $message . "\n"); }
}
function is_admin($user) { return !empty($user->is_admin); }

function staffReturnAssert($condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}
function staffReturnFails(callable $action, string $message): void
{
    try { $action(); } catch (RuntimeException $e) {
        staffReturnAssert(strpos($e->getMessage(), $message) !== false, 'Unexpected failure: ' . $e->getMessage());
        return;
    }
    throw new RuntimeException('Expected error: ' . $message);
}
function staffReturnRegistration($id, $event, $subscription, $price, $quantity = 1, $fee = 0): StaffReturnBean
{
    $bean = new StaffReturnBean('ev_Registrations');
    $bean->id = $id;
    $bean->event_id = $event;
    $bean->package_subscription_id = $subscription;
    $bean->registration_status = 'Paid';
    $bean->quantity = $quantity;
    $bean->amount_paid = $price * $quantity + $fee;
    $bean->checkout_fee = $fee;
    $bean->currency_id = '-99';
    $bean->donation_amount = 0;
    $bean->selected_seat_ids = '[]';
    $types = $prices = [];
    for ($i = 1; $i <= $quantity; $i++) {
        $types['GA-' . $i] = 'type-1';
        $prices['GA-' . $i] = $price;
    }
    $bean->selected_ticket_type_map = json_encode($types);
    $bean->selected_ticket_price_map = json_encode($prices);
    $bean->ticket_type_id = 'type-1';
    $bean->ticket_action_data = '';
    $bean->ticket_action_history = '[]';
    $bean->scanned_ticket_data = '{}';
    $bean->checked_in_at = '';
    $bean->timeslot_start = '';
    $bean->contact_id = 'contact-1';
    $bean->purchased_by_contact_id = '';
    $bean->deleted = 0;
    return $bean;
}
function staffReturnDb(): StaffReturnDb
{
    $db = DBManagerFactory::$db = new StaffReturnDb();
    $future = gmdate('Y-m-d H:i:s', time() + 86400);
    foreach (['event-1', 'event-2'] as $event) $db->events[$event] = ['id' => $event, 'name' => $event, 'date_start' => $future];
    return $db;
}
function staffReturnPackage($db): void
{
    $sub = new StaffReturnBean('ev_PackageSubscriptions');
    $sub->id = 'package-1';
    $sub->subscription_status = 'Confirmed';
    $sub->amount_paid = 55;
    $sub->checkout_fee = 5;
    $sub->return_history = '';
    $sub->contact_id = 'contact-1';
    $sub->selected_event_ids = '["event-1","event-2"]';
    $sub->deleted = 0;
    $db->subscriptions[$sub->id] = $sub;
    $db->registrations['reg-1'] = staffReturnRegistration('reg-1', 'event-1', 'package-1', 20);
    $db->registrations['reg-2'] = staffReturnRegistration('reg-2', 'event-2', 'package-1', 30);
}

$current_user = (object) ['id' => 'staff-1'];
$db = staffReturnDb();
$db->registrations['reg-1'] = staffReturnRegistration('reg-1', 'event-1', '', 10, 2, 4);
$request = ['selected' => ['GA-1'], 'mode' => 'donation', 'reference' => '', 'include_fee' => true, 'override' => false];
$quote = CRMEventStaffReturnService::run('ev_Registrations', 'reg-1', $request);
staffReturnAssert($quote['amount_cents'] === 1400, 'Donation quote was incorrect.');
$result = CRMEventStaffReturnService::run('ev_Registrations', 'reg-1', $request, $quote['fingerprint']);
staffReturnAssert(count($db->donations) === 1 && $db->donations[$result['donation_id']]->amount == 14, 'Donation was not created.');
staffReturnAssert($db->registrations['reg-1']->quantity === 1 && $db->registrations['reg-1']->amount_paid == 10, 'Partial registration accounting failed.');
staffReturnAssert(json_decode($db->registrations['reg-1']->selected_ticket_type_map, true) === ['GA-2' => 'type-1'], 'Remaining GA identity changed.');
$request = ['selected' => ['GA-2'], 'mode' => 'refund', 'reference' => 'refund-123', 'include_fee' => true, 'override' => false];
$quote = CRMEventStaffReturnService::run('ev_Registrations', 'reg-1', $request);
staffReturnAssert($quote['amount_cents'] === 1000 && $quote['fee_cents'] === 0, 'Checkout fee was returned twice.');
CRMEventStaffReturnService::run('ev_Registrations', 'reg-1', $request, $quote['fingerprint']);
staffReturnAssert($db->registrations['reg-1']->registration_status === 'Returned', 'Final ticket was not returned.');
staffReturnAssert(count($db->donations) === 1, 'External refund created a donation.');

$db = staffReturnDb();
$reg = staffReturnRegistration('reg-1', 'event-1', '', 10, 2);
$reg->selected_seat_ids = '["seat-a","seat-b"]';
$reg->selected_ticket_type_map = '{"seat-a":"type-1","seat-b":"type-1"}';
$reg->selected_ticket_price_map = '{"seat-a":10,"seat-b":10}';
$db->registrations[$reg->id] = $reg;
foreach (['seat-a', 'seat-b'] as $seat) {
    $db->seats[$seat] = ['id' => $seat, 'name' => $seat, 'registration_id' => 'reg-1', 'seat_status' => 'Sold'];
}
$request = ['selected' => ['seat-a'], 'mode' => 'refund', 'reference' => '', 'include_fee' => false, 'override' => false];
$quote = CRMEventStaffReturnService::run('ev_Registrations', 'reg-1', $request);
$db->skipSeatUpdate = true;
staffReturnFails(static function () use ($request, $quote) {
    CRMEventStaffReturnService::run('ev_Registrations', 'reg-1', $request, $quote['fingerprint']);
}, 'seats could not be verified');
staffReturnAssert($db->registrations['reg-1']->quantity === 2, 'Failed seat release was not rolled back.');
$db->skipSeatUpdate = false;
CRMEventStaffReturnService::run('ev_Registrations', 'reg-1', $request, $quote['fingerprint']);
staffReturnAssert($db->seats['seat-a']['seat_status'] === 'Available' && $db->seats['seat-b']['registration_id'] === 'reg-1',
    'Physical seat release or retained seat was incorrect.');

$db = staffReturnDb();
$db->registrations['reg-1'] = staffReturnRegistration('reg-1', 'event-1', '', 10);
$request = ['selected' => ['GA-1'], 'mode' => 'refund', 'reference' => '', 'include_fee' => false, 'override' => false];
$quote = CRMEventStaffReturnService::run('ev_Registrations', 'reg-1', $request);
$db->ambiguousCommit = true;
staffReturnFails(static function () use ($request, $quote) {
    CRMEventStaffReturnService::run('ev_Registrations', 'reg-1', $request, $quote['fingerprint']);
}, 'Do not retry');
staffReturnAssert($db->registrations['reg-1']->registration_status === 'Returned', 'Ambiguous commit scenario was not simulated.');

$db = staffReturnDb();
staffReturnPackage($db);
$request = ['selected' => ['GA-1'], 'mode' => 'refund', 'reference' => '', 'include_fee' => true, 'override' => false];
$quote = CRMEventStaffReturnService::run('ev_Registrations', 'reg-1', $request);
CRMEventStaffReturnService::run('ev_Registrations', 'reg-1', $request, $quote['fingerprint']);
staffReturnAssert($db->subscriptions['package-1']->amount_paid == 30, 'Partial package accounting failed.');
$request['selected'] = [];
$quote = CRMEventStaffReturnService::run('ev_PackageSubscriptions', 'package-1', $request);
staffReturnAssert($quote['amount_cents'] === 3000 && $quote['fee_cents'] === 0, 'Package fee was returned twice.');
CRMEventStaffReturnService::run('ev_PackageSubscriptions', 'package-1', $request, $quote['fingerprint']);
staffReturnAssert($db->subscriptions['package-1']->subscription_status === 'Returned', 'Package was not returned.');
staffReturnAssert($db->registrations['reg-2']->registration_status === 'Returned', 'Remaining package ticket was not returned.');

$db = staffReturnDb();
staffReturnPackage($db);
$request = ['selected' => [], 'mode' => 'donation', 'reference' => '', 'include_fee' => true, 'override' => false];
$db->registrations['reg-2']->currency_id = 'currency-2';
staffReturnFails(static function () use ($request) {
    CRMEventStaffReturnService::run('ev_PackageSubscriptions', 'package-1', $request);
}, 'different currencies');
$db->registrations['reg-2']->currency_id = '-99';
$quote = CRMEventStaffReturnService::run('ev_PackageSubscriptions', 'package-1', $request);
$db->failDonation = true;
staffReturnFails(static function () use ($request, $quote) {
    CRMEventStaffReturnService::run('ev_PackageSubscriptions', 'package-1', $request, $quote['fingerprint']);
}, 'Injected donation failure');
staffReturnAssert(!$db->donations && $db->registrations['reg-1']->registration_status === 'Paid', 'Donation failure changed registrations.');
$db->failDonation = false;
$db->badRollup = true;
staffReturnFails(static function () use ($request, $quote) {
    CRMEventStaffReturnService::run('ev_PackageSubscriptions', 'package-1', $request, $quote['fingerprint']);
}, 'fund total');
staffReturnAssert(!$db->donations && $db->registrations['reg-1']->registration_status === 'Paid', 'Invalid CRMFund total was not rolled back.');
$db->badRollup = false;
$db->hasContactCstm = true;
$db->badDonorRollup = true;
staffReturnFails(static function () use ($request, $quote) {
    CRMEventStaffReturnService::run('ev_PackageSubscriptions', 'package-1', $request, $quote['fingerprint']);
}, 'donor totals');
staffReturnAssert(!$db->donations && $db->registrations['reg-1']->registration_status === 'Paid', 'Invalid donor total was not rolled back.');
$db->badDonorRollup = false;
$db->failRegistration = 'reg-2';
staffReturnFails(static function () use ($request, $quote) {
    CRMEventStaffReturnService::run('ev_PackageSubscriptions', 'package-1', $request, $quote['fingerprint']);
}, 'Injected');
staffReturnAssert(!$db->donations && $db->registrations['reg-1']->registration_status === 'Paid'
    && $db->subscriptions['package-1']->amount_paid == 55 && !$db->locks, 'Failed package return was not rolled back.');
$db->failRegistration = '';
$db->badEngine = true;
staffReturnFails(static function () use ($request, $quote) {
    CRMEventStaffReturnService::run('ev_PackageSubscriptions', 'package-1', $request, $quote['fingerprint']);
}, 'InnoDB');
$db->badEngine = false;
$db->registrations['reg-1']->scanned_ticket_data = '{"EV-AAAAAAAAAAAAAAAAAA":"2026-01-01 00:00:00"}';
staffReturnFails(static function () use ($request, $quote) {
    CRMEventStaffReturnService::run('ev_PackageSubscriptions', 'package-1', $request, $quote['fingerprint']);
}, 'changed since review');
$db->subscriptions['package-1']->subscription_status = 'RenewalProcessing';
staffReturnFails(static function () {
    CRMEventStaffReturnService::run('ev_PackageSubscriptions', 'package-1');
}, 'in-progress renewals');
ACLController::$denied = ['ev_PackageSubscriptions'];
staffReturnFails(static function () {
    CRMEventStaffReturnService::run('ev_PackageSubscriptions', 'package-1');
}, 'not authorized');
ACLController::$denied = [];
staffReturnAssert(!$db->locks && !$db->transaction, 'Locks or transaction leaked.');

$db = staffReturnDb();
$db->registrations['reg-1'] = staffReturnRegistration('reg-1', 'event-1', '', 10, 2);
$db->events['event-1']['date_start'] = gmdate('Y-m-d H:i:s', time() - 86400);
$request = ['selected' => ['GA-1'], 'mode' => 'refund', 'reference' => '', 'include_fee' => false, 'override' => false];
staffReturnFails(static function () use ($request) {
    CRMEventStaffReturnService::run('ev_Registrations', 'reg-1', $request);
}, 'override');
$request['override'] = true;
$quote = CRMEventStaffReturnService::run('ev_Registrations', 'reg-1', $request);
CRMEventStaffReturnService::run('ev_Registrations', 'reg-1', $request, $quote['fingerprint']);
$history = json_decode($db->registrations['reg-1']->ticket_action_history, true);
staffReturnAssert($history[0]['override'] === true && $db->registrations['reg-1']->quantity === 1, 'Override was not recorded.');
staffReturnFails(static function () use ($db) {
    CRMEventStaffReturn::assertHistoryPreserved($db->registrations['reg-1']->ticket_action_history, '[]');
}, 'history changed');
CRMEventStaffReturn::assertHistoryPreserved($db->registrations['reg-1']->ticket_action_history,
    json_encode(array_merge($history, [['type' => 'return']])));
$current = (array) $db->registrations['reg-1'];
$updated = clone $db->registrations['reg-1'];
$updated->scanned_ticket_data = '{"EV-AAAAAAAAAAAAAAAAAA":"2026-01-01 00:00:00"}';
CRMEventStaffReturn::assertRegistrationUpdate($current, $updated);
$updated->quantity = 2;
$updated->selected_ticket_type_map = '{"GA-1":"type-1","GA-2":"type-1"}';
staffReturnFails(static function () use ($current, $updated) {
    CRMEventStaffReturn::assertRegistrationUpdate($current, $updated);
}, 'cannot be reactivated');
$updated = clone $db->registrations['reg-1'];
$updated->amount_paid = 20;
staffReturnFails(static function () use ($current, $updated) {
    CRMEventStaffReturn::assertRegistrationUpdate($current, $updated);
}, 'changed');

$subHistory = json_encode([['type' => 'staff_return', 'id' => 'return-1', 'fee_cents' => 500]]);
$subCurrent = ['return_history' => $subHistory, 'subscription_status' => 'Confirmed', 'package_id' => 'package-1',
    'contact_id' => 'contact-1', 'quantity' => 1, 'amount_paid' => 30, 'checkout_fee' => 5,
    'checkout_total' => 55, 'selected_event_ids' => '["event-1","event-2"]'];
$updatedSub = (object) $subCurrent;
CRMEventStaffReturn::assertSubscriptionUpdate($subCurrent, $updatedSub);
$updatedSub->amount_paid = 55;
staffReturnFails(static function () use ($subCurrent, $updatedSub) {
    CRMEventStaffReturn::assertSubscriptionUpdate($subCurrent, $updatedSub);
}, 'package changed');

$db = staffReturnDb();
$db->registrations['reg-1'] = staffReturnRegistration('reg-1', 'event-1', '', 10, 2);
$replacement = staffReturnRegistration('replacement-1', 'event-2', '', 10);
$source = ['id' => 'reg-1', 'seat' => 'GA-1', 'event_id' => 'event-1'];
CRMEventTicketInventory::validateExchangeSource($replacement, $source);
$db->registrations['reg-1']->registration_status = 'Returned';
staffReturnFails(static function () use ($replacement, $source) {
    CRMEventTicketInventory::validateExchangeSource($replacement, $source);
}, 'confirmed or paid');
$db->registrations['reg-1']->registration_status = 'Paid';
$claimed = staffReturnRegistration('claim-1', 'event-2', '', 10);
$claimed->ticket_action_data = json_encode(['type' => 'exchange', 'source_registration_id' => 'reg-1', 'source_seat_id' => 'GA-1']);
$db->registrations['claim-1'] = $claimed;
staffReturnFails(static function () use ($replacement, $source) {
    CRMEventTicketInventory::validateExchangeSource($replacement, $source);
}, 'active exchange');
$request = ['selected' => ['GA-1'], 'mode' => 'refund', 'reference' => '', 'include_fee' => false, 'override' => false];
staffReturnFails(static function () use ($request) {
    CRMEventStaffReturnService::run('ev_Registrations', 'reg-1', $request);
}, 'active exchange');

set_include_path(__DIR__ . '/fixtures' . PATH_SEPARATOR . get_include_path());
require __DIR__ . '/../modules/ev_Registrations/views/view.returntickets.php';
$db = staffReturnDb();
$db->registrations['reg-1'] = staffReturnRegistration('reg-1', 'event-1', '', 10);
$_SESSION = [];
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = ['record' => 'reg-1'];
$view = new ev_RegistrationsViewReturntickets();
$view->preDisplay();
ob_start();
$view->display();
$html = ob_get_clean();
staffReturnAssert(strpos($html, 'Review return') !== false && strpos($html, 'GA-1') !== false, 'Return selection screen is missing.');
$token = $_SESSION['crmevent_return_forms']['ev_Registrations:reg-1']['token'];
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['record' => 'reg-1', 'return_token' => 'invalid', 'step' => 'preview'];
$view = new ev_RegistrationsViewReturntickets();
$view->preDisplay();
ob_start();
$view->display();
$html = ob_get_clean();
staffReturnAssert(strpos($html, 'expired') !== false && $db->registrations['reg-1']->quantity === 1, 'Invalid CSRF token was accepted.');
$_POST = ['record' => 'reg-1', 'return_token' => $token, 'step' => 'preview', 'tickets' => ['GA-1'],
    'mode' => 'refund', 'reference' => '<refund>', 'include_fee' => '1'];
$view = new ev_RegistrationsViewReturntickets();
$view->preDisplay();
ob_start();
$view->display();
$html = ob_get_clean();
staffReturnAssert(strpos($html, '&lt;refund&gt;') !== false && strpos($html, '10.00') !== false, 'Review did not display the escaped reference and amount.');
$_POST = ['record' => 'reg-1', 'return_token' => $token, 'step' => 'confirm', 'confirm_treatment' => '1'];
$view = new ev_RegistrationsViewReturntickets();
$view->preDisplay();
staffReturnAssert($db->registrations['reg-1']->registration_status === 'Returned', 'Confirmed return was not saved.');
$view = new ev_RegistrationsViewReturntickets();
$view->preDisplay();
ob_start();
$view->display();
$html = ob_get_clean();
staffReturnAssert(strpos($html, 'expired') !== false, 'A used return form was accepted again.');

require __DIR__ . '/../modules/ev_PackageSubscriptions/views/view.returnsettings.php';
$current_user->is_admin = true;
$_SERVER['REQUEST_METHOD'] = 'GET';
$settingsView = new ev_PackageSubscriptionsViewReturnsettings();
$settingsView->preDisplay();
ob_start();
$settingsView->display();
$html = ob_get_clean();
staffReturnAssert(strpos($html, 'fund-1') !== false, 'CRMFund return setting is missing.');
$settingsToken = $_SESSION['crmevent_return_settings_token'];
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['return_settings_token' => 'bad', 'fund_id' => 'fund-2'];
$settingsView = new ev_PackageSubscriptionsViewReturnsettings();
$settingsView->preDisplay();
staffReturnAssert(StaffReturnAdmin::$storedFund === 'fund-1', 'Invalid settings CSRF token was accepted.');
$_POST = ['return_settings_token' => $settingsToken, 'fund_id' => 'fund-2'];
$settingsView = new ev_PackageSubscriptionsViewReturnsettings();
$settingsView->preDisplay();
staffReturnAssert(StaffReturnAdmin::$storedFund === 'fund-2', 'CRMFund return setting was not saved.');

echo "Staff return service tests passed.\n";
