<?php
$viewdefs['ev_EventTicketTypes']['DetailView'] = [
    'templateMeta' => [
        'form' => ['buttons' => ['EDIT', 'DELETE']],
        'maxColumns' => '2',
        'widths' => [['label' => '10', 'field' => '30'], ['label' => '10', 'field' => '30']],
    ],
    'panels' => [
        'default' => [
            ['event_name', 'ticket_type_name'],
            ['quantity_available', 'quantity_sold'],
        ],
    ],
];
