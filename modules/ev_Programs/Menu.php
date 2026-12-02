<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

global $mod_strings;

if (ACLController::checkAccess('ev_Programs', 'edit', true)) {
    $module_menu[] = [
        'index.php?module=ev_Programs&action=EditView&return_module=ev_Programs&return_action=DetailView',
        $mod_strings['LNK_NEW_RECORD'],
        'Add',
        'ev_Programs',
    ];
}

if (ACLController::checkAccess('ev_Programs', 'list', true)) {
    $module_menu[] = [
        'index.php?module=ev_Programs&action=index&return_module=ev_Programs&return_action=DetailView',
        $mod_strings['LNK_LIST'],
        'List',
        'ev_Programs',
    ];
}
