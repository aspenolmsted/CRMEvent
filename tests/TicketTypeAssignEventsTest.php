<?php

define('sugarEntry', true);
set_include_path(__DIR__ . '/fixtures' . PATH_SEPARATOR . dirname(__DIR__) . PATH_SEPARATOR . get_include_path());
require __DIR__ . '/../modules/ev_TicketTypes/views/view.assignevents.php';
require __DIR__ . '/../modules/ev_TicketTypes/language/en_us.lang.php';

class EventTicketTypeAlreadyAssignedException extends RuntimeException {}
class ACLController
{
    public static $allowed = true;
    public static function checkAccess($module, $action, $owner) { return self::$allowed; }
    public static function displayNoAccess() {}
}
function sugar_die($message) { throw new RuntimeException('Access denied: ' . $message); }
function getVersionedScript($path) { return '<script src="' . $path . '"></script>'; }
class TestAssignBean
{
    public $id;
    public $name;
    public $deleted = false;
    public $allowed = true;
    public $program_id_c = '';
    public $fetched_row = [];
    public function ACLAccess($action) { return $this->allowed; }
}
class TestAssignment
{
    public static $fail = '';
    public static $race = '';
    public function ACLAccess($action) { return true; }
    public function save()
    {
        if ($this->event_id === self::$race) throw new EventTicketTypeAlreadyAssignedException('Concurrent assignment');
        if ($this->event_id === self::$fail) throw new RuntimeException('Simulated save failure');
        DBManagerFactory::$db->links[$this->event_id] = $this->quantity_available;
        return 'assignment-' . $this->event_id;
    }
}
class BeanFactory
{
    public static $beans = [];
    public static function getBean($module, $id) { return self::$beans[$module][$id] ?? null; }
    public static function newBean($module) { return new TestAssignment(); }
}
class AssignDb
{
    public $links = ['event-existing' => 7];
    public function quote($value) { return addslashes($value); }
    public function query($sql)
    {
        if (strpos($sql, 'SELECT event_id FROM ev_event_ticket_types') !== false) {
            return (object) ['rows' => array_map(static function ($id) { return ['event_id' => $id]; }, array_keys($this->links))];
        }
        if (strpos($sql, 'SELECT id FROM fp_events') !== false) {
            return (object) ['rows' => array_map(static function ($id) { return ['id' => $id]; }, array_keys(BeanFactory::$beans['FP_events']))];
        }
        if (strpos($sql, 'SELECT id FROM ev_event_ticket_types') !== false) {
            preg_match("/event_id = '([^']+)'/", $sql, $match);
            return (object) ['rows' => array_key_exists($match[1], $this->links) ? [['id' => 'link']] : []];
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
class TestAssignTimeDate
{
    public function tzUser(DateTime $date) { return $date->setTimezone(new DateTimeZone('America/New_York')); }
}
class TestAssignLog
{
    public $errors = [];
    public function error($message) { $this->errors[] = $message; }
}
function assignCheck($condition, $message) { if (!$condition) throw new RuntimeException($message); }
function assignPage($method, $post = [])
{
    $_SERVER['REQUEST_METHOD'] = $method;
    $_POST = $post;
    $_REQUEST = ['record' => 'type-1'] + $post;
    $view = new ev_TicketTypesViewAssignEvents();
    $view->preDisplay();
    ob_start();
    $view->display();
    return ob_get_clean();
}
function assignToken($page)
{
    assignCheck((bool) preg_match('/name="assign_token" value="([^"]+)"/', $page, $match), 'Missing form token.');
    return $match[1];
}
function assignBean($id, $name)
{
    $bean = new TestAssignBean();
    $bean->id = $id;
    $bean->name = $name;
    return $bean;
}

$ticket = assignBean('type-1', 'Adult & Child');
$program = assignBean('program-1', 'Concerts');
$existing = assignBean('event-existing', 'Existing');
$first = assignBean('event-1', 'Evening <Show>');
$first->program_id_c = 'program-1';
$first->fetched_row['date_start'] = '2026-07-01 01:00:00';
$second = assignBean('event-2', 'Matinee');
$private = assignBean('event-private', 'Private');
$private->allowed = false;
BeanFactory::$beans = [
    'ev_TicketTypes' => ['type-1' => $ticket],
    'ev_Programs' => ['program-1' => $program],
    'FP_events' => ['event-existing' => $existing, 'event-1' => $first, 'event-2' => $second, 'event-private' => $private],
];
DBManagerFactory::$db = new AssignDb();
$timedate = new TestAssignTimeDate();
$current_user = (object) ['id' => 'user-1'];
$GLOBALS['log'] = new TestAssignLog();
$_SESSION = [];
$page = assignPage('GET');
assignCheck(strpos($page, 'data-date="2026-06-30"') !== false, 'Filter date must use the user timezone.');
assignCheck(strpos($page, 'Evening &lt;Show&gt;') !== false && strpos($page, 'Private') === false, 'Event names were not escaped or ACL-filtered.');
assignCheck(strpos($page, 'Already assigned') !== false && strpos($page, 'value="program-1"') !== false, 'Existing assignments or program filter missing.');
$token = assignToken($page);
$invalid = assignPage('POST', ['assign_token' => 'bad', 'event_ids' => ['event-1'], 'quantity_available' => '4']);
assignCheck(strpos($invalid, 'expired') !== false && count(DBManagerFactory::$db->links) === 1, 'Invalid token modified assignments.');
$page = assignPage('GET');
$token = assignToken($page);
$invalid = assignPage('POST', ['assign_token' => $token, 'event_ids' => ['event-1', 'event-private'], 'quantity_available' => '4']);
assignCheck(strpos($invalid, 'No assignments were made') !== false && count(DBManagerFactory::$db->links) === 1, 'Unauthorized selection caused partial changes.');
assignCheck(strpos($invalid, 'value="event-1" aria-label="Evening &lt;Show&gt;" checked') !== false
    && strpos($invalid, 'name="quantity_available" value="4"') !== false, 'Selections and quantity were not preserved.');
$page = assignPage('GET');
$invalid = assignPage('POST', ['assign_token' => assignToken($page), 'event_ids' => ['event-1'], 'quantity_available' => '-1']);
assignCheck(strpos($invalid, 'non-negative') !== false && count(DBManagerFactory::$db->links) === 1, 'Invalid quantity modified assignments.');
$page = assignPage('GET');
$token = assignToken($page);
TestAssignment::$race = 'event-2';
$done = assignPage('POST', ['assign_token' => $token, 'event_ids' => ['event-existing', 'event-1', 'event-2'], 'quantity_available' => '4']);
assignCheck(strpos($done, 'Assignments created: 1. Already assigned and skipped: 2.') !== false, 'Incorrect bulk assignment results.');
assignCheck(DBManagerFactory::$db->links['event-1'] === 4 && DBManagerFactory::$db->links['event-existing'] === 7, 'Quantity was not applied or existing quantity changed.');
$page = assignPage('GET');
$token = assignToken($page);
TestAssignment::$race = '';
TestAssignment::$fail = 'event-2';
$failed = assignPage('POST', ['assign_token' => $token, 'event_ids' => ['event-2'], 'quantity_available' => '0']);
assignCheck(strpos($failed, 'may have been saved') !== false && !empty($GLOBALS['log']->errors), 'Save failures were not surfaced and logged.');
class SugarWidget {}
function translate($key, $module) { global $mod_strings; return $mod_strings[$key]; }
require __DIR__ . '/../custom/include/generic/SugarWidgets/SugarWidgetSubPanelTopAssignTicketEvents.php';
$widget = new SugarWidgetSubPanelTopAssignTicketEvents();
$button = $widget->display(['focus' => $ticket]);
assignCheck(strpos($button, 'action=AssignEvents') !== false && strpos($button, 'Assign to Events') !== false, 'Classic bulk assignment button missing.');
$ticket->allowed = false;
assignCheck($widget->display(['focus' => $ticket]) === '', 'Button ignored ticket type permissions.');
echo "Ticket type bulk assignment tests passed\n";
