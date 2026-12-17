<?php

define('sugarEntry', true);
set_include_path(__DIR__ . '/fixtures' . PATH_SEPARATOR . get_include_path());

class VardefManager
{
    public static function createVardef($module, $object, $templates) {}
}

class Basic {}

function getVersionedScript($path) { return '<script src="' . $path . '"></script>'; }

function checkPaymentMethod($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

require __DIR__ . '/../custom/Extension/application/Ext/Language/en_us.ev_events.php';
foreach (['ev_Registrations', 'ev_PackageSubscriptions'] as $module) {
    require __DIR__ . "/../modules/$module/vardefs.php";
    require __DIR__ . "/../modules/$module/$module.php";
    require __DIR__ . "/../modules/$module/language/en_us.lang.php";
    require __DIR__ . "/../modules/$module/metadata/editviewdefs.php";
    require __DIR__ . "/../modules/$module/metadata/detailviewdefs.php";
    $field = $dictionary[$module]['fields']['payment_method'];
    checkPaymentMethod($field['type'] === 'enum' && $field['options'] === 'ev_payment_method_list', "$module dropdown missing");
    checkPaymentMethod($field['default'] === 'Credit Card' && $field['required'] && $field['audited'], "$module field settings differ from CRMFund");
    checkPaymentMethod(property_exists($module, 'payment_method'), "$module bean missing payment method");
    checkPaymentMethod($mod_strings[$field['vname']] === 'Payment Method', "$module label missing");
    foreach (['EditView', 'DetailView'] as $view) {
        $rows = $viewdefs[$module][$view]['panels']['default'];
        checkPaymentMethod(in_array('payment_method', array_merge(...$rows), true), "$module $view missing payment method");
    }
}
checkPaymentMethod($app_list_strings['ev_payment_method_list'] === [
    'Credit Card' => 'Credit Card',
    'ACH' => 'ACH / Bank Transfer',
    'Check' => 'Check',
    'Cash' => 'Cash',
    'Split Tender' => 'Split Tender',
    'In-Kind' => 'In-Kind / Ticket Donation',
    'DAF' => 'Donor-Advised Fund (DAF)',
    'Stock' => 'Stock / Securities',
    'Wire' => 'Wire Transfer',
], 'Payment methods differ from CRMFund');

class TestDatabase
{
    public static $excludeFees = 0;
    public static $registrationQuantity = 1;
    public static $registrationStatus = 'Confirmed';
    public static $registrationEvent = 'event-1';
    public static $prorate = 0;
    public static $minimumPrograms = 0;
    public static $events = [['event_id' => 'event-1', 'required' => 1]];
    public static $seats = [];
    public static $ticketTypes = [['id' => 'type-1', 'name' => 'Ticket', 'price' => 25, 'seat_type' => 'Standard']];
    public function quote($value) { return $value; }
    public function quoted($value) { return "'$value'"; }
    public function query($sql)
    {
        if (strpos($sql, 'GET_LOCK') !== false) {
            return new ArrayIterator([['acquired' => 1]]);
        }
        if (strpos($sql, 'RELEASE_LOCK') !== false) {
            return new ArrayIterator([['released' => 1]]);
        }
        if (strpos($sql, 'FROM ev_packages') !== false) {
            return new ArrayIterator([['id' => 'pkg-1', 'name' => 'Package', 'minimum_programs' => self::$minimumPrograms,
                'exclude_fees' => self::$excludeFees, 'prorate_after_start' => self::$prorate]]);
        }
        if (strpos($sql, 'FROM ev_package_events') !== false) {
            return new ArrayIterator(self::$events);
        }
        if (strpos($sql, 'FROM ev_event_seats') !== false) {
            return new ArrayIterator(self::$seats);
        }
        if (strpos($sql, 'FROM ev_ticket_types') !== false) {
            return new ArrayIterator(self::$ticketTypes);
        }
        if (strpos($sql, 'FROM email_addr_bean_rel') !== false) {
            return new ArrayIterator([['bean_id' => 'contact-1']]);
        }
        if (strpos($sql, 'FROM fp_events WHERE') !== false) {
            return new ArrayIterator([['date_start' => '2026-01-01 12:00:00', 'date_end' => '2026-01-01 12:00:00']]);
        }
        if (strpos($sql, 'FROM ev_registrations') !== false) {
            if (strpos($sql, 'SUM(quantity)') !== false) {
                return new ArrayIterator([]);
            }
            return new ArrayIterator([['id' => 'registration-1', 'event_id' => self::$registrationEvent,
                'quantity' => self::$registrationQuantity, 'timeslot_start' => null,
                'registration_status' => self::$registrationStatus]]);
        }
        throw new RuntimeException('Unexpected query');
    }
    public function fetchByAssoc($result)
    {
        if (!$result->valid()) {
            return false;
        }
        $row = $result->current();
        $result->next();
        return $row;
    }
}

class DBManagerFactory
{
    public static function getInstance() { return new TestDatabase(); }
}

class TestEnrollmentBean extends stdClass
{
    public $id;
    public function ACLAccess($action) { return true; }
    public function save()
    {
        $this->id = $this->id ?: 'subscription-1';
        return $this->id;
    }
}

class BeanFactory
{
    public static $created = [];
    public static $existing = [];
    public static $timed = false;
    public static $eventDates = [];
    public static $venueId = '';
    public static $ticketPrices = [];
    public static function getBean($module, $id = null)
    {
        if ($module === 'Administration') {
            return new class {
                public $settings = [];
                public function retrieveSettings($category) { return $this; }
            };
        }
        if (isset(self::$existing[$module])) {
            return self::$existing[$module];
        }
        $bean = new TestEnrollmentBean();
        $bean->id = $id;
        $bean->name = 'Event';
        $bean->date_start = '2026-01-01';
        $bean->venue_id_c = self::$venueId;
        if ($module === 'ev_TicketTypes' && isset(self::$ticketPrices[$id])) {
            $bean->seat_type_prices = json_encode(self::$ticketPrices[$id]);
        }
        if ($module === 'FP_events' && isset(self::$eventDates[$id])) {
            $bean->fetched_row = ['date_start' => self::$eventDates[$id]];
            $bean->program_id_c = 'program-' . $id;
        }
        if ($module === 'FP_events' && self::$timed) {
            $bean->timeslot_enabled_c = 1;
            $bean->timeslot_capacity_c = 10;
            $bean->timeslot_interval_c = 30;
            $bean->timeslot_start_c = '10:00';
            $bean->timeslot_end_c = '11:00';
        }
        return $bean;
    }
    public static function newBean($module)
    {
        return self::$created[$module] = new TestEnrollmentBean();
    }
}

require __DIR__ . '/../modules/ev_PackageSubscriptions/views/view.enroll.php';
$sugar_config['crmevent_fees'] = [
    'ticket' => ['type' => 'fixed', 'value' => 2.50],
    'transaction' => ['type' => 'fixed', 'value' => 1.25],
];
$_POST = [
    'package_id' => 'pkg-1', 'contact_id' => 'contact-1',
    'status' => 'Confirmed', 'payment_method' => 'Cash',
    'ga' => ['event-1' => 1], 'tt' => ['event-1' => ['Standard' => 'type-1']],
];
$view = new ev_PackageSubscriptionsViewEnroll();
$_REQUEST['package_id'] = 'pkg-1';
ob_start();
$view->display();
$html = ob_get_clean();
checkPaymentMethod(strpos($html, '<option value="Cash" selected>Cash</option>') !== false, 'Enrollment dropdown did not retain selection');
TestDatabase::$seats = [['id' => 'seat-1', 'name' => '1', 'section_name' => 'A',
    'seat_status' => 'Available', 'registration_id' => '', 'seat_type' => 'Standard']];
BeanFactory::$venueId = 'venue-1';
ob_start();
$view->display();
$seatedHtml = ob_get_clean();
checkPaymentMethod(strpos($seatedHtml, '<script>' . file_get_contents('modules/ev_PackageSubscriptions/js/package-seat-copy.js') . '</script>') !== false,
    'Seat copy script was not embedded in the enrollment page');
checkPaymentMethod(strpos($seatedHtml, "window.copyPackageSeats('event-1', this)") !== false
    && strpos($seatedHtml, 'Seat copy is unavailable.') !== false
    && strpos($seatedHtml, '<span role="status"></span>') !== false,
    'Seat copy button or its local status message is missing');
TestDatabase::$seats = [];
BeanFactory::$venueId = '';
$process = new ReflectionMethod($view, 'processEnrollment');
$process->setAccessible(true);
$resolve = new ReflectionMethod($view, 'resolveContact');
$resolve->setAccessible(true);
unset($_POST['contact_id']);
try {
    $resolve->invoke($view);
    throw new RuntimeException('Enrollment accepted an unspecified Contact.');
} catch (RuntimeException $e) {
    checkPaymentMethod($e->getMessage() === 'Select a Contact for the subscriber.', 'Unexpected missing Contact error');
}
$_POST['contact_id'] = 'contact-1';
$process->invoke($view);
foreach (['ev_PackageSubscriptions', 'ev_Registrations'] as $module) {
    checkPaymentMethod(BeanFactory::$created[$module]->payment_method === 'Cash', "$module did not retain staff payment method");
}
checkPaymentMethod(BeanFactory::$created['ev_PackageSubscriptions']->checkout_fee === 3.75, 'Staff package fee was not saved');
checkPaymentMethod(BeanFactory::$created['ev_PackageSubscriptions']->amount_paid === 28.75, 'Staff package total did not include fees');
checkPaymentMethod(BeanFactory::$created['ev_Registrations']->amount_paid === 25.0, 'Package fees were added to child ticket values');

BeanFactory::$existing = BeanFactory::$created;
$sugar_config['crmevent_fees']['ticket']['value'] = 99;
$_POST['record'] = 'subscription-1';
$process->invoke($view);
checkPaymentMethod(BeanFactory::$existing['ev_PackageSubscriptions']->checkout_fee === 3.75, 'Editing recalculated the original package fee');
checkPaymentMethod(BeanFactory::$existing['ev_PackageSubscriptions']->checkout_total === 28.75, 'Editing changed the original fee in the total');

BeanFactory::$timed = true;
BeanFactory::$existing['ev_Registrations']->timeslot_start = null;
$process->invoke($view);
checkPaymentMethod(BeanFactory::$existing['ev_Registrations']->timeslot_start === null,
    'An unchanged legacy package registration lost its empty slot.');
TestDatabase::$registrationQuantity = 2;
$process->invoke($view);
TestDatabase::$registrationQuantity = 1;
$_POST['ga']['event-1'] = 2;
try {
    $process->invoke($view);
    throw new RuntimeException('An increased legacy registration was accepted without a slot');
} catch (RuntimeException $e) {
    checkPaymentMethod($e->getMessage() === 'Choose a timeslot.', 'Unexpected increased legacy error');
}
$_POST['ga']['event-1'] = 1;
TestDatabase::$registrationStatus = 'Cancelled';
try {
    $process->invoke($view);
    throw new RuntimeException('An inactive legacy registration was accepted without a slot');
} catch (RuntimeException $e) {
    checkPaymentMethod($e->getMessage() === 'Choose a timeslot.', 'Unexpected inactive legacy error');
}
TestDatabase::$registrationStatus = 'Confirmed';
TestDatabase::$registrationEvent = 'event-2';
try {
    $process->invoke($view);
    throw new RuntimeException('An unrelated legacy registration was accepted without a slot');
} catch (RuntimeException $e) {
    checkPaymentMethod($e->getMessage() === 'Choose a timeslot.', 'Unexpected unrelated legacy error');
}
TestDatabase::$registrationEvent = 'event-1';
unset($_POST['record']);
try {
    $process->invoke($view);
    throw new RuntimeException('A new package registration was accepted without a slot');
} catch (RuntimeException $e) {
    checkPaymentMethod($e->getMessage() === 'Choose a timeslot.', 'Unexpected new registration error');
}
BeanFactory::$timed = false;
BeanFactory::$existing = [];
BeanFactory::$created = [];
unset($_POST['record']);
$sugar_config['crmevent_fees']['package'] = [
    'ticket' => ['type' => 'fixed', 'value' => 8],
    'transaction' => ['type' => 'fixed', 'value' => 1],
];
$process->invoke($view);
checkPaymentMethod(BeanFactory::$created['ev_PackageSubscriptions']->checkout_fee === 9.0, 'Staff enrollment did not use package fees');
TestDatabase::$excludeFees = 1;
BeanFactory::$created = [];
$process->invoke($view);
checkPaymentMethod(BeanFactory::$created['ev_PackageSubscriptions']->checkout_fee === 0.0, 'Excluded package was charged fees');
TestDatabase::$excludeFees = 0;
BeanFactory::$created = [];
$_POST['payment_method'] = 'Invalid';
try {
    $process->invoke($view);
    throw new RuntimeException('Invalid payment method was accepted');
} catch (RuntimeException $e) {
    checkPaymentMethod($e->getMessage() === 'Choose a valid payment method.', 'Unexpected validation error');
}
checkPaymentMethod(BeanFactory::$created === [], 'Invalid payment method created records');

TestDatabase::$prorate = 1;
TestDatabase::$minimumPrograms = 3;
TestDatabase::$events = [['event_id' => 'past', 'required' => 1], ['event_id' => 'future', 'required' => 0]];
BeanFactory::$eventDates = ['past' => '2000-01-01 12:00:00', 'future' => '2099-01-01 12:00:00'];
$loadPackage = new ReflectionMethod($view, 'loadPackage');
$loadPackage->setAccessible(true);
$package = $loadPackage->invoke($view, 'pkg-1');
checkPaymentMethod(array_keys($package['events']) === ['future'] && $package['prorated']
    && $package['minimum_programs'] === 1 && $package['program_rule'], 'Staff proration did not filter events or cap the minimum');
$history = $loadPackage->invoke($view, 'pkg-1', false);
checkPaymentMethod(count($history['events']) === 2, 'Editing lost previously included events');
$_POST['payment_method'] = 'Cash';
$_POST['ga'] = ['past' => 1];
try {
    $process->invoke($view);
    throw new RuntimeException('An expired staff event was accepted');
} catch (RuntimeException $e) {
    checkPaymentMethod($e->getMessage() === 'A selected event is no longer available. Reload the package and try again.',
        'Unexpected stale event error');
}

TestDatabase::$prorate = 0;
TestDatabase::$minimumPrograms = 0;
TestDatabase::$events = [['event_id' => 'event-1', 'required' => 1]];
TestDatabase::$ticketTypes = [
    ['id' => 'adult', 'name' => 'Adult', 'price' => 10, 'seat_type' => 'Standard'],
    ['id' => 'student', 'name' => 'Student', 'price' => 7, 'seat_type' => 'Standard'],
];
BeanFactory::$ticketPrices = ['adult' => ['Standard' => 10, 'VIP' => 25], 'student' => ['Standard' => 7]];
BeanFactory::$existing = [];
BeanFactory::$created = [];
BeanFactory::$venueId = 'venue-1';
TestDatabase::$seats = [
    ['id' => 'seat-1', 'name' => '1', 'section_name' => 'A', 'seat_status' => 'Available', 'seat_type' => 'Standard'],
    ['id' => 'seat-2', 'name' => '2', 'section_name' => 'A', 'seat_status' => 'Available', 'seat_type' => 'Standard'],
    ['id' => 'seat-3', 'name' => '3', 'section_name' => 'A', 'seat_status' => 'Available', 'seat_type' => 'VIP'],
];
$_POST = [
    'package_id' => 'pkg-1', 'contact_id' => 'contact-1', 'status' => 'Confirmed', 'payment_method' => 'Cash',
    'seats' => ['event-1' => ['seat-1', 'seat-2', 'seat-3']],
    'seat_tt' => ['event-1' => '{"seat-1":"adult","seat-2":"student","seat-3":"adult"}'],
];
$process->invoke($view);
$registration = BeanFactory::$created['ev_Registrations'];
checkPaymentMethod(json_decode($registration->selected_ticket_type_map, true) === ['seat-1' => 'adult', 'seat-2' => 'student', 'seat-3' => 'adult']
    && json_decode($registration->selected_ticket_price_map, true) === ['seat-1' => 10, 'seat-2' => 7, 'seat-3' => 25]
    && $registration->amount_paid === 42.0, 'Staff package seat prices or ticket assignments were incorrect');
BeanFactory::$created = [];
$_POST['seat_tt']['event-1'] = '{&quot;seat-1&quot;:&quot;adult&quot;,&quot;seat-2&quot;:&quot;student&quot;,&quot;seat-3&quot;:&quot;adult&quot;}';
$process->invoke($view);
checkPaymentMethod(json_decode(BeanFactory::$created['ev_Registrations']->selected_ticket_type_map, true)['seat-2'] === 'student',
    'Entity-encoded package seat ticket selections were rejected');
$_POST['seat_tt']['event-1'] = '{"seat-1":"adult","seat-2":"student","seat-3":"student"}';
try {
    $process->invoke($view);
    throw new RuntimeException('An incompatible package seat was accepted');
} catch (RuntimeException $e) {
    checkPaymentMethod(strpos($e->getMessage(), 'Choose a package ticket type for VIP seats') === 0, 'Unexpected incompatible seat error');
}
BeanFactory::$venueId = '';
TestDatabase::$seats = [];
BeanFactory::$created = [];
unset($_POST['seats'], $_POST['seat_tt']);
$_POST['ga_qty'] = ['event-1' => ['adult' => 2, 'student' => 1]];
$process->invoke($view);
$registration = BeanFactory::$created['ev_Registrations'];
checkPaymentMethod(json_decode($registration->selected_ticket_type_map, true) === ['GA-1' => 'adult', 'GA-2' => 'adult', 'GA-3' => 'student']
    && $registration->amount_paid === 27.0, 'Staff package mixed GA prices or ticket assignments were incorrect');

echo "Payment method tests passed\n";
