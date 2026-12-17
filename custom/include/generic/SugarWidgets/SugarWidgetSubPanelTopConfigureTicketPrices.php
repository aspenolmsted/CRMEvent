<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class SugarWidgetSubPanelTopConfigureTicketPrices extends SugarWidget
{
    public function display($defines, $additionalFormFields = null, $nonbutton = false)
    {
        if (!ACLController::checkAccess('ev_TicketTypes', 'edit', true)
            || empty($defines['focus']->id) || !$defines['focus']->ACLAccess('edit')) {
            return '';
        }
        $label = htmlspecialchars(translate('LBL_CONFIGURE_PRICES', 'ev_TicketTypes'), ENT_QUOTES, 'UTF-8');
        $url = 'index.php?module=ev_TicketTypes&action=ConfigurePrices&record='
            . rawurlencode((string) $defines['focus']->id);
        return '<a class="button" href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">' . $label . '</a>';
    }
}
