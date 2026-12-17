<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class SugarWidgetSubPanelTopAssignPackageEvents extends SugarWidget
{
    public function display($defines, $additionalFormFields = null, $nonbutton = false)
    {
        if (!ACLController::checkAccess('ev_PackageEvents', 'edit', true)
            || !ACLController::checkAccess('FP_events', 'view', true)
            || empty($defines['focus']->id)
            || !$defines['focus']->ACLAccess('edit')) {
            return '';
        }
        $label = htmlspecialchars(translate('LBL_ASSIGN_EVENTS', 'ev_Packages'), ENT_QUOTES, 'UTF-8');
        $url = 'index.php?module=ev_Packages&action=AssignEvents&record='
            . rawurlencode($defines['focus']->id);
        return '<a class="button" href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">' . $label . '</a>';
    }
}
