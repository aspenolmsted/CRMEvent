<?php

$hook_array['after_retrieve'][] = array(
    20, 'Format CRMEvent timeslot times',
    'modules/ev_PackageSubscriptions/CRMEventEventTimeHooks.php', 'CRMEventEventTimeHooks', 'afterRetrieve',
);
$hook_array['before_save'][] = array(
    20, 'Preserve CRMEvent timeslot times',
    'modules/ev_PackageSubscriptions/CRMEventEventTimeHooks.php', 'CRMEventEventTimeHooks', 'beforeSave',
);
$hook_array['after_ui_frame'][] = array(
    20, 'Add CRMEvent timeslot mass update controls',
    'modules/ev_PackageSubscriptions/CRMEventEventTimeHooks.php', 'CRMEventEventTimeHooks', 'afterUiFrame',
);
