<?php
$viewdefs['ev_Registrations']['DetailView'] = [
    'templateMeta' => [
        'form' => [
            'buttons' => [
                'EDIT',
                'DUPLICATE',
                'DELETE',
                [
                    'customCode' => '<input type="button" class="button" value="{$APP.LBL_PRINT_AS_PDF}" onclick="showPopup(\'pdf\');" /> <input type="button" class="button" value="{$MOD.LBL_EMAIL_PDF}" onclick="showPopup(\'emailpdf\');" />',
                ],
                [
                    'customCode' => '<input type="button" class="button" value="{$MOD.LBL_RETURN_TICKETS}" onclick="location.href=\'index.php?module=ev_Registrations&action=ReturnTickets&record=\' + encodeURIComponent(document.forms[\'DetailView\'].record.value);" />',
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
            ['name', 'registration_status'],
            ['package_subscription_name', 'event_name'],
            ['timeslot_start'],
            ['ticket_type_name', 'assigned_seats_summary'],
            ['quantity', 'amount_paid'],
            ['checkout_fee', 'checkout_total'],
            ['contact_name', 'purchased_by_contact_name'],
            ['payment_method', 'transaction_id'],
            ['donation_amount'],
            ['badge_name', 'checked_in_at'],
            ['checkin_token', 'assigned_user_name'],
            ['scanned_ticket_data'],
            ['dietary_restrictions'],
            ['ticket_action_history'],
            ['description'],
        ],
    ],
];