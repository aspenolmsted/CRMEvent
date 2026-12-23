<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class CRMEventLicense
{
    private const PLAN_KEYS = array(
        'db46c83574cd5559cca192ec9f48cc4b',
        '85d7e12502217364689108f3b3f3b7df',
    );
    private const GRACE_SECONDS = 7 * 24 * 60 * 60;
    private $transport;

    public function __construct(?callable $transport = null)
    {
        $this->transport = $transport ?: array($this, 'request');
    }

    public function status(): array
    {
        return self::publicStatus(self::load());
    }

    public static function isValid(): bool
    {
        $status = self::publicStatus(self::load())['status'];
        return in_array($status, array('active', 'grace', 'over_limit'), true);
    }

    public function activate(string $key): array
    {
        $key = trim($key);
        if ($key === '' || strlen($key) > 255 || preg_match('/[\x00-\x1f\x7f]/', $key)) {
            throw new RuntimeException('Enter a valid customer license key.');
        }
        $result = $this->validate($key);
        if (!in_array($result['status'], array('active', 'over_limit'), true)) {
            return self::publicStatus($result);
        }
        $result['key'] = $key;
        $this->save($result);
        return self::publicStatus($result);
    }

    public function refresh(): array
    {
        $previous = self::load();
        if (empty($previous['key'])) {
            return self::publicStatus(array('status' => 'not_configured'));
        }
        $result = $this->validate($previous['key']);
        if ($result['status'] === 'unavailable'
            && in_array($previous['status'] ?? '', array('active', 'grace'), true)
            && !empty($previous['last_validated_at'])
            && time() - (int) $previous['last_validated_at'] <= self::GRACE_SECONDS) {
            $result['status'] = 'grace';
            $result['last_validated_at'] = (int) $previous['last_validated_at'];
            $result['licensed_users'] = $previous['licensed_users'] ?? null;
        }
        $result['key'] = $previous['key'];
        $this->save($result);
        return self::publicStatus($result);
    }

    private function validate(string $key): array
    {
        $users = get_user_array(false, 'Active', '', false, '', ' AND portal_only=0 AND is_group=0');
        if (!is_array($users) || count($users) < 1) {
            throw new RuntimeException('Unable to count active SuiteCRM users for license validation.');
        }
        $count = count($users);
        $response = call_user_func($this->transport, $key, $count);
        if (!is_array($response) || !isset($response['status'], $response['body'])) {
            throw new RuntimeException('The license transport returned an invalid response.');
        }

        $now = time();
        $result = array('status' => 'unavailable', 'checked_at' => $now, 'user_count' => $count);
        if ((int) $response['status'] === 400) {
            $result['status'] = 'invalid';
            return $result;
        }
        if ((int) $response['status'] !== 200 || !is_string($response['body'])) {
            return $result;
        }
        $data = json_decode($response['body'], true);
        if (!is_array($data) || !isset($data['validated']) || !is_bool($data['validated'])) {
            return $result;
        }
        if (!$data['validated']) {
            $result['status'] = 'invalid';
            return $result;
        }
        if (!isset($data['validated_users']) || !is_bool($data['validated_users'])) {
            return $result;
        }
        if (isset($data['licensed_user_count']) && is_numeric($data['licensed_user_count'])
            && (float) $data['licensed_user_count'] >= 0
            && floor((float) $data['licensed_user_count']) === (float) $data['licensed_user_count']) {
            $result['licensed_users'] = (int) $data['licensed_user_count'];
        }
        if (!$data['validated_users']) {
            $result['status'] = 'over_limit';
            return $result;
        }
        $result['status'] = 'active';
        $result['last_validated_at'] = $now;
        return $result;
    }

    private function request(string $key, int $count): array
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('The PHP cURL extension is required for license validation.');
        }
        global $sugar_config;
        $siteUrl = (string) ($sugar_config['site_url'] ?? '');
        $siteParts = $siteUrl === '' ? false : parse_url($siteUrl);
        if ($siteUrl !== '' && (!is_array($siteParts) || empty($siteParts['host'])
            || !in_array(strtolower((string) ($siteParts['scheme'] ?? '')), array('http', 'https'), true))) {
            throw new RuntimeException('The SuiteCRM site URL is invalid.');
        }
        $safeSiteUrl = $siteParts
            ? $siteParts['scheme'] . '://' . $siteParts['host']
                . (isset($siteParts['port']) ? ':' . $siteParts['port'] : '') . ($siteParts['path'] ?? '')
            : '';
        $query = http_build_query(array(
            'public_key' => implode(',', self::PLAN_KEYS),
            'key' => $key,
            'user_count' => $count,
            'site_url' => $safeSiteUrl,
            'sugar_version' => (string) ($sugar_config['sugar_version'] ?? ''),
            'addon_version' => '1.0.62',
        ), '', '&', PHP_QUERY_RFC3986);
        $curl = curl_init('https://store.suitecrm.com/api/v1/key/validate?' . $query);
        if ($curl === false) {
            throw new RuntimeException('Unable to initialize license validation.');
        }
        $options = array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        );
        try {
            $admin = BeanFactory::getBean('Administration');
            if (!$admin || $admin->retrieveSettings('proxy', true) === null) {
                throw new RuntimeException('Unable to load SuiteCRM proxy settings.');
            }
            if (!empty($admin->settings['proxy_on'])) {
                $host = html_entity_decode((string) ($admin->settings['proxy_host'] ?? ''), ENT_QUOTES, 'UTF-8');
                $port = (int) ($admin->settings['proxy_port'] ?? 0);
                if ($host === '' || $port < 1 || $port > 65535) {
                    throw new RuntimeException('The SuiteCRM proxy settings are invalid.');
                }
                $options[CURLOPT_PROXY] = $host;
                $options[CURLOPT_PROXYPORT] = $port;
                if (!empty($admin->settings['proxy_auth'])) {
                    $options[CURLOPT_HTTPAUTH] = CURLAUTH_BASIC;
                    $options[CURLOPT_PROXYUSERPWD] = html_entity_decode((string) ($admin->settings['proxy_username'] ?? ''), ENT_QUOTES, 'UTF-8')
                        . ':' . html_entity_decode((string) ($admin->settings['proxy_password'] ?? ''), ENT_QUOTES, 'UTF-8');
                }
            }
            if (!curl_setopt_array($curl, $options)) {
                throw new RuntimeException('Unable to configure license validation.');
            }
            $body = curl_exec($curl);
            return array('status' => (int) curl_getinfo($curl, CURLINFO_HTTP_CODE), 'body' => is_string($body) ? $body : '');
        } finally {
            curl_close($curl);
        }
    }

    private static function load(): array
    {
        $admin = BeanFactory::getBean('Administration');
        if (!$admin || $admin->retrieveSettings('crmevent', true) === null) {
            throw new RuntimeException('Unable to load CRMEvent license settings.');
        }
        $raw = html_entity_decode((string) ($admin->settings['crmevent_license'] ?? ''), ENT_QUOTES, 'UTF-8');
        if ($raw === '') {
            return array('status' => 'not_configured');
        }
        $record = json_decode($raw, true);
        if (!is_array($record) || !isset($record['status'])) {
            throw new RuntimeException('CRMEvent license settings are invalid.');
        }
        return $record;
    }

    private function save(array $record): void
    {
        $encoded = json_encode($record);
        if (!is_string($encoded)) {
            throw new RuntimeException('Unable to encode CRMEvent license settings.');
        }
        $admin = BeanFactory::getBean('Administration');
        if (!$admin) {
            throw new RuntimeException('Unable to access CRMEvent license settings.');
        }
        $admin->saveSetting('crmevent', 'license', $encoded);
        if ($admin->retrieveSettings('crmevent', true) === null
            || html_entity_decode((string) ($admin->settings['crmevent_license'] ?? ''), ENT_QUOTES, 'UTF-8') !== $encoded) {
            throw new RuntimeException('Unable to save CRMEvent license settings.');
        }
    }

    private static function publicStatus(array $record): array
    {
        $status = (string) ($record['status'] ?? 'not_configured');
        if ($status === 'grace' && (empty($record['last_validated_at'])
            || time() - (int) $record['last_validated_at'] > self::GRACE_SECONDS)) {
            $status = 'unavailable';
        } elseif ($status === 'active' && (empty($record['last_validated_at'])
            || time() - (int) $record['last_validated_at'] > self::GRACE_SECONDS)) {
            $status = 'verification_due';
        }
        return array(
            'status' => $status,
            'checked_at' => (int) ($record['checked_at'] ?? 0),
            'last_validated_at' => (int) ($record['last_validated_at'] ?? 0),
            'user_count' => $record['user_count'] ?? null,
            'licensed_users' => $record['licensed_users'] ?? null,
        );
    }
}
