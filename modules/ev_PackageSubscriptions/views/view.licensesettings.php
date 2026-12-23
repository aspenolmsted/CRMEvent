<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'include/MVC/View/SugarView.php';
require_once 'modules/ev_PackageSubscriptions/CRMEventLicense.php';

class ev_PackageSubscriptionsViewLicensesettings extends SugarView
{
    private $notice = '';
    private $error = '';

    public function preDisplay()
    {
        global $current_user, $mod_strings;
        if (!is_admin($current_user)) {
            sugar_die($mod_strings['LBL_LICENSE_FORBIDDEN']);
        }
        parent::preDisplay();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return;
        }
        $token = $_POST['license_token'] ?? null;
        if (!is_string($token) || empty($_SESSION['crmevent_license_token'])
            || !hash_equals($_SESSION['crmevent_license_token'], $token)) {
            $this->error = $mod_strings['LBL_LICENSE_TOKEN'];
            return;
        }
        unset($_SESSION['crmevent_license_token']);
        try {
            $license = new CRMEventLicense();
            $action = $_POST['license_action'] ?? '';
            if ($action === 'activate') {
                $key = $_POST['license_key'] ?? null;
                if (!is_string($key)) {
                    throw new RuntimeException('Invalid customer license key.');
                }
                $result = $license->activate($key);
                if (in_array($result['status'], array('active', 'over_limit'), true)) {
                    $this->notice = $mod_strings['LBL_LICENSE_SAVED'];
                } else {
                    $this->error = $mod_strings['LBL_LICENSE_NOT_SAVED'];
                }
            } elseif ($action === 'refresh') {
                $license->refresh();
                $this->notice = $mod_strings['LBL_LICENSE_CHECKED'];
            } else {
                throw new RuntimeException('Invalid license action.');
            }
        } catch (Throwable $e) {
            $GLOBALS['log']->error('CRMEvent license settings failed; check configuration and PHP cURL.');
            $this->error = $mod_strings['LBL_LICENSE_ERROR'];
        }
    }

    public function display()
    {
        global $mod_strings;
        if (empty($_SESSION['crmevent_license_token'])) {
            $_SESSION['crmevent_license_token'] = bin2hex(random_bytes(32));
        }
        try {
            $status = (new CRMEventLicense())->status();
        } catch (Throwable $e) {
            $GLOBALS['log']->error('Unable to load CRMEvent license status.');
            echo '<div class="error" role="alert">' . $this->escape($mod_strings['LBL_LICENSE_ERROR']) . '</div>';
            return;
        }
        $statusLabels = array(
            'not_configured' => 'LBL_LICENSE_NOT_CONFIGURED',
            'active' => 'LBL_LICENSE_ACTIVE',
            'over_limit' => 'LBL_LICENSE_OVER_LIMIT',
            'invalid' => 'LBL_LICENSE_INVALID',
            'unavailable' => 'LBL_LICENSE_UNAVAILABLE',
            'grace' => 'LBL_LICENSE_GRACE',
            'verification_due' => 'LBL_LICENSE_VERIFICATION_DUE',
        );
        $label = $statusLabels[$status['status']] ?? 'LBL_LICENSE_ERROR';
        echo '<div style="padding:15px;max-width:750px"><h2>' . $this->escape($mod_strings['LBL_LICENSE_TITLE']) . '</h2>';
        if ($this->error !== '') {
            echo '<div class="error" role="alert">' . $this->escape($this->error) . '</div>';
        }
        if ($this->notice !== '') {
            echo '<div role="status">' . $this->escape($this->notice) . '</div>';
        }
        echo '<p>' . $this->escape($mod_strings['LBL_LICENSE_HELP']) . '</p>';
        echo '<p>' . $this->escape($mod_strings['LBL_LICENSE_SCHEDULER_HELP']) . '</p>';
        echo '<p><strong>' . $this->escape($mod_strings['LBL_LICENSE_STATUS']) . ':</strong> ' . $this->escape($mod_strings[$label]) . '</p>';
        if ($status['user_count'] !== null) {
            echo '<p>' . $this->escape($mod_strings['LBL_LICENSE_USERS']) . ': ' . (int) $status['user_count'] . '</p>';
        }
        if ($status['licensed_users'] !== null) {
            echo '<p>' . $this->escape($mod_strings['LBL_LICENSE_ALLOWED']) . ': ' . (int) $status['licensed_users'] . '</p>';
        }
        if ($status['checked_at'] > 0) {
            echo '<p>' . $this->escape($mod_strings['LBL_LICENSE_LAST_CHECK']) . ': '
                . $this->escape(gmdate('Y-m-d H:i:s', $status['checked_at'])) . '</p>';
        }
        echo '<form method="post" action="index.php?module=ev_PackageSubscriptions&amp;action=LicenseSettings">';
        echo '<input type="hidden" name="license_token" value="' . $this->escape($_SESSION['crmevent_license_token']) . '">';
        echo '<label for="license_key">' . $this->escape($mod_strings['LBL_LICENSE_KEY']) . '</label> ';
        echo '<input id="license_key" name="license_key" type="password" maxlength="255" autocomplete="off"> ';
        echo '<button type="submit" name="license_action" value="activate">' . $this->escape($mod_strings['LBL_LICENSE_ACTIVATE']) . '</button> ';
        echo '<button type="submit" name="license_action" value="refresh">' . $this->escape($mod_strings['LBL_LICENSE_REFRESH']) . '</button>';
        echo '</form></div>';
    }

    private function escape($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}
