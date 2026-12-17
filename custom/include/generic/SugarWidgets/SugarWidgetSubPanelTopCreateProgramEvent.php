<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class SugarWidgetSubPanelTopCreateProgramEvent extends SugarWidget
{
    public function display($defines, $additionalFormFields = null, $nonbutton = false)
    {
        if (!ACLController::checkAccess('FP_events', 'edit', true)
            || empty($defines['focus']->id)
            || !$defines['focus']->ACLAccess('view')) {
            return '';
        }

        $label = htmlspecialchars(translate('LBL_CREATE_PROGRAM_EVENT', 'ev_Programs'), ENT_QUOTES, 'UTF-8');
        $url = 'index.php?module=ev_Programs&action=CreateProgramEvent&record='
            . rawurlencode($defines['focus']->id);

        return '<a class="button" href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">' . $label . '</a>';
    }
}
