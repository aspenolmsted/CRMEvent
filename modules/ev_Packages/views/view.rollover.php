<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'include/MVC/View/SugarView.php';
require_once 'modules/ev_Packages/CRMEventPackageRollover.php';

class ev_PackagesViewRollover extends SugarView
{
    private $package;
    private $error = '';
    private $report = null;

    public function preDisplay()
    {
        global $mod_strings;

        foreach (array('ev_Packages' => 'edit', 'ev_PackageSubscriptions' => 'edit', 'ev_Registrations' => 'edit', 'FP_events' => 'view') as $module => $action) {
            if (!ACLController::checkAccess($module, $action, true)) {
                ACLController::displayNoAccess();
                sugar_die('');
            }
        }
        $id = is_string($_REQUEST['record'] ?? null) ? $_REQUEST['record'] : '';
        $this->package = BeanFactory::getBean('ev_Packages', $id);
        if (!$this->package || empty($this->package->id) || !empty($this->package->deleted) || !$this->package->ACLAccess('edit')) {
            sugar_die($mod_strings['LBL_ROLLOVER_NOT_FOUND']);
        }
        parent::preDisplay();

        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return;
        }
        $token = $_POST['rollover_token'] ?? '';
        if (!is_string($token) || empty($_SESSION['ev_package_rollover_token'])
            || !hash_equals($_SESSION['ev_package_rollover_token'], $token)) {
            $this->error = $mod_strings['LBL_ROLLOVER_INVALID_TOKEN'];
            return;
        }
        unset($_SESSION['ev_package_rollover_token']);
        $choice = explode(':', is_string($_POST['seat_source'] ?? null) ? $_POST['seat_source'] : '');
        try {
            if (count($choice) !== 2) {
                throw new RuntimeException($mod_strings['LBL_ROLLOVER_CHOOSE_SOURCE']);
            }
            $this->report = CRMEventPackageRollover::rollover((string) $this->package->id, $choice[0], $choice[1]);
        } catch (Throwable $e) {
            $this->error = $e->getMessage();
        }
    }

    private function h($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    public function display()
    {
        global $mod_strings, $timedate;

        $url = 'index.php?module=ev_Packages&action=DetailView&record=' . rawurlencode($this->package->id);
        echo '<h2>' . $this->h($mod_strings['LBL_ROLLOVER_TITLE']) . ': ' . $this->h($this->package->name) . '</h2>';
        if ($this->error !== '') {
            echo '<p class="error" role="alert">' . $this->h($this->error) . '</p>';
        }
        if ($this->report !== null) {
            echo '<p role="status">' . $this->h(sprintf($mod_strings['LBL_ROLLOVER_RESULT'], $this->report['created'])) . '</p>';
            $headings = array('skipped' => $mod_strings['LBL_ROLLOVER_SKIPPED'], 'failed' => $mod_strings['LBL_ROLLOVER_FAILED']);
            foreach ($headings as $kind => $heading) {
                if ($this->report[$kind]) {
                    echo '<p><strong>' . $this->h($heading) . '</strong></p><ul>';
                    foreach ($this->report[$kind] as $message) {
                        echo '<li>' . $this->h($message) . '</li>';
                    }
                    echo '</ul>';
                }
            }
        } else {
            $token = bin2hex(random_bytes(32));
            $_SESSION['ev_package_rollover_token'] = $token;
            echo '<p>' . $this->h($mod_strings['LBL_ROLLOVER_HELP']) . '</p>';
            echo '<form method="post" action="index.php">';
            foreach (['module' => 'ev_Packages', 'action' => 'Rollover', 'record' => $this->package->id, 'rollover_token' => $token] as $name => $value) {
                echo '<input type="hidden" name="' . $this->h($name) . '" value="' . $this->h($value) . '">';
            }
            echo '<p><label for="seat_source">' . $this->h($mod_strings['LBL_ROLLOVER_SEAT_SOURCE']) . '</label> ';
            echo '<select required id="seat_source" name="seat_source"><option value="">' . $this->h($mod_strings['LBL_ROLLOVER_CHOOSE_SOURCE']) . '</option>';
            $group = null;
            foreach (CRMEventPackageRollover::sourceChoices((string) $this->package->id) as $choice) {
                if ($group !== $choice['package_id']) {
                    echo $group !== null ? '</optgroup>' : '';
                    echo '<optgroup label="' . $this->h($choice['package_name']) . '">';
                    $group = $choice['package_id'];
                }
                $date = $choice['date_start'] ? $timedate->to_display_date_time($choice['date_start']) : '';
                echo '<option value="' . $this->h($choice['package_id'] . ':' . $choice['event_id']) . '">'
                    . $this->h(trim($choice['event_name'] . ' ' . $date)) . '</option>';
            }
            echo $group !== null ? '</optgroup>' : '';
            echo '</select></p>';
            echo '<button type="submit" class="button primary">' . $this->h($mod_strings['LBL_ROLLOVER_SUBMIT']) . '</button>';
            echo '</form>';
        }
        echo '<p><a href="' . $this->h($url) . '">' . $this->h($mod_strings['LBL_ROLLOVER_RETURN']) . '</a></p>';
    }
}
