<?php

define('sugarEntry', true);
date_default_timezone_set('America/New_York');

class TimeslotTestDb
{
    public $registrations = [];
    public $locked = false;
    public $inventoryLocked = false;
    public $eventDates = ['date_start' => '2026-07-01 13:00:00', 'date_end' => '2026-07-02 21:00:00'];
    public $hasSeats = false;

    public function quote($value) { return addslashes($value); }
    public function query($sql)
    {
        if (strpos($sql, 'GET_LOCK') !== false) {
            if (strpos($sql, 'crmevent-inv-') !== false) {
                if ($this->inventoryLocked) return (object) ['rows' => [['acquired' => 0]]];
                $this->inventoryLocked = true;
                return (object) ['rows' => [['acquired' => 1]]];
            }
            if ($this->locked) {
                return (object) ['rows' => [['acquired' => 0]]];
            }
            $this->locked = true;
            return (object) ['rows' => [['acquired' => 1]]];
        }
        if (strpos($sql, 'RELEASE_LOCK') !== false) {
            if (strpos($sql, 'crmevent-inv-') !== false) {
                $this->inventoryLocked = false;
                return (object) ['rows' => [['released' => 1]]];
            }
            $this->locked = false;
            return (object) ['rows' => [['released' => 1]]];
        }
        if (strpos($sql, 'SELECT date_start') !== false) {
            return (object) ['rows' => [$this->eventDates]];
        }
        if (strpos($sql, 'SELECT event_id, timeslot_start') !== false) {
            preg_match("/WHERE id = '([^']+)'/", $sql, $match);
            return (object) ['rows' => isset($this->registrations[$match[1]]) ? [$this->registrations[$match[1]]] : []];
        }
        if (strpos($sql, 'SELECT event_id, ticket_type_id') !== false) {
            preg_match("/WHERE id = '([^']+)'/", $sql, $match);
            $row = $this->registrations[$match[1]] ?? null;
            if ($row) $row += ['ticket_type_id' => 'type-1', 'selected_seat_ids' => '[]', 'selected_ticket_type_map' => '{}'];
            return (object) ['rows' => $row ? [$row] : []];
        }
        if (strpos($sql, 'FROM ev_event_ticket_types') !== false) {
            return (object) ['rows' => [['id' => 'link-1', 'ticket_type_id' => 'type-1', 'quantity_available' => 0]]];
        }
        if (strpos($sql, 'SELECT id, event_id, contact_id') !== false) {
            $rows = [];
            foreach ($this->registrations as $row) {
                $row += ['ticket_type_id' => 'type-1', 'selected_seat_ids' => '[]', 'selected_ticket_type_map' => '{}'];
                $rows[] = $row;
            }
            return (object) ['rows' => $rows];
        }
        if (strpos($sql, 'UPDATE ev_event_ticket_types') !== false) {
            return true;
        }
        if (strpos($sql, 'SELECT id FROM ev_event_seats') !== false) {
            return (object) ['rows' => $this->hasSeats ? [['id' => 'seat-1']] : []];
        }
        if (strpos($sql, 'SELECT timeslot_start, COALESCE') !== false) {
            $totals = [];
            foreach ($this->registrations as $row) {
                if ($row['event_id'] !== 'event-1' || empty($row['timeslot_start'])
                    || in_array($row['registration_status'], ['Cancelled', 'Failed', 'Returned', 'Exchanged'], true)) {
                    continue;
                }
                $slot = $row['timeslot_start'];
                $totals[$slot] = ($totals[$slot] ?? 0) + $row['quantity'];
            }
            $rows = [];
            foreach ($totals as $slot => $total) {
                $rows[] = ['timeslot_start' => $slot, 'booked' => $total];
            }
            return (object) ['rows' => $rows];
        }
        throw new RuntimeException('Unexpected SQL: ' . $sql);
    }

    public function fetchByAssoc($result)
    {
        return array_shift($result->rows) ?: false;
    }
}

class DBManagerFactory
{
    public static $db;
    public static function getInstance() { return self::$db; }
}

class BeanFactory
{
    public static $event;
    public static function getBean($module, $id = null) {
        if ($module === 'Administration') {
            return new class {
                public $settings = ['crmevent_timeslot_timezone' => 'America/New_York'];
                public function retrieveSettings($category) { return $this; }
            };
        }
        return self::$event;
    }
}

DBManagerFactory::$db = new TimeslotTestDb();
BeanFactory::$event = (object) [
    'id' => 'event-1', 'timeslot_enabled_c' => 1,
    'timeslot_start_c' => '09:00', 'timeslot_end_c' => '10:00',
    'timeslot_interval_c' => 15, 'timeslot_capacity_c' => 25,
];
require __DIR__ . '/../modules/ev_Registrations/CRMEventTimeslots.php';

