<?php
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

$layout_defs['ev_Packages'] = [
    'subpanel_setup' => [
        'ev_package_events' => [
            'order' => 10,
            'module' => 'ev_PackageEvents',
            'subpanel_name' => 'default',
            'sort_order' => 'asc',
            'sort_by' => 'event_name',
            'title_key' => 'LBL_PACKAGE_EVENTS',
            'get_subpanel_data' => 'ev_package_events',
            'top_buttons' => [
                ['widget_class' => 'SubPanelTopAssignPackageEvents'],
                ['widget_class' => 'SubPanelTopCreateButton'],
            ],
        ],
        'ev_package_subscriptions' => [
            'order' => 20,
            'module' => 'ev_PackageSubscriptions',
            'subpanel_name' => 'default',
            'sort_order' => 'desc',
            'sort_by' => 'date_entered',
            'title_key' => 'LBL_PACKAGE_SUBSCRIPTIONS',
            'get_subpanel_data' => 'ev_package_subscriptions',
            'top_buttons' => [],
        ],
    ],
];
