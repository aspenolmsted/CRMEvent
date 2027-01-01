<?php

define('sugarEntry', true);

$sugar_config = array('unique_key' => 'test-secret-key');

function checkPki($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

require_once __DIR__ . '/../modules/ev_Registrations/CRMEventTicketCrypto.php';
require_once __DIR__ . '/../modules/ev_Registrations/CRMEventWallet.php';
require_once __DIR__ . '/../modules/ev_Registrations/ev_RegistrationTicketScanner.php';

// Legacy unsigned ticket ids still parse.
$legacy = ev_RegistrationTicketScanner::parseBarcode('ev-0123456789abcdef01');
checkPki(is_array($legacy) && $legacy['ticket_id'] === 'EV-0123456789ABCDEF01', 'Legacy ticket id did not parse');
checkPki($legacy['signature_valid'] === null, 'Legacy ticket id should be unsigned');
checkPki(ev_RegistrationTicketScanner::normalizeBarcode('not-a-ticket') === '', 'Garbage barcode was accepted');

// Malformed EVT2 tokens are rejected.
checkPki(CRMEventTicketCrypto::parseToken('EVT2.bad') === null, 'Truncated token parsed');
checkPki(CRMEventTicketCrypto::parseToken('EVT2.k.' . str_repeat('A', 10)) === null, 'Token missing signature parsed');

// Wallet ticket tokens round-trip and reject tampering.
$token = CRMEventWallet::ticketToken('reg-123', 2);
checkPki(CRMEventWallet::verifyTicketToken('reg-123', 2, $token), 'Wallet token did not verify');
checkPki(!CRMEventWallet::verifyTicketToken('reg-123', 3, $token), 'Wallet token accepted wrong ticket index');
checkPki(!CRMEventWallet::verifyTicketToken('reg-124', 2, $token), 'Wallet token accepted wrong registration');
checkPki(!CRMEventWallet::verifyTicketToken('reg-123', 2, $token . 'x'), 'Wallet token accepted tampered value');

// Signed token round-trip when libsodium is available.
if (function_exists('sodium_crypto_sign_keypair')) {
    $tmpDir = sys_get_temp_dir() . '/crmevent_test_keys_' . bin2hex(random_bytes(4));
    mkdir($tmpDir, 0700, true);
    $sugar_config['crmevent_key_dir'] = $tmpDir;
    try {
        $signed = CRMEventTicketCrypto::signTicketPayload(array(
            'ticket_id'       => 'EV-0123456789ABCDEF01',
            'registration_id' => 'reg-1',
            'event_id'        => 'event-1',
            'event_name'      => 'Gala',
            'seat_id'         => 'seat-a',
            'seat_name'       => 'A-1',
            'ticket_type'     => 'VIP',
        ));
        checkPki(strpos($signed, 'EVT2.') === 0, 'Signed token missing prefix');
        $parsed = CRMEventTicketCrypto::parseToken($signed);
        checkPki(is_array($parsed) && $parsed['ticket_id'] === 'EV-0123456789ABCDEF01', 'Signed token ticket id mismatch');
        checkPki($parsed['signature_valid'] === true, 'Freshly signed token failed verification');
        checkPki($parsed['payload']['en'] === 'Gala', 'Signed payload lost event name');

        // Tampered payload must fail verification.
        $parts = explode('.', $signed);
        $parts[2] = CRMEventTicketCrypto::base64UrlEncode('{"v":2,"t":"EV-000000000000000000","r":"x"}');
        $tampered = implode('.', $parts);
        $parsedTampered = CRMEventTicketCrypto::parseToken($tampered);
        checkPki($parsedTampered['signature_valid'] === false, 'Tampered token verified');

        // Public info endpoint shape.
        $info = CRMEventTicketCrypto::publicInfo();
        checkPki($info['algorithm'] === 'ed25519' && strlen($info['public_key']) === 64, 'Public key info malformed');
    } finally {
        foreach (glob($tmpDir . '/*') ?: array() as $f) {
            @unlink($f);
        }
        @rmdir($tmpDir);
    }
} else {
    echo "SKIP: libsodium not available; signed-token round-trip not tested\n";
}

echo "TicketPkiTest: OK\n";
