<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'modules/ev_TicketTypes/CRMEventTicketTypePricing.php';

class CRMEventStaffSelection
{
    public static function calculate($registration): float
    {
        $db = DBManagerFactory::getInstance();
        $eventId = (string) ($registration->event_id ?? '');
        $eventBean = $eventId !== '' ? BeanFactory::getBean('FP_events', $eventId) : null;
        if (!$eventBean || empty($eventBean->id) || !$eventBean->ACLAccess('view')) {
            throw new RuntimeException('Event not found.');
        }
        $event = $db->quote($eventId);
        $regId = (string) ($registration->id ?? '');
        $decode = static function ($value) {
            return json_decode(html_entity_decode((string) $value, ENT_QUOTES, 'UTF-8'), true);
        };
        $seats = $decode($registration->selected_seat_ids ?? '[]');
        $map = $decode($registration->selected_ticket_type_map ?? '{}');
        if ($eventId === '' || !is_array($seats) || !is_array($map) || !$map
            || count($map) > 1000) {
            throw new RuntimeException('Invalid ticket selections.');
        }
        foreach ($seats as $seat) {
            if (!is_string($seat) || !preg_match('/^[a-zA-Z0-9-]+$/D', $seat)) {
                throw new RuntimeException('Invalid seat selection.');
            }
        }
        if (count(array_unique($seats)) !== count($seats)) {
            throw new RuntimeException('Duplicate seat selection.');
        }
        $result = $db->query("SELECT id FROM ev_event_seats WHERE event_id = '{$event}' AND deleted = 0 LIMIT 1");
        if (!$result) {
            throw new RuntimeException('Unable to verify event seating.');
        }
        $isSeated = (bool) $db->fetchByAssoc($result);
        if (($isSeated && (!$seats || count($seats) !== count($map))) || (!$isSeated && $seats)) {
            throw new RuntimeException('Select a ticket type for each event seat.');
        }
        $previousMap = $previousPrices = [];
        if ($regId !== '' && empty($registration->new_with_id)) {
            $id = $db->quote($regId);
            $previous = $db->query("SELECT event_id, ticket_type_id, quantity, selected_seat_ids, selected_ticket_type_map, selected_ticket_price_map FROM ev_registrations WHERE id = '{$id}' AND deleted = 0");
            if (!$previous) {
                throw new RuntimeException('Unable to load previous tickets.');
            }
            $row = $db->fetchByAssoc($previous);
            if ($row && (string) $row['event_id'] === $eventId) {
                $previousMap = $decode($row['selected_ticket_type_map'] ?? '{}') ?: [];
                $previousPrices = $decode($row['selected_ticket_price_map'] ?? '{}') ?: [];
                $oldSeats = $decode($row['selected_seat_ids'] ?? '[]') ?: [];
                foreach ($oldSeats as $seat) {
                    if (!isset($previousMap[$seat]) && !empty($row['ticket_type_id'])) {
                        $previousMap[$seat] = $row['ticket_type_id'];
                    }
                }
                if (!$oldSeats && !$previousMap && !empty($row['ticket_type_id'])) {
                    for ($i = 1; $i <= min(1000, (int) ($row['quantity'] ?? 0)); $i++) {
                        $previousMap['GA-' . $i] = $row['ticket_type_id'];
                    }
                }
            }
        }
        $types = [];
        $prices = [];
        $subtotal = 0.0;
        foreach ($map as $seatId => $typeId) {
            if (!is_string($seatId) || !is_string($typeId) || !preg_match('/^[a-zA-Z0-9-]+$/D', $typeId)
                || ($isSeated ? !in_array($seatId, $seats, true) : !preg_match('/^GA-[1-9][0-9]*$/D', $seatId))) {
                throw new RuntimeException('Invalid ticket selection.');
            }
            $seatType = 'Standard';
            if ($isSeated) {
                $sid = $db->quote($seatId);
                $seatResult = $db->query("SELECT es.seat_status, es.registration_id, vs.seat_type FROM ev_event_seats es LEFT JOIN ev_venue_seats vs ON vs.id = es.venue_seat_id WHERE es.id = '{$sid}' AND es.event_id = '{$event}' AND es.deleted = 0");
                $seat = $seatResult ? $db->fetchByAssoc($seatResult) : null;
                $owner = (string) ($seat['registration_id'] ?? '');
                if (!$seat || ($owner !== '' && $owner !== $regId)
                    || (($seat['seat_status'] ?? '') !== 'Available' && ($regId === '' || $owner !== $regId))) {
                    throw new RuntimeException('A selected seat is no longer available.');
                }
                $seatType = trim((string) ($seat['seat_type'] ?? '')) ?: 'Standard';
            }
            if (!isset($types[$typeId])) {
                $tid = $db->quote($typeId);
                $result = $db->query("SELECT tt.id, tt.status, tt.available_single, tt.seat_type, tt.price, tt.seat_type_prices FROM ev_ticket_types tt INNER JOIN ev_event_ticket_types ett ON ett.ticket_type_id = tt.id AND ett.deleted = 0 WHERE ett.event_id = '{$event}' AND tt.id = '{$tid}' AND tt.deleted = 0");
                $type = $result ? $db->fetchByAssoc($result) : null;
                if (!$type) {
                    throw new RuntimeException('The selected ticket type is not available for this event.');
                }
                $typeBean = BeanFactory::getBean('ev_TicketTypes', $typeId);
                if (!$typeBean || empty($typeBean->id) || !$typeBean->ACLAccess('view')) {
                    throw new RuntimeException('The selected ticket type is not available.');
                }
                $types[$typeId] = $type;
            }
            $type = $types[$typeId];
            $unchanged = ($previousMap[$seatId] ?? null) === $typeId;
            if (!$unchanged && (($type['status'] ?? '') !== 'Active' || empty($type['available_single']))) {
                throw new RuntimeException('The selected ticket type is not available for single-event sales.');
            }
            $typePrices = CRMEventTicketTypePricing::prices($type);
            if (!array_key_exists($seatType, $typePrices) && !$unchanged) {
                throw new RuntimeException('The ticket type is not available for this seat type.');
            }
            $price = $unchanged && isset($previousPrices[$seatId]) && is_numeric($previousPrices[$seatId])
                ? (float) $previousPrices[$seatId] : ($typePrices[$seatType] ?? null);
            if ($price === null || !is_finite($price) || $price < 0) {
                throw new RuntimeException('No valid price is available for this seat.');
            }
            $prices[$seatId] = round($price, 2);
            $subtotal += $prices[$seatId];
        }
        $registration->quantity = count($map);
        $registration->ticket_type_id = count(array_unique(array_values($map))) === 1 ? reset($map) : '';
        $registration->selected_seat_ids = json_encode(array_values($seats));
        $registration->selected_ticket_type_map = json_encode((object) $map);
        $registration->selected_ticket_price_map = json_encode((object) $prices);
        return round($subtotal, 2);
    }
}
