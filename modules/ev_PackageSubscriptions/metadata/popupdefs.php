<?php

$popupMeta = [
    'moduleMain' => 'ev_PackageSubscriptions',
    'varName' => 'PACKAGE_SUBSCRIPTION',
    'orderBy' => 'name',
    'whereClauses' => [
        'name' => 'ev_package_subscriptions.name',
        'subscription_status' => 'ev_package_subscriptions.subscription_status',
    ],
    'searchInputs' => ['name', 'subscription_status'],
    'listviewdefs' => [
        'NAME' => [
            'width' => '45%',
            'label' => 'LBL_NAME',
            'default' => true,
            'link' => true,
        ],
        'SUBSCRIPTION_STATUS' => [
            'width' => '25%',
            'label' => 'LBL_STATUS',
            'default' => true,
        ],
        'AMOUNT_PAID' => [
            'width' => '20%',
            'label' => 'LBL_AMOUNT_PAID',
            'default' => true,
        ],
    ],
    'searchdefs' => [
        'name',
        'subscription_status',
    ],
];
