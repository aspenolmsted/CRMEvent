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
    if ($body['method'] === 'login') {
        return array('id' => 'session');
    }

    $data = json_decode($body['rest_data'], true);
    $GLOBALS['subscription_calls'][] = array($data['module_name'], $data['query']);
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
function wp_remote_retrieve_response_code($response) { return 200; }
function wp_remote_retrieve_body($response) { return json_encode($response); }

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
        array('id' => 's1', 'name' => 'Confirmed package', 'contact_id' => 'contact-1', 'subscription_status' => 'Confirmed', 'quantity' => 2),
        array('id' => 's2', 'name' => 'Pending package', 'contact_id' => 'contact-2', 'subscription_status' => 'Pending', 'quantity' => 1),
        array('id' => 's3', 'name' => 'Other customer', 'contact_id' => 'other', 'subscription_status' => 'Confirmed', 'quantity' => 1),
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

echo "WordPress subscriptions tests passed\n";
