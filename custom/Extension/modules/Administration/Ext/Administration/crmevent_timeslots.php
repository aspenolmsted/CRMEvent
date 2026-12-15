<?php

foreach ($admin_group_header as &$crmeventAdminGroup) {
    if (($crmeventAdminGroup[0] ?? '') === 'LBL_CRMEVENT_ADMIN_TITLE') {
        $crmeventAdminGroup[3]['Administration']['crmevent_timeslots'] = array(
            'Calendar',
            'LBL_CRMEVENT_TIMESLOT_TITLE',
            'LBL_CRMEVENT_TIMESLOT_DESCRIPTION',
            './index.php?module=ev_PackageSubscriptions&action=TimeslotSettings',
            'crmevent-timeslots',
        );
        break;
    }
}
unset($crmeventAdminGroup);
