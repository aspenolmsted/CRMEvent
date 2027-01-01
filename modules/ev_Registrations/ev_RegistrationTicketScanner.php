<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class ev_RegistrationTicketScanner
{
    public static function normalizeBarcode($barcode)
    {
        $parsed = self::parseBarcode($barcode);

        return $parsed === null ? '' : (string) $parsed['ticket_id'];
    }

    /**
     * Parses a scanned barcode into a ticket lookup. Accepts legacy EV- ids
     * and signed EVT2 tokens; returns
     *   array('ticket_id'=>..., 'payload'=>array|null, 'signature_valid'=>bool|null)
     * or null when the input is not a recognized ticket code.
     */
    public static function parseBarcode($barcode)
    {
        require_once 'modules/ev_Registrations/CRMEventTicketCrypto.php';

        return CRMEventTicketCrypto::parseToken($barcode);
    }

    public static function ticketsForRegistration($registration, array $seats)
    {
        if (!empty($seats)) {
            return array_values($seats);
        }

        return ev_RegistrationTicketRenderer::generalAdmissionTickets($registration);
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
