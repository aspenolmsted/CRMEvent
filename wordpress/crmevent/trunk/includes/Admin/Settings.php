<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\CrmEvent\Admin;

defined('ABSPATH') || exit;

use Alliance\CrmEvent\Compat\ComponentHelper;

class Settings
{
    private const GROUP = 'crmevent';
    private const SECRETS = array('suitecrm_password', 'stripe_secret_key', 'paypal_password', 'paypal_signature');

    public static function init(): void
    {
        add_action('admin_menu', array(__CLASS__, 'addMenu'));
        add_action('admin_init', array(__CLASS__, 'register'));
        add_filter('plugin_action_links_' . plugin_basename(CRMEVENT_PATH . 'crmevent.php'), array(__CLASS__, 'actionLinks'));
    }

    public static function addMenu(): void
    {
        add_menu_page('CRMEvent', 'CRMEvent', 'manage_options', 'crmevent', array(__CLASS__, 'render'), 'dashicons-tickets-alt', 58);
    }

    public static function actionLinks(array $links): array
    {
        array_unshift($links, '<a href="' . esc_url(admin_url('admin.php?page=crmevent')) . '">Settings</a>');

        return $links;
    }

    public static function register(): void
    {
        register_setting(self::GROUP, ComponentHelper::OPTION, array(
            'type'              => 'array',
            'sanitize_callback' => array(__CLASS__, 'sanitize'),
            'default'           => array(),
        ));
    }

    public static function sanitize($input): array
    {
        $input = is_array($input) ? wp_unslash($input) : array();
        $existing = get_option(ComponentHelper::OPTION, array());
        $existing = is_array($existing) ? $existing : array();

        $out = array(
            'suitecrm_url'               => esc_url_raw(trim((string) ($input['suitecrm_url'] ?? ''))),
            'suitecrm_user'              => sanitize_text_field($input['suitecrm_user'] ?? ''),
            'default_registration_status' => in_array($input['default_registration_status'] ?? '', array('Confirmed', 'Pending'), true)
                ? $input['default_registration_status'] : 'Confirmed',
            'enable_renewals'             => ($input['enable_renewals'] ?? '0') === '1' ? '1' : '0',
            'ticket_donation_mode'       => ($input['ticket_donation_mode'] ?? '') === 'crmfund' ? 'crmfund' : 'registration_only',
            'ticket_donation_fund_id'    => preg_replace('/[^a-zA-Z0-9\-]/', '', (string) ($input['ticket_donation_fund_id'] ?? '')),
            'payment_gateway'            => in_array($input['payment_gateway'] ?? '', array('none', 'stripe', 'paypal_express'), true)
                ? $input['payment_gateway'] : 'none',
            'gateway_test_mode'          => ($input['gateway_test_mode'] ?? '1') === '0' ? '0' : '1',
            'currency'                   => strtoupper(preg_replace('/[^A-Za-z]/', '', (string) ($input['currency'] ?? 'USD'))) ?: 'USD',
            'stripe_publishable_key'     => sanitize_text_field($input['stripe_publishable_key'] ?? ''),
            'paypal_username'            => sanitize_text_field($input['paypal_username'] ?? ''),
            'page_id'                    => absint($input['page_id'] ?? 0),
            'show_badge_name'            => ($input['show_badge_name'] ?? '1') === '0' ? '0' : '1',
            'custom_fields'              => sanitize_textarea_field((string) ($input['custom_fields'] ?? '')),
        );

        // Secrets are never echoed back into the form, so a blank value keeps the stored one.
        foreach (self::SECRETS as $key) {
            $value = trim((string) ($input[$key] ?? ''));
            $out[$key] = $value !== '' ? $value : (string) ($existing[$key] ?? '');
        }

        // Preserve page-setup state unless the user picked a page manually.
        if ($out['page_id'] === 0) {
            foreach (array('page_setup_pending', 'page_setup_error') as $key) {
                if (isset($existing[$key])) {
                    $out[$key] = $existing[$key];
                }
            }
        }

        return $out;
    }

    private static function field(string $key, string $label, string $type = 'text', string $help = ''): void
    {
        $options = ComponentHelper::getParams();
        $name = ComponentHelper::OPTION . '[' . $key . ']';
        $isSecret = in_array($key, self::SECRETS, true);
        $value = $isSecret ? '' : (string) $options->get($key, '');

        echo '<tr><th scope="row"><label for="' . esc_attr($key) . '">' . esc_html($label) . '</label></th><td>';
        printf(
            '<input type="%s" id="%s" name="%s" value="%s" class="regular-text" autocomplete="off" %s />',
            esc_attr($type),
            esc_attr($key),
            esc_attr($name),
            esc_attr($value),
            $isSecret && (string) $options->get($key, '') !== '' ? 'placeholder="' . esc_attr__('(saved — leave blank to keep)', 'crmevent') . '"' : ''
        );
        if ($help !== '') {
            echo '<p class="description">' . esc_html($help) . '</p>';
        }
        echo '</td></tr>';
    }

    private static function select(string $key, string $label, array $choices, string $default, string $help = ''): void
    {
        $current = (string) ComponentHelper::getParams()->get($key, $default);
        echo '<tr><th scope="row"><label for="' . esc_attr($key) . '">' . esc_html($label) . '</label></th><td>';
        echo '<select id="' . esc_attr($key) . '" name="' . esc_attr(ComponentHelper::OPTION . '[' . $key . ']') . '">';
        foreach ($choices as $value => $text) {
            echo '<option value="' . esc_attr((string) $value) . '"' . selected($current, (string) $value, false) . '>' . esc_html($text) . '</option>';
        }
        echo '</select>';
        if ($help !== '') {
            echo '<p class="description">' . esc_html($help) . '</p>';
        }
        echo '</td></tr>';
    }

