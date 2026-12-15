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
        $slotValue = (string) ($this->bean->timeslot_start ?? '');
        if (!empty($this->bean->id)) {
            $db = DBManagerFactory::getInstance();
            $id = $db->quote((string) $this->bean->id);
            $result = $db->query("SELECT timeslot_start FROM ev_registrations WHERE id = '{$id}' AND deleted = 0");
            $row = $result ? $db->fetchByAssoc($result) : null;
            if ($row) {
                $slotValue = (string) ($row['timeslot_start'] ?? '');
            }
        }
        $slot = htmlspecialchars($slotValue, ENT_QUOTES, 'UTF-8');
        $event = htmlspecialchars((string) ($this->bean->event_id ?? ''), ENT_QUOTES, 'UTF-8');
        echo '<div id="crmevent-slot-control" data-event="' . $event . '" data-slot="' . $slot
            . '" data-existing="' . (!empty($this->bean->id) ? '1' : '0')
            . '" hidden><label for="crmevent-slot">Timeslot </label><select id="crmevent-slot" name="timeslot_start"></select>'
            . '<span id="crmevent-slot-status" role="status"></span></div>';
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
    var slotEventId = null;
    var slotRequest = 0;
    var slotControl = document.getElementById('crmevent-slot-control');
    var slotSelect = document.getElementById('crmevent-slot');
    var originalEvent = slotControl.getAttribute('data-event');
    var originalSlot = slotControl.getAttribute('data-slot');
    var existingRegistration = slotControl.getAttribute('data-existing') === '1';
    var editForm = document.forms['EditView'];
    if (editForm) editForm.appendChild(slotControl);

    function refreshSlots(eventId) {
        if (eventId === slotEventId) return;
        slotEventId = eventId;
        var request = ++slotRequest;
        slotControl.hidden = !eventId;
        slotSelect.disabled = true;
        slotSelect.replaceChildren();
        document.getElementById('crmevent-slot-status').textContent = eventId ? ' Loading timeslots...' : '';
        if (!eventId) return;
        fetch('index.php?module=ev_Registrations&action=Timeslots&event_id=' + encodeURIComponent(eventId))
            .then(function (response) {
                if (!response.ok) throw new Error('Unable to load timeslots.');
                return response.json();
            })
            .then(function (data) {
                if (request !== slotRequest) return;
                slotControl.hidden = !data.enabled;
                document.getElementById('crmevent-slot-status').textContent = '';
                if (!data.enabled) return;
                slotSelect.disabled = false;
                slotSelect.required = !(existingRegistration && eventId === originalEvent && !originalSlot);
                slotSelect.add(new Option('-- Select a timeslot --', ''));
                var previous = eventId === originalEvent ? originalSlot : '';
                var found = false;
                data.slots.forEach(function (slot) {
                    var option = new Option(slot.label + ' (' + slot.remaining + ' remaining)', slot.start);
                    option.disabled = slot.remaining <= 0 && slot.start !== previous;
                    option.selected = slot.start === previous && previous !== '';
                    found = found || option.selected;
                    slotSelect.add(option);
                });
                if (previous && !found) {
                    slotSelect.add(new Option(previous + ' UTC (previous selection)', previous, true, true));
                }
            })
            .catch(function () {
                if (request !== slotRequest) return;
                document.getElementById('crmevent-slot-status').textContent = ' Unable to load timeslots; reload before saving.';
                slotSelect.disabled = false;
                slotSelect.required = true;
                slotSelect.add(new Option('-- Timeslots unavailable --', ''));
            });
    }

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
        refreshSlots(eid);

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