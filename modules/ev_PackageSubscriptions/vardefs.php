<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

$dictionary['ev_PackageSubscriptions'] = [
    'table' => 'ev_package_subscriptions',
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
            'relationship' => 'ev_packages_ev_package_subscriptions',
            'source' => 'non-db',
            'vname' => 'LBL_PACKAGE',
        ],
        'contact_id' => [
            'name' => 'contact_id',
            'vname' => 'LBL_CONTACT_ID',
            'type' => 'id',
            'required' => true,
            'reportable' => false,
        ],
        'contact_name' => [
            'name' => 'contact_name',
            'rname' => 'last_name',
            'id_name' => 'contact_id',
            'vname' => 'LBL_CONTACT',
            'type' => 'relate',
            'link' => 'contacts',
            'table' => 'contacts',
            'module' => 'Contacts',
            'dbType' => 'varchar',
            'len' => 255,
            'source' => 'non-db',
        ],
        'contacts' => [
            'name' => 'contacts',
            'type' => 'link',
            'relationship' => 'contacts_ev_package_subscriptions',
            'source' => 'non-db',
            'vname' => 'LBL_CONTACT',
        ],
        'subscription_status' => [
            'name' => 'subscription_status',
            'vname' => 'LBL_STATUS',
            'type' => 'enum',
            'options' => 'ev_package_subscription_status_dom',
            'len' => 50,
            'default' => 'Pending',
        ],
        'quantity' => [
            'name' => 'quantity',
            'vname' => 'LBL_QUANTITY',
            'type' => 'int',
            'len' => 11,
            'default' => 1,
        ],
        'amount_paid' => [
            'name' => 'amount_paid',
            'vname' => 'LBL_AMOUNT_PAID',
            'type' => 'currency',
            'dbType' => 'decimal',
            'len' => '26,6',
            'default' => '0.000000',
        ],
        'transaction_id' => [
            'name' => 'transaction_id',
            'vname' => 'LBL_TRANSACTION_ID',
            'type' => 'varchar',
            'len' => 150,
        ],
        'payment_gateway' => [
            'name' => 'payment_gateway',
            'vname' => 'LBL_PAYMENT_GATEWAY',
            'type' => 'varchar',
            'len' => 50,
        ],
        'selected_event_ids' => [
            'name' => 'selected_event_ids',
            'vname' => 'LBL_SELECTED_EVENTS',
            'type' => 'text',
            'reportable' => false,
        ],
        'ev_registrations' => [
            'name' => 'ev_registrations',
            'type' => 'link',
            'relationship' => 'ev_package_subscriptions_ev_registrations',
            'source' => 'non-db',
            'vname' => 'LBL_REGISTRATIONS',
        ],
    ],
    'relationships' => [
        'ev_packages_ev_package_subscriptions' => [
            'lhs_module' => 'ev_Packages',
            'lhs_table' => 'ev_packages',
            'lhs_key' => 'id',
            'rhs_module' => 'ev_PackageSubscriptions',
            'rhs_table' => 'ev_package_subscriptions',
            'rhs_key' => 'package_id',
            'relationship_type' => 'one-to-many',
        ],
        'contacts_ev_package_subscriptions' => [
            'lhs_module' => 'Contacts',
            'lhs_table' => 'contacts',
            'lhs_key' => 'id',
            'rhs_module' => 'ev_PackageSubscriptions',
            'rhs_table' => 'ev_package_subscriptions',
            'rhs_key' => 'contact_id',
            'relationship_type' => 'one-to-many',
        ],
        'ev_package_subscriptions_ev_registrations' => [
            'lhs_module' => 'ev_PackageSubscriptions',
            'lhs_table' => 'ev_package_subscriptions',
            'lhs_key' => 'id',
            'rhs_module' => 'ev_Registrations',
            'rhs_table' => 'ev_registrations',
            'rhs_key' => 'package_subscription_id',
            'relationship_type' => 'one-to-many',
        ],
    ],
    'indices' => [
        [
            'name' => 'idx_ev_package_sub_contact',
            'type' => 'index',
            'fields' => ['contact_id', 'subscription_status', 'deleted'],
        ],
        [
            'name' => 'idx_ev_package_sub_package',
            'type' => 'index',
            'fields' => ['package_id', 'deleted'],
        ],
    ],
];

VardefManager::createVardef('ev_PackageSubscriptions', 'ev_PackageSubscriptions', ['basic', 'assignable']);
