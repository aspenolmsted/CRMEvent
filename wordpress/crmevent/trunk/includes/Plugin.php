<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\CrmEvent;

defined('ABSPATH') || exit;

use Alliance\CrmEvent\Admin\Settings;
use Alliance\CrmEvent\Compat\ComponentHelper;
use Alliance\CrmEvent\Compat\Factory;
use Alliance\CrmEvent\Compat\Route;
use Alliance\CrmEvent\Compat\Uri;

class Plugin
{
    private const SHORTCODE = 'crmevent';
    private const DEFAULT_VIEW = 'events';
    private const VIEWS = array('events', 'packages', 'package', 'seatmap', 'tickets', 'subscriptions', 'renewal', 'exchange', 'confirmation');

    /** Controller name => array(class, public task methods reachable from the request). */
    private const TASKS = array(
        'registration' => array(
            'Alliance\\CrmEvent\\Site\\Controller\\RegistrationController',
            array('register', 'paypalReturn', 'paypalCancel', 'purchasePackage', 'packagePaypalReturn', 'packagePaypalCancel'),
        ),
        'ticket' => array(
            'Alliance\\CrmEvent\\Site\\Controller\\TicketController',
            array('returnTicket', 'exchange', 'paypalExchangeReturn', 'paypalExchangeCancel'),
        ),
        'renewal' => array(
            'Alliance\\CrmEvent\\Site\\Controller\\RenewalController',
            array('embeddedStart', 'embeddedComplete'),
        ),
    );

    public static function init(): void
    {
        Settings::init();
        add_action('admin_init', array(__CLASS__, 'maybeCreatePage'));
        add_shortcode(self::SHORTCODE, array(__CLASS__, 'renderShortcode'));
        add_action('template_redirect', array(__CLASS__, 'dispatch'), 1);
        add_action('wp_enqueue_scripts', array(__CLASS__, 'registerAssets'));
        add_action('admin_notices', array(__CLASS__, 'dependencyNotice'));
    }

    public static function activate(): void
    {
        $options = get_option(ComponentHelper::OPTION, array());
        $options = is_array($options) ? $options : array();

        // Page creation is deferred to admin_init (maybeCreatePage): calling
        // wp_insert_post() during activation runs every plugin's save_post
        // hooks in a half-initialized state and can fatal on unrelated plugins.
        if (empty($options['page_id']) || !get_post((int) $options['page_id'])) {
            $options['page_setup_pending'] = '1';
            update_option(ComponentHelper::OPTION, $options);
        }
    }

    /**
     * Creates the shortcode page on the first admin page load after activation.
     * Runs outside the activation request so third-party save_post hooks cannot
     * abort activation, and failures are recorded instead of fataling.
     */
    public static function maybeCreatePage(): void
    {
        $options = get_option(ComponentHelper::OPTION, array());
        $options = is_array($options) ? $options : array();

        if (!empty($options['page_id']) && get_post((int) $options['page_id'])) {
            if (isset($options['page_setup_pending'])) {
                unset($options['page_setup_pending']);
                update_option(ComponentHelper::OPTION, $options);
            }
            return;
        }

        if (($options['page_setup_pending'] ?? '') !== '1') {
            return;
        }

        try {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.wp_insert_post_wp_insert_post -- Page setup on admin_init.
            $pageId = wp_insert_post(array(
                'post_title'   => 'Events',
                'post_name'    => 'events',
                'post_content' => '[' . self::SHORTCODE . ']',
                'post_status'  => 'publish',
                'post_type'    => 'page',
            ));
            if ($pageId && !is_wp_error($pageId)) {
                $options['page_id'] = (int) $pageId;
                unset($options['page_setup_pending'], $options['page_setup_error']);
            } else {
                $options['page_setup_error'] = is_wp_error($pageId)
                    ? $pageId->get_error_message()
                    : __('Could not create the events page.', 'crmevent');
            }
        } catch (\Throwable $e) {
            $options['page_setup_error'] = $e->getMessage();
        }

        update_option(ComponentHelper::OPTION, $options);
    }

    public static function registerAssets(): void
    {
        wp_register_style('crmevent', CRMEVENT_URL . 'assets/css/crmevent.css', array(), CRMEVENT_VERSION);
        wp_register_script('crmevent-qrcode', CRMEVENT_URL . 'assets/js/qrcode.js', array(), CRMEVENT_VERSION, true);
        wp_register_script('crmevent-stripe', 'https://js.stripe.com/v3/', array(), null, true);
        wp_register_script('crmevent-package', CRMEVENT_URL . 'assets/js/crmevent-package.js', array(), CRMEVENT_VERSION, true);
        wp_register_script('crmevent-seatmap', CRMEVENT_URL . 'assets/js/crmevent-seatmap.js', array(), CRMEVENT_VERSION, true);
        wp_register_script('crmevent-tickets', CRMEVENT_URL . 'assets/js/crmevent-tickets.js', array('crmevent-qrcode'), CRMEVENT_VERSION, true);
        wp_register_script('crmevent-exchange', CRMEVENT_URL . 'assets/js/crmevent-exchange.js', array(), CRMEVENT_VERSION, true);
    }

