<?php

define('sugarEntry', true);
set_include_path(dirname(__DIR__) . PATH_SEPARATOR . get_include_path());
class Basic {}
function create_guid() { static $id = 0; return 'new-' . ++$id; }
class EventTicketMigrationDb
{
    public $tables = ['ev_ticket_types' => true];
    public $assignments = [];
    public $types = [
        ['id' => 'type-1', 'event_id' => 'event-1', 'name' => 'Adult', 'quantity_available' => 5, 'quantity_sold' => 2],
        ['id' => 'type-2', 'event_id' => 'event-2', 'name' => 'Child', 'quantity_available' => 0, 'quantity_sold' => 1],
    ];
    public function quote($value) { return addslashes($value); }
    public function tableExists($name) { return !empty($this->tables[$name]); }
    public function createTable($bean) { $this->tables[$bean->table_name] = true; }
    public function fetchByAssoc($result) { return array_shift($result->rows) ?: false; }
    public function query($sql)
    {
        if (strpos($sql, 'FROM ev_ticket_types') !== false) return (object) ['rows' => $this->types];
        if (strpos($sql, 'SELECT id FROM ev_event_ticket_types') !== false) {
            preg_match("/event_id = '([^']+)' AND ticket_type_id = '([^']+)'/", $sql, $m);
            return (object) ['rows' => isset($this->assignments[$m[1] . ':' . $m[2]]) ? [['id' => 'existing']] : []];
        }
        if (strpos($sql, 'INSERT INTO ev_event_ticket_types') !== false) {
            preg_match("/VALUES \\('([^']+)', '([^']+)', '([^']+)', '([^']+)', (\\d+), (\\d+)/", $sql, $m);
            if (!$m) throw new RuntimeException('Unexpected insert: ' . $sql);
            $this->assignments[$m[3] . ':' . $m[4]] = ['available' => (int) $m[5], 'sold' => (int) $m[6]];
            return true;
        }
        throw new RuntimeException('Unexpected query: ' . $sql);
    }
}
class DBManagerFactory
{
    public static $db;
    public static function getInstance() { return self::$db; }
}
DBManagerFactory::$db = new EventTicketMigrationDb();
require __DIR__ . '/../modules/ev_EventTicketTypes/CRMEventTicketMigration.php';
CRMEventTicketMigration::install();
if (DBManagerFactory::$db->assignments !== [
    'event-1:type-1' => ['available' => 5, 'sold' => 2],
    'event-2:type-2' => ['available' => 0, 'sold' => 1],
]) {
    throw new RuntimeException('Existing event assignments and quantities were not migrated.');
}
DBManagerFactory::$db->assignments['event-1:type-1']['available'] = 7;
CRMEventTicketMigration::install();
if (DBManagerFactory::$db->assignments['event-1:type-1']['available'] !== 7
    || count(DBManagerFactory::$db->assignments) !== 2) {
    throw new RuntimeException('Repeating the migration overwrote existing inventory.');
}
echo "Event ticket migration tests passed.\n";
