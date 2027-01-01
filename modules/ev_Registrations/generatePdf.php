<?php

use SuiteCRM\PDF\Exceptions\PDFException;
use SuiteCRM\PDF\PDFWrapper;

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

if (empty($_REQUEST['uid']) || empty($_REQUEST['templateID'])) {
    sugar_die('Error retrieving record. This record may be deleted or you may not be authorized to view it.');
}

$task = (string) ($_REQUEST['task'] ?? 'pdf');
if (!in_array($task, array('pdf', 'emailpdf'), true)) {
    sugar_die('Invalid PDF action.');
}

require_once('modules/AOS_PDF_Templates/templateParser.php');
require_once('modules/AOS_PDF_Templates/AOS_PDF_Templates.php');
require_once('modules/ev_Registrations/ev_RegistrationTicketRenderer.php');

global $mod_strings, $sugar_config;

$registration = BeanFactory::getBean('ev_Registrations', (string) $_REQUEST['uid']);
if (!$registration || !$registration->ACLAccess('view')) {
    sugar_die('Error retrieving record. This record may be deleted or you may not be authorized to view it.');
}

$template = BeanFactory::getBean('AOS_PDF_Templates', (string) $_REQUEST['templateID']);
if (!$template || $template->type !== 'ev_Registrations' || (int) $template->active !== 1 || (int) $template->deleted !== 0) {
    sugar_die('Invalid PDF template.');
}

ev_RegistrationTicketRenderer::populateRegistration($registration);

$search = array(
    '/<script[^>]*?>.*?<\/script>/si',
    '/<address[^>]*?>/si',
    '/&(quot|#34);/i',
    '/&(amp|#38);/i',
    '/&(lt|#60);/i',
    '/&(gt|#62);/i',
    '/&(nbsp|#160);/i',
    '/&(iexcl|#161);/i',
    '/&(apos|#0*39);/',
    '/&#(\d+);/',
);
$replace = array('', '', '"', '&', '<', '>', ' ', chr(161), "'", 'chr(%1)');

$body = preg_replace($search, $replace, (string) $template->description);
$header = preg_replace($search, $replace, (string) $template->pdfheader);
$footer = preg_replace($search, $replace, (string) $template->pdffooter);
$ticketMarkers = array(
    '{CRM_EVENT_TICKET_PAGES}',
    '$ev_registrations_ticket_pages_html',
    '&#36;ev_registrations_ticket_pages_html',
);
$isTicketTemplate = false;
foreach ($ticketMarkers as $ticketMarker) {
    if (strpos((string) $body, $ticketMarker) !== false) {
        $isTicketTemplate = true;
    }
}
$ticketMergeFields = array(
    '$ev_registrations_ticket_id',
    '$ev_registrations_ticket_barcode',
    '$ev_registrations_ticket_seat_name',
    '$ev_registrations_ticket_number',
    '$ev_registrations_ticket_count',
);
foreach ($ticketMergeFields as $ticketMergeField) {
    if (strpos((string) $body, $ticketMergeField) !== false) {
        $isTicketTemplate = true;
    }
}
$body = str_replace('<p><pagebreak /></p>', '<pagebreak />', $body);
$body = preg_replace_callback(
    '/\{DATE\s+(.*?)\}/',
    static function ($matches) {
        return date($matches[1]);
    },
    (string) $body
);

$objects = array('ev_Registrations' => $registration->id);
$parsedHeader = templateParser::parse_template((string) $header, $objects);
$parsedFooter = templateParser::parse_template((string) $footer, $objects);
$fileName = ($mod_strings['LBL_PDF_NAME'] ?? 'Registration')
    . '_' . str_replace(' ', '_', (string) $registration->name) . '.pdf';

