<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

/**
 * CRMEvent ticket PKI: Ed25519-signed QR payloads and X.509 PDF signatures.
 *
 * Keys are generated automatically on first use and stored outside the module
 * code in custom/crmevent_keys/ as PHP files (executed, never served as text)
 * protected by an .htaccess deny rule. Override the location with
 * $sugar_config['crmevent_key_dir'].
 */
class CRMEventTicketCrypto
{
    public const TOKEN_PREFIX = 'EVT2';
    public const TOKEN_VERSION = 2;

    /** Directory holding the key material. */
    public static function keyDir()
    {
        global $sugar_config;

        $dir = (string) ($sugar_config['crmevent_key_dir'] ?? '');
        if ($dir === '') {
            $dir = 'custom/crmevent_keys';
        }
        $dir = rtrim($dir, '/\\');
        if (!is_dir($dir)) {
            if (!@mkdir($dir, 0770, true) && !is_dir($dir)) {
                throw new RuntimeException('Unable to create the CRMEvent key directory: ' . $dir);
            }
        }
        self::protectDirectory($dir);

        return $dir;
    }

    private static function protectDirectory($dir)
    {
        $htaccess = $dir . DIRECTORY_SEPARATOR . '.htaccess';
        if (!is_file($htaccess)) {
            @file_put_contents($htaccess, "Require all denied\nDeny from all\n");
        }
        $index = $dir . DIRECTORY_SEPARATOR . 'index.html';
        if (!is_file($index)) {
            @file_put_contents($index, '');
        }
    }

    private static function keysFile()
    {
        return self::keyDir() . DIRECTORY_SEPARATOR . 'keys.php';
    }

    private static function certFile()
    {
        return self::keyDir() . DIRECTORY_SEPARATOR . 'cert.pem';
    }

    private static function keyFile()
    {
        return self::keyDir() . DIRECTORY_SEPARATOR . 'key.pem';
    }

    private static function loadKeys()
    {
        $file = self::keysFile();
        if (is_file($file)) {
            $keys = include $file;
            if (is_array($keys) && !empty($keys['ed25519_secret']) && !empty($keys['ed25519_public'])) {
                return $keys;
            }
        }

        return self::generateKeys();
    }

    /** Generates the Ed25519 keypair and a self-signed X.509 certificate. */
    private static function generateKeys()
    {
        if (!function_exists('sodium_crypto_sign_keypair')) {
            throw new RuntimeException('PHP libsodium is required for CRMEvent ticket signing (sodium_crypto_sign_* missing).');
        }
        if (!function_exists('openssl_pkey_new')) {
            throw new RuntimeException('PHP OpenSSL is required for CRMEvent ticket signing.');
        }

        $keypair = sodium_crypto_sign_keypair();
        $secret  = sodium_crypto_sign_secretkey($keypair);
        $public  = sodium_crypto_sign_publickey($keypair);

        $dn = [
            'commonName'         => 'CRMEvent Ticket Authority',
            'organizationName'   => 'CRMEvent',
            'countryName'        => 'US',
        ];
        $privKey = openssl_pkey_new([
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
            'private_key_bits' => 2048,
        ]);
        $csr = openssl_csr_new($dn, $privKey, ['digest_alg' => 'sha256']);
        if ($csr === false) {
            throw new RuntimeException('Unable to create the ticket signing certificate request.');
        }
        $x509 = openssl_csr_sign($csr, null, $privKey, 3650, ['digest_alg' => 'sha256']);
        if ($x509 === false) {
            throw new RuntimeException('Unable to sign the ticket signing certificate.');
        }
        openssl_x509_export($x509, $certPem);
        openssl_pkey_export($privKey, $keyPem);

        $keys = [
            'ed25519_secret' => bin2hex($secret),
            'ed25519_public' => bin2hex($public),
            'key_id'         => self::keyIdFromPublic($public),
            'created'        => gmdate('Y-m-d H:i:s'),
        ];

        $dir = self::keyDir();
        $payload = "<?php\n// CRMEvent ticket signing keys - do not edit. Regenerate by deleting this file.\nreturn " . var_export($keys, true) . ";\n";
        if (@file_put_contents(self::keysFile(), $payload) === false) {
            throw new RuntimeException('Unable to write the CRMEvent signing keys to ' . self::keysFile());
        }
        if (@file_put_contents(self::certFile(), $certPem) === false
            || @file_put_contents(self::keyFile(), $keyPem) === false) {
            throw new RuntimeException('Unable to write the CRMEvent PDF signing certificate.');
        }
        @chmod(self::keysFile(), 0660);
        @chmod(self::certFile(), 0640);
        @chmod(self::keyFile(), 0640);

        return $keys;
    }

