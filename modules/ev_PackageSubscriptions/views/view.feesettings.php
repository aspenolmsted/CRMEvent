<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'include/MVC/View/SugarView.php';
require_once 'modules/ev_PackageSubscriptions/CRMEventFees.php';

class ev_PackageSubscriptionsViewFeesettings extends SugarView
{
    private $error = '';
    private $saved = false;

    public function preDisplay()
    {
        global $current_user, $mod_strings;

        if (!is_admin($current_user)) {
            sugar_die($mod_strings['LBL_FEE_SETTINGS_FORBIDDEN']);
        }
        parent::preDisplay();

        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return;
        }
        $token = $_POST['fee_settings_token'] ?? '';
        if (!is_string($token) || empty($_SESSION['crmevent_fee_settings_token'])
            || !hash_equals($_SESSION['crmevent_fee_settings_token'], $token)) {
            $this->error = $mod_strings['LBL_FEE_SETTINGS_INVALID_TOKEN'];
            return;
        }

        $settings = array();
        foreach (array('ticket', 'transaction') as $basis) {
            $settings[$basis] = array(
                'type' => $_POST[$basis . '_type'] ?? null,
                'value' => $_POST[$basis . '_value'] ?? null,
            );
            $settings['package'][$basis] = array(
                'type' => $_POST['package_' . $basis . '_type'] ?? null,
                'value' => $_POST['package_' . $basis . '_value'] ?? null,
            );
        }
        try {
            CRMEventFees::save($settings);
            unset($_SESSION['crmevent_fee_settings_token']);
            $this->saved = true;
        } catch (RuntimeException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function display()
    {
        global $mod_strings;

        if (empty($_SESSION['crmevent_fee_settings_token'])) {
            $_SESSION['crmevent_fee_settings_token'] = bin2hex(random_bytes(32));
        }
        try {
            $settings = CRMEventFees::settings();
        } catch (RuntimeException $e) {
            echo '<div class="error">' . $this->escape($e->getMessage()) . '</div>';
            return;
        }

        echo '<div style="padding:15px;max-width:750px">';
        echo '<h2>' . $this->escape($mod_strings['LBL_FEE_SETTINGS_TITLE']) . '</h2>';
        if ($this->error !== '') {
            echo '<div class="error" role="alert">' . $this->escape($this->error) . '</div>';
        }
        if ($this->saved) {
            echo '<div role="status">' . $this->escape($mod_strings['LBL_FEE_SETTINGS_SAVED']) . '</div>';
        }
        echo '<p>' . $this->escape($mod_strings['LBL_FEE_SETTINGS_HELP']) . '</p>';
        echo '<form method="post" action="index.php?module=ev_PackageSubscriptions&amp;action=FeeSettings">';
        echo '<input type="hidden" name="fee_settings_token" value="' . $this->escape($_SESSION['crmevent_fee_settings_token']) . '">';
        foreach (array('single' => 'LBL_FEE_SINGLE_SETTINGS', 'package' => 'LBL_FEE_PACKAGE_SETTINGS') as $purchase => $heading) {
            echo '<h3>' . $this->escape($mod_strings[$heading]) . '</h3>';
            $rates = $purchase === 'single' ? $settings : $settings['package'];
            foreach (array('ticket', 'transaction') as $basis) {
                $name = ($purchase === 'package' ? 'package_' : '') . $basis;
                $label = $mod_strings[$basis === 'ticket'
                    ? ($purchase === 'package' ? 'LBL_FEE_PER_PACKAGE' : 'LBL_FEE_PER_TICKET')
                    : 'LBL_FEE_PER_TRANSACTION'];
                echo '<fieldset style="border:1px solid #cbd5e1;padding:12px;margin-bottom:12px">';
                echo '<legend>' . $this->escape($label) . '</legend>';
                echo '<label for="' . $name . '_type">' . $this->escape($mod_strings['LBL_FEE_TYPE']) . '</label> ';
                echo '<select id="' . $name . '_type" name="' . $name . '_type">';
                foreach (array('fixed' => 'LBL_FEE_FIXED', 'percent' => 'LBL_FEE_PERCENT') as $type => $key) {
                    echo '<option value="' . $type . '"' . ($rates[$basis]['type'] === $type ? ' selected' : '') . '>'
                        . $this->escape($mod_strings[$key]) . '</option>';
                }
                echo '</select> ';
                echo '<label for="' . $name . '_value">' . $this->escape($mod_strings['LBL_FEE_VALUE']) . '</label> ';
                echo '<input type="number" min="0" step="any" required id="' . $name . '_value" name="' . $name
                    . '_value" value="' . $this->escape((string) $rates[$basis]['value']) . '">';
                echo '</fieldset>';
            }
        }
        echo '<input type="submit" class="button primary" value="' . $this->escape($mod_strings['LBL_FEE_SAVE']) . '"> ';
        echo '<a href="index.php?module=Administration&amp;action=index">' . $this->escape($mod_strings['LBL_FEE_CANCEL']) . '</a>';
        echo '</form></div>';
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