    public static function render(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        echo '<div class="wrap"><h1>CRMEvent — SuiteCRM Integration</h1>';
        echo '<p>' . esc_html__('Add the [crmevent] shortcode to a page (one is created automatically after activation). Use [crmevent view="tickets"] for My Tickets, [crmevent view="subscriptions"] for My Subscriptions, or view="packages" for package listings. Each dedicated shortcode page works independently; links and payment returns stay on the page containing the shortcode.', 'crmevent') . '</p>';

        $stored = get_option(ComponentHelper::OPTION, array());
        if (is_array($stored) && !empty($stored['page_setup_error'])) {
            echo '<div class="notice notice-error"><p>'
                . esc_html__('CRMEvent could not create the events page automatically: ', 'crmevent')
                . esc_html((string) $stored['page_setup_error'])
                . ' ' . esc_html__('Create a page containing the [crmevent] shortcode and select it below.', 'crmevent')
                . '</p></div>';
        }
        if (is_array($stored) && !empty($stored['page_setup_pending']) && empty($stored['page_setup_error'])) {
            echo '<div class="notice notice-info"><p>'
                . esc_html__('CRMEvent will create the events page on the next admin page load.', 'crmevent')
                . '</p></div>';
        }
        echo '<form method="post" action="options.php">';
        settings_fields(self::GROUP);

        echo '<h2>SuiteCRM</h2><table class="form-table" role="presentation">';
        self::field('suitecrm_url', 'SuiteCRM URL', 'url', 'e.g. https://suitecrm.example.com');
        self::field('suitecrm_user', 'API user');
        self::field('suitecrm_password', 'API password', 'password');
        self::select('default_registration_status', 'Default registration status', array('Confirmed' => 'Confirmed', 'Pending' => 'Pending'), 'Confirmed');
        echo '<tr><th scope="row"><label for="page_id">Events page</label></th><td>';
        $selectedPageId = absint(ComponentHelper::getParams()->get('page_id', 0));
        // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- The dropdown is returned, then filtered below.
        $pageDropdown = wp_dropdown_pages(array(
            'name'              => ComponentHelper::OPTION . '[page_id]',
            'id'                => 'page_id',
            'selected'          => $selectedPageId,
            'show_option_none'  => '— Select —',
            'option_none_value' => '0',
            'echo'              => false,
        ));
        // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
        echo wp_kses($pageDropdown, array(
            'select' => array(
                'name' => true,
                'id'   => true,
            ),
            'option' => array(
                'value'    => true,
                'selected' => true,
            ),
        ));
        echo '<p class="description">Fallback page for CRMEvent links and payment returns. On a page that contains [crmevent], links and returns stay on that page instead.</p></td></tr>';
        echo '</table>';

        echo '<h2>Registration Form</h2><table class="form-table" role="presentation">';
        self::select('show_badge_name', 'Show Badge Name field', array('1' => 'Yes', '0' => 'No'), '1', 'When hidden, the attendee\'s full name is used on the badge.');
        echo '<tr><th scope="row"><label for="custom_fields">Custom registration fields</label></th><td>';
        printf(
            '<textarea id="custom_fields" name="%s" rows="6" cols="70" class="large-text code">%s</textarea>',
            esc_attr(ComponentHelper::OPTION . '[custom_fields]'),
            esc_textarea((string) ComponentHelper::getParams()->get('custom_fields', ''))
        );
        echo '<p class="description">One field per line: <code>Label|crm_field|type|options|required</code>. '
            . 'crm_field is the SuiteCRM ev_Registrations field name. type is text, email, phone, number, date, textarea, select, radio or checkbox. '
            . 'options is a comma-separated list for select/radio/checkbox (use value=Label to show a different label). '
            . 'required may be "required", "yes" or "1".</p></td></tr>';
        echo '</table>';

        echo '<h2>Ticket Donation Settings</h2><table class="form-table" role="presentation">';
        self::select(
            'ticket_donation_mode',
            'Donation recording',
            array('registration_only' => 'Registration only', 'crmfund' => 'Create CRMFund Donation records'),
            'registration_only',
            'Returned tickets and lower-priced exchanges are recorded as donations.'
        );
        self::field('ticket_donation_fund_id', 'CRMFund Fund ID', 'text', 'Used when CRMFund recording is enabled.');
        echo '</table>';

        echo '<h2>Payments</h2><table class="form-table" role="presentation">';
        self::select('payment_gateway', 'Payment processor', array('none' => 'None (no online payment)', 'stripe' => 'Stripe', 'paypal_express' => 'PayPal Express'), 'none');
        self::select('enable_renewals', 'Online package renewals', array('0' => 'Disabled', '1' => 'Enabled'), '0', 'Stripe only. Shows payment for eligible unpaid rollover subscriptions; requires an HTTPS SuiteCRM URL.');
        self::select('gateway_test_mode', 'Test mode', array('1' => 'Yes (sandbox)', '0' => 'No (live)'), '1');
        self::field('currency', 'Currency', 'text', 'Three-letter code, e.g. USD.');
        self::field('stripe_publishable_key', 'Stripe publishable key');
        self::field('stripe_secret_key', 'Stripe secret key', 'password');
        self::field('paypal_username', 'PayPal API username');
        self::field('paypal_password', 'PayPal API password', 'password');
        self::field('paypal_signature', 'PayPal API signature', 'password');
        echo '</table>';

        submit_button();
        echo '</form></div>';
    }
}
