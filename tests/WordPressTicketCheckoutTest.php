<?php

define('ABSPATH', __DIR__);
require __DIR__ . '/../wordpress/crmevent/trunk/includes/Compat/Params.php';
require __DIR__ . '/../wordpress/crmevent/trunk/includes/Compat/Http.php';
require __DIR__ . '/../wordpress/crmevent/trunk/includes/Site/Helper/SuiteCrmClient.php';

use Alliance\CrmEvent\Compat\Params;
use Alliance\CrmEvent\Site\Helper\SuiteCrmClient;

function is_wp_error($response) { return false; }
function wp_remote_retrieve_response_code($response) { return 200; }
function wp_remote_retrieve_body($response) { return json_encode($response); }
function wp_remote_post($url, $args) {
    $body = $args['body'];
    if ($body['method'] === 'login') return ['id' => 'session'];
    $data = json_decode($body['rest_data'], true);
    $GLOBALS['savedFields'] = array_column($data['name_value_list'], 'value', 'name');
    $GLOBALS['savedEntries'][] = [$data['module_name'], $GLOBALS['savedFields']];
    return ['id' => 'registration'];
}

class CheckoutClientFake extends SuiteCrmClient {
    public array $map = [];
    public array $package = [];
    public function getEventSeatMap(string $eventId): array { return $this->map; }
    public function findOrCreateContact(string $firstName, string $lastName, string $email, string $phone = ''): string { return 'contact'; }
    public function getPublicPackage(string $packageId, bool $allowInactive = false): array { return $this->package; }
}

function check($condition, $message) { if (!$condition) throw new RuntimeException($message); }
function expectFailure($client, $payload) {
    try { $client->createPendingRegistration($payload); }
    catch (RuntimeException $e) { return; }
    throw new RuntimeException('Invalid selection was accepted.');
}

$client = new CheckoutClientFake(new Params(['suitecrm_url' => 'https://example.invalid', 'payment_gateway' => 'none']));
$client->map = [
    'event' => ['venue_id_c' => 'venue'],
    'seats' => [
        ['id' => 's1', 'name' => 'One', 'seat_status' => 'Available', 'seat_type' => 'Standard'],
        ['id' => 's2', 'name' => 'Two', 'seat_status' => 'Available', 'seat_type' => 'Premium'],
        ['id' => 's3', 'name' => 'Three', 'seat_status' => 'Available', 'seat_type' => 'Standard'],
    ],
    'ticket_types' => [
        ['id' => 'adult', 'seat_type' => 'Standard', 'price' => 999, 'seat_type_prices' => ['Standard' => 10, 'Premium' => 25]],
        ['id' => 'child', 'seat_type' => 'Standard', 'price' => 5],
        ['id' => 'package', 'seat_type' => 'Standard', 'price' => 2, 'available_single' => 0],
    ],
];
$payload = ['event_id' => 'event', 'seat_ids' => ['s1', 's2', 's3'],
    'ticket_type_ids_by_seat' => ['s1' => 'adult', 's2' => 'adult', 's3' => 'child']];
$result = $client->createPendingRegistration($payload);
check($result['total_amount'] === 40.0, 'Per-seat pricing failed.');
check(json_decode($GLOBALS['savedFields']['selected_ticket_type_map'], true) === $payload['ticket_type_ids_by_seat'], 'Ticket assignments not persisted.');
check(json_decode($GLOBALS['savedFields']['selected_ticket_price_map'], true) === ['s1' => 10, 's2' => 25, 's3' => 5], 'Price snapshot incorrect.');
check($GLOBALS['savedFields']['ticket_type_id'] === '', 'Mixed ticket types should not use a single type ID.');

$bad = $payload; $bad['ticket_type_ids_by_seat']['s2'] = 'child'; expectFailure($client, $bad);
$bad = $payload; unset($bad['ticket_type_ids_by_seat']['s1']); $bad['ticket_type_ids_by_seat_type'] = ['Standard' => 'adult']; expectFailure($client, $bad);
$bad = $payload; $bad['ticket_type_ids_by_seat']['s1'] = 'package'; expectFailure($client, $bad);
$bad = $payload; $bad['seat_ids'][] = 's1'; expectFailure($client, $bad);
$bad = $payload; $bad['seat_ids'][] = 'other'; expectFailure($client, $bad);
$client->map['ticket_types'][0]['seat_type_prices']['Premium'] = -1;
expectFailure($client, $payload);
$client->map['ticket_types'][0]['seat_type_prices']['Premium'] = 25;
$client->map['ticket_types'][1]['seat_type_prices'] = [];
expectFailure($client, $payload);
unset($client->map['ticket_types'][1]['seat_type_prices']);

