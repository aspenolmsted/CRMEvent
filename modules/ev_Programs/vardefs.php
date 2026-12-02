<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

$dictionary['ev_Programs'] = [
    'table' => 'ev_programs',
    'audited' => true,
    'fields' => [
        'fp_events' => [
            'name' => 'fp_events',
            'type' => 'link',
            'relationship' => 'ev_programs_fp_events',
            'source' => 'non-db',
            'vname' => 'LBL_EVENTS',
        ],
    ],
    'relationships' => [
        'ev_programs_fp_events' => [
            'lhs_module' => 'ev_Programs',
            'lhs_table' => 'ev_programs',
            'lhs_key' => 'id',
            'rhs_module' => 'FP_events',
            'rhs_table' => 'fp_events',
            'rhs_key' => 'program_id_c',
            'relationship_type' => 'one-to-many',
        ],
    ],
];

VardefManager::createVardef('ev_Programs', 'ev_Programs', ['basic', 'assignable']);
