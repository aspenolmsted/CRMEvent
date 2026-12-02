<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

global $mod_strings;

if (ACLController::checkAccess('ev_Packages', 'edit', true)) {
    $module_menu[] = [
        'index.php?module=ev_Packages&action=EditView&return_module=ev_Packages&return_action=DetailView',
        $mod_strings['LNK_NEW_RECORD'],
        'Add',
        'ev_Packages',
    ];
}

if (ACLController::checkAccess('ev_Packages', 'list', true)) {
    $module_menu[] = [
        'index.php?module=ev_Packages&action=index&return_module=ev_Packages&return_action=DetailView',
        $mod_strings['LNK_LIST'],
        'List',
        'ev_Packages',
    ];
}