    public static function keyIdFromPublic($publicKeyBytes)
    {
        return substr(hash('sha256', (string) $publicKeyBytes), 0, 12);
    }

    public static function publicKeyHex()
    {
        $keys = self::loadKeys();

        return (string) $keys['ed25519_public'];
    }

    public static function keyId()
    {
        $keys = self::loadKeys();

        return (string) $keys['key_id'];
    }

    /** Public info for the scanner app / public endpoint. */
    public static function publicInfo()
    {
        $keys = self::loadKeys();

        return [
            'algorithm'   => 'ed25519',
            'key_id'      => (string) $keys['key_id'],
            'public_key'  => (string) $keys['ed25519_public'],
            'token_pref'  => self::TOKEN_PREFIX,
        ];
    }

    /**
     * Builds the signed QR payload for a ticket.
     * Returns the compact token: EVT2.<keyId>.<b64url(json)>.<b64url(sig)>
     */
    public static function signTicketPayload(array $fields)
    {
        $keys    = self::loadKeys();
        $payload = [
            'v'  => self::TOKEN_VERSION,
            't'  => (string) ($fields['ticket_id'] ?? ''),
            'r'  => (string) ($fields['registration_id'] ?? ''),
            'e'  => (string) ($fields['event_id'] ?? ''),
            'en' => (string) ($fields['event_name'] ?? ''),
            's'  => (string) ($fields['seat_id'] ?? ''),
            'n'  => (string) ($fields['seat_name'] ?? ''),
            'tt' => (string) ($fields['ticket_type'] ?? ''),
        ];
        $json    = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $b64     = self::base64UrlEncode($json);
        $secret  = hex2bin((string) $keys['ed25519_secret']);
        $sig     = sodium_crypto_sign_detached($b64, $secret);

        return self::TOKEN_PREFIX . '.' . $keys['key_id'] . '.' . $b64 . '.' . self::base64UrlEncode($sig);
    }

    /**
     * Parses an EVT2 token. Returns
     *   array('ticket_id'=>..., 'payload'=>array, 'signature_valid'=>bool)
     * or null when the input is not a token. Legacy EV- ids return
     * array('ticket_id'=>..., 'payload'=>null, 'signature_valid'=>null).
     */
    public static function parseToken($barcode)
    {
        $barcode = trim((string) $barcode);

        if (preg_match('/^' . preg_quote(self::TOKEN_PREFIX, '/') . '\.[A-Za-z0-9]+\.([A-Za-z0-9_\-]+)\.([A-Za-z0-9_\-]+)$/D', $barcode, $m)) {
            $b64  = $m[1];
            $sigB64 = $m[2];
            $json = self::base64UrlDecode($b64);
            $payload = $json === null ? null : json_decode($json, true);
            if (!is_array($payload)) {
                return array('ticket_id' => '', 'payload' => null, 'signature_valid' => false);
            }
            $sig = self::base64UrlDecode($sigB64);
            $valid = false;
            if ($sig !== null && strlen($sig) === SODIUM_CRYPTO_SIGN_BYTES) {
                try {
                    $public = hex2bin(self::publicKeyHex());
                    $valid = sodium_crypto_sign_verify_detached($sig, $b64, $public);
                } catch (Throwable $e) {
                    $valid = false;
                }
            }

            return array(
                'ticket_id'       => (string) ($payload['t'] ?? ''),
                'payload'         => $payload,
                'signature_valid' => $valid,
            );
        }

        if (preg_match('/^EV-[A-F0-9]{18}$/D', strtoupper($barcode), $m)) {
            return array('ticket_id' => strtoupper($barcode), 'payload' => null, 'signature_valid' => null);
        }

        return null;
    }

    /** X.509 cert/key paths for TCPDF PDF signing (null when unavailable). */
    public static function pdfSigningFiles()
    {
        $cert = self::certFile();
        $key  = self::keyFile();
        self::loadKeys();
        if (!is_file($cert) || !is_file($key)) {
            return null;
        }

        return array('cert' => $cert, 'key' => $key);
    }

    public static function base64UrlEncode($data)
    {
        return rtrim(strtr(base64_encode((string) $data), '+/', '-_'), '=');
    }

    public static function base64UrlDecode($data)
    {
        $data = strtr((string) $data, '-_', '+/');
        $pad  = strlen($data) % 4;
        if ($pad) {
            $data .= str_repeat('=', 4 - $pad);
        }
        $decoded = base64_decode($data, true);

        return $decoded === false ? null : $decoded;
    }
}