try {
    $pdf = PDFWrapper::getPDFEngine();
    $pdf->configurePDF(array(
        'mode' => 'en',
        'page_size' => $template->page_size,
        'font' => 'DejaVuSansCondensed',
        'margin_left' => $template->margin_left,
        'margin_right' => $template->margin_right,
        'margin_top' => $template->margin_top,
        'margin_bottom' => $template->margin_bottom,
        'margin_header' => $template->margin_header,
        'margin_footer' => $template->margin_footer,
        'orientation' => $template->orientation,
    ));
    $pdf->writeHeader($parsedHeader);
    $pdf->writeFooter($parsedFooter);

    if ($isTicketTemplate) {
        $ticketPages = buildTicketTemplate((string) $body, $registration, $objects);
        foreach ($ticketPages as $index => $printable) {
            if ($index > 0) {
                $pdf->writeBlankPage();
            }
            $pdf->writeHTML(str_replace("\n", '<br />', (string) $printable));
        }
    } else {
        $printable = templateParser::parse_template((string) $body, $objects);
        $pdf->writeHTML(str_replace("\n", '<br />', (string) $printable));
    }

    crmevent_sign_ticket_pdf($pdf, $registration);

    if ($task === 'pdf') {
        $pdf->outputPDF($fileName, 'D');
    } else {
        require_once('modules/AOS_PDF_Templates/sendEmail.php');
        $pdf->outputPDF($sugar_config['upload_dir'] . 'attachfile.pdf', 'F');
        $mod_strings['LBL_EMAIL_NAME'] = $mod_strings['LBL_EMAIL_NAME'] ?? 'Registration PDF';
        $sendEmail = new sendEmail();
        $sendEmail->send_email($registration, $registration->module_dir, '', $fileName, true);
    }
} catch (Throwable $exception) {
    LoggerManager::getLogger()->error(
        'CRMEvent PDF generation failed for registration ' . $registration->id . ': ' . $exception->getMessage()
    );
    sugar_die('Unable to generate the registration PDF.');
}

/**
 * Applies an X.509 signature to ticket PDFs when the TCPDF engine is in use.
 * Non-TCPDF engines and missing keys degrade gracefully to unsigned output.
 */
function crmevent_sign_ticket_pdf($pdf, $registration)
{
    global $sugar_config;
    if (isset($sugar_config['crmevent_pdf_signing']) && !$sugar_config['crmevent_pdf_signing']) {
        return;
    }
    try {
        require_once 'modules/ev_Registrations/CRMEventTicketCrypto.php';
        $files = CRMEventTicketCrypto::pdfSigningFiles();
        if ($files === null) {
            return;
        }
        $engine = isset($pdf->pdf) ? $pdf->pdf : null;
        if ($engine === null || !method_exists($engine, 'setSignature')) {
            return;
        }
        $engine->setSignature(
            $files['cert'],
            $files['key'],
            'CRMEvent ticket for registration ' . (string) ($registration->id ?? ''),
            false
        );
    } catch (Throwable $exception) {
        LoggerManager::getLogger()->error('CRMEvent PDF signing failed: ' . $exception->getMessage());
    }
}

function crmevent_pdf_event_name($registration)
{
    $eventId = (string) ($registration->event_id ?? '');
    if ($eventId === '') {
        return '';
    }
    $event = BeanFactory::getBean('FP_events', $eventId);

    return $event ? (string) $event->name : '';
}

function buildTicketTemplate($body, $registration, $objects)
{
    $tickets = ev_RegistrationTicketRenderer::getTickets($registration);
    $pages = array();
    $count = count($tickets);

    foreach ($tickets as $index => $ticket) {
        $seatId = (string) ($ticket['id'] ?? '');
        $ticketId = ev_RegistrationTicketRenderer::makeTicketId(
            (string) $registration->id,
            $seatId,
            $index + 1
        );
        $barcodeToken = '{CRM_EVENT_BARCODE_' . ($index + 1) . '}';
        $page = str_replace(
            array(
                '{CRM_EVENT_TICKET_PAGES}',
                '$ev_registrations_ticket_pages_html',
                '&#36;ev_registrations_ticket_pages_html',
                '$ev_registrations_ticket_id',
                '$ev_registrations_ticket_barcode',
                '$ev_registrations_ticket_seat_name',
                '$ev_registrations_ticket_number',
                '$ev_registrations_ticket_count',
            ),
            array(
                '',
                '',
                '',
                $ticketId,
                $barcodeToken,
                htmlspecialchars((string) ($ticket['name'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                (string) ($index + 1),
                (string) $count,
            ),
            $body
        );
        $page = templateParser::parse_template($page, $objects);
        $page = str_replace(
            $barcodeToken,
            ev_RegistrationTicketRenderer::buildBarcodeHtml($ticketId, array(
                'ticket_id'       => $ticketId,
                'registration_id' => (string) ($registration->id ?? ''),
                'event_id'        => (string) ($registration->event_id ?? ''),
                'event_name'      => crmevent_pdf_event_name($registration),
                'seat_id'         => $seatId,
                'seat_name'       => (string) ($ticket['name'] ?? ''),
                'ticket_type'     => (string) ($ticket['ticket_type_name'] ?? ''),
            )),
            $page
        );
        $pages[] = $page;
    }

    if (empty($pages)) {
        return '';
    }

    return $pages;
}

