<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'modules/ev_Registrations/ev_RegistrationTicketRenderer.php';
require_once 'modules/ev_Registrations/ev_RegistrationTicketScanner.php';

class CRMEventStaffReturn
{
    public static function assertHistoryPreserved($current, $proposed): void
    {
        $old = self::jsonArray($current, 'return history');
        $staffReturns = array_filter($old, static function ($item) {
            return is_array($item) && ($item['type'] ?? '') === 'staff_return';
        });
        if (!$staffReturns) {
            return;
        }
        $new = self::jsonArray($proposed, 'return history');
        if (array_slice(array_values($new), 0, count($old)) !== array_values($old)) {
            throw new RuntimeException('The return history changed. Reload the record and try again.');
        }
    }

    public static function assertRegistrationUpdate(array $current, $proposed): void
    {
        self::assertHistoryPreserved($current['ticket_action_history'] ?? '', $proposed->ticket_action_history ?? '');
        $history = self::jsonArray($current['ticket_action_history'] ?? '', 'return history');
        $returned = [];
        foreach ($history as $item) {
            if (is_array($item) && ($item['type'] ?? '') === 'staff_return') {
                if (!isset($item['seat_ids']) || !is_array($item['seat_ids'])) {
                    throw new RuntimeException('The staff return history is invalid.');
                }
                $returned = array_merge($returned, $item['seat_ids']);
            }
        }
        if (!$returned) {
            return;
        }
        $status = (string) ($proposed->registration_status ?? '');
        if ((string) ($current['registration_status'] ?? '') === 'Returned' && $status !== 'Returned') {
            throw new RuntimeException('A returned registration cannot be reactivated. Create a new registration.');
        }
        if (!in_array($status, ['Cancelled', 'Failed', 'Returned', 'Exchanged'], true)) {
            $seats = self::jsonArray($proposed->selected_seat_ids ?? '', 'seat selection');
            if (!$seats) {
                $seats = array_column(ev_RegistrationTicketRenderer::generalAdmissionTickets($proposed), 'id');
            }
            if (array_intersect($returned, $seats)) {
                throw new RuntimeException('A returned ticket cannot be reactivated. Create a new registration.');
            }
        }
        $newHistory = self::jsonArray($proposed->ticket_action_history ?? '', 'return history');
        if (count($newHistory) !== count($history)) {
            return;
        }
        foreach (['selected_seat_ids', 'selected_ticket_type_map', 'selected_ticket_price_map'] as $field) {
            if (self::jsonArray($current[$field] ?? '', $field) != self::jsonArray($proposed->$field ?? '', $field)) {
                throw new RuntimeException('The returned registration changed. Reload and use a ticket action.');
            }
        }
        foreach (['quantity', 'amount_paid', 'donation_amount', 'checkout_fee', 'checkout_total'] as $field) {
            $old = $current[$field] ?? null;
            $new = $proposed->$field ?? null;
            if (($old === null || $old === '') && ($new === null || $new === '')) {
                continue;
            }
            if (!is_numeric($old) || !is_numeric($new) || abs((float) $old - (float) $new) > 0.000001) {
                throw new RuntimeException('The returned registration changed. Reload and use a ticket action.');
            }
        }
        if ((string) ($current['package_subscription_id'] ?? '') !== (string) ($proposed->package_subscription_id ?? '')) {
            throw new RuntimeException('The returned registration changed. Reload and use a ticket action.');
        }
    }

    public static function assertSubscriptionUpdate(array $current, $proposed): void
    {
        self::assertHistoryPreserved($current['return_history'] ?? '', $proposed->return_history ?? '');
        $history = self::jsonArray($current['return_history'] ?? '', 'return history');
        $hasStaffReturn = false;
        foreach ($history as $item) {
            if (is_array($item) && ($item['type'] ?? '') === 'staff_return') {
                $hasStaffReturn = true;
                break;
            }
        }
        if (!$hasStaffReturn || count(self::jsonArray($proposed->return_history ?? '', 'return history')) > count($history)) {
            return;
        }
        foreach (['subscription_status', 'package_id', 'contact_id'] as $field) {
            if ((string) ($current[$field] ?? '') !== (string) ($proposed->$field ?? '')) {
                throw new RuntimeException('The returned package changed. Reload and use a return action.');
            }
        }
        foreach (['quantity', 'amount_paid', 'checkout_fee', 'checkout_total'] as $field) {
            $old = $current[$field] ?? null;
            $new = $proposed->$field ?? null;
            if (($old === null || $old === '') && ($new === null || $new === '')) {
                continue;
            }
            if (!is_numeric($old) || !is_numeric($new) || abs((float) $old - (float) $new) > 0.000001) {
                throw new RuntimeException('The returned package changed. Reload and use a return action.');
            }
        }
        if (self::jsonArray($current['selected_event_ids'] ?? '', 'selected events')
            != self::jsonArray($proposed->selected_event_ids ?? '', 'selected events')) {
            throw new RuntimeException('The returned package changed. Reload and use a return action.');
        }
    }

    private static function jsonArray($value, string $field): array
    {
        $raw = html_entity_decode((string) $value, ENT_QUOTES, 'UTF-8');
        if (trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Invalid ' . $field . ' on the registration.');
        }
        return $decoded;
    }

    private static function cents($amount, string $field): int
    {
        if (!is_numeric($amount) || !is_finite((float) $amount) || (float) $amount < 0
            || abs((float) $amount * 100 - round((float) $amount * 100)) > 0.0001) {
            throw new RuntimeException('Invalid ' . $field . ' on the registration.');
        }
        return (int) round((float) $amount * 100);
    }

