<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

$dictionary['ev_Packages'] = [
    'table' => 'ev_packages',
    'audited' => true,
    'fields' => [
        'status' => [
            'name' => 'status',
            'vname' => 'LBL_STATUS',
            'type' => 'enum',
            'options' => 'ev_package_status_dom',
            'len' => 50,
            'default' => 'Active',
        ],
        'minimum_programs' => [
            'name' => 'minimum_programs',
            'vname' => 'LBL_MINIMUM_PROGRAMS',
            'type' => 'int',
            'len' => 11,
            'default' => 0,
            'min' => 0,
            'comments' => 'Minimum number of distinct programs required in a subscriber selection. Zero disables this rule.',
        ],
        'exclude_fees' => [
            'name' => 'exclude_fees',
            'vname' => 'LBL_EXCLUDE_FEES',
            'type' => 'bool',
            'default' => 0,
        ],
        'prorate_after_start' => [
            'name' => 'prorate_after_start',
            'vname' => 'LBL_PRORATE_AFTER_START',
            'type' => 'bool',
            'default' => 0,
        ],
        'ev_package_events' => [
            'name' => 'ev_package_events',
            'type' => 'link',
            'relationship' => 'ev_packages_ev_package_events',
            'source' => 'non-db',
            'vname' => 'LBL_PACKAGE_EVENTS',
        ],
        'ev_package_subscriptions' => [
            'name' => 'ev_package_subscriptions',
            'type' => 'link',
            'relationship' => 'ev_packages_ev_package_subscriptions',
            'source' => 'non-db',
            'vname' => 'LBL_PACKAGE_SUBSCRIPTIONS',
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
        'ev_packages_ev_package_subscriptions' => [
            'lhs_module' => 'ev_Packages',
            'lhs_table' => 'ev_packages',
            'lhs_key' => 'id',
            'rhs_module' => 'ev_PackageSubscriptions',
            'rhs_table' => 'ev_package_subscriptions',
            'rhs_key' => 'package_id',
            'relationship_type' => 'one-to-many',
        ],
    ],
];

VardefManager::createVardef('ev_Packages', 'ev_Packages', ['basic', 'assignable']);
