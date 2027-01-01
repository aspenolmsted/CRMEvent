<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

@ini_set('display_errors', '0');
while (ob_get_level() > 0) {
    ob_end_clean();
}

require_once 'modules/ev_Registrations/CRMEventWallet.php';

function crmevent_wallet_json($status, array $payload)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($payload);
    exit;
}

$action = (string) ($_GET['action'] ?? '');
$regId  = CRMEventWallet::cleanId((string) ($_GET['r'] ?? ''));
$index  = (int) ($_GET['t'] ?? -1);
$token  = (string) ($_GET['token'] ?? '');

if (!in_array($action, array('apple', 'google'), true) || $regId === '' || $index < 0) {
    crmevent_wallet_json(400, array('error' => 'Invalid wallet request.'));
}
if (!CRMEventWallet::verifyTicketToken($regId, $index, $token)) {
    crmevent_wallet_json(403, array('error' => 'Invalid or expired wallet link.'));
}

$data = CRMEventWallet::ticketData($regId, $index);
if ($data === null) {
    crmevent_wallet_json(404, array('error' => 'Ticket not found or no longer valid.'));
}

try {
    if ($action === 'apple') {
        $pass = CRMEventWallet::buildApplePass($data);
        header('Content-Type: application/vnd.apple.pkpass');
        header('Content-Disposition: attachment; filename="' . $pass['name'] . '"');
        header('Content-Length: ' . strlen($pass['binary']));
        echo $pass['binary'];
        exit;
    }

    $url = CRMEventWallet::googleSaveUrl($data);
    // phpcs:ignore -- external Google Wallet save URL
    header('Location: ' . $url, true, 302);
    exit;
} catch (Throwable $exception) {
    LoggerManager::getLogger()->error('CRMEvent wallet pass failed: ' . $exception->getMessage());
    crmevent_wallet_json(503, array('error' => $exception->getMessage()));
}
