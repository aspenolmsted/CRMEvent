<?php

define('sugarEntry', true);
require __DIR__ . '/../modules/ev_Registrations/CRMEventStaffReturn.php';

function assertStaffReturn($condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function assertStaffReturnFails(callable $callback, string $expected): void
{
    try {
        $callback();
    } catch (RuntimeException $e) {
        assertStaffReturn(strpos($e->getMessage(), $expected) !== false, 'Unexpected error: ' . $e->getMessage());
        return;
    }
    throw new RuntimeException('Expected failure: ' . $expected);
}

$registration = (object) [
    'id' => 'registration-1',
    'registration_status' => 'Paid',
    'quantity' => 3,
    'amount_paid' => '32.00',
    'ticket_type_id' => '',
    'selected_seat_ids' => '[]',
    'selected_ticket_type_map' => '{"GA-1":"adult","GA-2":"adult","GA-3":"child"}',
    'selected_ticket_price_map' => '{"GA-1":10,"GA-2":10,"GA-3":8}',
    'scanned_ticket_data' => '{}',
    'checked_in_at' => '',
];
$future = gmdate('Y-m-d H:i:s', time() + 86400);
$past = gmdate('Y-m-d H:i:s', time() - 86400);
$plan = CRMEventStaffReturn::plan($registration, ['GA-2'], $future, false, 400);
assertStaffReturn($plan['ticket_cents'] === 1000, 'Ticket price was incorrect.');
assertStaffReturn($plan['remaining_ids'] === ['GA-1', 'GA-3'], 'Remaining GA identities changed.');
assertStaffReturn($plan['selected_ticket_type_map'] === ['GA-1' => 'adult', 'GA-3' => 'child'], 'Ticket types changed.');
assertStaffReturn($plan['selected_ticket_price_map'] === ['GA-1' => 10, 'GA-3' => 8], 'Ticket prices changed.');
assertStaffReturn($plan['quantity'] === 2, 'Remaining quantity was incorrect.');
assertStaffReturnFails(static function () use ($registration, $future) {
    CRMEventStaffReturn::plan($registration, ['GA-4'], $future, false, 400);
}, 'no longer available');
assertStaffReturnFails(static function () use ($registration, $future) {
    CRMEventStaffReturn::plan($registration, ['GA-1', 'GA-1'], $future, false, 400);
}, 'distinct tickets');
assertStaffReturnFails(static function () use ($registration, $future) {
    CRMEventStaffReturn::plan($registration, [['GA-1']], $future, false, 400);
}, 'distinct tickets');
assertStaffReturnFails(static function () use ($registration, $past) {
    CRMEventStaffReturn::plan($registration, ['GA-1'], $past, false, 400);
}, 'override');
assertStaffReturn(CRMEventStaffReturn::plan($registration, ['GA-1'], $past, true, 400)['override_required'], 'Override not recorded.');
assertStaffReturnFails(static function () use ($registration) {
    CRMEventStaffReturn::plan($registration, ['GA-1'], '', false, 400);
}, 'override');

$barcode = ev_RegistrationTicketRenderer::makeTicketId('registration-1', 'GA-3', 1);
$registration->scanned_ticket_data = json_encode([$barcode => '2026-01-01 12:00:00']);
assertStaffReturnFails(static function () use ($registration, $future) {
    CRMEventStaffReturn::plan($registration, ['GA-3'], $future, false, 400);
}, 'override');
assertStaffReturn(!CRMEventStaffReturn::plan($registration, ['GA-1'], $future, false, 400)['override_required'], 'Unscanned ticket required override.');

$registration->selected_ticket_price_map = '{"GA-1":10}';
assertStaffReturnFails(static function () use ($registration, $future) {
    CRMEventStaffReturn::plan($registration, ['GA-1'], $future, false, 400);
}, 'prices are incomplete');
$registration->selected_ticket_price_map = '{"GA-1":10,"GA-2":10,"GA-3":20}';
assertStaffReturnFails(static function () use ($registration, $future) {
    CRMEventStaffReturn::plan($registration, ['GA-1'], $future, false, 400);
}, 'exceed the amount paid');
$registration->registration_status = 'Pending';
assertStaffReturnFails(static function () use ($registration, $future) {
    CRMEventStaffReturn::plan($registration, ['GA-1'], $future, false, 400);
}, 'confirmed or paid');

echo "Staff return planning tests passed.\n";