    /**
     * Prepare a return from a fresh registration. The caller must lock and
     * re-read the registration before applying the returned changes.
     */
    public static function plan($registration, array $selectedIds, string $startUtc, bool $override, int $availableFeeCents = 0): array
    {
        if (!in_array((string) ($registration->registration_status ?? ''), ['Confirmed', 'Paid', 'Checked In', 'Checked_In'], true)) {
            throw new RuntimeException('Only confirmed or paid tickets can be returned.');
        }
        $quantity = filter_var($registration->quantity ?? null, FILTER_VALIDATE_INT);
        if ($quantity === false || $quantity < 1 || !$selectedIds
            || count(array_filter($selectedIds, 'is_string')) !== count($selectedIds)
            || count(array_unique($selectedIds)) !== count($selectedIds)) {
            throw new RuntimeException('Select one or more distinct tickets.');
        }
        $seats = self::jsonArray($registration->selected_seat_ids ?? '', 'seat selection');
        $types = self::jsonArray($registration->selected_ticket_type_map ?? '', 'ticket types');
        $prices = self::jsonArray($registration->selected_ticket_price_map ?? '', 'ticket prices');
        $scans = ev_RegistrationTicketScanner::decodeScans(
            html_entity_decode((string) ($registration->scanned_ticket_data ?? ''), ENT_QUOTES, 'UTF-8')
        );
        $generalAdmission = !$seats;
        if ($generalAdmission) {
            $seats = array_column(ev_RegistrationTicketRenderer::generalAdmissionTickets($registration), 'id');
        }
        if (count($seats) !== $quantity || count(array_filter($seats, 'is_string')) !== $quantity
            || count(array_unique($seats)) !== $quantity) {
            throw new RuntimeException('The ticket selection does not match the registration quantity.');
        }
        foreach ($seats as $seatId) {
            if (!is_string($seatId) || $seatId === '') {
                throw new RuntimeException('Invalid ticket identifier on the registration.');
            }
            if (!isset($types[$seatId]) && !empty($registration->ticket_type_id)) {
                $types[$seatId] = (string) $registration->ticket_type_id;
            }
            if (empty($types[$seatId]) || !is_string($types[$seatId])) {
                throw new RuntimeException('A ticket has no saved ticket type.');
            }
        }
        foreach ($selectedIds as $seatId) {
            if (!is_string($seatId) || !in_array($seatId, $seats, true)) {
                throw new RuntimeException('A selected ticket is no longer available.');
            }
        }
        $paidCents = self::cents($registration->amount_paid ?? 0, 'amount paid');
        if ($availableFeeCents < 0 || $availableFeeCents > $paidCents) {
            throw new RuntimeException('The remaining checkout fee is inconsistent with the amount paid.');
        }
        if (!$prices) {
            $uniqueTypes = array_unique(array_intersect_key($types, array_flip($seats)));
            $ticketTotal = $paidCents - $availableFeeCents;
            if (count($uniqueTypes) !== 1 || $ticketTotal % $quantity !== 0) {
                throw new RuntimeException('Saved ticket prices are incomplete; reconcile this registration manually.');
            }
            $prices = array_fill_keys($seats, $ticketTotal / $quantity / 100);
        }
        $ticketCents = [];
        foreach ($seats as $seatId) {
            if (!array_key_exists($seatId, $prices)) {
                throw new RuntimeException('Saved ticket prices are incomplete; reconcile this registration manually.');
            }
            $ticketCents[$seatId] = self::cents($prices[$seatId], 'ticket price');
        }
        if (array_sum($ticketCents) + $availableFeeCents > $paidCents) {
            throw new RuntimeException('Saved ticket prices exceed the amount paid; reconcile this registration manually.');
        }
        $start = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', trim($startUtc), new DateTimeZone('UTC'));
        $needsOverride = !$start || $start->format('Y-m-d H:i:s') !== trim($startUtc)
            || $start->getTimestamp() <= time()
            || in_array((string) $registration->registration_status, ['Checked In', 'Checked_In'], true);
        $selectedCents = 0;
        foreach ($selectedIds as $seatId) {
            $selectedCents += $ticketCents[$seatId];
            $barcode = ev_RegistrationTicketRenderer::makeTicketId((string) $registration->id, $seatId, 1);
            if (array_key_exists($barcode, $scans)) {
                $needsOverride = true;
            }
        }
        if (!$scans && !empty($registration->checked_in_at)) {
            $needsOverride = true;
        }
        if ($needsOverride && !$override) {
            throw new RuntimeException('This ticket may have been checked in or the event may have started. Confirm the override to continue.');
        }
        $remaining = array_values(array_diff($seats, $selectedIds));
        $remainingTypes = array_intersect_key($types, array_flip($remaining));
        $remainingPrices = array_intersect_key($prices, array_flip($remaining));
        $uniqueTypes = array_values(array_unique(array_values($remainingTypes)));
        return [
            'ticket_cents' => $selectedCents,
            'ticket_prices' => $ticketCents,
            'all_ids' => $seats,
            'remaining_ids' => $remaining,
            'selected_seat_ids' => $generalAdmission ? [] : $remaining,
            'selected_ticket_type_map' => $remainingTypes,
            'selected_ticket_price_map' => $remainingPrices,
            'ticket_type_id' => count($uniqueTypes) === 1 ? $uniqueTypes[0] : '',
            'quantity' => count($remaining),
            'general_admission' => $generalAdmission,
            'override_required' => $needsOverride,
        ];
    }
}
