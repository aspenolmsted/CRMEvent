<?php
$viewdefs['ev_Packages']['EditView'] = [
    'templateMeta' => [
        'maxColumns' => '2',
        'widths' => [
            ['label' => '10', 'field' => '30'],
            ['label' => '10', 'field' => '30'],
        ],
    ],
    'panels' => [
        'default' => [
            ['name', 'status'],
            ['minimum_programs', 'exclude_fees'],
            ['prorate_after_start'],
            ['description'],
            ['assigned_user_name'],
        ],
    ],
];
