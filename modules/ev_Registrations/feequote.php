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

$eventId = preg_replace('/[^a-zA-Z0-9\-]/', '', (string) ($_GET['event_id'] ?? ''));
$typeId = preg_replace('/[^a-zA-Z0-9\-]/', '', (string) ($_GET['ticket_type_id'] ?? ''));
$quantity = filter_var($_GET['quantity'] ?? null, FILTER_VALIDATE_INT);
$type = $typeId !== '' ? BeanFactory::getBean('ev_TicketTypes', $typeId) : null;
if (!$type || empty($type->id) || (string) $type->event_id !== $eventId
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
