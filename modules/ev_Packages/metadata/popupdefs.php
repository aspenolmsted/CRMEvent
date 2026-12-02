<?php
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

$popupMeta = [
    'moduleMain' => 'ev_Packages',
    'varName' => 'EV_PACKAGES',
    'orderBy' => 'ev_packages.name',
    'whereClauses' => [
        'name' => 'ev_packages.name',
    ],
    'searchInputs' => [
        'name',
    ],
    'searchdefs' => [
        'name' => [
            'name' => 'name',
            'width' => '10%',
        ],
    ],
    'listviewdefs' => [
        'NAME' => [
            'width' => '60%',
            'label' => 'LBL_NAME',
            'link' => true,
            'default' => true,
        ],
    ],
];
