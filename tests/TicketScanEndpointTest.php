<?php

define('sugarEntry', true);

function checkTicketScan($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

require_once __DIR__ . '/../modules/ev_Registrations/ev_RegistrationTicketRenderer.php';
require_once __DIR__ . '/../modules/ev_Registrations/ev_RegistrationTicketScanner.php';

$registration = (object) [
    'id' => 'registration-1',
    'quantity' => 2,
    'registration_status' => 'Paid',
];
$seats = [
    ['id' => 'seat-a', 'name' => 'A-1', 'ticket_type_name' => 'VIP'],
    ['id' => 'seat-b', 'name' => 'A-2', 'ticket_type_name' => 'Standard'],
];
$firstId = ev_RegistrationTicketRenderer::makeTicketId($registration->id, 'seat-a', 1);
$secondId = ev_RegistrationTicketRenderer::makeTicketId($registration->id, 'seat-b', 2);

checkTicketScan(ev_RegistrationTicketScanner::normalizeBarcode(strtolower($firstId)) === $firstId, 'Barcode normalization failed');
checkTicketScan(ev_RegistrationTicketScanner::normalizeBarcode('not-a-ticket') === '', 'Invalid barcode was accepted');
checkTicketScan(
    ev_RegistrationTicketScanner::resolveTicket($registration, $seats, $secondId)['seat_name'] === 'A-2',
    'Second ticket did not resolve to its seat'
);
checkTicketScan(
    ev_RegistrationTicketScanner::resolveTicket($registration, $seats, $firstId)['number'] === 1,
    'First ticket number is incorrect'
);
checkTicketScan(
    count(ev_RegistrationTicketScanner::ticketIds($registration, $seats)) === 2,
    'Ticket identifier list is incomplete'
);
checkTicketScan(
    count(ev_RegistrationTicketScanner::ticketsForRegistration($registration, [])) === 2,
    'General-admission quantity was not respected'
);
$gaFirst = ev_RegistrationTicketRenderer::makeTicketId($registration->id, '', 1);
$gaSecond = ev_RegistrationTicketRenderer::makeTicketId($registration->id, '', 2);
$registration->quantity = 1;
$registration->selected_ticket_type_map = '{"GA-2":"type"}';
$remainingGa = ev_RegistrationTicketScanner::ticketsForRegistration($registration, []);
checkTicketScan(ev_RegistrationTicketScanner::resolveTicket($registration, $remainingGa, $gaFirst) === null,
    'A returned general-admission ticket remained valid');
checkTicketScan(ev_RegistrationTicketScanner::resolveTicket($registration, $remainingGa, $gaSecond) !== null,
    'The remaining general-admission ticket changed barcode after a return');
checkTicketScan(ev_RegistrationTicketScanner::isCheckinAllowed('Paid'), 'Paid registration was rejected');
checkTicketScan(!ev_RegistrationTicketScanner::isCheckinAllowed('Cancelled'), 'Cancelled registration was accepted');
checkTicketScan(
    ev_RegistrationTicketScanner::decodeScans('{"EV-AAAAAAAAAAAAAAAAAA":"2026-12-10 08:00:00"}')[$firstId] ?? null === null,
    'Existing scan data was not decoded'
);

$entryPointRegistry = array();
require __DIR__ . '/../manifest.php';
$copyTargets = array_column($installdefs['copy'], 'to');
checkTicketScan(in_array('modules/ev_Registrations', $copyTargets, true), 'Registration endpoint is not packaged');

require __DIR__ . '/../custom/Extension/application/Ext/EntryPointRegistry/crmevent_scan_ticket.php';
checkTicketScan(
    ($entry_point_registry['crmevent_scan_ticket']['file'] ?? '') === 'modules/ev_Registrations/scanTicket.php',
    'Ticket scan entry point is missing'
);
