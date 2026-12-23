<?php

$searchdefs['ev_PackageSubscriptions'] = [
    'templateMeta' => [
        'maxColumns' => '3',
        'maxColumnsBasic' => '3',
        'widths' => [
            'label' => '10',
            'field' => '30',
        ],
    ],
    'layout' => [
        'basic_search' => [
            'name',
            'package_name',
            'contact_name',
            'subscription_status',
        ],
        'advanced_search' => [
            'name',
            'package_name',
            'contact_name',
            'subscription_status',
            'payment_method',
            'transaction_id',
            'assigned_user_id',
        ],
    ],
];
