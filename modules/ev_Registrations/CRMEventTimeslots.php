<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'modules/ev_PackageSubscriptions/CRMEventTime.php';

class CRMEventTimeslots
{
    private const INACTIVE = array('Cancelled', 'Failed', 'Returned', 'Exchanged');

    public static function isEnabled($event): bool
    {
        return !empty($event->timeslot_enabled_c);
    }

    public static function timezone(): DateTimeZone
    {
        $admin = BeanFactory::getBean('Administration');
        if (!$admin || $admin->retrieveSettings('crmevent') === null) {
            throw new RuntimeException('Unable to load the CRMEvent timeslot timezone.');
        }
        $name = $admin->settings['crmevent_timeslot_timezone'] ?? date_default_timezone_get();
        if (!is_string($name) || !in_array($name, timezone_identifiers_list(DateTimeZone::ALL_WITH_BC), true)) {
            throw new RuntimeException('Invalid CRMEvent timeslot timezone.');
        }
        return new DateTimeZone($name);
    }

    public static function display(string $start): string
    {
        if ($start === '') {
            return '';
        }
        return self::databaseDate($start, new DateTimeZone('UTC'))
            ->setTimezone(self::timezone())
            ->format('Y-m-d g:i A T');
    }

    private static function eventDates($event, DateTimeZone $local): array
    {
        $db = DBManagerFactory::getInstance();
        $eventId = (string) ($event->id ?? '');
        if ($eventId === '') {
            throw new RuntimeException('Unable to load timeslots without an event.');
        }
        $id = $db->quote($eventId);
        $result = $db->query("SELECT date_start, date_end FROM fp_events WHERE id = '{$id}' AND deleted = 0");
        $row = $result ? $db->fetchByAssoc($result) : null;
        if (!$row || empty($row['date_start'])) {
            throw new RuntimeException('Unable to load the event dates for timeslots.');
        }
        $utc = new DateTimeZone('UTC');
        $first = self::databaseDate((string) $row['date_start'], $utc)->setTimezone($local)->setTime(0, 0);
        $last = self::databaseDate((string) ($row['date_end'] ?: $row['date_start']), $utc)->setTimezone($local)->setTime(0, 0);
        if ($last < $first) {
            throw new RuntimeException('The event end date is before its start date.');
        }
        return array($first, $last);
    }

    public static function slots($event, ?DateTimeImmutable $availableAt = null, ?DateTimeImmutable $day = null): array
    {
        if (!self::isEnabled($event)) {
            return array();
        }
        $local = self::timezone();
        list($first, $last) = self::eventDates($event, $local);
        if ($day !== null) {
            $day = $day->setTimezone($local)->setTime(0, 0);
            if ($day < $first || $day > $last) {
                return array();
            }
            $first = $last = $day;
        }
        $capacity = filter_var($event->timeslot_capacity_c ?? null, FILTER_VALIDATE_INT);
        $interval = filter_var($event->timeslot_interval_c ?? null, FILTER_VALIDATE_INT);
        $start = self::seconds((string) ($event->fetched_row['timeslot_start_c'] ?? $event->timeslot_start_c ?? ''));
        $end = self::seconds((string) ($event->fetched_row['timeslot_end_c'] ?? $event->timeslot_end_c ?? ''), true);
        $invalid = array();
        if ($capacity === false || $capacity < 1) {
            $invalid[] = 'capacity per timeslot must be a positive whole number';
        }
        if ($interval === false || $interval < 1) {
            $invalid[] = 'timeslot interval must be a positive whole number of minutes';
        }
        if ($start === null || $end === null) {
            $invalid[] = 'daily start and end times must be valid';
        } elseif ($start >= $end) {
            $invalid[] = 'daily end time must be after the start time (midnight ends the day)';
        }
        if ($invalid) {
            throw new RuntimeException('Invalid event timeslot configuration: ' . implode('; ', $invalid) . '.');
        }

        $utc = new DateTimeZone('UTC');
        $db = DBManagerFactory::getInstance();
        $id = $db->quote((string) $event->id);
        $booked = array();
        $result = $db->query("SELECT timeslot_start, COALESCE(SUM(quantity), 0) AS booked
            FROM ev_registrations WHERE event_id = '{$id}' AND deleted = 0
              AND COALESCE(registration_status, '') NOT IN ('Cancelled', 'Failed', 'Returned', 'Exchanged')
              AND timeslot_start IS NOT NULL GROUP BY timeslot_start");
        if (!$result) {
            throw new RuntimeException('Unable to load timeslot availability.');
        }
        while ($row = $db->fetchByAssoc($result)) {
            $booked[(string) $row['timeslot_start']] = (int) $row['booked'];
        }

        $slots = array();
        for ($day = $first; $day <= $last; $day = $day->modify('+1 day')) {
            for ($second = $start; $second < $end; $second += $interval * 60) {
                $text = $day->format('Y-m-d') . sprintf(' %02d:%02d:%02d', intdiv($second, 3600), intdiv($second % 3600, 60), $second % 60);
                $slot = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $text, $local);
                if (!$slot || $slot->format('Y-m-d H:i:s') !== $text) {
                    continue;
                }
                $key = $slot->setTimezone($utc)->format('Y-m-d H:i:s');
                $remaining = max(0, $capacity - ($booked[$key] ?? 0));
                if ($availableAt !== null) {
                    $endSecond = min($second + $interval * 60, $end);
                    $slotEnd = $day->setTime(intdiv($endSecond, 3600), intdiv($endSecond % 3600, 60), $endSecond % 60);
                    if ($remaining === 0 || $slotEnd <= $availableAt) {
                        continue;
                    }
                }
                $slots[] = array(
                    'start' => $key,
                    'label' => $slot->format($second % 60 ? 'Y-m-d g:i:s A T' : 'Y-m-d g:i A T'),
                    'remaining' => $remaining,
                );
            }
        }
        return $slots;
    }

