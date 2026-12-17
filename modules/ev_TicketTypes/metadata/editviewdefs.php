<?php
$viewdefs['ev_TicketTypes']['EditView'] = [
    'templateMeta' => [
        'includes' => [
            ['file' => 'modules/ev_TicketTypes/js/seat-type-prices.js'],
        ],
        'maxColumns' => '2',
        'widths' => [
            ['label' => '10', 'field' => '30'],
            ['label' => '10', 'field' => '30'],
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
