<?php
$viewdefs['ev_PackageEvents']['EditView'] = [
    'templateMeta' => [
        'maxColumns' => '2',
        'widths' => [
            ['label' => '10', 'field' => '30'],
            ['label' => '10', 'field' => '30'],
        ],
    ],
    'panels' => [
        'default' => [
            ['package_name', 'event_name'],
            ['required', 'assigned_user_name'],
        ],
    ],
];
