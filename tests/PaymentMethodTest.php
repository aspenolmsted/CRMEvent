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
    public function quote($value) { return $value; }
    public function quoted($value) { return "'$value'"; }
    public function query($sql)
    {
        if (strpos($sql, 'FROM ev_packages') !== false) {
            return new ArrayIterator([['id' => 'pkg-1', 'name' => 'Package', 'minimum_programs' => 0]]);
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
    public function save()
    {
        $this->id = $this->id ?: 'subscription-1';
    }
}

class BeanFactory
{
    public static $created = [];
    public static function getBean($module, $id)
    {
        return (object) ['id' => $id, 'name' => 'Event', 'date_start' => '2026-01-01'];
    }
    public static function newBean($module)
    {
        return self::$created[$module] = new TestEnrollmentBean();
    }
}

require __DIR__ . '/../modules/ev_PackageSubscriptions/views/view.enroll.php';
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
