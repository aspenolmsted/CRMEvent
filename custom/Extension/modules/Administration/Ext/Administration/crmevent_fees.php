<?php

if (!empty($GLOBALS['app']->headerDisplayed)) {
    $crmeventIcon = file_get_contents('modules/ev_PackageSubscriptions/images/timeslots.webp');
    if ($crmeventIcon === false) {
        $GLOBALS['log']->error('Unable to load the CRMEvent Timeslot Events administration icon.');
    } else {
        echo '<style>.admin-panel .suitepicon-admin-crmevent-timeslots{display:inline-block;width:30px;height:30px;vertical-align:middle;background:url(data:image/webp;base64,'
            . base64_encode($crmeventIcon)
            . ') center/contain no-repeat}.admin-panel .suitepicon-admin-crmevent-timeslots::before{content:none}</style>';
    }
    unset($crmeventIcon);
}

$crmeventAdminOptions = array();
$crmeventAdminOptions['Administration']['crmevent_fees'] = array(
    'Currencies',
    'LBL_CRMEVENT_FEES_TITLE',
    'LBL_CRMEVENT_FEES_DESCRIPTION',
    './index.php?module=ev_PackageSubscriptions&action=FeeSettings',
    'currencies',
);
$crmeventAdminOptions['Administration']['crmevent_timeslots'] = array(
    'Calendar',
    'LBL_CRMEVENT_TIMESLOT_TITLE',
    'LBL_CRMEVENT_TIMESLOT_DESCRIPTION',
    './index.php?module=ev_PackageSubscriptions&action=TimeslotSettings',
    'crmevent-timeslots',
);
$crmeventAdminOptions['Administration']['crmevent_returns'] = array(
    'Currencies',
    'LBL_CRMEVENT_RETURN_TITLE',
    'LBL_CRMEVENT_RETURN_DESCRIPTION',
    './index.php?module=ev_PackageSubscriptions&action=ReturnSettings',
    'currencies',
);
$admin_group_header[] = array(
    'LBL_CRMEVENT_ADMIN_TITLE',
    '',
    false,
    $crmeventAdminOptions,
    'LBL_CRMEVENT_ADMIN_DESCRIPTION',
);
