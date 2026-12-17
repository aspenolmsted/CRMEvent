<?php
define('sugarEntry', true);
require_once __DIR__ . '/../modules/ev_Registrations/CRMEventStaffSelection.php';

class DBManagerFactory
{
    public static $db;
    public static function getInstance() { return self::$db; }
}
class BeanFactory
{
    public static function getBean($module, $id = null) {
        if ($module === 'Administration') {
            return new class {
                public $settings = [];
                public function retrieveSettings($category) { return $this; }
            };
        }
        return new class($id) {
            public $id;
            public function __construct($id) { $this->id = $id; }
            public function ACLAccess($action) { return true; }
        };
    }
}
class ACLController
{
    public static function checkAccess($module, $action, $owner) { return true; }
}
class SelectionDB
{
    public $seated = true;
    public $previous = null;
    public $seats = [
        's1' => ['seat_status' => 'Available', 'registration_id' => '', 'seat_type' => 'Standard'],
        's2' => ['seat_status' => 'Available', 'registration_id' => '', 'seat_type' => 'Premium'],
        's3' => ['seat_status' => 'Sold', 'registration_id' => 'other', 'seat_type' => 'Standard'],
    ];
    public $types = [
        'adult' => ['id' => 'adult', 'status' => 'Active', 'available_single' => 1, 'seat_type_prices' => '{"Standard":10,"Premium":30}'],
        'child' => ['id' => 'child', 'status' => 'Active', 'available_single' => 1, 'seat_type_prices' => '{"Standard":5}'],
    ];
    public function quote($s) { return addslashes($s); }
    public function query($sql) {
        $rows = [];
        if (strpos($sql, 'SELECT id FROM ev_event_seats') !== false) {
            $rows = $this->seated ? [['id' => 's1']] : [];
        } elseif (strpos($sql, 'FROM ev_registrations') !== false) {
            $rows = $this->previous ? [$this->previous] : [];
        } elseif (strpos($sql, 'FROM ev_event_seats es') !== false) {
            preg_match("/es.id = '([^']+)'/", $sql, $m);
            $rows = isset($this->seats[$m[1]]) ? [$this->seats[$m[1]]] : [];
        } elseif (strpos($sql, 'FROM ev_ticket_types tt') !== false) {
            preg_match("/tt.id = '([^']+)'/", $sql, $m);
            $rows = isset($this->types[$m[1]]) ? [$this->types[$m[1]]] : [];
        } else {
            throw new RuntimeException('Unexpected SQL: ' . $sql);
        }
        return (object) ['rows' => $rows];
    }
    public function fetchByAssoc($result) { return array_shift($result->rows) ?: false; }
}
function registration($seats, $map) {
    return (object) ['event_id' => 'event', 'selected_seat_ids' => json_encode($seats),
        'selected_ticket_type_map' => json_encode($map), 'selected_ticket_price_map' => '{"s1":0}'];
}
function rejected($registration) {
    try { CRMEventStaffSelection::calculate($registration); }
    catch (RuntimeException $e) { return; }
    throw new RuntimeException('Invalid selection was accepted.');
}
DBManagerFactory::$db = $db = new SelectionDB();
$r = registration(['s1', 's2'], ['s1' => 'child', 's2' => 'adult']);
if (CRMEventStaffSelection::calculate($r) !== 35.0 || $r->ticket_type_id !== ''
    || json_decode($r->selected_ticket_price_map, true) != ['s1' => 5, 's2' => 30]) {
    throw new RuntimeException('Mixed seat prices were not calculated from the catalog.');
}
rejected(registration(['s2'], ['s2' => 'child']));
rejected(registration(['s3'], ['s3' => 'adult']));
rejected(registration(['s1', 's1'], ['s1' => 'adult']));
rejected(registration(['s1'], ['s1' => 'missing']));
$db->seated = false;
$r = registration([], ['GA-1' => 'adult', 'GA-2' => 'child']);
if (CRMEventStaffSelection::calculate($r) !== 15.0 || $r->ticket_type_id !== '' || $r->quantity !== 2) {
    throw new RuntimeException('Mixed general admission pricing failed.');
}
rejected(registration([], ['GA-0' => 'adult']));
$db->seated = true;
$db->seats['s1'] = ['seat_status' => 'Sold', 'registration_id' => 'reg', 'seat_type' => 'Standard'];
$db->types['child']['status'] = 'Inactive';
$db->previous = ['event_id' => 'event', 'ticket_type_id' => 'child', 'quantity' => 1,
    'selected_seat_ids' => '["s1"]', 'selected_ticket_type_map' => '{"s1":"child"}',
    'selected_ticket_price_map' => '{"s1":4}'];
$r = registration(['s1'], ['s1' => 'child']);
$r->id = 'reg';
if (CRMEventStaffSelection::calculate($r) !== 4.0) {
    throw new RuntimeException('Existing assignment and historical price were not preserved.');
}
rejected(registration(['s1'], ['s1' => 'child']));
$db->types['child']['status'] = 'Active';
$db->seats['s1'] = ['seat_status' => 'Available', 'registration_id' => '', 'seat_type' => 'Standard'];
$_POST = ['event_id' => 'event', 'selected_seat_ids' => '["s1","s2"]',
    'selected_ticket_type_map' => '{"s1":"child","s2":"adult"}'];
$sugar_config['crmevent_fees'] = ['ticket' => ['type' => 'fixed', 'value' => 2]];
ob_start();
require __DIR__ . '/../modules/ev_Registrations/feequote.php';
$quote = json_decode(ob_get_clean(), true);
if (($quote['subtotal'] ?? null) != 35 || ($quote['fee'] ?? null) != 4 || ($quote['total'] ?? null) != 39) {
    throw new RuntimeException('Mixed-seat fee quote was not calculated from server-side prices.');
}
echo "Staff ticket selection tests passed\n";
