<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

if (!ACLController::checkAccess('ev_Registrations', 'edit', true)
    || !ACLController::checkAccess('ev_TicketTypes', 'view', true)) {
    http_response_code(403);
    echo json_encode(array('error' => 'You cannot view this quote.'));
    exit;
}

$eventId = preg_replace('/[^a-zA-Z0-9\-]/', '', (string) ($_POST['event_id'] ?? $_GET['event_id'] ?? ''));
$selection = $_POST['selected_ticket_type_map'] ?? null;
if ($selection !== null) {
    try {
        require_once 'modules/ev_Registrations/CRMEventStaffSelection.php';
        $registrationId = preg_replace('/[^a-zA-Z0-9\-]/', '', (string) ($_POST['registration_id'] ?? ''));
        if ($registrationId !== '') {
            $existing = BeanFactory::getBean('ev_Registrations', $registrationId);
            if (!$existing || empty($existing->id) || !$existing->ACLAccess('edit')) {
                throw new RuntimeException('Registration not found.');
            }
        }
        $registration = (object) [
            'id' => $registrationId, 'event_id' => $eventId,
            'selected_seat_ids' => (string) ($_POST['selected_seat_ids'] ?? '[]'),
            'selected_ticket_type_map' => (string) $selection,
        ];
        $subtotal = CRMEventStaffSelection::calculate($registration);
        require_once 'modules/ev_PackageSubscriptions/CRMEventFees.php';
        $event = BeanFactory::getBean('FP_events', $eventId);
        if (!$event || empty($event->id) || !$event->ACLAccess('view')) {
            throw new RuntimeException('Event not found.');
        }
        $settings = CRMEventFees::forPurchase(CRMEventFees::settings(), 'single', !empty($event->exclude_fees_c));
        $fee = CRMEventFees::amount($settings, $subtotal, $registration->quantity);
        echo json_encode(['subtotal' => $subtotal, 'fee' => $fee, 'total' => round($subtotal + $fee, 2)]);
    } catch (Throwable $e) {
        http_response_code(400);
        echo json_encode(['error' => $e->getMessage()]);
    }
    return;
}
$typeId = preg_replace('/[^a-zA-Z0-9\-]/', '', (string) ($_GET['ticket_type_id'] ?? ''));
$quantity = filter_var($_GET['quantity'] ?? null, FILTER_VALIDATE_INT);
$db = DBManagerFactory::getInstance();
$escapedEvent = $db->quote($eventId);
$escapedType = $db->quote($typeId);
$link = $db->query("SELECT id FROM ev_event_ticket_types WHERE event_id = '{$escapedEvent}'
    AND ticket_type_id = '{$escapedType}' AND deleted = 0");
if (!$link) {
    http_response_code(500);
    echo json_encode(array('error' => 'Unable to load event ticket types.'));
    exit;
}
$type = $typeId !== '' ? BeanFactory::getBean('ev_TicketTypes', $typeId) : null;
if (!$type || empty($type->id) || !$db->fetchByAssoc($link)
    || $quantity === false || $quantity < 1) {
    http_response_code(400);
    echo json_encode(array('error' => 'Select an event, its ticket type, and a positive quantity.'));
    exit;
}

require_once 'modules/ev_PackageSubscriptions/CRMEventFees.php';
$subtotal = round((float) $type->price, 2) * $quantity;
try {
    $event = BeanFactory::getBean('FP_events', $eventId);
    if (!$event || empty($event->id)) {
        throw new RuntimeException('Unable to load event fee settings.');
    }
    $settings = CRMEventFees::forPurchase(CRMEventFees::settings(), 'single', !empty($event->exclude_fees_c));
    $fee = CRMEventFees::amount($settings, $subtotal, $quantity);
} catch (RuntimeException $e) {
    http_response_code(500);
    echo json_encode(array('error' => $e->getMessage()));
    exit;
}
echo json_encode(array('subtotal' => $subtotal, 'fee' => $fee, 'total' => round($subtotal + $fee, 2)));
