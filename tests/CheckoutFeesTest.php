<?php

class TestFeeAdministration
{
    public static $stored = null;
    public static $failSave = false;
    public static $encodeResults = false;
    public $settings = [];

    public function retrieveSettings($category, $clean = false)
    {
        $value = self::$stored;
        if ($value !== null && self::$encodeResults) {
            $value = htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
        }
        $this->settings = $value === null ? [] : ['crmevent_fees' => $value];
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
            throw new RuntimeException('Unexpected bean: ' . $module);
        }
        return new TestFeeAdministration();
    }
}

require_once __DIR__ . '/../modules/ev_PackageSubscriptions/CRMEventFees.php';

$sugar_config = array();
$settings = CRMEventFees::settings();
if (CRMEventFees::amount($settings, 100, 2) !== 0.0) {
    throw new RuntimeException('Fees should default to zero.');
}

$sugar_config['crmevent_fees'] = array(
    'ticket' => array('type' => 'fixed', 'value' => 2.50),
    'transaction' => array('type' => 'percent', 'value' => 5),
);
$settings = CRMEventFees::settings();
if (CRMEventFees::amount($settings, 0, 2) !== 5.0
    || CRMEventFees::amount($settings, 100, 2) !== 10.0
    || CRMEventFees::amount($settings, 100, 0) !== 0.0) {
    throw new RuntimeException('Fee calculation failed.');
}
if (CRMEventFees::amount(CRMEventFees::forPurchase($settings, 'package'), 100, 2) !== 10.0) {
    throw new RuntimeException('Legacy fees must also apply to packages.');
}

$sugar_config['crmevent_fees']['ticket']['value'] = -1;
try {
    CRMEventFees::settings();
    throw new RuntimeException('Invalid settings were accepted.');
} catch (RuntimeException $e) {
    if ($e->getMessage() !== 'Invalid CRMEvent ticket fee configuration.') {
        throw $e;
    }
}

$sugar_config['crmevent_fees']['ticket']['value'] = 2.50;
CRMEventFees::save([
    'ticket' => ['type' => 'percent', 'value' => '4'],
    'transaction' => ['type' => 'fixed', 'value' => '1.25'],
]);
$settings = CRMEventFees::settings();
if ($settings['ticket']['type'] !== 'percent' || $settings['ticket']['value'] !== 4.0
    || CRMEventFees::amount($settings, 100, 2) !== 5.25) {
    throw new RuntimeException('Saved settings did not override legacy configuration.');
}

$stored = TestFeeAdministration::$stored;
try {
    CRMEventFees::save([
        'ticket' => ['type' => 'fixed', 'value' => -1],
        'transaction' => ['type' => 'fixed', 'value' => 0],
    ]);
    throw new RuntimeException('Invalid settings were saved.');
} catch (RuntimeException $e) {
    if ($e->getMessage() !== 'Invalid CRMEvent ticket fee configuration.') {
        throw $e;
    }
}
if (TestFeeAdministration::$stored !== $stored) {
    throw new RuntimeException('Invalid settings changed stored fees.');
}

TestFeeAdministration::$failSave = true;
try {
    CRMEventFees::save([
        'ticket' => ['type' => 'fixed', 'value' => 7],
        'transaction' => ['type' => 'fixed', 'value' => 0],
    ]);
    throw new RuntimeException('A failed save was reported as successful.');
} catch (RuntimeException $e) {
    if ($e->getMessage() !== 'Unable to save CRMEvent fee settings.') {
        throw $e;
    }
}
TestFeeAdministration::$failSave = false;

$rawStored = TestFeeAdministration::$stored;
TestFeeAdministration::$encodeResults = true;
$settings = CRMEventFees::settings();
if ($settings['ticket']['value'] !== 4.0) {
    throw new RuntimeException('HTML-encoded stored fees could not be read.');
}
CRMEventFees::save([
    'ticket' => ['type' => 'fixed', 'value' => '6'],
    'transaction' => ['type' => 'percent', 'value' => '2'],
]);
$settings = CRMEventFees::settings();
if ($settings['ticket']['value'] !== 6.0 || $settings['transaction']['value'] !== 2.0) {
    throw new RuntimeException('HTML-encoded stored fees could not be saved and read back.');
}
TestFeeAdministration::$encodeResults = false;
TestFeeAdministration::$stored = $rawStored;

$saved = TestFeeAdministration::$stored;
TestFeeAdministration::$stored = '{broken';
try {
    CRMEventFees::settings();
    throw new RuntimeException('Invalid stored settings fell back to the legacy configuration.');
} catch (RuntimeException $e) {
    if ($e->getMessage() !== 'Invalid CRMEvent fee configuration.') {
        throw $e;
    }
}
TestFeeAdministration::$stored = $saved;

