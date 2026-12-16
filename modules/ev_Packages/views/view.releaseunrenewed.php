<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'include/MVC/View/SugarView.php';
require_once 'modules/ev_Packages/CRMEventPackageRollover.php';

class ev_PackagesViewReleaseUnrenewed extends SugarView
{
    private $package;
    private $error = '';
    private $report = null;

    public function preDisplay()
    {
        global $mod_strings;

        foreach (array('ev_Packages' => 'edit', 'ev_PackageSubscriptions' => 'edit', 'ev_Registrations' => 'edit') as $module => $action) {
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
        $token = $_POST['release_token'] ?? '';
        if (!is_string($token) || empty($_SESSION['ev_package_release_token'])
            || !hash_equals($_SESSION['ev_package_release_token'], $token)) {
            $this->error = $mod_strings['LBL_ROLLOVER_INVALID_TOKEN'];
            return;
        }
        unset($_SESSION['ev_package_release_token']);
        try {
            $this->report = CRMEventPackageRollover::releaseUnrenewed((string) $this->package->id);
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
        global $mod_strings;

        $url = 'index.php?module=ev_Packages&action=DetailView&record=' . rawurlencode($this->package->id);
        echo '<h2>' . $this->h($mod_strings['LBL_RELEASE_TITLE']) . ': ' . $this->h($this->package->name) . '</h2>';
        if ($this->error !== '') {
            echo '<p class="error" role="alert">' . $this->h($this->error) . '</p>';
        }
        if ($this->report !== null) {
            echo '<p role="status">' . $this->h(sprintf($mod_strings['LBL_RELEASE_RESULT'], $this->report['released'])) . '</p>';
            if ($this->report['failed']) {
                echo '<p><strong>' . $this->h($mod_strings['LBL_ROLLOVER_FAILED']) . '</strong></p><ul>';
                foreach ($this->report['failed'] as $message) {
                    echo '<li>' . $this->h($message) . '</li>';
                }
                echo '</ul>';
            }
        } elseif ($this->error === '') {
            $token = bin2hex(random_bytes(32));
            $_SESSION['ev_package_release_token'] = $token;
            echo '<p>' . $this->h($mod_strings['LBL_RELEASE_HELP']) . '</p>';
            echo '<form method="post" action="index.php">';
            foreach (['module' => 'ev_Packages', 'action' => 'ReleaseUnrenewed', 'record' => $this->package->id, 'release_token' => $token] as $name => $value) {
                echo '<input type="hidden" name="' . $this->h($name) . '" value="' . $this->h($value) . '">';
            }
            echo '<button type="submit" class="button primary">' . $this->h($mod_strings['LBL_RELEASE_SUBMIT']) . '</button>';
            echo '</form>';
        }
        echo '<p><a href="' . $this->h($url) . '">' . $this->h($mod_strings['LBL_ROLLOVER_RETURN']) . '</a></p>';
    }
}
