<?php
define('sugarEntry', true);
chdir(dirname(__DIR__, 2));
$_GET = ['event_id' => 'event-1'];
$scenario = $argv[2] ?? 'multi';
register_shutdown_function(static function () {
    fwrite(STDERR, (string) (http_response_code() ?: 200));
});
class ACLController
{
    public static function checkAccess($module, $action, $owner) { return true; }
}
class BeanFactory
{
    public static function newBean($module)
    {
        return (object) ['table_name' => [
            'FP_events' => 'fp_events', 'ev_Programs' => 'ev_programs', 'ev_Venues' => 'ev_venues',
            'ev_VenueSeats' => 'ev_venue_seats', 'ev_EventSeats' => 'ev_event_seats',
            'ev_TicketTypes' => 'ev_ticket_types',
        ][$module]];
    }
    public static function getBean($module, $id = null)
    {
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
class DBManagerFactory
{
    public static function getInstance() { return new PricingEndpointDb(); }
}
class PricingEndpointDb
{
    public function quote($value) { return addslashes($value); }
    public function query($sql)
    {
        global $scenario;
        if (strpos($sql, 'FROM ev_ticket_types tt') !== false || strpos($sql, 'FROM `ev_ticket_types` tt') !== false) {
            $raw = ['multi' => '{"Standard":12.5,"VIP":30}', 'legacy' => '', 'empty' => '{}', 'invalid' => '{"VIP":-1}'][$scenario];
            return (object) ['rows' => [[
                'id' => 'type-1', 'name' => 'Tier', 'price' => '12.5', 'seat_type' => 'Standard',
                'seat_type_prices' => $raw, 'quantity_available' => 3, 'quantity_sold' => 0,
                'description' => '', 'available_single' => '1', 'available_package' => '1',
            ]]];
        }
        if (strpos($sql, 'FROM `fp_events` e') !== false) {
            return (object) ['rows' => [['id' => 'event-1', 'is_public_c' => '1', 'venue_id_c' => '', 'program_id_c' => '']]];
        }
        return (object) ['rows' => []];
    }
    public function fetchByAssoc($result) { return array_shift($result->rows) ?: false; }
}
if ($argv[1] === 'public') {
    require 'modules/ev_EventSeats/publicmap.php';
} else {
    require 'modules/ev_EventTicketTypes/tickettypes.php';
}
