<?php

$hook_array['after_retrieve'][] = array(
    20, 'Format CRMEvent timeslot times',
    'modules/ev_PackageSubscriptions/CRMEventEventTimeHooks.php', 'CRMEventEventTimeHooks', 'afterRetrieve',
);
$hook_array['before_save'][] = array(
    20, 'Preserve CRMEvent timeslot times',
    'modules/ev_PackageSubscriptions/CRMEventEventTimeHooks.php', 'CRMEventEventTimeHooks', 'beforeSave',
);
