<?php
$viewdefs['ev_PackageSubscriptions']['EditView'] = [
    'templateMeta' => [
        'maxColumns' => '2',
        'widths' => [
            ['label' => '10', 'field' => '30'],
            ['label' => '10', 'field' => '30'],
        ],
    ],
    'panels' => [
        'default' => [
            ['name', 'subscription_status'],
            ['package_name', 'contact_name'],
            ['quantity', 'amount_paid'],
            ['payment_method'],
            ['transaction_id', 'payment_gateway'],
        ],
    ],
];
