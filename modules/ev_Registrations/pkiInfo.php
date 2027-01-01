<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

@ini_set('display_errors', '0');
while (ob_get_level() > 0) {
    ob_end_clean();
}

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: public, max-age=300');

require_once 'modules/ev_Registrations/CRMEventTicketCrypto.php';

try {
    echo json_encode(CRMEventTicketCrypto::publicInfo());
} catch (Throwable $exception) {
    http_response_code(500);
    echo json_encode(array('error' => 'PKI is not available.'));
}
exit;
