<?php

define('sugarEntry', true);
set_include_path(__DIR__ . '/fixtures' . PATH_SEPARATOR . get_include_path());

function is_admin($user) { return !empty($user->is_admin); }
function sugar_die($message) { throw new RuntimeException($message); }

class LicenseTestAdministration
{
    public static $stored = null;
    public static $failSave = false;
    public $settings = [];

    public function retrieveSettings($category, $clean = false)
    {
        $this->settings = self::$stored === null ? [] : ['crmevent_license' => self::$stored];
        return $this;
    }

    public function saveSetting($category, $name, $value)
    {
        if (!self::$failSave) {
            self::$stored = $value;
        }
    }
}

class BeanFactory
{
    public static function getBean($module)
    {
        if ($module !== 'Administration') {
            throw new RuntimeException('Unexpected bean.');
        }
        return new LicenseTestAdministration();
    }
}

function get_user_array($a, $b, $c, $d, $e, $filter)
{
    if ($filter !== ' AND portal_only=0 AND is_group=0') {
        throw new RuntimeException('Unexpected user filter.');
    }
    return ['1' => 'User one', '2' => 'User two'];
}

function checkLicense($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

require __DIR__ . '/../modules/ev_PackageSubscriptions/CRMEventLicense.php';

$response = ['status' => 200, 'body' => '{"validated":true,"validated_users":true,"licensed_user_count":"3"}'];
$calls = [];
$license = new CRMEventLicense(static function ($key, $count) use (&$response, &$calls) {
    $calls[] = [$key, $count];
    return $response;
});

checkLicense($license->status()['status'] === 'not_configured' && $license->refresh()['status'] === 'not_configured'
    && !CRMEventLicense::isValid() && !$license->isValid()
    && $calls === [], 'An unconfigured license must not contact the Store.');
$active = $license->activate('test-customer-key');
checkLicense($active['status'] === 'active' && $active['user_count'] === 2 && $active['licensed_users'] === 3
    && CRMEventLicense::isValid() && $license->isValid()
    && !array_key_exists('key', $active) && $calls[0] === ['test-customer-key', 2],
    'Activation must validate the active user count and never return the customer key.');

$saved = LicenseTestAdministration::$stored;
$response = ['status' => 400, 'body' => '"invalid customer key"'];
checkLicense($license->activate('another-test-key')['status'] === 'invalid'
    && LicenseTestAdministration::$stored === $saved, 'Invalid replacement keys must not overwrite a working license.');
$response = ['status' => 0, 'body' => ''];
checkLicense($license->refresh()['status'] === 'grace', 'A Store outage must honor a recent valid license.');
$state = json_decode(LicenseTestAdministration::$stored, true);
$state['last_validated_at'] = time() - 7 * 86400 - 1;
LicenseTestAdministration::$stored = json_encode($state);
checkLicense($license->status()['status'] === 'unavailable'
    && $license->refresh()['status'] === 'unavailable', 'Grace must expire seven days after the last valid result.');

$response = ['status' => 200, 'body' => '{"validated":true,"validated_users":false,"licensed_user_count":"1"}'];
$overLimit = $license->activate('valid-over-limit-key');
checkLicense($overLimit['status'] === 'over_limit' && $overLimit['licensed_users'] === 1,
    'A valid key with insufficient users must be saved and reported as over limit.');
$response = ['status' => 0, 'body' => ''];
checkLicense($license->refresh()['status'] === 'unavailable', 'An over-limit license must not receive valid-license grace.');

$response = ['status' => 200, 'body' => '{"validated":true,"validated_users":true,"licensed_user_count":"3"}'];
$license->activate('test-customer-key');
$response = ['status' => 400, 'body' => '"suspended"'];
checkLicense($license->refresh()['status'] === 'invalid', 'Store rejection must invalidate the current status.');
$response = ['status' => 503, 'body' => ''];
checkLicense($license->refresh()['status'] === 'unavailable', 'An explicitly invalid license must not return to grace.');

$response = ['status' => 200, 'body' => '{"validated":true}'];
checkLicense($license->refresh()['status'] === 'unavailable', 'Missing user validation must not count as a valid license.');
LicenseTestAdministration::$failSave = true;
$response = ['status' => 200, 'body' => '{"validated":true,"validated_users":true}'];
try {
    $license->activate('test-customer-key');
    throw new LogicException('A failed save was accepted.');
} catch (RuntimeException $error) {
    checkLicense($error->getMessage() === 'Unable to save CRMEvent license settings.', 'A failed save must be surfaced.');
}
LicenseTestAdministration::$failSave = false;

$state = json_decode(LicenseTestAdministration::$stored, true);
$state['status'] = 'active';
$state['last_validated_at'] = time() - 7 * 86400 - 1;
LicenseTestAdministration::$stored = json_encode($state);
checkLicense($license->status()['status'] === 'verification_due', 'An old success must not appear current indefinitely.');

$current_user = (object) ['is_admin' => true];
$GLOBALS['log'] = new class {
    public function error($message) {}
};
require __DIR__ . '/../modules/ev_PackageSubscriptions/language/en_us.lang.php';
require __DIR__ . '/../modules/ev_PackageSubscriptions/views/view.licensesettings.php';
$_SESSION = [];
$_SERVER['REQUEST_METHOD'] = 'GET';
$view = new ev_PackageSubscriptionsViewLicensesettings();
$view->preDisplay();
ob_start();
$view->display();
$html = ob_get_clean();
checkLicense(strpos($html, 'License verification is overdue') !== false
    && strpos($html, 'test-customer-key') === false
    && strpos($html, 'valid-over-limit-key') === false,
    'The administration view must show status without revealing stored customer keys.');
$saved = LicenseTestAdministration::$stored;
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['license_token' => 'invalid', 'license_action' => 'activate', 'license_key' => 'another-test-key'];
$view = new ev_PackageSubscriptionsViewLicensesettings();
$view->preDisplay();
ob_start();
$view->display();
$html = ob_get_clean();
checkLicense(strpos($html, 'form has expired') !== false && LicenseTestAdministration::$stored === $saved,
    'Invalid CSRF tokens must not change the license.');
$current_user->is_admin = false;
try {
    (new ev_PackageSubscriptionsViewLicensesettings())->preDisplay();
    throw new LogicException('A non-administrator accessed license settings.');
} catch (RuntimeException $error) {
    checkLicense($error->getMessage() === $mod_strings['LBL_LICENSE_FORBIDDEN'],
        'License settings must be restricted to administrators.');
}

require __DIR__ . '/../manifest.php';
$copies = array_column($installdefs['copy'], 'to');
checkLicense(in_array('custom/Extension/modules/Schedulers/Ext/ScheduledTasks/crmevent_license.php', $copies, true)
    && in_array('custom/Extension/modules/Schedulers/Ext/Language/en_us.crmevent_license.php', $copies, true),
    'The license scheduler and label must be included in the installer.');

require __DIR__ . '/../modules/ev_Registrations/ev_RegistrationsHooks.php';
$loggedWarnings = [];
$GLOBALS['log'] = new class($loggedWarnings) {
    private $warnings;
    public function __construct(&$warnings) { $this->warnings = &$warnings; }
    public function warn($message) { $this->warnings[] = $message; }
    public function error($message) { $this->warnings[] = 'ERROR:' . $message; }
};
LicenseTestAdministration::$stored = null;
$regBean = new stdClass();
(new ev_RegistrationsHooks())->beforeSaveRegistration($regBean, 'before_save', []);
checkLicense(!empty($regBean->confirmation_code) && !empty($regBean->checkin_token)
    && $regBean->registration_status === 'Confirmed'
    && in_array('CRMEvent license is not currently valid.', $loggedWarnings, true),
    'Registration before_save must log invalid license status without blocking saves.');

echo "CRMEvent license tests passed\n";
