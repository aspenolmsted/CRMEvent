<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class SugarWidgetSubPanelTopAssignTicketEvents extends SugarWidget
{
    public function display($defines, $additionalFormFields = null, $nonbutton = false)
    {
        if (!ACLController::checkAccess('ev_EventTicketTypes', 'edit', true)
            || !ACLController::checkAccess('FP_events', 'edit', true)
            || empty($defines['focus']->id)
            || !$defines['focus']->ACLAccess('edit')) {
            return '';
        }
        $label = htmlspecialchars(translate('LBL_ASSIGN_EVENTS', 'ev_TicketTypes'), ENT_QUOTES, 'UTF-8');
        $url = 'index.php?module=ev_TicketTypes&action=AssignEvents&record='
            . rawurlencode($defines['focus']->id);
        return '<a class="button" href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">' . $label . '</a>';
    }
}
