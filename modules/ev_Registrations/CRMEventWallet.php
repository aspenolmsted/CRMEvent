<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

/**
 * CRMEvent wallet passes: Apple Wallet (.pkpass) and Google Wallet (JWT
 * save link) for signed event tickets.
 *
 * Credential files live in the CRMEvent key directory (custom/crmevent_keys
 * unless $sugar_config['crmevent_key_dir'] overrides it):
 *
 *   apple/pass_cert.pem  - Pass Type ID certificate (PEM, may include chain)
 *   apple/pass_key.pem   - matching private key (PEM)
 *   apple/wwdr.pem       - Apple WWDR G4 intermediate (concatenated into pass.pem)
 *   google_wallet_sa.json- Google service account JSON key (Wallet API issuer)
 *
 * pass.json identifiers come from $sugar_config:
 *   crmevent_apple_team_id, crmevent_apple_pass_type_id
 */
class CRMEventWallet
{
    /** HMAC-signed ticket reference used in wallet download URLs. */
    public static function ticketToken($registrationId, $ticketIndex)
    {
        global $sugar_config;

        $secret = (string) ($sugar_config['crmevent_wallet_secret']
            ?? $sugar_config['crmfund_donor_secret']
            ?? $sugar_config['unique_key']
            ?? '');
        $payload = self::cleanId((string) $registrationId) . ':' . (int) $ticketIndex;

        return hash_hmac('sha256', $payload, $secret);
    }

    public static function verifyTicketToken($registrationId, $ticketIndex, $token)
    {
        return hash_equals(self::ticketToken($registrationId, $ticketIndex), (string) $token);
    }

    public static function cleanId($id)
    {
        return preg_replace('/[^a-zA-Z0-9\-]/', '', (string) $id);
    }

    /**
     * Resolves a registration + ticket index into display data and the signed
     * QR token. Returns null when the ticket does not exist.
     */
    public static function ticketData($registrationId, $ticketIndex)
    {
        require_once 'modules/ev_Registrations/ev_RegistrationTicketRenderer.php';
        require_once 'modules/ev_Registrations/CRMEventTicketCrypto.php';

        $registration = BeanFactory::getBean('ev_Registrations', self::cleanId($registrationId));
        if (!$registration || empty($registration->id) || !empty($registration->deleted)) {
            return null;
        }
        if (in_array((string) $registration->registration_status, array('Cancelled', 'Failed', 'Returned', 'Exchanged'), true)) {
            return null;
        }

        $tickets = ev_RegistrationTicketRenderer::getTickets($registration);
        $index   = (int) $ticketIndex;
        if ($index < 0 || $index >= count($tickets)) {
            return null;
        }
        $ticket = $tickets[$index];
        $ticketId = ev_RegistrationTicketRenderer::makeTicketId(
            (string) $registration->id,
            (string) ($ticket['id'] ?? ''),
            $index + 1
        );

        $event = !empty($registration->event_id)
            ? BeanFactory::getBean('FP_events', (string) $registration->event_id)
            : null;
        $contact = !empty($registration->contact_id)
            ? BeanFactory::getBean('Contacts', (string) $registration->contact_id)
            : null;

        $eventName = $event ? (string) $event->name : (string) ($registration->event_name ?? '');
        $seatName  = (string) ($ticket['name'] ?? '');
        $typeName  = (string) ($ticket['ticket_type_name'] ?? $registration->ticket_type_name ?? '');
        $attendee  = trim((string) ($contact->first_name ?? '') . ' ' . (string) ($contact->last_name ?? $registration->contact_name ?? ''));

        $qrToken = '';
        try {
            $qrToken = CRMEventTicketCrypto::signTicketPayload(array(
                'ticket_id'       => $ticketId,
                'registration_id' => (string) $registration->id,
                'event_id'        => (string) ($registration->event_id ?? ''),
                'event_name'      => $eventName,
                'seat_id'         => (string) ($ticket['id'] ?? ''),
                'seat_name'       => $seatName,
                'ticket_type'     => $typeName,
            ));
        } catch (Throwable $e) {
            LoggerManager::getLogger()->error('CRMEvent wallet QR signing failed: ' . $e->getMessage());
        }

        return array(
            'registration' => $registration,
            'ticket'       => $ticket,
            'index'        => $index,
            'count'        => count($tickets),
            'ticket_id'    => $ticketId,
            'event_name'   => $eventName,
            'event_date'   => $event ? (string) $event->date_start : '',
            'seat_name'    => $seatName,
            'ticket_type'  => $typeName,
            'attendee'     => $attendee,
            'confirmation' => (string) ($registration->name ?? ''),
            'status'       => (string) ($registration->registration_status ?? ''),
            'qr_token'     => $qrToken !== '' ? $qrToken : $ticketId,
        );
    }

