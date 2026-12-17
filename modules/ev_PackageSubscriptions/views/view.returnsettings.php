<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'include/MVC/View/SugarView.php';
require_once 'modules/ev_PackageSubscriptions/CRMEventReturnSettings.php';

class ev_PackageSubscriptionsViewReturnsettings extends SugarView
{
    private $error = '';
    private $saved = false;

    public function preDisplay()
    {
        global $current_user;
        if (!is_admin($current_user)) {
            sugar_die('Only administrators can change return settings.');
        }
        parent::preDisplay();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return;
        }
        $token = $_POST['return_settings_token'] ?? null;
        if (!is_string($token) || empty($_SESSION['crmevent_return_settings_token'])
            || !hash_equals($_SESSION['crmevent_return_settings_token'], $token)) {
            $this->error = 'The form has expired. Reload the page and try again.';
            return;
        }
        try {
            $fund = $_POST['fund_id'] ?? null;
            if (!is_string($fund)) {
                throw new RuntimeException('Enter a valid CRMFund fund ID.');
            }
            CRMEventReturnSettings::saveFundId(trim($fund));
            unset($_SESSION['crmevent_return_settings_token']);
            $this->saved = true;
        } catch (RuntimeException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function display()
    {
        if (empty($_SESSION['crmevent_return_settings_token'])) {
            $_SESSION['crmevent_return_settings_token'] = bin2hex(random_bytes(32));
        }
        try {
            $fundId = CRMEventReturnSettings::fundId();
        } catch (RuntimeException $e) {
            echo '<div class="error" role="alert">' . $this->h($e->getMessage()) . '</div>';
            return;
        }
        echo '<div style="padding:15px;max-width:750px"><h2>CRMEvent Return Settings</h2>';
        if ($this->error !== '') {
            echo '<div class="error" role="alert">' . $this->h($this->error) . '</div>';
        }
        if ($this->saved) {
            echo '<div role="status">Return settings saved.</div>';
        }
        echo '<p>Choose the CRMFund fund for donations created by staff ticket and package returns. '
            . 'Refunds recorded by staff are completed outside CRMEvent.</p>';
        echo '<form method="post" action="index.php?module=ev_PackageSubscriptions&amp;action=ReturnSettings">';
        echo '<input type="hidden" name="return_settings_token" value="' . $this->h($_SESSION['crmevent_return_settings_token']) . '">';
        echo '<label for="fund_id">CRMFund Fund ID</label> ';
        echo '<input id="fund_id" name="fund_id" maxlength="36" value="' . $this->h($fundId) . '"> ';
        echo '<input class="button primary" type="submit" value="Save"> ';
        echo '<a href="index.php?module=Administration&amp;action=index">Cancel</a></form></div>';
    }

    private function h($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}
