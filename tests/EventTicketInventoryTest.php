<?php

define('sugarEntry', true);
require __DIR__ . '/../modules/ev_EventTicketTypes/CRMEventTicketInventory.php';

class EventTicketInventoryTestDb
{
    public $registrations = [];
    public $limits = [];
    public $locked = [];
    public function quote($value) { return addslashes($value); }
    public function query($sql)
    {
        if (strpos($sql, 'GET_LOCK') !== false) {
            preg_match("/GET_LOCK\\('([^']+)'/", $sql, $match);
            $available = !isset($this->locked[$match[1]]);
            if ($available) $this->locked[$match[1]] = true;
            return (object) ['rows' => [['acquired' => (int) $available]]];
        }
        if (strpos($sql, 'RELEASE_LOCK') !== false) {
            preg_match("/RELEASE_LOCK\\('([^']+)'/", $sql, $match);
            unset($this->locked[$match[1]]);
            return (object) ['rows' => [['released' => 1]]];
        }
        if (strpos($sql, 'SELECT event_id, ticket_type_id') !== false) {
            preg_match("/WHERE id = '([^']+)'/", $sql, $match);
            return (object) ['rows' => array_values(array_filter($this->registrations, static function ($row) use ($match) {
                return $row['id'] === $match[1];
            }))];
        }
        if (strpos($sql, 'FROM ev_registrations') !== false) {
            preg_match("/event_id = '([^']+)'/", $sql, $event);
            preg_match("/id <> '([^']*)'/", $sql, $excluded);
            return (object) ['rows' => array_values(array_filter($this->registrations, static function ($row) use ($event, $excluded) {
                return $row['event_id'] === $event[1] && $row['id'] !== $excluded[1];
            }))];
        }
        if (strpos($sql, 'FROM ev_event_ticket_types') !== false) {
            preg_match("/event_id = '([^']+)'/", $sql, $event);
            return (object) ['rows' => $this->limits[$event[1]] ?? []];
        }
        throw new RuntimeException('Unexpected SQL: ' . $sql);
    }
    public function fetchByAssoc($result) { return array_shift($result->rows) ?: false; }
}
class DBManagerFactory
{
    public static $db;
    public static function getInstance() { return self::$db; }
}

