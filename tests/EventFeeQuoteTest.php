<?php

define('sugarEntry', true);

class ACLController
{
    public static function checkAccess($module, $action, $owner) { return true; }
}

class DBManagerFactory
{
    public static function getInstance() {
        return new class {
            public function quote($value) { return addslashes($value); }
            public function query($sql) { return (object) ['rows' => [['id' => 'link-1']]]; }
            public function fetchByAssoc($result) { return array_shift($result->rows) ?: false; }
        };
    }
}

class BeanFactory
{
    public static $excluded = false;
    public static function getBean($module, $id = null)
    {
        if ($module === 'Administration') {
            return new class {
                public $settings = [];
                public function retrieveSettings($category) { return $this; }
            };
        }
        if ($module === 'ev_TicketTypes') {
            return (object) ['id' => $id, 'event_id' => 'event-1', 'price' => 25];
        }
        if ($module === 'FP_events') {
            return (object) ['id' => $id, 'exclude_fees_c' => self::$excluded];
        }
        throw new RuntimeException('Unexpected bean.');
    }
}

$sugar_config['crmevent_fees'] = [
    'ticket' => ['type' => 'fixed', 'value' => 3],
    'transaction' => ['type' => 'fixed', 'value' => 2],
    'package' => [
        'ticket' => ['type' => 'fixed', 'value' => 50],
        'transaction' => ['type' => 'fixed', 'value' => 50],
    ],
];
$_GET = ['event_id' => 'event-1', 'ticket_type_id' => 'type-1', 'quantity' => 2];
foreach ([false => 8.0, true => 0.0] as $excluded => $expectedFee) {
    BeanFactory::$excluded = (bool) $excluded;
    ob_start();
    require __DIR__ . '/../modules/ev_Registrations/feequote.php';
    $quote = json_decode(ob_get_clean(), true);
    if ((float) $quote['fee'] !== $expectedFee || (float) $quote['total'] !== 50.0 + $expectedFee) {
        throw new RuntimeException('Single-ticket quote did not honor the event fee exclusion.');
    }
}

echo "Event fee quote tests passed\n";
