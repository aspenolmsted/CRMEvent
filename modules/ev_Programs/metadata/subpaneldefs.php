<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

$layout_defs['ev_Programs'] = [
    'subpanel_setup' => [
        'fp_events' => [
            'order' => 10,
            'module' => 'FP_events',
            'subpanel_name' => 'default',
            'sort_order' => 'asc',
            'sort_by' => 'date_start',
            'title_key' => 'LBL_EVENTS',
            'get_subpanel_data' => 'fp_events',
            'top_buttons' => [
                ['widget_class' => 'SubPanelTopCreateProgramEvent'],
                ['widget_class' => 'SubPanelTopCreateEventSeries'],
            ],
        ],
    ],
];
