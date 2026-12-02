<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

$dictionary['ev_PackageEvents'] = [
    'table' => 'ev_package_events',
    'audited' => true,
    'fields' => [
        'package_id' => [
            'name' => 'package_id',
            'vname' => 'LBL_PACKAGE_ID',
            'type' => 'id',
            'required' => true,
            'reportable' => false,
        ],
        'package_name' => [
            'name' => 'package_name',
            'rname' => 'name',
            'id_name' => 'package_id',
            'vname' => 'LBL_PACKAGE',
            'type' => 'relate',
            'link' => 'ev_packages',
            'table' => 'ev_packages',
            'module' => 'ev_Packages',
            'dbType' => 'varchar',
            'len' => 255,
            'source' => 'non-db',
        ],
        'ev_packages' => [
            'name' => 'ev_packages',
            'type' => 'link',
            'relationship' => 'ev_packages_ev_package_events',
            'source' => 'non-db',
            'vname' => 'LBL_PACKAGE',
        ],
        'event_id' => [
            'name' => 'event_id',
            'vname' => 'LBL_EVENT_ID',
            'type' => 'id',
            'required' => true,
            'reportable' => false,
        ],
        'event_name' => [
            'name' => 'event_name',
            'rname' => 'name',
            'id_name' => 'event_id',
            'vname' => 'LBL_EVENT',
            'type' => 'relate',
            'link' => 'fp_events',
            'table' => 'fp_events',
            'module' => 'FP_events',
            'dbType' => 'varchar',
            'len' => 255,
            'source' => 'non-db',
        ],
        'fp_events' => [
            'name' => 'fp_events',
            'type' => 'link',
            'relationship' => 'fp_events_ev_package_events',
            'source' => 'non-db',
            'vname' => 'LBL_EVENT',
        ],
        'required' => [
            'name' => 'required',
            'vname' => 'LBL_REQUIRED',
            'type' => 'bool',
            'default' => 1,
        ],
    ],
    'relationships' => [
        'ev_packages_ev_package_events' => [
            'lhs_module' => 'ev_Packages',
            'lhs_table' => 'ev_packages',
            'lhs_key' => 'id',
            'rhs_module' => 'ev_PackageEvents',
            'rhs_table' => 'ev_package_events',
            'rhs_key' => 'package_id',
            'relationship_type' => 'one-to-many',
        ],
        'fp_events_ev_package_events' => [
            'lhs_module' => 'FP_events',
            'lhs_table' => 'fp_events',
            'lhs_key' => 'id',
            'rhs_module' => 'ev_PackageEvents',
            'rhs_table' => 'ev_package_events',
            'rhs_key' => 'event_id',
            'relationship_type' => 'one-to-many',
        ],
    ],
    'indices' => [
        [
            'name' => 'idx_ev_package_event',
            'type' => 'index',
            'fields' => ['package_id', 'event_id', 'deleted'],
        ],
    ],
];

VardefManager::createVardef('ev_PackageEvents', 'ev_PackageEvents', ['basic', 'assignable']);
