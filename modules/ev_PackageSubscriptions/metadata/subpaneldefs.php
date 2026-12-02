<?php
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

$layout_defs['ev_PackageSubscriptions'] = [
    'subpanel_setup' => [
        'ev_registrations' => [
            'order' => 10,
            'module' => 'ev_Registrations',
            'subpanel_name' => 'default',
            'sort_order' => 'asc',
            'sort_by' => 'event_name',
            'title_key' => 'LBL_REGISTRATIONS',
            'get_subpanel_data' => 'ev_registrations',
            'top_buttons' => [],
        ],
    ],
];