define('sugarEntry', true);
set_include_path(__DIR__ . '/fixtures' . PATH_SEPARATOR . get_include_path());
require __DIR__ . '/../modules/ev_PackageSubscriptions/language/en_us.lang.php';
require __DIR__ . '/../modules/ev_PackageSubscriptions/views/view.feesettings.php';
function is_admin($user) { return !empty($user->is_admin); }
function sugar_die($message) { throw new RuntimeException($message); }

$current_user = (object) ['is_admin' => false];
$_SESSION = ['crmevent_fee_settings_token' => 'test-token'];
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = [
    'fee_settings_token' => 'test-token',
    'ticket_type' => 'fixed', 'ticket_value' => '100',
    'transaction_type' => 'fixed', 'transaction_value' => '100',
];
try {
    (new ev_PackageSubscriptionsViewFeesettings())->preDisplay();
    throw new RuntimeException('A non-admin could access fee settings.');
} catch (RuntimeException $e) {
    if ($e->getMessage() !== $mod_strings['LBL_FEE_SETTINGS_FORBIDDEN']) {
        throw $e;
    }
}
if (TestFeeAdministration::$stored !== $stored) {
    throw new RuntimeException('A non-admin changed fee settings.');
}

$current_user->is_admin = true;
$_SESSION = [];
$_SERVER['REQUEST_METHOD'] = 'GET';
$view = new ev_PackageSubscriptionsViewFeesettings();
$view->preDisplay();
ob_start();
$view->display();
$html = ob_get_clean();
if (strpos($html, 'name="ticket_value" value="4"') === false
    || strpos($html, 'name="package_ticket_value" value="4"') === false
    || empty($_SESSION['crmevent_fee_settings_token'])) {
    throw new RuntimeException('The settings screen did not show saved values or a form token.');
}

$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = [
    'fee_settings_token' => 'invalid',
    'ticket_type' => 'fixed', 'ticket_value' => '3',
    'transaction_type' => 'percent', 'transaction_value' => '2',
    'package_ticket_type' => 'fixed', 'package_ticket_value' => '8',
    'package_transaction_type' => 'fixed', 'package_transaction_value' => '1',
];
$view = new ev_PackageSubscriptionsViewFeesettings();
$view->preDisplay();
ob_start();
$view->display();
$html = ob_get_clean();
if (TestFeeAdministration::$stored !== $stored || strpos($html, $mod_strings['LBL_FEE_SETTINGS_INVALID_TOKEN']) === false) {
    throw new RuntimeException('A request with an invalid token was not rejected.');
}

$_POST['fee_settings_token'] = $_SESSION['crmevent_fee_settings_token'];
$_POST['ticket_value'] = '-1';
$view = new ev_PackageSubscriptionsViewFeesettings();
$view->preDisplay();
ob_start();
$view->display();
$html = ob_get_clean();
if (TestFeeAdministration::$stored !== $stored || strpos($html, 'Invalid CRMEvent ticket fee configuration.') === false) {
    throw new RuntimeException('Invalid fees were not rejected by the screen.');
}

$_POST['ticket_value'] = '3';
$_POST['package_ticket_value'] = '-1';
$view = new ev_PackageSubscriptionsViewFeesettings();
$view->preDisplay();
ob_start();
$view->display();
$html = ob_get_clean();
if (TestFeeAdministration::$stored !== $stored || strpos($html, 'Invalid CRMEvent ticket fee configuration.') === false) {
    throw new RuntimeException('Invalid package fees were not rejected by the screen.');
}
$_POST['package_ticket_value'] = '8';
$usedToken = $_POST['fee_settings_token'];
$view = new ev_PackageSubscriptionsViewFeesettings();
$view->preDisplay();
ob_start();
$view->display();
$html = ob_get_clean();
$settings = CRMEventFees::settings();
if ($settings['ticket']['value'] !== 3.0 || $settings['transaction']['type'] !== 'percent'
    || CRMEventFees::amount(CRMEventFees::forPurchase($settings, 'single'), 100, 2) !== 8.0
    || CRMEventFees::amount(CRMEventFees::forPurchase($settings, 'package'), 100, 2) !== 17.0
    || CRMEventFees::amount(CRMEventFees::forPurchase($settings, 'single', true), 100, 2) !== 0.0
    || CRMEventFees::amount(CRMEventFees::forPurchase($settings, 'package', true), 100, 2) !== 0.0
    || strpos($html, $mod_strings['LBL_FEE_SETTINGS_SAVED']) === false) {
    throw new RuntimeException('The administrator could not save fees.');
}
$_POST['fee_settings_token'] = $usedToken;
$_POST['ticket_value'] = '99';
$view = new ev_PackageSubscriptionsViewFeesettings();
$view->preDisplay();
if (CRMEventFees::settings()['ticket']['value'] !== 3.0) {
    throw new RuntimeException('A previously used token was accepted.');
}

