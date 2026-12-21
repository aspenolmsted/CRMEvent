<?php

define('ABSPATH', __DIR__);
require __DIR__ . '/../wordpress/crmevent/trunk/includes/Compat/Params.php';
require __DIR__ . '/../wordpress/crmevent/trunk/includes/Compat/Http.php';
require __DIR__ . '/../wordpress/crmevent/trunk/includes/Site/Helper/SuiteCrmClient.php';

use Alliance\CrmEvent\Compat\Params;
use Alliance\CrmEvent\Site\Helper\SuiteCrmClient;

function wp_remote_post($url, $args)
{
    $body = $args['body'];
    if (is_string($body)) {
        $GLOBALS['renewal_request'] = array($url, json_decode($body, true));
        return array('status' => 'Claimed', 'attempt_id' => 'attempt-1');
    }
    if ($body['method'] === 'login') {
        return array('id' => 'session');
    }

    $data = json_decode($body['rest_data'], true);
    $GLOBALS['subscription_calls'][] = array($data['module_name'], $data['query']);
    if (!empty($GLOBALS['fail_renewal_fields'])
        && $data['module_name'] === 'ev_PackageSubscriptions'
        && in_array('rolled_over_from_id', $data['select_fields'], true)) {
        return array('_status' => 400, 'description' => 'Unknown field rolled_over_from_id');
    }
    $rows = $GLOBALS['subscription_rows'][$data['module_name']] ?? array();
    $entries = array();
    foreach ($rows as $row) {
        $fields = array();
        foreach ($row as $name => $value) {
            $fields[$name] = array('value' => $value);
        }
        $entries[] = array('id' => $row['id'], 'name_value_list' => $fields);
    }
    return array('entry_list' => $entries);
}

function is_wp_error($response) { return false; }
function wp_remote_retrieve_response_code($response) { return $response['_status'] ?? 200; }
function wp_remote_retrieve_body($response) { return json_encode($response); }
function wp_json_encode($value, $flags = 0) { return json_encode($value, $flags); }

function checkWordPressSubscriptions($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$GLOBALS['subscription_calls'] = array();
$GLOBALS['subscription_rows'] = array(
    'Contacts' => array(
        array('id' => 'contact-1'),
        array('id' => 'contact-2'),
    ),
    'ev_PackageSubscriptions' => array(
        array('id' => 's1', 'name' => 'Confirmed package', 'contact_id' => 'contact-1', 'subscription_status' => 'Confirmed', 'quantity' => 2, 'rolled_over_from_id' => '', 'amount_paid' => '0'),
        array('id' => 's2', 'name' => 'Pending package', 'contact_id' => 'contact-2', 'subscription_status' => 'Pending', 'quantity' => 1, 'rolled_over_from_id' => 'previous', 'amount_paid' => '0'),
        array('id' => 's3', 'name' => 'Other customer', 'contact_id' => 'other', 'subscription_status' => 'Confirmed', 'quantity' => 1, 'rolled_over_from_id' => '', 'amount_paid' => '0'),
    ),
);

$client = new SuiteCrmClient(new Params(array(
    'suitecrm_url' => 'https://example.invalid',
    'suitecrm_user' => 'api',
    'suitecrm_password' => 'secret',
)));
$lookup = $client->getMySubscriptionLookup('test@example.invalid');
checkWordPressSubscriptions(count($lookup['subscriptions']) === 2, 'Only owned subscriptions must be returned.');
checkWordPressSubscriptions($lookup['subscriptions'][0]['name'] === 'Confirmed package', 'Owned subscription content was not returned.');
checkWordPressSubscriptions(strpos($GLOBALS['subscription_calls'][1][1], "'contact-1','contact-2'") !== false, 'Subscription lookup must be contact scoped.');
$claim = $client->renewalOperation('test@example.invalid', 's2', 'claim', array('expected_total' => '21.50', 'currency' => 'USD'));
checkWordPressSubscriptions($claim['attempt_id'] === 'attempt-1', 'SuiteCRM renewal result was not returned.');
checkWordPressSubscriptions($GLOBALS['renewal_request'][1]['contact_id'] === 'contact-2'
    && $GLOBALS['renewal_request'][1]['operation'] === 'claim'
    && $GLOBALS['renewal_request'][1]['expected_total'] === '21.50', 'Renewal endpoint must receive the server-resolved subscription owner and quote.');
foreach (array('s1', 's3') as $ineligibleId) {
    try {
        $client->renewalOperation('test@example.invalid', $ineligibleId, 'quote');
        throw new LogicException('An ineligible or unowned subscription was accepted.');
    } catch (RuntimeException $expected) {
    }
}
checkWordPressSubscriptions($GLOBALS['renewal_request'][1]['operation'] === 'claim', 'Ineligible subscriptions must not reach the renewal endpoint.');

$GLOBALS['fail_renewal_fields'] = true;
$legacyLookup = (new SuiteCrmClient(new Params(array(
    'suitecrm_url' => 'https://example.invalid',
    'suitecrm_user' => 'api',
    'suitecrm_password' => 'secret',
))))->getMySubscriptionLookup('test@example.invalid');
checkWordPressSubscriptions(count($legacyLookup['subscriptions']) === 2,
    'Missing renewal-only fields must not prevent subscriptions from loading.');
checkWordPressSubscriptions(!$legacyLookup['renewal_fields_available']
    && strpos($legacyLookup['renewal_fields_error'], 'Unknown field') !== false,
    'The optional renewal-field failure must be surfaced for administrator diagnosis.');

echo "WordPress subscriptions tests passed\n";
