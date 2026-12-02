<?php

$popupMeta = [
    'moduleMain' => 'ev_Programs',
    'varName' => 'PROGRAM',
    'orderBy' => 'name',
    'whereClauses' => [
        'name' => 'ev_programs.name',
    ],
    'searchInputs' => ['name'],
    'listviewdefs' => [
        'NAME' => [
            'width' => '80%',
            'label' => 'LBL_NAME',
            'default' => true,
            'link' => true,
        ],
    ],
    'searchdefs' => [
        'name',
    ],
];