    public static function dependencyNotice(): void
    {
        if (!current_user_can('manage_options') || class_exists('Alliance\\Library\\CrmPayments\\PaymentGatewayService')) {
            return;
        }
        echo '<div class="notice notice-warning"><p>'
            . esc_html__('CRMEvent needs the CRMPayments plugin to be active in order to take card or PayPal payments.', 'crmevent')
            . '</p></div>';
    }

    private static function isCrmEventRequest(): bool
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- View routing only; actions check nonces.
        return isset($_REQUEST['option']) && sanitize_text_field(wp_unslash($_REQUEST['option'])) === 'com_crmevent';
    }

    private static function pageHasShortcode(): bool
    {
        $post = is_singular() ? get_post() : null;

        return $post && has_shortcode((string) $post->post_content, self::SHORTCODE);
    }

    /** Runs controller tasks (checkout, returns, payment callbacks) and forwards bare view links to the CRMEvent page. */
    public static function dispatch(): void
    {
        if (!self::isCrmEventRequest()) {
            return;
        }

        nocache_headers();
        $app = Factory::getApplication();
        $task = $app->input->getCmd('task', '');

        if ($task !== '') {
            self::runTask($task);
            return;
        }

        if (!self::pageHasShortcode()) {
            $query = array();
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect.
            foreach ($_GET as $key => $value) {
                if (is_scalar($value)) {
                    $query[sanitize_key($key)] = rawurlencode((string) wp_unslash($value));
                }
            }
            wp_safe_redirect(add_query_arg($query, Route::pageUrl()));
            exit;
        }
    }

    private static function runTask(string $task): void
    {
        $app = Factory::getApplication();
        $parts = explode('.', $task, 2);
        $controllerName = $parts[0];
        $method = $parts[1] ?? '';

        if (!isset(self::TASKS[$controllerName]) || !in_array($method, self::TASKS[$controllerName][1], true)) {
            wp_safe_redirect(Route::pageUrl());
            exit;
        }

        $class = self::TASKS[$controllerName][0];
        $controller = new $class($app);
        $controller->$method();

        $url = $controller->getRedirect();
        $app->persistMessages();

        // wp_redirect (not wp_safe_redirect): payment gateways return external hosted-checkout URLs.
        // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Payment gateway URL.
        wp_redirect(self::normalizeRedirect($url !== '' ? $url : Route::pageUrl()));
        exit;
    }

    /** Controllers build Joomla-style "{base}index.php?option=com_crmevent..." links; point them at the CRMEvent page. */
    private static function normalizeRedirect(string $url): string
    {
        $legacy = Uri::base() . 'index.php?';
        if (strpos($url, $legacy) === 0) {
            return Route::_('index.php?' . substr($url, strlen($legacy)));
        }

        return $url;
    }

    public static function renderShortcode($atts = array()): string
    {
        $atts = shortcode_atts(array('view' => self::DEFAULT_VIEW), $atts, self::SHORTCODE);
        $app = Factory::getApplication();

        $view = strtolower($app->input->getCmd('view', ''));
        if (!in_array($view, self::VIEWS, true)) {
            $view = in_array(strtolower((string) $atts['view']), self::VIEWS, true) ? strtolower((string) $atts['view']) : self::DEFAULT_VIEW;
        }

        if (!defined('DONOTCACHEPAGE')) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Cache API constant.
            define('DONOTCACHEPAGE', true);
        }
        wp_enqueue_style('crmevent');

        $class = 'Alliance\\CrmEvent\\Site\\View\\' . ucfirst($view) . '\\HtmlView';
        $viewObject = new $class();
        $viewObject->display();

        $html = '';
        foreach ($app->pullMessages() as $message) {
            $type = preg_replace('/[^a-z]/', '', strtolower((string) $message['type'])) ?: 'message';
            $html .= '<div class="crmevent-message crmevent-message-' . esc_attr($type) . '" role="alert">'
                . esc_html((string) $message['text']) . '</div>';
        }

        return '<div class="crmevent-wrap">' . $html . $viewObject->getOutput() . '</div>';
    }
}
