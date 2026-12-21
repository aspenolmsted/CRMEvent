<?php

define('ABSPATH', __DIR__);
require __DIR__ . '/../wordpress/crmevent/trunk/includes/Compat/Params.php';
require __DIR__ . '/../wordpress/crmevent/trunk/includes/Compat/ComponentHelper.php';
require __DIR__ . '/../wordpress/crmevent/trunk/includes/Compat/Route.php';

use Alliance\CrmEvent\Compat\Route;

$GLOBALS['current_post'] = (object) array('post_content' => '[crmevent view="subscriptions"]');
$GLOBALS['post_permalink'] = 'https://example.invalid/my-subscriptions/';

function is_singular() { return true; }
function get_post() { return $GLOBALS['current_post']; }
function has_shortcode($content, $tag) { return strpos($content, '[' . $tag) !== false; }
function get_permalink($post) { return $GLOBALS['post_permalink']; }
function get_option($key, $default = array()) { return array('page_id' => 123); }
function get_permalink_for_fallback($postId) { return 'https://example.invalid/events/'; }
function wp_login_url($redirect = '') { return 'https://example.invalid/wp-login.php'; }
function esc_url_raw($url) { return $url; }
function add_query_arg($args, $url) { return $url . '?' . http_build_query($args); }
function home_url($path = '') { return 'https://example.invalid' . $path; }
function wp_parse_url($url, $component = -1) { return parse_url($url, $component); }

checkWordPressRoute(Route::pageUrl() === 'https://example.invalid/my-subscriptions/', 'CRMEvent routing must stay on a dedicated shortcode page.');
checkWordPressRoute(strpos(Route::_('index.php?option=com_crmevent&view=package&subscription_id=s1'), 'my-subscriptions') !== false, 'Internal package links must stay on the subscription page.');

function checkWordPressRoute($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}
