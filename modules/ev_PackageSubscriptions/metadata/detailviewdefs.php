<?php
$viewdefs['ev_PackageSubscriptions']['DetailView'] = [
    'templateMeta' => [
        'form' => ['buttons' => ['EDIT', [
            'customCode' => '<input type="button" class="button" value="{$MOD.LBL_RETURN_TICKETS}" onclick="location.href=\'index.php?module=ev_PackageSubscriptions&action=ReturnTickets&record=\' + encodeURIComponent(document.forms[\'DetailView\'].record.value);" />',
        ]]],
        'maxColumns' => '2',
        'widths' => [
            ['label' => '10', 'field' => '30'],
            ['label' => '10', 'field' => '30'],
        ],
    ],
    'recordActions' => [
        'actions' => [
            'crmevent-return-tickets' => [
                'key' => 'crmevent-return-tickets',
                'labelKey' => 'LBL_RETURN_TICKETS',
                'asyncProcess' => true,
                'modes' => ['detail'],
                'acl' => ['edit'],
            ],
        ],
    ],
    'panels' => [
        'default' => [
            ['name', 'subscription_status'],
            ['package_name', 'contact_name'],
            ['quantity', 'amount_paid'],
            ['checkout_fee', 'checkout_total'],
            ['payment_method'],
            ['transaction_id', 'payment_gateway'],
            ['selected_event_ids'],
            ['return_history'],
        ],
    ],
];
