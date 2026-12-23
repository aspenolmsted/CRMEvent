<?php

$searchFields['ev_PackageSubscriptions'] = [
    'name' => ['query_type' => 'default'],
    'package_name' => [
        'query_type' => 'default',
        'db_field' => ['ev_packages.name'],
    ],
    'contact_name' => [
        'query_type' => 'default',
        'db_field' => ['contacts.first_name', 'contacts.last_name'],
    ],
    'subscription_status' => ['query_type' => 'default'],
    'payment_method' => ['query_type' => 'default'],
    'transaction_id' => ['query_type' => 'default'],
    'assigned_user_id' => ['query_type' => 'default'],
];
