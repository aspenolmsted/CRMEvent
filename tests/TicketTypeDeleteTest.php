<?php

define('sugarEntry', true);
set_include_path(dirname(__DIR__) . PATH_SEPARATOR . get_include_path());

class Basic
{
    public function mark_deleted($id)
    {
        $db = DBManagerFactory::$db;
        if ($this instanceof ev_TicketTypes) {
            foreach ($db->assignments as $assignment) {
                if ($assignment['ticket_type_id'] !== $id || $assignment['deleted']) continue;
                $child = new ev_EventTicketTypes();
                $child->id = $assignment['id'];
                $child->event_id = $assignment['event_id'];
                $child->ticket_type_id = '';
                $child->quantity_available = 4;
                $child->in_relationship_update = true;
                $child->save();
            }
            $db->typeDeleted = true;
        } else {
            $db->assignments[$id]['deleted'] = true;
        }
        return true;
    }
}
class TicketDeleteDb
{
    public $assignments = [];
    public $registrations = [];
    public $typeDeleted = false;
    public $locks = [];
    public function quote($value) { return addslashes($value); }
    public function query($sql)
    {
        if (strpos($sql, 'GET_LOCK') !== false) {
            preg_match("/GET_LOCK\\('([^']+)'/", $sql, $m);
            $this->locks[$m[1]] = ($this->locks[$m[1]] ?? 0) + 1;
            return (object) ['rows' => [['acquired' => 1]]];
        }
        if (strpos($sql, 'RELEASE_LOCK') !== false) {
            preg_match("/RELEASE_LOCK\\('([^']+)'/", $sql, $m);
            if (--$this->locks[$m[1]] === 0) unset($this->locks[$m[1]]);
            return (object) ['rows' => [['released' => 1]]];
        }
        if (strpos($sql, 'SELECT event_id FROM ev_event_ticket_types') !== false) {
            return (object) ['rows' => array_values(array_filter($this->assignments, static function ($row) {
                return !$row['deleted'] && $row['ticket_type_id'] === 'type-1';
            }))];
        }
        if (strpos($sql, 'SELECT event_id, ticket_type_id FROM ev_event_ticket_types') !== false) {
            preg_match("/WHERE id = '([^']+)'/", $sql, $m);
            $row = $this->assignments[$m[1]] ?? null;
            return (object) ['rows' => $row && !$row['deleted'] ? [$row] : []];
        }
        if (strpos($sql, 'SELECT ticket_type_id, selected_ticket_type_map FROM ev_registrations') !== false) {
            return (object) ['rows' => $this->registrations];
        }
        if (strpos($sql, 'FROM ev_registrations WHERE event_id') !== false) {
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
require __DIR__ . '/../modules/ev_TicketTypes/ev_TicketTypes.php';
require __DIR__ . '/../modules/ev_EventTicketTypes/ev_EventTicketTypes.php';
function deleteCheck($condition, $message) { if (!$condition) throw new RuntimeException($message); }
function resetDeleteDb()
{
    $db = DBManagerFactory::$db = new TicketDeleteDb();
    $db->assignments = [
        'link-1' => ['id' => 'link-1', 'event_id' => 'event-1', 'ticket_type_id' => 'type-1', 'deleted' => false],
        'link-2' => ['id' => 'link-2', 'event_id' => 'event-2', 'ticket_type_id' => 'type-1', 'deleted' => false],
    ];
    return $db;
}
$db = resetDeleteDb();
$type = new ev_TicketTypes();
deleteCheck($type->mark_deleted('type-1'), 'Unused ticket type was not deleted.');
deleteCheck($db->typeDeleted && $db->assignments['link-1']['deleted'] && $db->assignments['link-2']['deleted'], 'Related assignments were not deleted.');
deleteCheck(!$db->locks, 'Deletion left inventory locks held.');

foreach ([
    ['ticket_type_id' => 'type-1', 'selected_ticket_type_map' => '{}'],
    ['ticket_type_id' => '', 'selected_ticket_type_map' => '{&quot;seat-1&quot;:&quot;type-1&quot;}'],
] as $registration) {
    $db = resetDeleteDb();
    $db->registrations = [$registration];
    try {
        $type->mark_deleted('type-1');
        throw new RuntimeException('Deleted a ticket type with registrations.');
    } catch (TicketTypeInUseException $e) {
        deleteCheck(strpos($e->getMessage(), 'Inactive') !== false, 'Deletion did not explain how to deactivate.');
    }
    deleteCheck(!$db->typeDeleted && !$db->assignments['link-1']['deleted'] && !$db->locks, 'Blocked deletion modified records or held locks.');
}
$db = resetDeleteDb();
$db->registrations = [['ticket_type_id' => '', 'selected_ticket_type_map' => '{"seat-1":"type-10"}']];
$type->mark_deleted('type-1');
deleteCheck($db->typeDeleted, 'A partial ID match blocked deletion.');

class SugarController
{
    public function __construct() {}
    protected function action_delete() { throw new TicketTypeInUseException('This ticket type has registrations.'); }
    protected function action_massupdate() { throw new TicketTypeInUseException('This ticket type has registrations.'); }
}
function sugar_die($message) { throw new RuntimeException($message); }
require __DIR__ . '/../modules/ev_TicketTypes/controller.php';
class TestDeleteController extends ev_TicketTypesController
{
    public function deleteOne() { $this->action_delete(); }
    public function deleteMultiple() { $this->action_massupdate(); }
}
foreach (['deleteOne', 'deleteMultiple'] as $method) {
    try {
        (new TestDeleteController())->$method();
        throw new RuntimeException('Deletion failure was not displayed.');
    } catch (RuntimeException $e) {
        deleteCheck(strpos($e->getMessage(), 'has registrations') !== false, 'Deletion error was not shown.');
        if ($method === 'deleteMultiple') {
            deleteCheck(strpos($e->getMessage(), 'already have been deleted') !== false, 'Partial mass deletion was not reported.');
        }
    }
}
echo "Ticket type deletion tests passed\n";