$db = DBManagerFactory::$db = new EventTicketInventoryTestDb();
$db->limits = [
    'event-1' => [['ticket_type_id' => 'type-1', 'quantity_available' => 3]],
    'event-2' => [['ticket_type_id' => 'type-1', 'quantity_available' => 0]],
];
$db->registrations = [[
    'id' => 'old', 'event_id' => 'event-1', 'ticket_type_id' => 'type-1',
    'quantity' => 2, 'registration_status' => 'Pending', 'selected_seat_ids' => '[]',
    'selected_ticket_type_map' => '{}',
]];
$registration = (object) [
    'event_id' => 'event-1', 'ticket_type_id' => 'type-1', 'quantity' => 1,
    'registration_status' => 'Confirmed', 'selected_seat_ids' => '[]',
    'selected_ticket_type_map' => '{}',
];
CRMEventTicketInventory::validate($registration);
$registration->quantity = 2;
try {
    CRMEventTicketInventory::validate($registration);
    throw new RuntimeException('Oversold event inventory.');
} catch (RuntimeException $e) {
    if ($e->getMessage() !== 'Not enough tickets remain for the selected ticket type.') throw $e;
}
$registration->event_id = 'event-2';
$registration->quantity = 100;
CRMEventTicketInventory::validate($registration);
$registration->event_id = 'event-1';
$registration->id = 'old';
$registration->quantity = 2;
CRMEventTicketInventory::validate($registration);
$db->limits['event-1'][0]['quantity_available'] = 1;
CRMEventTicketInventory::validate($registration);
$registration->quantity = 3;
try {
    CRMEventTicketInventory::validate($registration);
    throw new RuntimeException('An over-limit registration was increased.');
} catch (RuntimeException $e) {
    if ($e->getMessage() !== 'Not enough tickets remain for the selected ticket type.') throw $e;
}
$registration->quantity = 2;
$registration->selected_seat_ids = '["seat-1","seat-2"]';
$registration->selected_ticket_type_map = '{"seat-1":"type-1","seat-2":"type-2"}';
if (CRMEventTicketInventory::counts($registration) !== ['type-1' => 1, 'type-2' => 1]) {
    throw new RuntimeException('Seat ticket types were not counted independently.');
}
$registration->ticket_type_id = '';
$registration->quantity = 3;
$registration->selected_seat_ids = '[]';
$registration->selected_ticket_type_map = '{"GA-1":"type-1","GA-3":"type-1","GA-4":"type-2"}';
if (CRMEventTicketInventory::counts($registration) !== ['type-1' => 2, 'type-2' => 1]) {
    throw new RuntimeException('Mixed general admission ticket types were not counted independently.');
}
$db->limits['event-2'] = [
    ['ticket_type_id' => 'type-1', 'quantity_available' => 2],
    ['ticket_type_id' => 'type-2', 'quantity_available' => 1],
];
$registration->event_id = 'event-2';
CRMEventTicketInventory::validate($registration);
$db->limits['event-2'][1]['quantity_available'] = 1;
$db->registrations[] = [
    'id' => 'other', 'event_id' => 'event-2', 'ticket_type_id' => 'type-2',
    'quantity' => 1, 'registration_status' => 'Confirmed', 'selected_seat_ids' => '[]',
    'selected_ticket_type_map' => '{}',
];
try {
    CRMEventTicketInventory::validate($registration);
    throw new RuntimeException('Oversold a mixed general admission ticket type.');
} catch (RuntimeException $e) {
    if ($e->getMessage() !== 'Not enough tickets remain for the selected ticket type.') throw $e;
}
array_pop($db->registrations);
$registration->quantity = 2;
try {
    CRMEventTicketInventory::counts($registration);
    throw new RuntimeException('Accepted a general admission map with an incorrect ticket count.');
} catch (RuntimeException $e) {
    if ($e->getMessage() !== 'Select a ticket type for the registration.') throw $e;
}
$registration->quantity = 1;
$registration->selected_ticket_type_map = '{"seat-1":"type-1"}';
try {
    CRMEventTicketInventory::counts($registration);
    throw new RuntimeException('Accepted an invalid general admission ticket identifier.');
} catch (RuntimeException $e) {
    if ($e->getMessage() !== 'Select a ticket type for each general admission ticket.') throw $e;
}
$locks = CRMEventTicketInventory::acquire(['event-2', 'event-1', 'event-1']);
if (count($locks) !== 2) throw new RuntimeException('Event locks were not deduplicated.');
try {
    CRMEventTicketInventory::acquire(['event-1']);
    throw new RuntimeException('A concurrent inventory lock was acquired.');
} catch (RuntimeException $e) {
    if ($e->getMessage() !== 'Unable to lock ticket inventory. Please try again.') throw $e;
}
CRMEventTicketInventory::release($locks);
$registration->registration_status = 'Cancelled';
if (CRMEventTicketInventory::counts($registration) !== []) {
    throw new RuntimeException('Cancelled registrations must not consume inventory.');
}
$db->limits['event-1'][0]['quantity_available'] = 2;
$db->registrations[0]['contact_id'] = 'contact-1';
$db->registrations[0]['selected_ticket_type_map'] = '{"GA-1":"type-1","GA-2":"type-1"}';
$exchange = (object) [
    'event_id' => 'event-1', 'contact_id' => 'contact-1', 'ticket_type_id' => 'type-1',
    'quantity' => 1, 'registration_status' => 'Pending', 'selected_seat_ids' => '[]',
    'selected_ticket_type_map' => '{"GA-1":"type-1"}',
    'ticket_action_data' => '{"type":"exchange","source_registration_id":"old","source_seat_id":"GA-1","target_event_id":"event-1","target_ticket_type_id":"type-1"}',
];
CRMEventTicketInventory::validate($exchange);
$db->registrations[] = (array) $exchange + ['id' => 'exchange-1'];
try {
    CRMEventTicketInventory::validate($exchange);
    throw new RuntimeException('A source ticket was exchanged twice.');
} catch (RuntimeException $e) {
    if ($e->getMessage() !== 'This ticket already has an active exchange.') throw $e;
}
$db->registrations = [[
    'id' => 'self', 'event_id' => 'event-1', 'contact_id' => 'contact-1',
    'ticket_type_id' => 'type-1', 'quantity' => 1, 'registration_status' => 'Confirmed',
    'selected_seat_ids' => '[]', 'selected_ticket_type_map' => '{"GA-1":"type-1"}',
    'ticket_action_data' => '{"type":"exchange","source_registration_id":"self","source_seat_id":"GA-1","target_event_id":"event-1","target_ticket_type_id":"type-1"}',
]];
try {
    CRMEventTicketInventory::totals('event-1');
    throw new RuntimeException('An exchange credited its own ticket.');
} catch (RuntimeException $e) {
    if ($e->getMessage() !== 'An exchange cannot refer to its own registration.') throw $e;
}
echo "Event ticket inventory tests passed.\n";
