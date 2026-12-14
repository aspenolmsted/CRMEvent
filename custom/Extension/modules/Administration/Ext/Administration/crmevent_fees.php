<?php

$crmeventAdminOptions = array();
$crmeventAdminOptions['Administration']['crmevent_fees'] = array(
    'Currencies',
    'LBL_CRMEVENT_FEES_TITLE',
    'LBL_CRMEVENT_FEES_DESCRIPTION',
    './index.php?module=ev_PackageSubscriptions&action=FeeSettings',
    'currencies',
);
$admin_group_header[] = array(
    'LBL_CRMEVENT_ADMIN_TITLE',
    '',
    false,
    $crmeventAdminOptions,
    'LBL_CRMEVENT_ADMIN_DESCRIPTION',
);
