<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class CRMEventTicketInventory
{
    private const INACTIVE = ['Cancelled', 'Failed', 'Returned', 'Exchanged'];

    public static function exchangeSource($registration): ?array
    {
        $raw = html_entity_decode((string) ($registration->ticket_action_data ?? ''), ENT_QUOTES, 'UTF-8');
        $action = $raw === '' ? null : json_decode($raw, true);
        if (!is_array($action) || ($action['type'] ?? '') !== 'exchange') {
            return null;
        }
        $id = $action['source_registration_id'] ?? '';
        $seat = $action['source_seat_id'] ?? '';
        if (!is_string($id) || !preg_match('/\A[a-zA-Z0-9-]{1,36}\z/D', $id)
            || !is_string($seat) || !preg_match('/\A[a-zA-Z0-9-]{1,36}\z/D', $seat)) {
            throw new RuntimeException('Invalid source ticket for exchange.');
        }
        $db = DBManagerFactory::getInstance();
        $escaped = $db->quote($id);
        $result = $db->query("SELECT event_id FROM ev_registrations WHERE id = '{$escaped}' AND deleted = 0");
        $row = $result ? $db->fetchByAssoc($result) : null;
        if (!$row || empty($row['event_id'])) {
            throw new RuntimeException('The source ticket is unavailable.');
        }
        return ['id' => $id, 'seat' => $seat, 'event_id' => (string) $row['event_id']];
    }

    public static function validateExchangeSource($registration, array $source): void
    {
        $db = DBManagerFactory::getInstance();
        $id = $db->quote($source['id']);
        $result = $db->query("SELECT r.*, e.date_start AS event_start FROM ev_registrations r
            LEFT JOIN fp_events e ON e.id = r.event_id AND e.deleted = 0
            WHERE r.id = '{$id}' AND r.deleted = 0");
        $row = $result ? $db->fetchByAssoc($result) : null;
        if (!$row || (string) $row['event_id'] !== $source['event_id']) {
            throw new RuntimeException('The source ticket changed. Reload and try again.');
        }
        $sourceContact = (string) (($row['purchased_by_contact_id'] ?? '') ?: ($row['contact_id'] ?? ''));
        $targetContact = (string) (($registration->purchased_by_contact_id ?? '') ?: ($registration->contact_id ?? ''));
        if ($sourceContact === '' || $sourceContact !== $targetContact
            || (string) ($row['package_subscription_id'] ?? '') !== (string) ($registration->package_subscription_id ?? '')) {
            throw new RuntimeException('The exchange source does not match the purchaser or package.');
        }
        require_once 'modules/ev_Registrations/CRMEventStaffReturn.php';
        CRMEventStaffReturn::plan((object) $row, [$source['seat']],
            (string) (($row['timeslot_start'] ?? '') ?: ($row['event_start'] ?? '')), false);
        $result = $db->query("SELECT ticket_action_data FROM ev_registrations WHERE deleted = 0
            AND registration_status NOT IN ('Cancelled','Failed','Returned','Exchanged')
            AND ticket_action_data LIKE '%{$id}%'");
        if (!$result) {
            throw new RuntimeException('Unable to verify exchange claims.');
        }
        while ($claim = $db->fetchByAssoc($result)) {
            $action = json_decode(html_entity_decode((string) $claim['ticket_action_data'], ENT_QUOTES, 'UTF-8'), true);
            if (is_array($action) && ($action['type'] ?? '') === 'exchange'
                && ($action['source_registration_id'] ?? '') === $source['id']
                && ($action['source_seat_id'] ?? '') === $source['seat']) {
                throw new RuntimeException('This ticket already has an active exchange.');
            }
        }
    }

    public static function acquire(array $eventIds): array
    {
        $eventIds = array_values(array_unique(array_filter($eventIds, static function ($id) {
            return is_string($id) && $id !== '';
        })));
        sort($eventIds, SORT_STRING);
        $db = DBManagerFactory::getInstance();
        $locks = [];
        try {
            foreach ($eventIds as $eventId) {
                $lock = 'crmevent-inv-' . sha1($eventId);
                $result = $db->query("SELECT GET_LOCK('" . $db->quote($lock) . "', 10) AS acquired");
                $row = $result ? $db->fetchByAssoc($result) : null;
                if (!$row || (int) $row['acquired'] !== 1) {
                    throw new RuntimeException('Unable to lock ticket inventory. Please try again.');
                }
                $locks[] = $lock;
            }
        } catch (Throwable $e) {
            self::release($locks);
            throw $e;
        }
        return $locks;
    }

    public static function release(array $locks): void
    {
        $db = DBManagerFactory::getInstance();
        foreach (array_reverse($locks) as $lock) {
            $result = $db->query("SELECT RELEASE_LOCK('" . $db->quote($lock) . "') AS released");
            $row = $result ? $db->fetchByAssoc($result) : null;
            if (!$row || (int) $row['released'] !== 1) {
                throw new RuntimeException('Unable to release the ticket inventory lock.');
            }
        }
    }

    public static function counts($registration): array
    {
        if (in_array((string) ($registration->registration_status ?? 'Confirmed'), self::INACTIVE, true)) {
            return [];
        }
        $quantity = filter_var($registration->quantity ?? null, FILTER_VALIDATE_INT);
        if ($quantity === false || $quantity < 1) {
            throw new RuntimeException('Enter a positive number of tickets.');
        }
        $seatJson = html_entity_decode((string) ($registration->selected_seat_ids ?? '[]'), ENT_QUOTES, 'UTF-8');
        $mapJson = html_entity_decode((string) ($registration->selected_ticket_type_map ?? '{}'), ENT_QUOTES, 'UTF-8');
        $seats = trim($seatJson) === '' ? [] : json_decode($seatJson, true);
        $map = trim($mapJson) === '' ? [] : json_decode($mapJson, true);
        if (!is_array($seats) || !is_array($map)) {
            throw new RuntimeException('Invalid registration ticket selections.');
        }
        $fallback = (string) ($registration->ticket_type_id ?? '');
        if (!$seats) {
            if ($fallback !== '') {
                return [$fallback => $quantity];
            }
            if (count($map) !== $quantity) {
                throw new RuntimeException('Select a ticket type for the registration.');
            }
            $counts = [];
            foreach ($map as $seat => $type) {
                if (!preg_match('/^GA-[1-9][0-9]*$/', (string) $seat) || !is_string($type) || $type === '') {
                    throw new RuntimeException('Select a ticket type for each general admission ticket.');
                }
                $counts[$type] = ($counts[$type] ?? 0) + 1;
            }
            return $counts;
        }
        if (count($seats) !== $quantity || count(array_unique($seats)) !== count($seats)) {
            throw new RuntimeException('The ticket quantity must match the selected seats.');
        }
        $counts = [];
        foreach ($seats as $seat) {
            $type = (string) ($map[$seat] ?? $fallback);
            if ($type === '') {
                throw new RuntimeException('Select a ticket type for each seat.');
            }
            $counts[$type] = ($counts[$type] ?? 0) + 1;
        }
        return $counts;
    }

    private static function registrations(string $eventId, string $excludeId = ''): array
    {
        $db = DBManagerFactory::getInstance();
        $event = $db->quote($eventId);
        $exclude = $db->quote($excludeId);
        $result = $db->query("SELECT id, event_id, contact_id, purchased_by_contact_id, ticket_type_id, quantity,
            registration_status, selected_seat_ids, selected_ticket_type_map, ticket_action_data
            FROM ev_registrations WHERE event_id = '{$event}' AND deleted = 0
            AND id <> '{$exclude}'");
        if (!$result) {
            throw new RuntimeException('Unable to load ticket inventory.');
        }
        $rows = [];
        while ($row = $db->fetchByAssoc($result)) {
            $rows[] = (object) $row;
        }
        return $rows;
    }

    private static function aggregate(array $rows): array
    {
        $totals = [];
        $byId = [];
        foreach ($rows as $row) {
            if (!empty($row->id)) {
                $byId[(string) $row->id] = $row;
            }
            foreach (self::counts($row) as $type => $count) {
                $totals[$type] = ($totals[$type] ?? 0) + $count;
            }
        }
        $claimed = [];
        $sources = [];
        foreach ($rows as $replacement) {
            $replacementCounts = self::counts($replacement);
            if (!$replacementCounts) {
                continue;
            }
            $raw = html_entity_decode((string) ($replacement->ticket_action_data ?? ''), ENT_QUOTES, 'UTF-8');
            $action = $raw === '' ? [] : json_decode($raw, true);
            if (!is_array($action) || ($action['type'] ?? '') !== 'exchange') {
                continue;
            }
            $sourceId = (string) ($action['source_registration_id'] ?? '');
            $seatId = (string) ($action['source_seat_id'] ?? '');
            $source = $byId[$sourceId] ?? null;
            if (!$source || $seatId === '' || !self::counts($source)) {
                continue;
            }
            if ($sourceId === (string) ($replacement->id ?? '')) {
                throw new RuntimeException('An exchange cannot refer to its own registration.');
            }
            $sourceContact = (string) (($source->purchased_by_contact_id ?? '') ?: ($source->contact_id ?? ''));
            $targetContact = (string) (($replacement->purchased_by_contact_id ?? '') ?: ($replacement->contact_id ?? ''));
            if ($sourceContact === '' || $sourceContact !== $targetContact) {
                continue;
            }
            $seatJson = html_entity_decode((string) ($source->selected_seat_ids ?? '[]'), ENT_QUOTES, 'UTF-8');
            $mapJson = html_entity_decode((string) ($source->selected_ticket_type_map ?? '{}'), ENT_QUOTES, 'UTF-8');
            $seats = trim($seatJson) === '' ? [] : json_decode($seatJson, true);
            $map = trim($mapJson) === '' ? [] : json_decode($mapJson, true);
            if (!is_array($seats) || !is_array($map)) {
                throw new RuntimeException('Invalid source ticket selections.');
            }
            $hasSeat = $seats ? in_array($seatId, $seats, true)
                : (count($map) ? array_key_exists($seatId, $map)
                    : preg_match('/^GA-([1-9][0-9]*)$/', $seatId, $match) && (int) $match[1] <= (int) $source->quantity);
            if (!$hasSeat) {
                continue;
            }
            $claim = $sourceId . ':' . $seatId;
            if (isset($claimed[$claim])) {
                throw new RuntimeException('This ticket already has an active exchange.');
            }
            $claimed[$claim] = true;
            $sourceType = (string) ($map[$seatId] ?? ($source->ticket_type_id ?? ''));
            $targetType = (string) ($action['target_ticket_type_id'] ?? '');
            if ($sourceType !== '' && $sourceType === $targetType
                && (string) ($action['target_event_id'] ?? '') === (string) ($replacement->event_id ?? '')
                && ($replacementCounts[$targetType] ?? 0) === 1
                && array_sum($replacementCounts) === 1) {
                if (!empty($replacement->id)) {
                    $sources[(string) $replacement->id] = $sourceId;
                }
                $totals[$targetType]--;
            }
        }
        foreach ($sources as $id => $source) {
            $visited = [$id => true];
            while (isset($sources[$source])) {
                if (isset($visited[$source])) {
                    throw new RuntimeException('Ticket exchanges contain a circular reference.');
                }
                $visited[$source] = true;
                $source = $sources[$source];
            }
        }
        return $totals;
    }

    public static function totals(string $eventId, string $excludeId = ''): array
    {
        return self::aggregate(self::registrations($eventId, $excludeId));
    }

    public static function validate($registration): void
    {
        $eventId = (string) ($registration->event_id ?? '');
        if ($eventId === '') {
            return;
        }
        $counts = self::counts($registration);
        if (!$counts) {
            return;
        }
        $db = DBManagerFactory::getInstance();
        $event = $db->quote($eventId);
        $result = $db->query("SELECT ticket_type_id, quantity_available FROM ev_event_ticket_types
            WHERE event_id = '{$event}' AND deleted = 0");
        if (!$result) {
            throw new RuntimeException('Unable to load event ticket types.');
        }
        $limits = [];
        while ($row = $db->fetchByAssoc($result)) {
            $type = (string) $row['ticket_type_id'];
            if (isset($limits[$type])) {
                throw new RuntimeException('Duplicate event ticket types must be resolved before selling tickets.');
            }
            $limits[$type] = (int) $row['quantity_available'];
        }
        $previousCounts = [];
        if (!empty($registration->id) && empty($registration->new_with_id)) {
            $id = $db->quote((string) $registration->id);
            $previous = $db->query("SELECT event_id, ticket_type_id, quantity, registration_status,
                selected_seat_ids, selected_ticket_type_map FROM ev_registrations WHERE id = '{$id}' AND deleted = 0");
            if (!$previous) {
                throw new RuntimeException('Unable to load the existing ticket selection.');
            }
            $row = $db->fetchByAssoc($previous);
            if ($row && (string) $row['event_id'] === $eventId) {
                $previousCounts = self::counts((object) $row);
            }
        }
        $rows = self::registrations($eventId, (string) ($registration->id ?? ''));
        $rows[] = $registration;
        $totals = self::aggregate($rows);
        foreach ($counts as $type => $quantity) {
            if (!array_key_exists($type, $limits)) {
                throw new RuntimeException('The selected ticket type is not available for this event.');
            }
            if ($limits[$type] < 0 || ($limits[$type] > 0 && ($totals[$type] ?? 0) > $limits[$type]
                && $quantity > ($previousCounts[$type] ?? 0))) {
                throw new RuntimeException('Not enough tickets remain for the selected ticket type.');
            }
        }
    }

    public static function recalculate(string $eventId): void
    {
        if ($eventId === '') {
            return;
        }
        $db = DBManagerFactory::getInstance();
        $event = $db->quote($eventId);
        $result = $db->query("SELECT id, ticket_type_id FROM ev_event_ticket_types
            WHERE event_id = '{$event}' AND deleted = 0");
        if (!$result) {
            throw new RuntimeException('Unable to load event ticket inventory.');
        }
        $totals = self::totals($eventId);
        while ($row = $db->fetchByAssoc($result)) {
            $id = $db->quote((string) $row['id']);
            $sold = (int) ($totals[(string) $row['ticket_type_id']] ?? 0);
            if (!$db->query("UPDATE ev_event_ticket_types SET quantity_sold = {$sold} WHERE id = '{$id}' AND deleted = 0")) {
                throw new RuntimeException('Unable to update ticket inventory.');
            }
        }
    }
}
