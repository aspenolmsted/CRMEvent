<?php

if (function_exists('curl_init')) {
    throw new RuntimeException('Run this transport test with php -n so it cannot make network requests.');
}

define('sugarEntry', true);
foreach ([
    'CURLOPT_RETURNTRANSFER', 'CURLOPT_CONNECTTIMEOUT', 'CURLOPT_TIMEOUT', 'CURLOPT_FOLLOWLOCATION',
    'CURLOPT_SSL_VERIFYPEER', 'CURLOPT_SSL_VERIFYHOST', 'CURLOPT_PROXY', 'CURLOPT_PROXYPORT',
    'CURLOPT_HTTPAUTH', 'CURLOPT_PROXYUSERPWD', 'CURLAUTH_BASIC', 'CURLINFO_HTTP_CODE',
] as $i => $name) {
    define($name, $i + 1);
}

if (!function_exists('curl_init')) {
    function curl_init($url) { $GLOBALS['testUrl'] = $url; $GLOBALS['curlCalls'] = ($GLOBALS['curlCalls'] ?? 0) + 1; return new stdClass(); }
    function curl_setopt_array($curl, $options) { $GLOBALS['testOptions'] = $options; return true; }
    function curl_exec($curl)
    {
        parse_str((string) parse_url($GLOBALS['testUrl'], PHP_URL_QUERY), $params);
        $plans = explode(',', $params['public_key'] ?? '');
        $requiredPlan = ($params['key'] ?? '') === 'test-one-year-key'
            ? '85d7e12502217364689108f3b3f3b7df'
            : 'db46c83574cd5559cca192ec9f48cc4b';
        return json_encode([
            'validated' => in_array($requiredPlan, $plans, true),
            'validated_users' => true,
            'licensed_user_count' => '2',
        ]);
    }
    function curl_getinfo($curl, $option) { return 200; }
    function curl_close($curl) {}
}
function get_user_array($a, $b, $c, $d, $e, $filter) { return ['1' => 'A', '2' => 'B']; }

class LicenseTransportAdmin
{
    public static $store = '';
    public $settings = [];
    public function retrieveSettings($category, $clean = false)
    {
        $this->settings = $category === 'proxy'
            ? ['proxy_on' => '1', 'proxy_host' => 'proxy.invalid', 'proxy_port' => '8080',
                'proxy_auth' => '1', 'proxy_username' => 'test-user', 'proxy_password' => 'test-password']
            : ['crmevent_license' => self::$store];
        return $this;
    }
    public function saveSetting($category, $name, $value) { self::$store = $value; }
}
class BeanFactory
{
    public static function getBean($module) { return new LicenseTransportAdmin(); }
}

require __DIR__ . '/../modules/ev_PackageSubscriptions/CRMEventLicense.php';
$sugar_config = [
    'site_url' => 'https://test-user:test-password@crm.invalid/suite?private=value#private',
    'sugar_version' => '8.0',
];
$result = (new CRMEventLicense())->activate('test-customer-key');
parse_str((string) parse_url($GLOBALS['testUrl'], PHP_URL_QUERY), $query);
$options = $GLOBALS['testOptions'];
if ($result['status'] !== 'active'
    || parse_url($GLOBALS['testUrl'], PHP_URL_HOST) !== 'store.suitecrm.com'
    || parse_url($GLOBALS['testUrl'], PHP_URL_SCHEME) !== 'https'
    || parse_url($GLOBALS['testUrl'], PHP_URL_PATH) !== '/api/v1/key/validate'
    || $query['key'] !== 'test-customer-key' || $query['user_count'] !== '2'
    || $query['site_url'] !== 'https://crm.invalid/suite'
    || explode(',', $query['public_key'] ?? '') !== [
        'db46c83574cd5559cca192ec9f48cc4b',
        '85d7e12502217364689108f3b3f3b7df',
    ]
    || $options[CURLOPT_SSL_VERIFYPEER] !== true || $options[CURLOPT_SSL_VERIFYHOST] !== 2
    || $options[CURLOPT_FOLLOWLOCATION] !== false || $options[CURLOPT_TIMEOUT] !== 15
    || $options[CURLOPT_PROXY] !== 'proxy.invalid' || $options[CURLOPT_PROXYPORT] !== 8080
    || $options[CURLOPT_PROXYUSERPWD] !== 'test-user:test-password') {
    throw new RuntimeException('The SuiteCRM Store request did not meet the transport and privacy requirements.');
}

$result = (new CRMEventLicense())->activate('test-one-year-key');
if ($result['status'] !== 'active') {
    throw new RuntimeException('A customer key for the one-year plan must validate.');
}

$job_strings = [];
require __DIR__ . '/../custom/Extension/modules/Schedulers/Ext/ScheduledTasks/crmevent_license.php';
if ($job_strings !== ['crmeventLicenseValidation'] || !crmeventLicenseValidation() || $GLOBALS['curlCalls'] !== 3) {
    throw new RuntimeException('The registered scheduler must revalidate the saved license.');
}

echo "CRMEvent license transport tests passed\n";
