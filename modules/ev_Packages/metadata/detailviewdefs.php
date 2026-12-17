<?php
$viewdefs['ev_Packages']['DetailView'] = [
    'templateMeta' => [
        'form' => [
            'buttons' => [
                'EDIT',
                'DUPLICATE',
                'DELETE',
                [
                    'customCode' => '<input type="button" class="button" value="{$MOD.LBL_ROLLOVER}" onclick="location.href=\'index.php?module=ev_Packages&action=Rollover&record=\' + document.forms[\'DetailView\'].record.value;" /> <input type="button" class="button" value="{$MOD.LBL_RELEASE_UNRENEWED}" onclick="location.href=\'index.php?module=ev_Packages&action=ReleaseUnrenewed&record=\' + document.forms[\'DetailView\'].record.value;" />',
                ],
            ],
        ],
        'maxColumns' => '2',
        'widths' => [
            ['label' => '10', 'field' => '30'],
            ['label' => '10', 'field' => '30'],
        ],
    ],
    'recordActions' => [
        'actions' => [
            'crmevent-rollover' => [
                'key' => 'crmevent-rollover',
                'labelKey' => 'LBL_ROLLOVER',
                'asyncProcess' => true,
                'modes' => ['detail'],
                'acl' => ['edit'],
            ],
            'crmevent-release-unrenewed' => [
                'key' => 'crmevent-release-unrenewed',
                'labelKey' => 'LBL_RELEASE_UNRENEWED',
                'asyncProcess' => true,
                'modes' => ['detail'],
                'acl' => ['edit'],
            ],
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
