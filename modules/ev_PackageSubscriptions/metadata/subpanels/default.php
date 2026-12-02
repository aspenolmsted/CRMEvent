<?php
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

$subpanel_layout = [
    'where' => '',
    'list_fields' => [
        'name' => [
            'vname' => 'LBL_NAME',
            'widget_class' => 'SubPanelDetailViewLink',
            'width' => '40%',
        ],
        'subscription_status' => [
            'vname' => 'LBL_STATUS',
            'width' => '20%',
        ],
        'quantity' => [
            'vname' => 'LBL_QUANTITY',
            'width' => '15%',
        ],
        'amount_paid' => [
            'vname' => 'LBL_AMOUNT_PAID',
            'width' => '20%',
        ],
    ],
];