$slots = CRMEventTimeslots::slots(BeanFactory::$event);
if (count($slots) !== 8 || $slots[0]['start'] !== '2026-07-01 13:00:00'
    || $slots[4]['start'] !== '2026-07-02 13:00:00' || $slots[0]['remaining'] !== 25) {
    throw new RuntimeException('Daily slots were not generated correctly in the system timezone.');
}
BeanFactory::$event->timeslot_start_c = '9:00 AM';
BeanFactory::$event->timeslot_end_c = '10:00 AM';
if (CRMEventTimeslots::slots(BeanFactory::$event) !== $slots) {
    throw new RuntimeException('Saved AM/PM times should generate the same slots as 24-hour times.');
}
BeanFactory::$event->timeslot_start_c = '09:00';
BeanFactory::$event->timeslot_end_c = '10:00';

$timezone = new DateTimeZone('America/New_York');
$originalDates = DBManagerFactory::$db->eventDates;
DBManagerFactory::$db->eventDates = ['date_start' => '2026-12-15 13:00:00', 'date_end' => '2027-02-15 22:00:00'];
date_default_timezone_set('UTC');
BeanFactory::$event->timeslot_start_c = '08:00';
BeanFactory::$event->timeslot_end_c = '17:00';
$afternoon = CRMEventTimeslots::slots(
    BeanFactory::$event,
    new DateTimeImmutable('2026-12-15 13:02:00', $timezone),
    new DateTimeImmutable('2026-12-15', $timezone)
);
if (count($afternoon) !== 16 || $afternoon[0]['start'] !== '2026-12-15 18:00:00'
    || end($afternoon)['start'] !== '2026-12-15 21:45:00') {
    throw new RuntimeException('Eastern afternoon slots disappeared when the PHP server timezone was UTC.');
}
date_default_timezone_set('America/New_York');
DBManagerFactory::$db->eventDates = $originalDates;
BeanFactory::$event->timeslot_start_c = '09:00';
BeanFactory::$event->timeslot_end_c = '10:00';
$ongoing = CRMEventTimeslots::slots(BeanFactory::$event, new DateTimeImmutable('2026-07-01 09:14:59', $timezone));
$ended = CRMEventTimeslots::slots(BeanFactory::$event, new DateTimeImmutable('2026-07-01 09:15:00', $timezone));
if ($ongoing[0]['start'] !== '2026-07-01 13:00:00'
    || $ended[0]['start'] !== '2026-07-01 13:15:00') {
    throw new RuntimeException('Timeslots must remain available until their end time.');
}
BeanFactory::$event->timeslot_end_c = '09:10';
if (count(CRMEventTimeslots::slots(BeanFactory::$event, new DateTimeImmutable('2026-07-01 09:10:00', $timezone))) !== 1) {
    throw new RuntimeException('The last slot must end at the configured daily end time.');
}
BeanFactory::$event->timeslot_end_c = '10:00';

$formattedEvent = clone BeanFactory::$event;
$formattedEvent->timeslot_start_c = '09:00AM';
$formattedEvent->timeslot_end_c = '';
$formattedEvent->fetched_row = ['timeslot_start_c' => '09:00:00', 'timeslot_end_c' => '00:00:00'];
$midnightSlots = CRMEventTimeslots::slots($formattedEvent);
if (count($midnightSlots) !== 120 || end($midnightSlots)['start'] !== '2026-07-03 03:45:00') {
    throw new RuntimeException('Stored midnight and local times were not used for timeslot generation.');
}

$registration = (object) [
    'event_id' => 'event-1', 'timeslot_start' => $slots[0]['start'],
    'quantity' => 20, 'registration_status' => 'Pending', 'selected_seat_ids' => '[]',
];
$lock = CRMEventTimeslots::beginSave($registration);
DBManagerFactory::$db->registrations['reg-1'] = (array) $registration;
CRMEventTimeslots::endSave($lock);
$slots = CRMEventTimeslots::slots(BeanFactory::$event);
if ($slots[0]['remaining'] !== 5 || $slots[1]['remaining'] !== 25) {
    throw new RuntimeException('Pending tickets did not consume the correct timeslot capacity.');
}

$registration->quantity = 6;
try {
    CRMEventTimeslots::beginSave($registration);
    throw new RuntimeException('An over-capacity registration was accepted.');
} catch (RuntimeException $e) {
    if ($e->getMessage() !== 'Not enough tickets remain for the selected timeslot.') {
        throw $e;
    }
}
if (DBManagerFactory::$db->locked) {
    throw new RuntimeException('The availability lock was not released after rejection.');
}

DBManagerFactory::$db->locked = true;
try {
    CRMEventTimeslots::beginSave($registration);
    throw new RuntimeException('A registration was accepted while the event was locked.');
} catch (RuntimeException $e) {
    if ($e->getMessage() !== 'Unable to lock timeslot availability. Please try again.') {
        throw $e;
    }
}
DBManagerFactory::$db->locked = false;