    /** Wallet download URLs for every ticket on a registration. */
    public static function linksForRegistration($registrationId, $baseUrl)
    {
        $links = array();
        foreach (array('apple', 'google') as $wallet) {
            $links[$wallet] = array();
        }

        require_once 'modules/ev_Registrations/ev_RegistrationTicketRenderer.php';
        $registration = BeanFactory::getBean('ev_Registrations', self::cleanId($registrationId));
        if (!$registration || empty($registration->id)) {
            return $links;
        }
        $count = count(ev_RegistrationTicketRenderer::getTickets($registration));
        for ($i = 0; $i < $count; $i++) {
            $token = self::ticketToken((string) $registration->id, $i);
            foreach (array('apple', 'google') as $wallet) {
                $links[$wallet][] = $baseUrl . '?action=' . $wallet
                    . '&r=' . rawurlencode((string) $registration->id)
                    . '&t=' . $i
                    . '&token=' . $token;
            }
        }

        return $links;
    }

    // ---- Apple Wallet -----------------------------------------------------

    private static function appleDir()
    {
        return CRMEventTicketCrypto::keyDir() . DIRECTORY_SEPARATOR . 'apple';
    }

    public static function appleConfigured()
    {
        global $sugar_config;

        return is_file(self::appleDir() . DIRECTORY_SEPARATOR . 'pass_cert.pem')
            && is_file(self::appleDir() . DIRECTORY_SEPARATOR . 'pass_key.pem')
            && is_file(self::appleDir() . DIRECTORY_SEPARATOR . 'wwdr.pem')
            && trim((string) ($sugar_config['crmevent_apple_team_id'] ?? '')) !== ''
            && trim((string) ($sugar_config['crmevent_apple_pass_type_id'] ?? '')) !== '';
    }

