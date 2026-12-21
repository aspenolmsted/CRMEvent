<?php

define('ABSPATH', __DIR__);
require __DIR__ . '/../wordpress/crmevent/trunk/includes/Compat/Params.php';
require __DIR__ . '/../wordpress/crmevent/trunk/includes/Compat/ComponentHelper.php';
require __DIR__ . '/../wordpress/crmevent/trunk/includes/Admin/Settings.php';

function wp_unslash($value) { return $value; }
function get_option($key, $default = array()) { return array(); }
function esc_url_raw($value) { return $value; }
function sanitize_text_field($value) { return (string) $value; }
function absint($value) { return abs((int) $value); }

$enabled = \Alliance\CrmEvent\Admin\Settings::sanitize(array(
    'enable_renewals' => '1',
    'payment_gateway' => 'stripe',
));
if ($enabled['enable_renewals'] !== '1') {
    throw new RuntimeException('The renewal opt-in setting was not saved.');
}

$invalid = \Alliance\CrmEvent\Admin\Settings::sanitize(array(
    'enable_renewals' => 'enabled',
    'payment_gateway' => 'stripe',
));
if ($invalid['enable_renewals'] !== '0') {
    throw new RuntimeException('Invalid renewal setting must remain disabled.');
}

echo "WordPress renewal settings tests passed\n";
