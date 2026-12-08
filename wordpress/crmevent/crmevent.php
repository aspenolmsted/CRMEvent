<?php
/**
 * Plugin Name:       CRMEvent
 * Plugin URI:        https://github.com/aspenolmsted/CRMEvent
 * Description:       Event and package listings, interactive seat maps, ticket checkout, and ticket returns/exchanges backed by SuiteCRM (WordPress edition of the CRMEvent Joomla component). Requires the CRMPayments plugin for card/PayPal payments.
 * Version:           2.2.13
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            Aspen Olmsted
 * Author URI:        https://www.linkedin.com/in/aspeno/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       crmevent
 */

defined('ABSPATH') || exit;

define('CRMEVENT_VERSION', '2.2.13');
define('CRMEVENT_PATH', plugin_dir_path(__FILE__));
define('CRMEVENT_URL', plugin_dir_url(__FILE__));

spl_autoload_register(static function (string $class): void {
    $prefix = 'Alliance\\CrmEvent\\';
    if (strpos($class, $prefix) !== 0) {
        return;
    }
    $file = CRMEVENT_PATH . 'includes/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_readable($file)) {
        require_once $file;
    }
});

register_activation_hook(__FILE__, array('Alliance\\CrmEvent\\Plugin', 'activate'));

add_action('plugins_loaded', array('Alliance\\CrmEvent\\Plugin', 'init'));
