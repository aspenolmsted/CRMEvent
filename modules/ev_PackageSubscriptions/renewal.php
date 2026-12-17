<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

function crmevent_renewal_response(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    crmevent_renewal_response(405, array('error' => 'Method not allowed.'));
    return;
}

$input = json_decode((string) file_get_contents('php://input'), true);
$session = is_array($input) && is_string($input['session'] ?? null) ? $input['session'] : '';
if (!preg_match('/\A[a-zA-Z0-9,-]{1,128}\z/', $session)) {
    crmevent_renewal_response(401, array('error' => 'Authentication required.'));
    return;
}

if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}
session_id($session);
if (!session_start() || session_id() !== $session) {
    crmevent_renewal_response(401, array('error' => 'Authentication required.'));
    return;
}
require_once 'service/v4_1/SugarWebServiceUtilv4_1.php';
require_once 'soap/SoapError.php';
$helper = new SugarWebServiceUtilv4_1();
$error = new SoapError();
if (!$helper->checkSessionAndModuleAccess($session, 'invalid_session', 'ev_PackageSubscriptions', 'write', 'no_access', $error)
    || !$helper->check_modules_access($GLOBALS['current_user'], 'ev_Registrations', 'write')
    || !ACLController::checkAccess('ev_PackageSubscriptions', 'edit', true)
    || !ACLController::checkAccess('ev_Registrations', 'edit', true)) {
    crmevent_renewal_response(403, array('error' => 'Renewal access denied.'));
    return;
}
session_write_close();

require_once 'modules/ev_PackageSubscriptions/CRMEventRenewal.php';
try {
    $operation = is_string($input['operation'] ?? null) ? $input['operation'] : '';
    $subscription = is_string($input['subscription_id'] ?? null) ? $input['subscription_id'] : '';
    $contact = is_string($input['contact_id'] ?? null) ? $input['contact_id'] : '';
    switch ($operation) {
        case 'quote':
            $result = CRMEventRenewal::quote($subscription, $contact);
            break;
        case 'claim':
            $currency = is_string($input['currency'] ?? null) ? $input['currency'] : '';
            $result = CRMEventRenewal::claim($subscription, $contact, $input['expected_total'] ?? null, $currency);
            break;
        case 'status':
            $result = CRMEventRenewal::status($subscription, $contact);
            break;
        case 'complete':
            $attempt = is_string($input['attempt_id'] ?? null) ? $input['attempt_id'] : '';
            $transaction = is_string($input['transaction_id'] ?? null) ? $input['transaction_id'] : '';
            $result = CRMEventRenewal::complete($subscription, $contact, $attempt, $transaction);
            break;
        default:
            throw new InvalidArgumentException('Invalid renewal operation.');
    }
    crmevent_renewal_response(200, $result);
} catch (InvalidArgumentException $e) {
    crmevent_renewal_response(400, array('error' => $e->getMessage()));
} catch (RuntimeException $e) {
    $GLOBALS['log']->error('CRMEvent renewal: ' . $e->getMessage());
    crmevent_renewal_response(409, array('error' => $e->getMessage()));
} catch (Throwable $e) {
    $GLOBALS['log']->error('CRMEvent renewal failed: ' . $e->getMessage());
    crmevent_renewal_response(500, array('error' => 'Renewal failed. Contact the organizer.'));
}
