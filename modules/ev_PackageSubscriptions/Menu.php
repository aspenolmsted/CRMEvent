<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

global $mod_strings;

if (ACLController::checkAccess('ev_PackageSubscriptions', 'edit', true)) {
    $module_menu[] = [
        'index.php?module=ev_PackageSubscriptions&action=Enroll',
        $mod_strings['LNK_ENROLL'],
        'Add',
        'ev_PackageSubscriptions',
    ];
    $module_menu[] = [
        'index.php?module=ev_PackageSubscriptions&action=EditView&return_module=ev_PackageSubscriptions&return_action=DetailView',
        $mod_strings['LNK_NEW_RECORD'],
        'Add',
        'ev_PackageSubscriptions',
    ];
}

if (ACLController::checkAccess('ev_PackageSubscriptions', 'list', true)) {
    $module_menu[] = [
        'index.php?module=ev_PackageSubscriptions&action=index&return_module=ev_PackageSubscriptions&return_action=DetailView',
        $mod_strings['LNK_LIST'],
        'List',
        'ev_PackageSubscriptions',
    ];
}
