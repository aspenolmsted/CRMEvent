<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once('include/MVC/View/views/view.edit.php');

class ev_RegistrationsViewEdit extends ViewEdit
{
    public function display()
    {
        parent::display();
        echo '<p id="crmevent-staff-quote" role="status">Select a ticket type and quantity to see the suggested total.</p>';
        echo <<<'HTML'
<script>
function openTicketTypePopupForEvent() {
    var form = document.forms['EditView'];
    var eid = (form && form.event_id) ? form.event_id.value : (document.getElementById('event_id') ? document.getElementById('event_id').value : '');
    if (!eid) {
        alert('Please select an Event first.');
        return;
    }
    var channel = (form && form.package_subscription_id && form.package_subscription_id.value) ? 'available_package' : 'available_single';
    open_popup(
        'ev_TicketTypes',
        600,
        400,
        '&query=true&event_id_advanced=' + encodeURIComponent(eid) + '&' + channel + '_advanced=1',
        true,
        false,
        {
            call_back_function: 'set_return',
            form_name: 'EditView',
            field_to_name_array: {
                id: 'ticket_type_id',
                name: 'ticket_type_name'
            }
        },
        'single',
        true
    );
}

(function() {
    var lastEventId = '';
    var lastQuoteKey = '';

    function refreshQuote(form) {
        var eventId = form.event_id && form.event_id.value;
        var ticketTypeId = form.ticket_type_id && form.ticket_type_id.value;
        var quantity = form.quantity && form.quantity.value;
        var output = document.getElementById('crmevent-staff-quote');
        var key = [eventId, ticketTypeId, quantity].join('|');
        if (key === lastQuoteKey) return;
        lastQuoteKey = key;
        if (!eventId || !ticketTypeId || !(Number(quantity) > 0)) {
            output.textContent = 'Select a ticket type and quantity to see the suggested total.';
            return;
        }
        output.textContent = 'Calculating suggested total...';
        fetch('index.php?entryPoint=crmevent_fee_quote&event_id=' + encodeURIComponent(eventId)
            + '&ticket_type_id=' + encodeURIComponent(ticketTypeId) + '&quantity=' + encodeURIComponent(quantity))
            .then(function (response) {
                if (!response.ok) throw new Error('Quote unavailable');
                return response.json();
            })
            .then(function (quote) {
                if (key !== lastQuoteKey) return;
                output.textContent = 'Suggested total: ' + Number(quote.total).toFixed(2)
                    + ' (fees: ' + Number(quote.fee).toFixed(2) + '). Record payment manually.';
            })
            .catch(function () {
                if (key === lastQuoteKey) output.textContent = 'Unable to calculate the suggested total.';
            });
    }

    function syncTicketTypeSqsFilter() {
        var form = document.forms['EditView'];
        if (!form || !form.event_id) return;

        var eid = form.event_id.value || '';

        if (lastEventId !== '' && eid !== lastEventId) {
            if (form.ticket_type_id) form.ticket_type_id.value = '';
            if (form.ticket_type_name) form.ticket_type_name.value = '';
            if (form.event_seat_id) form.event_seat_id.value = '';
            if (form.selected_seat_ids) form.selected_seat_ids.value = '';
            if (form.assigned_seats_summary) form.assigned_seats_summary.value = '';
        }
        lastEventId = eid;

        if (typeof sqs_objects !== 'undefined' && sqs_objects['EditView_ticket_type_name']) {
            var conditions = [
                { name: 'name', op: 'like_custom', end: '%', value: '' }
            ];
            if (eid) {
                conditions.push({ name: 'event_id', op: 'equals', value: eid });
                var channelField = (form.package_subscription_id && form.package_subscription_id.value) ? 'available_package' : 'available_single';
                conditions.push({ name: channelField, op: 'equals', value: '1' });
                sqs_objects['EditView_ticket_type_name'].group = 'and';
            }
            sqs_objects['EditView_ticket_type_name'].conditions = conditions;
        }
        refreshQuote(form);
    }

    setInterval(syncTicketTypeSqsFilter, 400);
})();
</script>
HTML;
    }
}