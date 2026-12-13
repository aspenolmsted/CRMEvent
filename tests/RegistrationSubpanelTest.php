<?php

define('sugarEntry', true);

require __DIR__ . '/../modules/ev_PackageSubscriptions/metadata/subpaneldefs.php';
require __DIR__ . '/../modules/ev_Registrations/metadata/subpanels/default.php';

$setup = $layout_defs['ev_PackageSubscriptions']['subpanel_setup']['ev_registrations'];
$event = $subpanel_layout['list_fields']['event_name'] ?? null;

if ($setup['subpanel_name'] !== 'default'
    || $setup['sort_by'] !== 'event_name'
    || $setup['sort_order'] !== 'asc'
    || $event === null
    || $event['target_record_key'] !== 'event_id'
    || $event['target_module'] !== 'FP_events') {
    throw new RuntimeException('Subscription registrations must select and link the event used for sorting');
}

echo "Registration subpanel tests passed\n";
