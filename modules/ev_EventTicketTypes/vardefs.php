<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

$dictionary['ev_EventTicketTypes'] = [
    'table' => 'ev_event_ticket_types',
    'audited' => true,
    'fields' => [
        'event_id' => [
            'name' => 'event_id', 'vname' => 'LBL_EVENT_ID', 'type' => 'id',
            'required' => true, 'reportable' => false,
        ],
        'event_name' => [
            'name' => 'event_name', 'rname' => 'name', 'id_name' => 'event_id',
            'vname' => 'LBL_EVENT', 'type' => 'relate', 'link' => 'fp_events',
            'table' => 'fp_events', 'module' => 'FP_events', 'dbType' => 'varchar',
            'len' => 255, 'source' => 'non-db', 'required' => true,
        ],
        'fp_events' => [
            'name' => 'fp_events', 'type' => 'link', 'relationship' => 'fp_events_ev_event_ticket_types',
            'source' => 'non-db', 'vname' => 'LBL_EVENT',
        ],
        'ticket_type_id' => [
            'name' => 'ticket_type_id', 'vname' => 'LBL_TICKET_TYPE_ID', 'type' => 'id',
            'required' => true, 'reportable' => false,
        ],
        'ticket_type_name' => [
            'name' => 'ticket_type_name', 'rname' => 'name', 'id_name' => 'ticket_type_id',
            'vname' => 'LBL_TICKET_TYPE', 'type' => 'relate', 'link' => 'ev_ticket_types',
            'table' => 'ev_ticket_types', 'module' => 'ev_TicketTypes', 'dbType' => 'varchar',
            'len' => 255, 'source' => 'non-db', 'required' => true,
        ],
        'ev_ticket_types' => [
            'name' => 'ev_ticket_types', 'type' => 'link', 'relationship' => 'ev_ticket_types_ev_event_ticket_types',
            'source' => 'non-db', 'vname' => 'LBL_TICKET_TYPE',
        ],
        'quantity_available' => [
            'name' => 'quantity_available', 'vname' => 'LBL_QUANTITY_AVAILABLE', 'type' => 'int',
            'len' => 11, 'default' => 0, 'required' => true,
        ],
        'quantity_sold' => [
            'name' => 'quantity_sold', 'vname' => 'LBL_QUANTITY_SOLD', 'type' => 'int',
            'len' => 11, 'default' => 0, 'readonly' => true,
        ],
    ],
    'relationships' => [
        'fp_events_ev_event_ticket_types' => [
            'lhs_module' => 'FP_events', 'lhs_table' => 'fp_events', 'lhs_key' => 'id',
            'rhs_module' => 'ev_EventTicketTypes', 'rhs_table' => 'ev_event_ticket_types',
            'rhs_key' => 'event_id', 'relationship_type' => 'one-to-many',
        ],
        'ev_ticket_types_ev_event_ticket_types' => [
            'lhs_module' => 'ev_TicketTypes', 'lhs_table' => 'ev_ticket_types', 'lhs_key' => 'id',
            'rhs_module' => 'ev_EventTicketTypes', 'rhs_table' => 'ev_event_ticket_types',
            'rhs_key' => 'ticket_type_id', 'relationship_type' => 'one-to-many',
        ],
    ],
    'indices' => [
        ['name' => 'idx_ev_event_ticket_pair', 'type' => 'index', 'fields' => ['event_id', 'ticket_type_id', 'deleted']],
    ],
];

VardefManager::createVardef('ev_EventTicketTypes', 'ev_EventTicketTypes', ['basic', 'assignable']);
