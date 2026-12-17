<?php

define('sugarEntry', true);
require __DIR__ . '/../../modules/ev_Registrations/ev_RegistrationTicketRenderer.php';

$scenario = $argv[1] ?? '';
$barcode = ev_RegistrationTicketRenderer::makeTicketId('registration-1', 'GA-1', 1);
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['barcode' => $barcode];
$current_user = (object) ['id' => 'user-1'];
$sugar_config = [];

class StaffReturnScanDb
{
    public $locked = false;
    public function quote($value) { return addslashes($value); }
    public function query($sql)
    {
        global $barcode;
        if (strpos($sql, 'GET_LOCK') !== false) {
            $this->locked = true;
            return (object) ['rows' => [['acquired' => 1]]];
        }
        if (strpos($sql, 'RELEASE_LOCK') !== false) {
            $this->locked = false;
            return (object) ['rows' => [['released' => 1]]];
        }
        if (strpos($sql, 'FROM ev_registrations r') !== false) {
            return (object) ['rows' => [[
                'id' => 'registration-1', 'name' => 'Registration', 'event_id' => 'event-1',
                'event_name' => 'Event', 'registration_status' => 'Paid', 'quantity' => 2,
                'selected_ticket_type_map' => '{"GA-1":"type","GA-2":"type"}',
                'checked_in_at' => '', 'scanned_ticket_data' => '{}',
            ]]];
        }
        if (strpos($sql, 'FROM ev_event_seats') !== false) {
            return (object) ['rows' => []];
        }
        throw new RuntimeException('Unexpected query: ' . $sql);
    }
    public function fetchByAssoc($result) { return array_shift($result->rows) ?: false; }
}
class DBManagerFactory
{
    public static $db;
    public static function getInstance() { return self::$db; }
}
class StaffReturnScanBean
{
    public $id = 'registration-1';
    public $event_id = 'event-1';
    public $name = 'Registration';
    public $deleted = 0;
    public $registration_status = 'Paid';
    public $quantity = 2;
    public $selected_ticket_type_map = '{"GA-1":"type","GA-2":"type"}';
    public $scanned_ticket_data = '{}';
    public $checked_in_at = '';
    public $saves = 0;
    public function ACLAccess($action) { return true; }
    public function save()
    {
        if (!DBManagerFactory::$db->locked) {
            throw new RuntimeException('Check-in was saved without the inventory lock.');
        }
        $this->saves++;
        return $this->id;
    }
}
class BeanFactory
{
    public static $bean;
    public static function getBean($module, $id)
    {
        if (!DBManagerFactory::$db->locked) {
            throw new RuntimeException('Registration was loaded without the inventory lock.');
        }
        return self::$bean;
    }
}
class LoggerManager
{
    public static function getLogger() { return new self(); }
    public function error($message) { fwrite(STDERR, $message . "\n"); }
}

DBManagerFactory::$db = new StaffReturnScanDb();
BeanFactory::$bean = new StaffReturnScanBean();
if ($scenario === 'returned') {
    BeanFactory::$bean->quantity = 1;
    BeanFactory::$bean->selected_ticket_type_map = '{"GA-2":"type"}';
} elseif ($scenario === 'scanned') {
    BeanFactory::$bean->scanned_ticket_data = json_encode([$barcode => '2026-01-01 12:00:00']);
} elseif ($scenario !== 'active') {
    throw new RuntimeException('Unknown test scenario.');
}
register_shutdown_function(static function () use ($scenario) {
    $expectedStatus = $scenario === 'returned' ? 404 : 200;
    $expectedSaves = $scenario === 'active' ? 1 : 0;
    if (http_response_code() !== $expectedStatus || DBManagerFactory::$db->locked
        || BeanFactory::$bean->saves !== $expectedSaves) {
        fwrite(STDERR, "Scan fixture failed: {$scenario}\n");
        exit(1);
    }
});
require __DIR__ . '/../../modules/ev_Registrations/scanTicket.php';
