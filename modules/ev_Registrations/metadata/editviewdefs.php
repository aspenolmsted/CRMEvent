<?php
$viewdefs['ev_Registrations']['EditView'] = [
    'templateMeta' => [
        'form' => [
            'buttons' => [
                'SAVE',
                'CANCEL',
                [
                    'customCode' => '<input type="button" class="button" value="Visual Seat Picker" onclick="var f=document.forms[\'EditView\'];var eid=f&&f.event_id?f.event_id.value:\'\';if(!eid)return alert(\'Select an Event first.\');window.open(\'index.php?module=ev_EventSeats&action=seatpicker&event_id=\'+encodeURIComponent(eid)+\'&registration_id=\'+encodeURIComponent(f.record?f.record.value:\'\'),\'SeatPicker\',\'width=960,height=680,scrollbars=yes\');" />',
                ],
            ],
        ],
        'maxColumns' => '2',
        'widths' => [
            ['label' => '10', 'field' => '30'],
            ['label' => '10', 'field' => '30'],
        ],
    ],
    'panels' => [
        'default' => [
            [
                'event_name',
                [
                    'name' => 'ticket_type_name',
                    'label' => 'LBL_TICKET_TYPE_NAME',
                    'customCode' => '<select name="ticket_type_id" id="ticket_type_id" data-initial-id="{$fields.ticket_type_id.value|escape:\'html\'}" data-initial-name="{$fields.ticket_type_name.value|escape:\'html\'}"><option value="">Select an event first</option></select><span id="crmevent-ticket-type-status" role="status"></span>',
                ],
            ],
            ['package_subscription_name', 'registration_status'],
            [
                [
                    'name' => 'assigned_seats_summary',
                    'label' => 'LBL_ASSIGNED_SEATS_SUMMARY',
                    'customCode' => '<input type="text" id="assigned_seats_summary" name="assigned_seats_summary" value="{$fields.assigned_seats_summary.value|escape:\'html\'}" readonly="readonly" placeholder="Use Visual Seat Picker to select seats" style="background:#f8fafc; width:100%;" /><input type="hidden" name="event_seat_id" id="event_seat_id" value="{$fields.event_seat_id.value|escape:\'html\'}" /><input type="hidden" name="selected_seat_ids" id="selected_seat_ids" value="{$fields.selected_seat_ids.value|escape:\'html\'}" /><input type="hidden" name="selected_ticket_type_map" id="selected_ticket_type_map" value="{$fields.selected_ticket_type_map.value|escape:\'html\'}" /><input type="hidden" name="selected_ticket_price_map" id="selected_ticket_price_map" value="{$fields.selected_ticket_price_map.value|escape:\'html\'}" /><input type="hidden" name="crmevent_staff_selection" value="1" /><div id="crmevent-ga-controls"><label>General admission quantity <input type="number" id="crmevent-ga-quantity" min="1" max="1000" value="1" style="width:5em" /></label> <button type="button" id="crmevent-ga-add">Add selected type</button> <button type="button" id="crmevent-ga-clear">Clear GA tickets</button></div><div id="crmevent-selection-status" role="status"></div>',
                ],
                'quantity',
            ],
            ['contact_name', 'purchased_by_contact_name'],
            ['registration_status', 'amount_paid'],
            ['payment_method'],
            ['badge_name', 'transaction_id'],
            ['checked_in_at', 'assigned_user_name'],
            ['dietary_restrictions'],
            ['description'],
        ],
    ],
];