$registration->id = 'reg-1';
$registration->quantity = 20;
$lock = CRMEventTimeslots::beginSave($registration);
CRMEventTimeslots::endSave($lock);
DBManagerFactory::$db->hasSeats = true;
try {
    CRMEventTimeslots::beginSave($registration);
    throw new RuntimeException('An assigned-seat event was accepted as timed GA.');
} catch (RuntimeException $e) {
    if ($e->getMessage() !== 'Timeslots are available only for general admission events.') {
        throw $e;
    }
}
DBManagerFactory::$db->hasSeats = false;
DBManagerFactory::$db->registrations['reg-1']['registration_status'] = 'Cancelled';
if (CRMEventTimeslots::slots(BeanFactory::$event)[0]['remaining'] !== 25) {
    throw new RuntimeException('Cancelled registrations must release capacity.');
}
$registration->id = '';
$registration->timeslot_start = '';
try {
    CRMEventTimeslots::beginSave($registration);
    throw new RuntimeException('A new timed registration without a slot was accepted.');
} catch (RuntimeException $e) {
    if ($e->getMessage() !== 'Select a timeslot for this event.') {
        throw $e;
    }
}
DBManagerFactory::$db->registrations['legacy'] = [
    'event_id' => 'event-1', 'timeslot_start' => null, 'quantity' => 2, 'registration_status' => 'Confirmed',
];
$registration->id = 'legacy';
$registration->quantity = 2;
$lock = CRMEventTimeslots::beginSave($registration);
CRMEventTimeslots::endSave($lock);

class Basic
{
    public static $fail = false;
    public function save($check_notify = false)
    {
        if (self::$fail) {
            throw new RuntimeException('Simulated save failure.');
        }
        $this->id = 'saved';
        DBManagerFactory::$db->registrations[$this->id] = [
            'event_id' => $this->event_id, 'timeslot_start' => $this->timeslot_start,
            'quantity' => $this->quantity, 'registration_status' => $this->registration_status,
        ];
        return $this->id;
    }
}
class VardefManager
{
    public static function createVardef($module, $object, $templates) {}
}
require __DIR__ . '/../modules/ev_Registrations/vardefs.php';
if ($dictionary['ev_Registrations']['fields']['timeslot_start']['type'] !== 'varchar'
    || $dictionary['ev_Registrations']['fields']['timeslot_start']['dbType'] !== 'datetime') {
    throw new RuntimeException('Slot values must remain UTC on bean retrieval and use a datetime database column.');
}
require __DIR__ . '/../modules/ev_Registrations/ev_Registrations.php';
$bean = new ev_Registrations();
$bean->event_id = 'event-1';
$bean->timeslot_start = $slots[1]['start'];
$bean->quantity = 25;
$bean->ticket_type_id = 'type-1';
$bean->registration_status = 'Pending';
$bean->selected_seat_ids = '[]';
if ($bean->save() !== 'saved' || DBManagerFactory::$db->locked) {
    throw new RuntimeException('Saving a registration did not release its capacity lock.');
}
$bean->id = '';
$bean->quantity = 1;
try {
    $bean->save();
    throw new RuntimeException('The bean saved an over-capacity registration.');
} catch (RuntimeException $e) {
    if ($e->getMessage() !== 'Not enough tickets remain for the selected timeslot.') {
        throw $e;
    }
}
$bean->timeslot_start = $slots[2]['start'];
Basic::$fail = true;
try {
    $bean->save();
    throw new RuntimeException('The simulated save should fail.');
} catch (RuntimeException $e) {
    if ($e->getMessage() !== 'Simulated save failure.') {
        throw $e;
    }
}
if (DBManagerFactory::$db->locked || DBManagerFactory::$db->inventoryLocked) {
    throw new RuntimeException('A failed bean save left the capacity lock held.');
}

DBManagerFactory::$db->eventDates = ['date_start' => '2026-03-08 05:00:00', 'date_end' => '2026-03-08 12:00:00'];
BeanFactory::$event->timeslot_start_c = '01:30';
BeanFactory::$event->timeslot_end_c = '03:30';
BeanFactory::$event->timeslot_interval_c = 30;
$dstSlots = CRMEventTimeslots::slots(BeanFactory::$event);
if (array_column($dstSlots, 'start') !== ['2026-03-08 06:30:00', '2026-03-08 07:00:00']) {
    throw new RuntimeException('Nonexistent daylight-saving times were not skipped.');
}
BeanFactory::$event->timeslot_start_c = '23:30';
BeanFactory::$event->timeslot_end_c = '24:00';
$lateSlots = CRMEventTimeslots::slots(BeanFactory::$event);
if (count($lateSlots) !== 1 || $lateSlots[0]['start'] !== '2026-03-09 03:30:00') {
    throw new RuntimeException('A midnight end time did not include the last slot of the day.');
}
BeanFactory::$event->timeslot_end_c = '00:00';
if (CRMEventTimeslots::slots(BeanFactory::$event) !== $lateSlots) {
    throw new RuntimeException('Midnight must preserve existing end-of-day timeslots.');
}

echo "Timeslot capacity tests passed\n";
