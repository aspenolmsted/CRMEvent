<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class ev_RegistrationTicketRenderer
{
    public static function makeTicketId($registrationId, $seatId, $ticketNumber)
    {
        $identity = (string) $seatId;
        if ($identity === '') {
            $identity = 'ga-' . $ticketNumber;
        } elseif (preg_match('/^GA-([1-9][0-9]*)$/D', $identity, $match)) {
            $identity = 'ga-' . $match[1];
        }
        $source = (string) $registrationId . ':' . $identity;

        return 'EV-' . strtoupper(substr(hash('sha1', $source), 0, 18));
    }

    public static function buildBarcodeHtml($ticketId, array $signFields = null)
    {
        if (!class_exists('TCPDF2DBarcode')) {
            throw new RuntimeException('TCPDF QR code support is not available.');
        }

        $content = (string) $ticketId;
        global $sugar_config;
        $qrSigningOff = isset($sugar_config['crmevent_qr_signing']) && !$sugar_config['crmevent_qr_signing'];
        if ($signFields !== null && !$qrSigningOff) {
            require_once 'modules/ev_Registrations/CRMEventTicketCrypto.php';
            try {
                $content = CRMEventTicketCrypto::signTicketPayload($signFields);
            } catch (Throwable $e) {
                LoggerManager::getLogger()->error('CRMEvent ticket signing failed; using unsigned ticket id: ' . $e->getMessage());
            }
        }

        $barcode = new \TCPDF2DBarcode($content, 'QRCODE,H');
        $png = self::renderQrPng($barcode->getBarcodeArray());

        // SuiteCRM only lets TCPDF load local images whose path starts with "tmp/".
        if (!is_dir('tmp') && !mkdir('tmp', 0775, true) && !is_dir('tmp')) {
            throw new RuntimeException('Unable to create the SuiteCRM tmp directory.');
        }
        $filename = 'tmp/crmevent_qr_' . hash('sha1', (string) $ticketId) . '.png';
        if (file_put_contents($filename, $png) === false) {
            throw new RuntimeException('Unable to write the ticket QR code image.');
        }

        return '<img src="' . $filename . '" width="36mm" height="36mm" />';
    }

    private static function renderQrPng($matrix)
    {
        if (empty($matrix['bcode']) || empty($matrix['num_rows']) || empty($matrix['num_cols'])) {
            throw new RuntimeException('TCPDF returned an empty QR code for the ticket.');
        }

        $module = 6;
        $quiet = 4;
        $rows = (int) $matrix['num_rows'];
        $cols = (int) $matrix['num_cols'];
        $width = ($cols + 2 * $quiet) * $module;
        $height = ($rows + 2 * $quiet) * $module;
        $raw = '';
        for ($y = 0; $y < $height; $y++) {
            $row = (int) floor($y / $module) - $quiet;
            $line = '';
            for ($x = 0; $x < $width; $x++) {
                $col = (int) floor($x / $module) - $quiet;
                $dark = $row >= 0 && $row < $rows && $col >= 0 && $col < $cols && !empty($matrix['bcode'][$row][$col]);
                $line .= $dark ? "\x00" : "\xFF";
            }
            $raw .= "\x00" . $line;
        }

        $chunk = static function ($type, $data) {
            return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
        };

        return "\x89PNG\r\n\x1a\n"
            . $chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 0, 0, 0, 0))
            . $chunk('IDAT', gzcompress($raw, 9))
            . $chunk('IEND', '');
    }

    public static function getTickets($registration)
    {
        $db = DBManagerFactory::getInstance();
        $registrationId = $db->quote((string) $registration->id);
        $seats = array();
        $result = $db->query("
            SELECT
                es.id,
                es.name,
                tt.name AS ticket_type_name
            FROM ev_event_seats es
            LEFT JOIN ev_ticket_types tt
                ON tt.id = es.ticket_type_id
               AND tt.deleted = 0
            WHERE es.registration_id = '{$registrationId}'
              AND es.deleted = 0
            ORDER BY es.name ASC
        ");
        while ($result && ($row = $db->fetchByAssoc($result))) {
            $seats[] = $row;
        }

        return !empty($seats) ? array_values($seats) : self::generalAdmissionTickets($registration);
    }

    public static function generalAdmissionTickets($registration)
    {
        $quantity = max(1, (int) ($registration->quantity ?? 1));
        $raw = html_entity_decode((string) ($registration->selected_ticket_type_map ?? ''), ENT_QUOTES, 'UTF-8');
        $map = $raw === '' ? array() : json_decode($raw, true);
        if (!is_array($map)) {
            throw new UnexpectedValueException('Stored general admission ticket data is invalid.');
        }
        $ids = array();
        foreach (array_keys($map) as $id) {
            if (preg_match('/^GA-[1-9][0-9]*$/D', (string) $id)) {
                $ids[] = (string) $id;
            }
        }
        if (empty($ids)) {
            for ($index = 1; $index <= $quantity; $index++) {
                $ids[] = 'GA-' . $index;
            }
        } elseif (count($ids) !== $quantity) {
            throw new UnexpectedValueException('Stored general admission ticket quantity does not match the ticket data.');
        }
        $tickets = array();
        foreach ($ids as $index => $id) {
            $tickets[] = array(
                'id' => $id,
                'name' => 'General Admission ' . ($index + 1) . ' of ' . $quantity,
                'ticket_type_name' => '',
            );
        }
        return $tickets;
    }

    public static function populateRegistration($registration)
    {
        require_once 'modules/ev_Registrations/CRMEventTimeslots.php';
        $registration->timeslot_display = CRMEventTimeslots::display((string) ($registration->timeslot_start ?? ''));
        if (!empty($registration->ticket_pages_html)) {
            return;
        }

        $eventBean = !empty($registration->event_id)
            ? BeanFactory::getBean('FP_events', (string) $registration->event_id)
            : null;
        $contact = !empty($registration->contact_id)
            ? BeanFactory::getBean('Contacts', (string) $registration->contact_id)
            : null;

        $registration->ticket_pages_html = self::buildPages(
            $registration,
            self::getTickets($registration),
            $eventBean,
            $contact
        );
    }

    public static function buildPages($registration, array $seats, $event = null, $contact = null)
    {
        $activeStatus = !in_array(
            (string) ($registration->registration_status ?? ''),
            array('Cancelled', 'Failed', 'Returned', 'Exchanged'),
            true
        );
        if (!$activeStatus) {
            return '';
        }

        $tickets = !empty($seats)
            ? $seats
            : self::generalAdmissionTickets($registration);
        $eventName = (string) ($event->name ?? $registration->event_name ?? '');
        $eventDate = (string) ($event->date_start ?? '');
        require_once 'modules/ev_Registrations/CRMEventTimeslots.php';
        $timeslotStart = CRMEventTimeslots::display((string) ($registration->timeslot_start ?? ''));
        $timeslotLine = $timeslotStart !== ''
            ? '<p style="margin: 6px 0;"><strong>Timeslot:</strong> ' . self::escape($timeslotStart) . '</p>'
            : '';
        $contactName = trim(
            (string) ($contact->first_name ?? '') . ' ' . (string) ($contact->last_name ?? $registration->contact_name ?? '')
        );
        $registrationId = (string) ($registration->id ?? '');
        $confirmation = (string) ($registration->name ?? '');
        $status = (string) ($registration->registration_status ?? '');
        $pages = array();

        foreach ($tickets as $index => $ticket) {
            $seatId = (string) ($ticket['id'] ?? '');
            $ticketId = self::makeTicketId($registrationId, $seatId, $index + 1);
            $seatName = (string) ($ticket['name'] ?? '');
            $ticketTypeName = (string) ($ticket['ticket_type_name'] ?? $registration->ticket_type_name ?? '');
            $pageBreak = $index === 0 ? '' : '<div style="page-break-before: always;"></div>';

            $pages[] = $pageBreak . '<div style="font-family: DejaVu Sans; color: #111827; border: 2px solid #111827; padding: 24px;">
<table style="width: 100%; border-collapse: collapse;" border="0" cellpadding="8" cellspacing="0">
<tbody>
<tr>
<td style="width: 66%; vertical-align: top;">
<div style="font-size: 11pt; letter-spacing: 2px; text-transform: uppercase;">Admit One</div>
<h1 style="font-size: 25pt; margin: 8px 0 18px;">' . self::escape($eventName) . '</h1>
<p style="font-size: 12pt; margin: 6px 0;"><strong>Attendee:</strong> ' . self::escape($contactName) . '</p>
<p style="margin: 6px 0;"><strong>Date:</strong> ' . self::escape($eventDate) . '</p>
' . $timeslotLine . '
<p style="margin: 6px 0;"><strong>Ticket type:</strong> ' . self::escape($ticketTypeName) . '</p>
<p style="margin: 6px 0;"><strong>Seat:</strong> ' . self::escape($seatName) . '</p>
<p style="margin: 6px 0;"><strong>Status:</strong> ' . self::escape($status) . '</p>
</td>
<td style="width: 34%; vertical-align: middle; text-align: center; border-left: 1px dashed #6b7280;">
<div style="font-size: 9pt; color: #6b7280; margin-bottom: 10px;">TICKET ID</div>
<div style="font-size: 9pt; word-break: break-all; margin-bottom: 8px;">' . self::escape($ticketId) . '</div>
<div style="height: 14mm; border: 1px solid #d1d5db;">Barcode placeholder</div>
</td>
</tr>
</tbody>
</table>
<div style="border-top: 1px dashed #6b7280; margin-top: 22px; padding-top: 14px; font-size: 9pt;">
<strong>Confirmation:</strong> ' . self::escape($confirmation) . '
</div>
</div>';
        }

        return implode('', $pages);
    }

    private static function escape($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function escapeAttribute($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
