<?php
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

$subpanel_layout = [
    'top_buttons' => [['widget_class' => 'SubPanelTopCreateButton']],
    'where' => '',
    'list_fields' => [
        'name' => [
            'vname' => 'LBL_NAME', 'widget_class' => 'SubPanelDetailViewLink', 'width' => '20%',
        ],
        'event_name' => ['vname' => 'LBL_EVENT', 'width' => '30%'],
        'ticket_type_name' => ['vname' => 'LBL_TICKET_TYPE', 'width' => '30%'],
        'quantity_available' => ['vname' => 'LBL_QUANTITY_AVAILABLE', 'width' => '15%'],
        'quantity_sold' => ['vname' => 'LBL_QUANTITY_SOLD', 'width' => '15%'],
        'edit_button' => ['widget_class' => 'SubPanelEditButton', 'module' => 'ev_EventTicketTypes', 'width' => '5%'],
    ],
];