$legacy = ['event_id' => 'event', 'seat_ids' => ['s3'], 'ticket_type_ids_by_seat_type' => ['Standard' => 'child']];
check($client->createPendingRegistration($legacy)['total_amount'] === 5.0, 'Legacy selection failed.');
$packageClient = new CheckoutClientFake(new Params(['suitecrm_url' => 'https://example.invalid', 'payment_gateway' => 'stripe']));
$packageClient->map = $client->map;
$packageClient->package = ['name' => 'Package', 'events' => [['event_id' => 'event', 'required' => true]]];
$packagePayload = ['package_id' => 'pkg', 'selected_seats_by_event' => ['event' => ['s1', 's3']],
    'ticket_types_by_event' => ['event' => ['s1' => 'adult', 's3' => 'child']],
    'first_name' => 'A', 'last_name' => 'B', 'email' => 'a@example.invalid'];
$GLOBALS['savedEntries'] = [];
$packageClient->createPendingPackageSubscription($packagePayload);
$registrations = array_values(array_filter($GLOBALS['savedEntries'], fn($entry) => $entry[0] === 'ev_Registrations'));
check(count($registrations) === 1 && json_decode($registrations[0][1]['selected_ticket_type_map'], true) === $packagePayload['ticket_types_by_event']['event'], 'Package did not forward per-seat assignments.');
check((float) $registrations[0][1]['checkout_total'] === 15.0, 'Package price was not calculated from per-seat assignments.');
$legacyPackage = $packagePayload;
$legacyPackage['ticket_types_by_event'] = ['event' => ['Standard' => 'child']];
$GLOBALS['savedEntries'] = [];
$packageClient->createPendingPackageSubscription($legacyPackage);
$registrations = array_values(array_filter($GLOBALS['savedEntries'], fn($entry) => $entry[0] === 'ev_Registrations'));
check(json_decode($registrations[0][1]['selected_ticket_type_map'], true) === ['s1' => 'child', 's3' => 'child'], 'Legacy package seat-type mapping failed.');
foreach ([
    ['s1' => 'adult', 'Standard' => 'child'],
    ['Standard' => 'child'],
    ['unknown-seat' => 'adult', 'Standard' => 'child'],
] as $index => $partialMap) {
    $invalidPackage = $packagePayload;
    $invalidPackage['ticket_types_by_event']['event'] = $partialMap;
    if ($index === 1) $invalidPackage['ticket_types_by_event_format'] = 'per_seat';
    try {
        $packageClient->createPendingPackageSubscription($invalidPackage);
        throw new LogicException('Incomplete per-seat package mapping was accepted.');
    } catch (RuntimeException $expected) {
        check(strpos($expected->getMessage(), 'No active ticket type') !== false, 'Unexpected package validation failure.');
    }
}
$client->map['event']['venue_id_c'] = '';
$ga = ['event_id' => 'event', 'ga_quantity' => 2, 'ticket_type_ids_by_seat' => ['GA-1' => 'adult', 'GA-2' => 'child']];
check($client->createPendingRegistration($ga)['total_amount'] === 15.0, 'Mixed general admission pricing failed.');
check(json_decode($GLOBALS['savedFields']['selected_ticket_type_map'], true) === $ga['ticket_type_ids_by_seat'], 'GA assignments not persisted.');
$packageClient->map = $client->map;
$packageClient->package['events'][0]['general_admission'] = true;
$gaPackage = ['package_id' => 'pkg', 'selected_seats_by_event' => [], 'ga_quantities_by_event' => ['event' => 2],
    'ticket_types_by_event' => ['event' => $ga['ticket_type_ids_by_seat']],
    'first_name' => 'A', 'last_name' => 'B', 'email' => 'a@example.invalid'];
$GLOBALS['savedEntries'] = [];
$packageClient->createPendingPackageSubscription($gaPackage);
$registrations = array_values(array_filter($GLOBALS['savedEntries'], fn($entry) => $entry[0] === 'ev_Registrations'));
check(count($registrations) === 1 && json_decode($registrations[0][1]['selected_ticket_type_map'], true) === $ga['ticket_type_ids_by_seat']
    && (float) $registrations[0][1]['checkout_total'] === 15.0, 'Package GA assignments or prices incorrect.');
$ga['ga_quantity'] = 10001; expectFailure($client, $ga);
echo "WordPress ticket checkout tests passed\n";
