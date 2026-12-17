<?php
$viewdefs['ev_TicketTypes']['DetailView'] = [
    'templateMeta' => [
        'form' => ['buttons' => [
            'EDIT', 'DUPLICATE', 'DELETE',
            [
                'customCode' => '<input type="button" class="button" value="{$MOD.LBL_CONFIGURE_PRICES}" onclick="location.href=\'index.php?module=ev_TicketTypes&action=ConfigurePrices&record=\' + encodeURIComponent(document.forms[\'DetailView\'].record.value);" />',
            ],
        ]],
        'maxColumns' => '2',
        'widths' => [
            ['label' => '10', 'field' => '30'],
            ['label' => '10', 'field' => '30'],
        ],
    ],
    'recordActions' => [
        'actions' => [
            'crmevent-configure-prices' => [
                'key' => 'crmevent-configure-prices',
                'labelKey' => 'LBL_CONFIGURE_PRICES',
                'asyncProcess' => true,
                'modes' => ['detail'],
                'acl' => ['edit'],
                'params' => ['expanded' => true],
            ],
        ],
    ],
    'panels' => [
        'default' => [
            ['name', 'status'],
            ['seat_type', 'price'],
            ['seat_type_prices'],
            ['fair_market_value'],
            ['available_single', 'available_package'],
            ['sales_start_date', 'sales_end_date'],
            ['assigned_user_name', 'currency_id'],
            ['description'],
        ],
    ],
];