    public static function beginSave($registration): ?string
    {
        $eventId = (string) ($registration->event_id ?? '');
        if ($eventId === '') {
            return null;
        }
        $event = BeanFactory::getBean('FP_events', $eventId);
        if (!$event || empty($event->id)) {
            throw new RuntimeException('Unable to load the registration event.');
        }
        if (!self::isEnabled($event)) {
            return null;
        }
        $db = DBManagerFactory::getInstance();
        $lock = 'crmevent-' . sha1($eventId);
        $result = $db->query("SELECT GET_LOCK('" . $db->quote($lock) . "', 10) AS acquired");
        $row = $result ? $db->fetchByAssoc($result) : null;
        if (!$row || (int) $row['acquired'] !== 1) {
            throw new RuntimeException('Unable to lock timeslot availability. Please try again.');
        }
        try {
            self::validateRegistration($registration, $event, $db);
        } catch (Throwable $e) {
            self::endSave($lock);
            throw $e;
        }
        return $lock;
    }

    public static function endSave(?string $lock): void
    {
        if ($lock === null) {
            return;
        }
        $db = DBManagerFactory::getInstance();
        $result = $db->query("SELECT RELEASE_LOCK('" . $db->quote($lock) . "') AS released");
        $row = $result ? $db->fetchByAssoc($result) : null;
        if (!$row || (int) $row['released'] !== 1) {
            throw new RuntimeException('Unable to release the timeslot availability lock.');
        }
    }

    private static function validateRegistration($registration, $event, $db): void
    {
        $eventId = (string) $event->id;
        $previous = null;
        if (!empty($registration->id) && empty($registration->new_with_id)) {
            $id = $db->quote((string) $registration->id);
            $result = $db->query("SELECT event_id, timeslot_start, quantity, registration_status
                FROM ev_registrations WHERE id = '{$id}' AND deleted = 0");
            if (!$result) {
                throw new RuntimeException('Unable to load the existing registration.');
            }
            $previous = $db->fetchByAssoc($result) ?: null;
        }
        $active = !in_array((string) ($registration->registration_status ?? 'Confirmed'), self::INACTIVE, true);
        if (!$active) {
            return;
        }
        $quantity = filter_var($registration->quantity ?? null, FILTER_VALIDATE_INT);
        if ($quantity === false || $quantity < 1) {
            throw new RuntimeException('Enter a positive number of tickets.');
        }
        $slot = trim((string) ($registration->timeslot_start ?? ''));
        $previousActive = $previous && !in_array((string) $previous['registration_status'], self::INACTIVE, true);
        $sameSlot = $previousActive && (string) $previous['event_id'] === $eventId
            && (string) ($previous['timeslot_start'] ?? '') === $slot;
        if ($slot === '') {
            if ($sameSlot && $quantity <= (int) $previous['quantity']) {
                return;
            }
            throw new RuntimeException('Select a timeslot for this event.');
        }
        $escapedEventId = $db->quote($eventId);
        $result = $db->query("SELECT id FROM ev_event_seats WHERE event_id = '{$escapedEventId}' AND deleted = 0 LIMIT 1");
        if (!$result) {
            throw new RuntimeException('Unable to check whether this event has assigned seating.');
        }
        $rawSeats = trim(html_entity_decode((string) ($registration->selected_seat_ids ?? ''), ENT_QUOTES, 'UTF-8'));
        $seats = $rawSeats === '' ? array() : json_decode($rawSeats, true);
        if ($db->fetchByAssoc($result) || !is_array($seats) || !empty($seats)) {
            throw new RuntimeException('Timeslots are available only for general admission events.');
        }
        if ($sameSlot && $quantity <= (int) $previous['quantity']) {
            return;
        }
        foreach (self::slots($event) as $candidate) {
            if ($candidate['start'] !== $slot) {
                continue;
            }
            $available = $candidate['remaining'] + ($sameSlot ? (int) $previous['quantity'] : 0);
            if ($quantity > $available) {
                throw new RuntimeException('Not enough tickets remain for the selected timeslot.');
            }
            return;
        }
        throw new RuntimeException('The selected timeslot is not available for this event.');
    }

    private static function seconds(string $time, bool $end = false): ?int
    {
        $parsed = CRMEventTime::parse($time, $end);
        return $parsed['seconds'] ?? null;
    }

    private static function databaseDate(string $value, DateTimeZone $timezone): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, $timezone);
        if (!$date || $date->format('Y-m-d H:i:s') !== $value) {
            throw new RuntimeException('Invalid event date for timeslots.');
        }
        return $date;
    }
}
