<?php

define('sugarEntry', true);
require_once __DIR__ . '/../modules/ev_Packages/CRMEventPackageRollover.php';

function check($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$a1 = CRMEventPackageRollover::seatKey(' A1 ', 'Orchestra');
check($a1 === CRMEventPackageRollover::seatKey('a1', 'orchestra'), 'Seat keys should ignore case and padding');

$target = [
    $a1 => ['id' => 's1', 'name' => 'A1', 'seat_status' => 'Available'],
    CRMEventPackageRollover::seatKey('A2', 'Orchestra') => ['id' => 's2', 'name' => 'A2', 'seat_status' => 'Sold'],
];
$result = CRMEventPackageRollover::mapSeats([$a1, CRMEventPackageRollover::seatKey('A2', 'Orchestra'), CRMEventPackageRollover::seatKey('B1', 'Balcony')], $target);
check(array_column($result['seats'], 'id') === ['s1'], 'Only available matching seats should map');
check(count($result['missing']) === 2 && $result['missing'][0] === 'A2', 'Taken and absent seats should be reported');

class RolloverPriceTestDb
{
    public $programRows = null;
    public $lastQuery = '';
    public function quote($value) { return addslashes($value); }
    public function query($sql)
    {
        $this->lastQuery = $sql;
        if (strpos($sql, 'SELECT DISTINCT event_id FROM ev_registrations') !== false) {
            return $this->programRows === false ? false : new ArrayIterator($this->programRows ?? []);
        }
        return new ArrayIterator([
            ['id' => 'adult', 'price' => '10', 'seat_type' => 'Standard', 'seat_type_prices' => '{"Standard":10,"VIP":30}'],
            ['id' => 'student', 'price' => '12', 'seat_type' => 'Standard', 'seat_type_prices' => '{"Standard":12,"VIP":20}'],
        ]);
    }
    public function fetchByAssoc($result)
    {
        if (!$result->valid()) return false;
        $row = $result->current();
        $result->next();
        return $row;
    }
}
class DBManagerFactory
{
    public static $db;
    public static function getInstance() { return self::$db; }
}
class BeanFactory
{
    public static $events = [];
    public static function getBean($module, $id) { return self::$events[$id] ?? null; }
}
class RolloverTestEvent
{
    public $deleted = 0;
    public function __construct(public $id, public $program_id_c, public $allowed = true) {}
    public function ACLAccess($action) { return $this->allowed; }
}
DBManagerFactory::$db = new RolloverPriceTestDb();
$ticketTypes = new ReflectionMethod(CRMEventPackageRollover::class, 'ticketTypes');
$prices = $ticketTypes->invoke(null, 'event-1');
check($prices['Standard']['id'] === 'adult' && $prices['Standard']['price'] === 10.0
    && $prices['VIP']['id'] === 'student' && $prices['VIP']['price'] === 20.0,
    'Rollover must choose the cheapest configured price for each seat type');

$sourcePrograms = new ReflectionMethod(CRMEventPackageRollover::class, 'sourcePrograms');
DBManagerFactory::$db->programRows = [
    ['event_id' => 'event-1'], ['event_id' => 'event-2'], ['event_id' => 'event-3'],
];
BeanFactory::$events = [
    'event-1' => new RolloverTestEvent('event-1', 'program-1'),
    'event-2' => new RolloverTestEvent('event-2', 'program-2'),
    'event-3' => new RolloverTestEvent('event-3', ''),
];
check($sourcePrograms->invoke(null, 'sub-1') === ['program-1' => true, 'program-2' => true],
    'Rollover must read source programs through event beans and omit empty programs');
check(strpos(DBManagerFactory::$db->lastQuery, 'fp_events_cstm') === false
    && strpos(DBManagerFactory::$db->lastQuery, "registration_status NOT IN ('Cancelled','Failed','Returned','Exchanged')") !== false,
    'Source programs must use active registrations without assuming a custom events table');
BeanFactory::$events['event-2']->allowed = false;
try {
    $sourcePrograms->invoke(null, 'sub-1');
    throw new RuntimeException('An inaccessible source event should fail rollover.');
} catch (RuntimeException $error) {
    check($error->getMessage() === 'A source subscription event is unavailable.',
        'Inaccessible source events must be reported');
}
DBManagerFactory::$db->programRows = false;
try {
    $sourcePrograms->invoke(null, 'sub-1');
    throw new RuntimeException('A failed program lookup should fail rollover.');
} catch (RuntimeException $error) {
    check($error->getMessage() === 'Unable to load source subscription events.',
        'A failed source event query must be reported');
}

echo "PackageRolloverTest passed\n";
