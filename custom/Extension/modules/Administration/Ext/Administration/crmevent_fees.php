<?php

$crmeventAdminOptions = array();
$crmeventAdminOptions['Administration']['crmevent_fees'] = array(
    'Currencies',
    'LBL_CRMEVENT_FEES_TITLE',
    'LBL_CRMEVENT_FEES_DESCRIPTION',
    './index.php?module=ev_PackageSubscriptions&action=FeeSettings',
    'crmevent-fees',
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
    'crmevent-returns',
);
$crmeventAdminOptions['Administration']['crmevent_license'] = array(
    'Administration',
    'LBL_CRMEVENT_LICENSE_TITLE',
    'LBL_CRMEVENT_LICENSE_DESCRIPTION',
    './index.php?module=ev_PackageSubscriptions&action=LicenseSettings',
    'crmevent-license',
);
$admin_group_header[] = array(
    'LBL_CRMEVENT_ADMIN_TITLE',
    '',
    false,
    $crmeventAdminOptions,
    'LBL_CRMEVENT_ADMIN_DESCRIPTION',
);

if (!empty($GLOBALS['app']->headerDisplayed)) {
    $crmeventIcons = array(
        'crmevent-fees' => 'feeicon.webp',
        'crmevent-timeslots' => 'timeslots.webp',
        'crmevent-returns' => 'returns.svg',
        'crmevent-license' => 'license.svg',
    );
    $crmeventCss = '';
    foreach ($crmeventIcons as $crmeventIconName => $crmeventIconFile) {
        $crmeventIconPath = 'modules/ev_PackageSubscriptions/images/' . $crmeventIconFile;
        $crmeventIconData = @file_get_contents($crmeventIconPath);
        if ($crmeventIconData === false) {
            if (isset($GLOBALS['log']) && is_object($GLOBALS['log'])) {
                $GLOBALS['log']->error('Unable to load the CRMEvent administration icon: ' . $crmeventIconPath);
            }
            continue;
        }
        $crmeventIconMime = 'application/octet-stream';
        $crmeventIconInfo = @getimagesize($crmeventIconPath);
        if (is_array($crmeventIconInfo) && !empty($crmeventIconInfo['mime'])) {
            $crmeventIconMime = $crmeventIconInfo['mime'];
        } elseif (strtolower(pathinfo($crmeventIconFile, PATHINFO_EXTENSION)) === 'svg') {
            $crmeventIconMime = 'image/svg+xml';
        }
        $crmeventSelector = '.admin-panel .suitepicon-admin-' . $crmeventIconName;
        $crmeventCss .= $crmeventSelector
            . '{display:inline-block;width:30px;height:30px;vertical-align:middle;'
            . 'background:url(data:' . $crmeventIconMime . ';base64,' . base64_encode($crmeventIconData)
            . ') center/contain no-repeat}'
            . $crmeventSelector . '::before{content:none}';
        unset($crmeventIconData);
    }
    if ($crmeventCss !== '') {
        echo '<style>' . $crmeventCss . '</style>';
    }
    unset($crmeventIcons, $crmeventCss, $crmeventIconName, $crmeventIconFile, $crmeventIconPath, $crmeventIconData, $crmeventIconMime, $crmeventIconInfo, $crmeventSelector);
}
