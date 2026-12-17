<?php
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
if (!ACLController::checkAccess('ev_Registrations', 'edit', true)
    || !ACLController::checkAccess('ev_TicketTypes', 'view', true)) {
    http_response_code(403);
    echo json_encode(['error' => 'You cannot view ticket types.']);
    exit;
}
$eventId = preg_replace('/[^a-zA-Z0-9\-]/', '', (string) ($_GET['event_id'] ?? ''));
$event = $eventId !== '' ? BeanFactory::getBean('FP_events', $eventId) : null;
if (!$event || empty($event->id) || !$event->ACLAccess('view')) {
    http_response_code(404);
    echo json_encode(['error' => 'Event not found.']);
    exit;
}
$channel = ($_GET['channel'] ?? '') === 'package' ? 'available_package' : 'available_single';
require_once 'modules/ev_TicketTypes/CRMEventTicketTypePricing.php';
$db = DBManagerFactory::getInstance();
$escapedEvent = $db->quote($eventId);
$result = $db->query("SELECT tt.id, tt.name, tt.price, tt.seat_type, tt.seat_type_prices FROM ev_ticket_types tt
    INNER JOIN ev_event_ticket_types ett ON ett.ticket_type_id = tt.id AND ett.deleted = 0
    WHERE ett.event_id = '{$escapedEvent}' AND tt.deleted = 0 AND tt.status = 'Active'
    AND tt.{$channel} = 1 ORDER BY tt.price, tt.name");
if (!$result) {
    http_response_code(500);
    echo json_encode(['error' => 'Unable to load ticket types.']);
    exit;
}
$types = [];
while ($row = $db->fetchByAssoc($result)) {
    $type = BeanFactory::getBean('ev_TicketTypes', (string) $row['id']);
    if ($type && !empty($type->id) && $type->ACLAccess('view')) {
        try {
            $prices = CRMEventTicketTypePricing::prices($row);
        } catch (InvalidArgumentException $e) {
            http_response_code(500);
            echo json_encode(['error' => 'Invalid ticket type pricing.']);
            exit;
        }
        $types[] = [
            'id' => (string) $row['id'], 'name' => (string) $row['name'],
            'price' => (float) $row['price'],
            'seat_type' => trim((string) ($row['seat_type'] ?? '')) ?: 'Standard',
            'seat_type_prices' => (object) $prices,
        ];
    }
}
echo json_encode(['ticket_types' => $types]);
