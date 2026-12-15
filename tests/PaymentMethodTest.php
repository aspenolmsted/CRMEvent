<?php

define('sugarEntry', true);
set_include_path(__DIR__ . '/fixtures' . PATH_SEPARATOR . get_include_path());

class VardefManager
{
    public static function createVardef($module, $object, $templates) {}
}

class Basic {}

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
    public function quote($value) { return $value; }
    public function quoted($value) { return "'$value'"; }
    public function query($sql)
    {
        if (strpos($sql, 'FROM ev_packages') !== false) {
            return new ArrayIterator([['id' => 'pkg-1', 'name' => 'Package', 'minimum_programs' => 0, 'exclude_fees' => self::$excludeFees]]);
        }
        if (strpos($sql, 'FROM ev_package_events') !== false) {
            return new ArrayIterator([['event_id' => 'event-1', 'required' => 1]]);
        }
        if (strpos($sql, 'FROM ev_event_seats') !== false) {
            return new ArrayIterator([]);
        }
        if (strpos($sql, 'FROM ev_ticket_types') !== false) {
            return new ArrayIterator([['id' => 'type-1', 'name' => 'Ticket', 'price' => 25, 'seat_type' => 'Standard']]);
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
    'package_id' => 'pkg-1', 'first_name' => 'Test', 'last_name' => 'User',
    'email' => 'test@example.org', 'status' => 'Confirmed', 'payment_method' => 'Cash',
    'ga' => ['event-1' => 1], 'tt' => ['event-1' => ['Standard' => 'type-1']],
];
$view = new ev_PackageSubscriptionsViewEnroll();
$_REQUEST['package_id'] = 'pkg-1';
ob_start();
$view->display();
$html = ob_get_clean();
checkPaymentMethod(strpos($html, '<option value="Cash" selected>Cash</option>') !== false, 'Enrollment dropdown did not retain selection');
$process = new ReflectionMethod($view, 'processEnrollment');
$process->setAccessible(true);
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

echo "Payment method tests passed\n";
