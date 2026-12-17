<?php
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

$layout_defs['ev_TicketTypes'] = [
    'subpanel_setup' => [
        'ev_event_ticket_types' => [
            'order' => 10,
            'module' => 'ev_EventTicketTypes',
            'subpanel_name' => 'default',
            'sort_order' => 'asc',
            'sort_by' => 'event_name',
            'title_key' => 'LBL_EVENT_TICKET_TYPES',
            'get_subpanel_data' => 'ev_event_ticket_types',
            'top_buttons' => [
                ['widget_class' => 'SubPanelTopAssignTicketEvents'],
                ['widget_class' => 'SubPanelTopCreateButton'],
            ],
        ],
    ],
];
