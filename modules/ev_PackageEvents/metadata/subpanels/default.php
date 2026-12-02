<?php
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

$subpanel_layout = [
    'top_buttons' => [
        ['widget_class' => 'SubPanelTopCreateButton'],
    ],
    'where' => '',
    'list_fields' => [
        'event_name' => [
            'vname' => 'LBL_EVENT',
            'widget_class' => 'SubPanelDetailViewLink',
            'width' => '65%',
        ],
        'required' => [
            'vname' => 'LBL_REQUIRED',
            'width' => '20%',
        ],
        'edit_button' => [
            'widget_class' => 'SubPanelEditButton',
            'module' => 'ev_PackageEvents',
            'width' => '5%',
        ],
        'remove_button' => [
            'widget_class' => 'SubPanelRemoveButton',
            'module' => 'ev_PackageEvents',
            'width' => '5%',
        ],
    ],
];
