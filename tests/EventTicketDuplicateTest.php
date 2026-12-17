<?php

define('sugarEntry', true);
set_include_path(dirname(__DIR__) . PATH_SEPARATOR . get_include_path());
class Basic
{
    public function save($check_notify = false) { throw new RuntimeException('Unexpected parent save'); }
}
class DuplicateDb
{
    public $locked = false;
    public $typeDeleted = false;
    public function quote($value) { return addslashes($value); }
    public function query($sql)
    {
        if (strpos($sql, 'GET_LOCK') !== false) {
            $this->locked = true;
            return (object) ['rows' => [['acquired' => 1]]];
        }
        if (strpos($sql, 'RELEASE_LOCK') !== false) {
            $this->locked = false;
            return (object) ['rows' => [['released' => 1]]];
        }
        if (strpos($sql, 'SELECT id FROM ev_event_ticket_types') !== false) {
            return (object) ['rows' => [['id' => 'existing']]];
        }
        if (strpos($sql, 'SELECT id FROM ev_ticket_types') !== false) {
            return (object) ['rows' => $this->typeDeleted ? [] : [['id' => 'type-1']]];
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
class BeanFactory
{
    public static function getBean($module, $id) {
        return new class($id) {
            public $id;
            public function __construct($id) { $this->id = $id; }
            public function ACLAccess($action) { return true; }
        };
    }
}
require __DIR__ . '/../modules/ev_EventTicketTypes/ev_EventTicketTypes.php';
DBManagerFactory::$db = new DuplicateDb();
$bean = new ev_EventTicketTypes();
$bean->event_id = 'event-1';
$bean->ticket_type_id = 'type-1';
$bean->quantity_available = 4;
try {
    $bean->save();
    throw new RuntimeException('Duplicate assignment was accepted.');
} catch (EventTicketTypeAlreadyAssignedException $e) {
    if (DBManagerFactory::$db->locked) throw new RuntimeException('Duplicate assignment left its inventory lock held.');
}
DBManagerFactory::$db->typeDeleted = true;
try {
    $bean->save();
    throw new RuntimeException('An assignment to a deleted ticket type was accepted.');
} catch (RuntimeException $e) {
    if ($e->getMessage() !== 'The ticket type is unavailable.') throw $e;
    if (DBManagerFactory::$db->locked) throw new RuntimeException('Deleted ticket type validation left its lock held.');
}
echo "Event ticket duplicate tests passed\n";