    /** Builds and returns the .pkpass binary for a ticket. */
    public static function buildApplePass(array $data)
    {
        global $sugar_config;

        if (!self::appleConfigured()) {
            throw new RuntimeException('Apple Wallet is not configured. See the CRMEvent PKI documentation.');
        }

        $dir = self::appleDir();
        $assets = __DIR__ . DIRECTORY_SEPARATOR . 'wallet_assets';

        $organization = trim((string) ($sugar_config['site_name'] ?? 'CRMEvent'));
        if ($organization === '') {
            $organization = 'CRMEvent';
        }

        $pass = array(
            'formatVersion'      => 1,
            'teamIdentifier'     => (string) $sugar_config['crmevent_apple_team_id'],
            'passTypeIdentifier' => (string) $sugar_config['crmevent_apple_pass_type_id'],
            'serialNumber'       => (string) $data['ticket_id'],
            'organizationName'   => $organization,
            'description'        => $data['event_name'] . ' - ' . $data['ticket_type'],
            'foregroundColor'    => 'rgb(255, 255, 255)',
            'backgroundColor'    => 'rgb(17, 24, 39)',
            'labelColor'         => 'rgb(209, 213, 219)',
            'barcodes'           => array(array(
                'format'          => 'PKBarcodeFormatQR',
                'message'         => (string) $data['qr_token'],
                'messageEncoding' => 'iso-8859-1',
            )),
            'generic'            => array(
                'primaryFields'   => array(array(
                    'key'   => 'event',
                    'label' => 'EVENT',
                    'value' => (string) $data['event_name'],
                )),
                'secondaryFields' => array(
                    array('key' => 'date', 'label' => 'DATE', 'value' => self::formatEventDate((string) $data['event_date'])),
                    array('key' => 'seat', 'label' => 'SEAT', 'value' => (string) $data['seat_name']),
                ),
                'auxiliaryFields' => array(
                    array('key' => 'type', 'label' => 'TYPE', 'value' => (string) $data['ticket_type']),
                    array('key' => 'attendee', 'label' => 'ATTENDEE', 'value' => (string) $data['attendee']),
                ),
                'backFields'      => array(
                    array('key' => 'confirmation', 'label' => 'CONFIRMATION', 'value' => (string) $data['confirmation']),
                    array('key' => 'ticket', 'label' => 'TICKET ID', 'value' => (string) $data['ticket_id']),
                    array('key' => 'pass', 'label' => 'PASS', 'value' => ((int) $data['index'] + 1) . ' of ' . (int) $data['count']),
                ),
            ),
        );
        if ((string) $data['event_date'] !== '') {
            $pass['relevantDate'] = gmdate('Y-m-d\TH:i:s\Z', strtotime((string) $data['event_date']));
        }

        $tmp = self::makeTempDir();
        try {
            $files = array(
                'pass.json'     => json_encode($pass, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'icon.png'      => self::asset($assets, 'icon.png'),
                'icon@2x.png'   => self::asset($assets, 'icon@2x.png'),
                'logo.png'      => self::asset($assets, 'logo.png'),
                'logo@2x.png'   => self::asset($assets, 'logo@2x.png'),
                'thumbnail.png' => self::asset($assets, 'thumbnail.png'),
            );

            $manifest = array();
            foreach ($files as $name => $content) {
                if ($content === null || $content === '') {
                    unset($files[$name]);
                    continue;
                }
                file_put_contents($tmp . DIRECTORY_SEPARATOR . $name, $content);
                $manifest[$name] = sha1($content);
            }
            file_put_contents($tmp . DIRECTORY_SEPARATOR . 'manifest.json', json_encode($manifest));

            // PKCS#7 detached signature over manifest.json, chained with WWDR.
            $certPem = file_get_contents($dir . DIRECTORY_SEPARATOR . 'pass_cert.pem');
            $keyPem  = file_get_contents($dir . DIRECTORY_SEPARATOR . 'pass_key.pem');
            $wwdr    = @file_get_contents($dir . DIRECTORY_SEPARATOR . 'wwdr.pem');
            $chainFile = $tmp . DIRECTORY_SEPARATOR . 'chain.pem';
            file_put_contents($chainFile, $certPem . ($wwdr !== false ? "\n" . $wwdr : ''));

            $signedFile = $tmp . DIRECTORY_SEPARATOR . 'signed.pem';
            $ok = openssl_pkcs7_sign(
                $tmp . DIRECTORY_SEPARATOR . 'manifest.json',
                $signedFile,
                $chainFile,
                $keyPem,
                array(),
                PKCS7_BINARY
            );
            if ($ok === false) {
                throw new RuntimeException('Unable to sign the wallet pass manifest.');
            }
            $signature = self::extractPkcs7Signature((string) file_get_contents($signedFile));
            if ($signature === null) {
                throw new RuntimeException('Unable to extract the wallet pass signature.');
            }
            file_put_contents($tmp . DIRECTORY_SEPARATOR . 'signature', $signature);
            // Signing intermediates must not ship inside the pass bundle.
            @unlink($chainFile);
            @unlink($signedFile);

            return self::zipDirectory($tmp, 'ticket-' . self::cleanId((string) $data['ticket_id']) . '.pkpass');
        } finally {
            self::removeTree($tmp);
        }
    }

    /** Extracts the DER PKCS#7 blob from an openssl_pkcs7_sign PEM/S-MIME result. */
    private static function extractPkcs7Signature($signed)
    {
        // openssl_pkcs7_sign emits a PEM "PKCS7" block or an S/MIME body.
        if (preg_match('/-----BEGIN PKCS7-----\s*(.*?)\s*-----END PKCS7-----/s', $signed, $m)) {
            $der = base64_decode(preg_replace('/\s+/', '', $m[1]), true);

            return $der === false ? null : $der;
        }
        // S/MIME: base64 body after the blank line separating headers.
        if (preg_match('/\r?\n\r?\n([A-Za-z0-9+\/=\r\n]+?)(?:\r?\n--|\s*$)/s', $signed, $m)) {
            $der = base64_decode(preg_replace('/\s+/', '', $m[1]), true);

            return $der === false ? null : $der;
        }

        return null;
    }

    // ---- Google Wallet ----------------------------------------------------

    public static function googleConfigured()
    {
        return self::googleServiceAccount() !== null;
    }

    private static function googleServiceAccount()
    {
        global $sugar_config;

        $path = (string) ($sugar_config['crmevent_google_wallet_sa'] ?? '');
        if ($path === '') {
            $candidate = CRMEventTicketCrypto::keyDir() . DIRECTORY_SEPARATOR . 'google_wallet_sa.json';
            $path = is_file($candidate) ? $candidate : '';
        }
        if ($path === '' || !is_file($path)) {
            return null;
        }
        $sa = json_decode((string) @file_get_contents($path), true);

        return (is_array($sa) && !empty($sa['client_email']) && !empty($sa['private_key'])) ? $sa : null;
    }

    /** Returns the Save-to-Google-Wallet URL (JWT) for a ticket. */
    public static function googleSaveUrl(array $data)
    {
        global $sugar_config;

        $sa = self::googleServiceAccount();
        if ($sa === null) {
            throw new RuntimeException('Google Wallet is not configured. See the CRMEvent PKI documentation.');
        }

        $issuer = trim((string) ($sugar_config['site_name'] ?? 'CRMEvent'));
        if ($issuer === '') {
            $issuer = 'CRMEvent';
        }
        $origins = trim((string) ($sugar_config['site_url'] ?? ''));

        $objectId = 'crmevent.' . self::cleanId((string) $data['registration']->id) . '.' . ((int) $data['index'] + 1);
        $classId  = 'crmevent.ticket';

        $genericClass = array(
            'id'                  => $classId,
            'issuerName'          => $issuer,
            'classTemplateInfo'   => array('cardTemplateOverride' => 'TICKET_CLASS_TEMPLATE_INFO'),
            'multipleDevicesAndHoldersAllowedStatus' => 'ONE_USER_ALL_DEVICES',
        );

        $object = array(
            'id'               => $objectId,
            'classId'          => $classId,
            'state'            => 'ACTIVE',
            'cardTitle'        => array('defaultValue' => array('language' => 'en-US', 'value' => (string) $data['event_name'])),
            'header'           => array('defaultValue' => array('language' => 'en-US', 'value' => 'Event Ticket')),
            'hexBackgroundColor' => '#111827',
            'logo'             => array('sourceUri' => array('uri' => self::logoUrl())),
            'barcode'          => array(
                'type'          => 'QR_CODE',
                'value'         => (string) $data['qr_token'],
                'alternateText' => (string) $data['ticket_id'],
            ),
            'textModulesData'  => array(
                array('id' => 'seat', 'header' => 'Seat', 'body' => (string) $data['seat_name']),
                array('id' => 'type', 'header' => 'Type', 'body' => (string) $data['ticket_type']),
                array('id' => 'attendee', 'header' => 'Attendee', 'body' => (string) $data['attendee']),
                array('id' => 'confirmation', 'header' => 'Confirmation', 'body' => (string) $data['confirmation']),
                array('id' => 'ticket', 'header' => 'Ticket', 'body' => (string) $data['ticket_id']),
            ),
        );
        if ((string) $data['event_date'] !== '') {
            $object['validTimeInterval'] = array('start' => array(
                'date' => substr((string) $data['event_date'], 0, 10),
            ));
        }

        $header = array('alg' => 'RS256', 'typ' => 'JWT', 'kid' => (string) ($sa['private_key_id'] ?? ''));
        $claims = array(
            'iss'     => (string) $sa['client_email'],
            'aud'     => 'google',
            'origins' => array($origins !== '' ? $origins : '*'),
            'typ'     => 'savetowallet',
            'payload' => array(
                'genericClasses' => array($genericClass),
                'genericObjects' => array($object),
            ),
        );

        $signingInput = self::b64url(json_encode($header)) . '.' . self::b64url(json_encode($claims));
        $signature = '';
        if (!openssl_sign($signingInput, $signature, (string) $sa['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Unable to sign the Google Wallet pass.');
        }

        return 'https://pay.google.com/gp/v/save/' . $signingInput . '.' . self::b64url($signature);
    }

    private static function logoUrl()
    {
        global $sugar_config;

        $base = rtrim((string) ($sugar_config['site_url'] ?? ''), '/');

        return $base !== '' ? $base . '/themes/SuiteP/images/logo.png' : '';
    }

    private static function formatEventDate($date)
    {
        $ts = strtotime((string) $date);

        return $ts === false ? (string) $date : date('M j, Y g:i A', $ts);
    }

    // ---- helpers ----------------------------------------------------------

    private static function asset($dir, $name)
    {
        $file = $dir . DIRECTORY_SEPARATOR . $name;

        return is_file($file) ? (string) file_get_contents($file) : null;
    }

    private static function makeTempDir()
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'crmevent_pass_' . bin2hex(random_bytes(8));
        if (!@mkdir($dir, 0700, true)) {
            throw new RuntimeException('Unable to create a temporary wallet pass directory.');
        }

        return $dir;
    }

    private static function removeTree($dir)
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (glob($dir . DIRECTORY_SEPARATOR . '*') ?: array() as $file) {
            @unlink($file);
        }
        @rmdir($dir);
    }

    private static function zipDirectory($dir, $downloadName)
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('The PHP ZipArchive extension is required for Apple Wallet passes.');
        }
        $zipFile = tempnam(sys_get_temp_dir(), 'pkpass_');
        $zip = new ZipArchive();
        if ($zip->open($zipFile, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Unable to create the wallet pass archive.');
        }
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $zip->addFile($file->getPathname(), substr($file->getPathname(), strlen($dir) + 1));
            }
        }
        $zip->close();

        $binary = (string) @file_get_contents($zipFile);
        @unlink($zipFile);
        if ($binary === '') {
            throw new RuntimeException('Unable to read the wallet pass archive.');
        }

        return array('binary' => $binary, 'name' => $downloadName);
    }

    private static function b64url($data)
    {
        return rtrim(strtr(base64_encode((string) $data), '+/', '-_'), '=');
    }
}
