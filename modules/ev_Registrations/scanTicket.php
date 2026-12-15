<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

@ini_set('display_errors', '0');
while (ob_get_level() > 0) {
    ob_end_clean();
}

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

function crmevent_scan_response($status, array $payload)
{
    http_response_code($status);
    echo json_encode($payload);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    crmevent_scan_response(405, array('valid' => false, 'error' => 'Method not allowed. Use POST.'));
}

global $current_user, $sugar_config;
$configuredApiKey = (string) ($sugar_config['crmevent_checkin_api_key'] ?? '');
$providedApiKey = (string) ($_SERVER['HTTP_X_CRMEVENT_API_KEY'] ?? '');
$hasUserSession = !empty($current_user) && !empty($current_user->id);
$hasServiceKey = $configuredApiKey !== '' && $providedApiKey !== '' && hash_equals($configuredApiKey, $providedApiKey);

if (!$hasUserSession && !$hasServiceKey) {
    crmevent_scan_response(401, array(
        'valid' => false,
        'error' => 'Authentication required. Supply X-CRMEvent-API-Key or an authenticated SuiteCRM session.',
    ));
}

$rawBody = file_get_contents('php://input');
$input = array();
if ($rawBody !== false && trim($rawBody) !== '') {
    $decoded = json_decode($rawBody, true);
    if (!is_array($decoded)) {
        crmevent_scan_response(400, array('valid' => false, 'error' => 'Request body must be valid JSON.'));
    }
    $input = $decoded;
} elseif (!empty($_POST)) {
    $input = $_POST;
}

require_once('modules/ev_Registrations/ev_RegistrationTicketRenderer.php');
require_once('modules/ev_Registrations/ev_RegistrationTicketScanner.php');

$barcode = ev_RegistrationTicketScanner::normalizeBarcode($input['barcode'] ?? '');
if ($barcode === '') {
    crmevent_scan_response(400, array('valid' => false, 'error' => 'A valid barcode is required.'));
}

try {
    $db = DBManagerFactory::getInstance();
    $registrations = array();
    $registrationResult = $db->query("
        SELECT
            r.id,
            r.name,
            r.event_id,
            r.registration_status,
            r.quantity,
            r.selected_ticket_type_map,
            r.checked_in_at,
            r.scanned_ticket_data,
            e.name AS event_name
        FROM ev_registrations r
        LEFT JOIN fp_events e ON e.id = r.event_id AND e.deleted = 0
        WHERE r.deleted = 0
    ");
    while ($registrationResult && ($row = $db->fetchByAssoc($registrationResult))) {
        $registrations[(string) $row['id']] = (object) $row;
    }

    $seatsByRegistration = array();
    $seatResult = $db->query("
        SELECT
            es.registration_id,
            es.id,
            es.name,
            tt.name AS ticket_type_name
        FROM ev_event_seats es
        LEFT JOIN ev_ticket_types tt ON tt.id = es.ticket_type_id AND tt.deleted = 0
        WHERE es.registration_id IS NOT NULL
          AND es.registration_id <> ''
          AND es.deleted = 0
        ORDER BY es.name ASC
    ");
    while ($seatResult && ($seatRow = $db->fetchByAssoc($seatResult))) {
        $registrationId = (string) $seatRow['registration_id'];
        if (!isset($seatsByRegistration[$registrationId])) {
            $seatsByRegistration[$registrationId] = array();
        }
        $seatsByRegistration[$registrationId][] = $seatRow;
    }

    $match = null;
    $matchedRegistration = null;
    $matchedTickets = array();
    foreach ($registrations as $registrationId => $registration) {
        $tickets = ev_RegistrationTicketScanner::ticketsForRegistration(
            $registration,
            $seatsByRegistration[$registrationId] ?? array()
        );
        $resolved = ev_RegistrationTicketScanner::resolveTicket($registration, $tickets, $barcode);
        if ($resolved !== null) {
            $match = $resolved;
            $matchedRegistration = $registration;
            $matchedTickets = $tickets;
            break;
        }
    }

    if ($match === null || $matchedRegistration === null) {
        crmevent_scan_response(404, array(
            'valid' => false,
            'scanned' => false,
            'error' => 'Ticket barcode was not found.',
        ));
    }

    if (!ev_RegistrationTicketScanner::isCheckinAllowed($matchedRegistration->registration_status)) {
        crmevent_scan_response(409, array(
            'valid' => false,
            'scanned' => false,
            'reason' => 'registration_not_active',
            'registration_status' => (string) $matchedRegistration->registration_status,
        ));
    }

    $scans = ev_RegistrationTicketScanner::decodeScans($matchedRegistration->scanned_ticket_data ?? '');
    $alreadyScanned = array_key_exists($barcode, $scans);
    if ($alreadyScanned) {
        crmevent_scan_response(200, array(
            'valid' => true,
            'scanned' => false,
            'already_scanned' => true,
            'scanned_at' => (string) $scans[$barcode],
            'registration_id' => (string) $matchedRegistration->id,
            'event_id' => (string) $matchedRegistration->event_id,
            'event_name' => (string) ($matchedRegistration->event_name ?? ''),
            'ticket' => $match,
        ));
    }

    $registration = BeanFactory::getBean('ev_Registrations', (string) $matchedRegistration->id);
    if (!$registration) {
        throw new RuntimeException('Unable to load the matched registration.');
    }
    if ($hasUserSession && !$registration->ACLAccess('edit')) {
        crmevent_scan_response(403, array('valid' => false, 'error' => 'You are not authorized to check in this registration.'));
    }

    $scannedAt = gmdate('Y-m-d H:i:s');
    $scans[$barcode] = $scannedAt;
    $allTicketIds = ev_RegistrationTicketScanner::ticketIds($matchedRegistration, $matchedTickets);
    $checkinComplete = count(array_intersect($allTicketIds, array_keys($scans))) === count($allTicketIds);

    $registration->scanned_ticket_data = json_encode($scans);
    if (empty($registration->checked_in_at)) {
        $registration->checked_in_at = $scannedAt;
    }
    if ($checkinComplete) {
        $registration->registration_status = 'Checked_In';
    }
    $registration->save();

    crmevent_scan_response(200, array(
        'valid' => true,
        'scanned' => true,
        'already_scanned' => false,
        'scanned_at' => $scannedAt,
        'checkin_complete' => $checkinComplete,
        'registration_id' => (string) $registration->id,
        'event_id' => (string) $registration->event_id,
        'event_name' => (string) ($matchedRegistration->event_name ?? ''),
        'confirmation_number' => (string) $registration->name,
        'ticket' => $match,
    ));
} catch (Throwable $exception) {
    LoggerManager::getLogger()->error('CRMEvent ticket scan failed: ' . $exception->getMessage());
    crmevent_scan_response(500, array('valid' => false, 'error' => 'Unable to process the ticket scan.'));
}
