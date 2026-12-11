<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class ev_RegistrationTicketScanner
{
    public static function normalizeBarcode($barcode)
    {
        $barcode = strtoupper(trim((string) $barcode));

        return preg_match('/^EV-[A-F0-9]{18}$/D', $barcode) ? $barcode : '';
    }

    public static function ticketsForRegistration($registration, array $seats)
    {
        if (!empty($seats)) {
            return array_values($seats);
        }

        $quantity = max(1, (int) ($registration->quantity ?? 1));
        $tickets = array();
        for ($index = 1; $index <= $quantity; $index++) {
            $tickets[] = array(
                'id' => '',
                'name' => 'General Admission ' . $index . ' of ' . $quantity,
                'ticket_type_name' => '',
            );
        }

        return $tickets;
    }

    public static function resolveTicket($registration, array $tickets, $barcode)
    {
        foreach ($tickets as $index => $ticket) {
            $ticketNumber = $index + 1;
            $ticketId = ev_RegistrationTicketRenderer::makeTicketId(
                (string) ($registration->id ?? ''),
                (string) ($ticket['id'] ?? ''),
                $ticketNumber
            );
            if (!hash_equals($ticketId, (string) $barcode)) {
                continue;
            }

            return array(
                'id' => $ticketId,
                'number' => $ticketNumber,
                'count' => count($tickets),
                'seat_id' => (string) ($ticket['id'] ?? ''),
                'seat_name' => (string) ($ticket['name'] ?? ''),
                'ticket_type_name' => (string) ($ticket['ticket_type_name'] ?? ''),
            );
        }

        return null;
    }

    public static function decodeScans($value)
    {
        if ($value === null || trim((string) $value) === '') {
            return array();
        }

        $scans = json_decode((string) $value, true);
        if (!is_array($scans)) {
            throw new UnexpectedValueException('Stored ticket scan data is invalid JSON.');
        }

        return $scans;
    }

    public static function ticketIds($registration, array $tickets)
    {
        $ids = array();
        foreach ($tickets as $index => $ticket) {
            $ids[] = ev_RegistrationTicketRenderer::makeTicketId(
                (string) ($registration->id ?? ''),
                (string) ($ticket['id'] ?? ''),
                $index + 1
            );
        }

        return $ids;
    }

    public static function isCheckinAllowed($status)
    {
        return in_array((string) $status, array('Confirmed', 'Paid', 'Checked In', 'Checked_In'), true);
    }
}