require __DIR__ . '/../manifest.php';
$copies = array_column($installdefs['copy'], 'to');
if (!in_array('custom/Extension/modules/Administration/Ext/Administration/crmevent_fees.php', $copies, true)
    || !in_array('modules/ev_PackageSubscriptions', $copies, true)
    || !in_array('custom/themes/default/images/crmevent-timeslots.png', $copies, true)) {
    throw new RuntimeException('The Administration link is not installed.');
}
$languageTargets = array();
$adminLanguageSource = null;
foreach ($installdefs['language'] as $language) {
    $target = $language['to_module'] . ':' . $language['language'];
    if (isset($languageTargets[$target])) {
        throw new RuntimeException('Multiple language files overwrite the same installer target: ' . $target);
    }
    $languageTargets[$target] = true;
    if ($target === 'Administration:en_us') {
        $adminLanguageSource = str_replace('<basepath>', dirname(__DIR__), $language['from']);
    }
}
if ($adminLanguageSource === null || !is_file($adminLanguageSource)) {
    throw new RuntimeException('The Administration language file is not installed.');
}
$adminStrings = (static function ($file) {
    $mod_strings = array();
    require $file;
    return $mod_strings;
})($adminLanguageSource);
foreach (array(
    'LBL_CRMEVENT_ADMIN_TITLE',
    'LBL_CRMEVENT_ADMIN_DESCRIPTION',
    'LBL_CRMEVENT_FEES_TITLE',
    'LBL_CRMEVENT_FEES_DESCRIPTION',
    'LBL_CRMEVENT_TIMESLOT_TITLE',
    'LBL_CRMEVENT_TIMESLOT_DESCRIPTION',
) as $label) {
    if (empty($adminStrings[$label])) {
        throw new RuntimeException('Missing installed Administration label: ' . $label);
    }
}
ob_start();
require __DIR__ . '/../custom/Extension/modules/Administration/Ext/Administration/crmevent_fees.php';
require __DIR__ . '/../custom/Extension/modules/Administration/Ext/Administration/crmevent_timeslots.php';
$adminAssets = ob_get_clean();
if ($adminAssets !== '') {
    throw new RuntimeException('Administration metadata must not emit HTML when loaded by SuiteCRM 8.');
}
$previousApp = $GLOBALS['app'] ?? null;
$savedAdminGroups = $admin_group_header;
$GLOBALS['app'] = (object) array('headerDisplayed' => true);
ob_start();
require __DIR__ . '/../custom/Extension/modules/Administration/Ext/Administration/crmevent_fees.php';
$legacyAdminAssets = ob_get_clean();
$GLOBALS['app'] = $previousApp;
$admin_group_header = $savedAdminGroups;
require __DIR__ . '/../custom/Extension/modules/Administration/Ext/Language/en_us.crmevent_fees.php';
if (($crmeventAdminOptions['Administration']['crmevent_fees'][4] ?? '') !== 'currencies'
    || ($crmeventAdminOptions['Administration']['crmevent_timeslots'][4] ?? '') !== 'crmevent-timeslots'
    || ($mod_strings['LBL_CRMEVENT_ADMIN_TITLE'] ?? '') !== 'CRMEvent Settings'
    || ($mod_strings['LBL_CRMEVENT_FEES_TITLE'] ?? '') !== 'Fees'
    || ($mod_strings['LBL_CRMEVENT_TIMESLOT_TITLE'] ?? '') !== 'Timeslot Events'
    || strpos($legacyAdminAssets, 'data:image/webp;base64,' . base64_encode(file_get_contents(__DIR__ . '/../modules/ev_PackageSubscriptions/images/timeslots.webp'))) === false
    || !is_file(__DIR__ . '/../modules/ev_PackageSubscriptions/images/timeslots.webp')
    || !is_file(__DIR__ . '/../custom/themes/default/images/crmevent-timeslots.png')
    || strpos((string) file_get_contents(__DIR__ . '/../modules/ev_PackageSubscriptions/images/admin-icons.css'), 'url("timeslots.webp")') === false) {
    throw new RuntimeException('The CRMEvent Settings administration section is incorrect.');
}
$crmeventSettingsGroups = array_filter(
    $admin_group_header,
    static function ($group) {
        return ($group[0] ?? '') === 'LBL_CRMEVENT_ADMIN_TITLE';
    }
);
if (count($crmeventSettingsGroups) !== 1
    || !isset(reset($crmeventSettingsGroups)[3]['Administration']['crmevent_fees'])
    || (reset($crmeventSettingsGroups)[3]['Administration']['crmevent_timeslots'][4] ?? '') !== 'crmevent-timeslots') {
    throw new RuntimeException('CRMEvent settings must share one Administration section.');
}

echo "Checkout fee tests passed\n";
