<?php

define('sugarEntry', true);
date_default_timezone_set('America/New_York');

function checkPdfIntegration($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

require_once __DIR__ . '/../modules/AOS_PDF_Templates/samples/smpl_Order_Confirmation.php';
require_once __DIR__ . '/../modules/AOS_PDF_Templates/samples/smpl_Ticket.php';
require_once __DIR__ . '/../modules/ev_Registrations/ev_RegistrationTicketRenderer.php';

$confirmation = new smpl_Order_Confirmation();
$ticket = new smpl_Ticket();

checkPdfIntegration($confirmation->getType() === 'ev_Registrations', 'Order confirmation type is incorrect');
checkPdfIntegration($ticket->getType() === 'ev_Registrations', 'Ticket type is incorrect');
checkPdfIntegration(strpos($confirmation->getBody(), '$ev_registrations_name') !== false, 'Order confirmation is missing the confirmation code');
checkPdfIntegration(strpos($confirmation->getBody(), '$event_name_name') !== false, 'Order confirmation is missing the event name');
checkPdfIntegration(strpos($confirmation->getBody(), '$ev_registrations_amount_paid') !== false, 'Order confirmation is missing the paid amount');
checkPdfIntegration(strpos($confirmation->getBody(), '$ev_registrations_timeslot_display') !== false, 'Order confirmation is missing the registration timeslot');
checkPdfIntegration(strpos($ticket->getBody(), '{CRM_EVENT_TICKET_PAGES}') !== false, 'Ticket is missing its generation marker');
checkPdfIntegration(strpos($ticket->getBody(), '$event_name_name') !== false, 'Ticket editor preview is missing its layout');
checkPdfIntegration(strpos($ticket->getBody(), '$ev_registrations_timeslot_display') !== false, 'Ticket template is missing the registration timeslot');
checkPdfIntegration(strpos($ticket->getBody(), '$ev_registrations_ticket_barcode') !== false, 'Ticket barcode is not a merge field');
checkPdfIntegration(strpos($ticket->getBody(), '$ev_registrations_ticket_id') !== false, 'Ticket ID is not a merge field');

$registration = (object) [
    'id' => 'registration-1',
    'name' => 'CONFIRM1',
    'registration_status' => 'Paid',
    'quantity' => 2,
    'timeslot_start' => '2026-12-20 14:30:00',
    'ticket_type_name' => 'Standard',
    'event_name' => 'Concert',
    'contact_name' => 'Patron',
];
$event = (object) ['name' => 'Concert', 'date_start' => '2026-12-20 19:00:00'];
$contact = (object) ['first_name' => 'Test', 'last_name' => 'Patron'];
$ticketPages = ev_RegistrationTicketRenderer::buildPages(
    $registration,
    [
        ['id' => 'seat-a', 'name' => 'A-1', 'ticket_type_name' => 'VIP'],
        ['id' => 'seat-b', 'name' => 'A-2', 'ticket_type_name' => 'Standard'],
    ],
    $event,
    $contact
);
checkPdfIntegration(substr_count($ticketPages, 'Barcode placeholder') === 2, 'Expected one barcode placeholder per seat');
checkPdfIntegration(substr_count($ticketPages, '2026-12-20 9:30 AM EST') === 2, 'Expected the local registration timeslot on each ticket');
checkPdfIntegration(substr_count($ticketPages, 'page-break-before: always') === 1, 'Expected one page break between seat tickets');
$seatATicketId = ev_RegistrationTicketRenderer::makeTicketId('registration-1', 'seat-a', 1);
$seatBTicketId = ev_RegistrationTicketRenderer::makeTicketId('registration-1', 'seat-b', 2);
checkPdfIntegration(strlen($seatATicketId) === 21, 'Barcode ticket ID is too long or short');
checkPdfIntegration(strpos($ticketPages, $seatATicketId) !== false, 'Seat ticket ID is missing');
checkPdfIntegration(strpos($ticketPages, $seatBTicketId) !== false, 'Second seat ticket ID is missing');
checkPdfIntegration($seatATicketId !== $seatBTicketId, 'Seat ticket IDs are not unique');

$generalAdmissionPages = ev_RegistrationTicketRenderer::buildPages($registration, [], $event, $contact);
checkPdfIntegration(substr_count($generalAdmissionPages, 'Barcode placeholder') === 2, 'Expected one barcode placeholder per general-admission ticket');
checkPdfIntegration(strpos($generalAdmissionPages, 'General Admission 2 of 2') !== false, 'Second general-admission ticket is missing');
$registrationWithoutTimeslot = clone $registration;
$registrationWithoutTimeslot->timeslot_start = '';
$legacyTicketPages = ev_RegistrationTicketRenderer::buildPages($registrationWithoutTimeslot, [], $event, $contact);
checkPdfIntegration(strpos($legacyTicketPages, '<strong>Timeslot:</strong>') === false, 'Legacy tickets should omit an empty timeslot');

if (!class_exists('TCPDF2DBarcode')) {
    class TCPDF2DBarcode
    {
        public static $value;
        public static $type;

        public function __construct($value, $type)
        {
            self::$value = $value;
            self::$type = $type;
        }

        public function getBarcodeArray()
        {
            return ['num_rows' => 2, 'num_cols' => 2, 'bcode' => [[1, 0], [0, 1]]];
        }
    }
}
$barcodeHtml = ev_RegistrationTicketRenderer::buildBarcodeHtml($seatATicketId);
checkPdfIntegration(strpos($barcodeHtml, '<img src="') !== false, 'QR image HTML was not generated');
checkPdfIntegration(TCPDF2DBarcode::$value === $seatATicketId, 'QR value is not the ticket ID');
checkPdfIntegration(TCPDF2DBarcode::$type === 'QRCODE,H', 'Barcode is not a high-correction QR code');
if (preg_match('/src="([^"]+)"/', $barcodeHtml, $m)) {
    checkPdfIntegration(is_file($m[1]), 'QR image file was not written');
    @unlink($m[1]);
}
require __DIR__ . '/../manifest.php';

$copyTargets = array_column($installdefs['copy'], 'to');
checkPdfIntegration(
    in_array('modules/AOS_PDF_Templates/samples/smpl_Order_Confirmation.php', $copyTargets, true),
    'Order confirmation sample is not installed'
);
checkPdfIntegration(
    in_array('modules/AOS_PDF_Templates/samples/smpl_Ticket.php', $copyTargets, true),
    'Ticket sample is not installed'
);
checkPdfIntegration(
    version_compare($manifest['version'], '1.0.29', '>='),
    'Package version was not updated'
);

$retrieveHookFound = false;
foreach ($installdefs['logic_hooks'] as $logicHook) {
    if (($logicHook['module'] ?? '') === 'ev_Registrations'
        && ($logicHook['hook'] ?? '') === 'after_retrieve'
        && ($logicHook['function'] ?? '') === 'afterRetrieveRegistration') {
        $retrieveHookFound = true;
        break;
    }
}
checkPdfIntegration($retrieveHookFound, 'Ticket page after-retrieve hook is not installed');

$entry_point_registry = array();
require __DIR__ . '/../custom/Extension/application/Ext/EntryPointRegistry/crmevent_registration_pdf.php';
checkPdfIntegration(
    ($entry_point_registry['crmeventRegistrationPdf']['file'] ?? '') === 'modules/ev_Registrations/generatePdf.php',
    'Registration PDF entry point is missing'
);

$registrationPdfSource = file_get_contents(__DIR__ . '/../modules/ev_Registrations/generatePdf.php');
$rendererSource = file_get_contents(__DIR__ . '/../modules/ev_Registrations/ev_RegistrationTicketRenderer.php');
checkPdfIntegration(
    strpos($registrationPdfSource, '{CRM_EVENT_TICKET_PAGES}') !== false
        && strpos($registrationPdfSource, '$pdf->writeBlankPage()') !== false
        && strpos($rendererSource, 'getBarcodeArray') !== false,
    'Registration PDF generator does not render one TCPDF QR image on an explicit ticket page'
);

$vardefsSource = file_get_contents(__DIR__ . '/../modules/ev_Registrations/vardefs.php');
foreach (array('ticket_id', 'ticket_barcode', 'ticket_seat_name', 'ticket_number', 'ticket_count') as $mergeField) {
    checkPdfIntegration(strpos($vardefsSource, "'{$mergeField}' => [") !== false, "Missing PDF merge field: {$mergeField}");
}
checkPdfIntegration(
    strpos($vardefsSource, "'timeslot_start' => [") !== false
        && strpos($vardefsSource, "'vname' => 'LBL_TIMESLOT_START_UTC'") !== false
        && strpos($vardefsSource, "'dbType' => 'datetime'") !== false
        && strpos($vardefsSource, 'UTC slot start datetime stored in the database.') !== false,
    'Registration timeslot UTC database field is missing or not explicitly UTC'
);

$pdfLanguageInstalled = false;
foreach ($installdefs['language'] as $languageDefinition) {
    if ($languageDefinition['to_module'] === 'AOS_PDF_Templates'
        && $languageDefinition['language'] === 'en_us') {
        $pdfLanguageInstalled = true;
        break;
    }
}
checkPdfIntegration($pdfLanguageInstalled, 'PDF sample language is not installed');

$app_strings = [];
$app_list_strings = [];
require __DIR__ . '/../custom/Extension/application/Ext/Language/en_us.ev_events.php';
checkPdfIntegration(
    $app_list_strings['pdf_template_type_dom']['ev_Registrations'] === 'Event Order Confirmations and Tickets',
    'Registration PDF template type is missing'
);

$mod_strings = [];
require __DIR__ . '/../custom/Extension/modules/AOS_PDF_Templates/Ext/Language/en_us.ev_events.php';
checkPdfIntegration($mod_strings['LBL_ORDER_CONFIRMATION'] === 'Event Order Confirmation', 'Order confirmation label is missing');
checkPdfIntegration($mod_strings['LBL_TICKET'] === 'Event Ticket - One Per Seat', 'Ticket label is missing');

$viewdefs = [];
require __DIR__ . '/../modules/ev_Registrations/metadata/detailviewdefs.php';
$registrationDetailPanels = $viewdefs['ev_Registrations']['DetailView']['panels'];
$registrationDetailFields = [];
array_walk_recursive($registrationDetailPanels, static function ($value) use (&$registrationDetailFields) {
    $registrationDetailFields[] = $value;
});
checkPdfIntegration(in_array('timeslot_start', $registrationDetailFields, true), 'Registration detail view is missing the timeslot');
$buttons = $viewdefs['ev_Registrations']['DetailView']['templateMeta']['form']['buttons'];
checkPdfIntegration(
    strpos($buttons[3]['customCode'], "showPopup('pdf')") !== false
        && strpos($buttons[3]['customCode'], "showPopup('emailpdf')") !== false,
    'Registration detail view is missing the Print or Email PDF action'
);
checkPdfIntegration(
    strpos(file_get_contents(__DIR__ . '/../modules/ev_Registrations/views/view.detail.php'), 'name="task" value="pdf"') !== false,
    'Registration PDF template selector does not include an action field'
);
checkPdfIntegration(
    strpos($registrationPdfSource, "outputPDF(\$sugar_config['upload_dir'] . 'attachfile.pdf', 'F')") !== false
        && strpos($registrationPdfSource, 'send_email($registration, $registration->module_dir') !== false,
    'Email PDF action does not attach the generated registration PDF'
);

echo "PDF template integration tests passed\n";
