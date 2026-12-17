<?php
define('sugarEntry', true);
set_include_path(dirname(__DIR__) . PATH_SEPARATOR . get_include_path());
require __DIR__ . '/../modules/ev_TicketTypes/CRMEventTicketTypePricing.php';
class Basic
{
    public function save($check_notify = false) { return 'saved'; }
}
require __DIR__ . '/../modules/ev_TicketTypes/ev_TicketTypes.php';
function pricingCheck($condition, $message) { if (!$condition) throw new RuntimeException($message); }
class PricingSchemaDb
{
    public $exists = false;
    public $alterations = 0;
    public function query($sql)
    {
        if (strpos($sql, 'SHOW COLUMNS') === 0) return (object) ['rows' => $this->exists ? [['Field' => 'seat_type_prices']] : []];
        if (strpos($sql, 'ALTER TABLE') === 0) {
            $this->exists = true;
            ++$this->alterations;
            return true;
        }
        throw new RuntimeException('Unexpected schema query.');
    }
    public function fetchByAssoc($result) { return array_shift($result->rows) ?: false; }
}
class DBManagerFactory
{
    public static $db;
    public static function getInstance() { return self::$db; }
}
DBManagerFactory::$db = new PricingSchemaDb();
CRMEventTicketTypePricing::install();
CRMEventTicketTypePricing::install();
pricingCheck(DBManagerFactory::$db->alterations === 1, 'Pricing schema was not upgraded idempotently.');
function pricingInvalid($ticket)
{
    try {
        CRMEventTicketTypePricing::prices($ticket);
    } catch (InvalidArgumentException $e) {
        return;
    }
    throw new RuntimeException('Invalid pricing accepted: ' . var_export($ticket, true));
}
$legacy = ['seat_type' => 'VIP', 'price' => '15.250000'];
pricingCheck(CRMEventTicketTypePricing::prices($legacy) === ['VIP' => 15.25], 'Legacy pricing failed.');
pricingCheck(CRMEventTicketTypePricing::prices((object) ($legacy + ['seat_type_prices' => ' '])) === ['VIP' => 15.25], 'Empty pricing did not use legacy.');
pricingCheck(CRMEventTicketTypePricing::prices(['seat_type_prices' => '{"Standard":0,"VIP":42.5}']) === ['Standard' => 0.0, 'VIP' => 42.5], 'Multi-seat pricing failed.');
pricingCheck(CRMEventTicketTypePricing::prices(['seat_type_prices' => '{&quot;VIP&quot;:3}']) === ['VIP' => 3.0], 'Encoded bean pricing failed.');
pricingCheck(CRMEventTicketTypePricing::prices(['seat_type_prices' => '{"A&amp;B":3}']) === ['A&amp;B' => 3.0], 'Literal entity in seat type changed.');
pricingCheck(CRMEventTicketTypePricing::prices($legacy + ['seat_type_prices' => '{}']) === [], 'Explicit empty map used legacy pricing.');
foreach (['[1]', 'null', 'bad', '{"VIP":-1}', '{"VIP":"1"}', '{"VIP":true}', '{"VIP":null}', '{"VIP":1e400}', '{"":1}'] as $raw) {
    pricingInvalid(['seat_type_prices' => $raw]);
}
pricingInvalid(['seat_type' => 'VIP', 'price' => '-1']);
pricingInvalid(['seat_type' => 'VIP', 'price' => INF]);
$bean = new ev_TicketTypes();
$bean->seat_type = 'VIP';
$bean->price = '15.25';
$bean->currency_id = 'currency-1';
$bean->seat_type_prices = '{"Standard":10,"VIP":20}';
pricingCheck($bean->save() === 'saved' && $bean->currency_id === 'currency-1' && $bean->price === '15.25', 'Save altered legacy price or currency.');
$bean->seat_type_prices = '{"VIP":-1}';
try {
    $bean->save();
    throw new RuntimeException('Invalid pricing was saved.');
} catch (InvalidArgumentException $e) {
}

$fixture = __DIR__ . '/fixtures/TicketTypePricingEndpoint.php';
foreach (['public', 'staff'] as $endpoint) {
    foreach (['multi', 'legacy', 'empty', 'invalid'] as $scenario) {
        $command = escapeshellarg(PHP_BINARY) . ' -d xdebug.mode=off ' . escapeshellarg($fixture) . ' ' . escapeshellarg($endpoint) . ' ' . escapeshellarg($scenario);
        $pipes = [];
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__));
        $output = stream_get_contents($pipes[1]);
        $status = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        pricingCheck(proc_close($process) === 0, 'Endpoint process failed: ' . $status);
        $result = json_decode($output);
        pricingCheck(is_object($result), 'Endpoint did not return JSON: ' . $output . $status);
        if ($scenario === 'invalid') {
            pricingCheck($status === '500' && isset($result->error), 'Invalid pricing did not fail endpoint.');
            continue;
        }
        pricingCheck($status === '200', 'Endpoint returned an error: ' . $status);
        $type = $result->ticket_types[0];
        $expected = ['multi' => (object) ['Standard' => 12.5, 'VIP' => 30], 'legacy' => (object) ['Standard' => 12.5], 'empty' => (object) []][$scenario];
        pricingCheck(is_object($type->seat_type_prices) && $type->seat_type_prices == $expected, 'Endpoint price map incorrect.');
        pricingCheck($type->seat_type === 'Standard' && (float) $type->price === 12.5, 'Legacy endpoint fields changed.');
    }
}
echo "Ticket type pricing tests passed.\n";
