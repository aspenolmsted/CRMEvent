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
    var typeSelect = document.getElementById('ticket_type_id');
    var originalType = typeSelect.getAttribute('data-initial-id');
    var originalTypeName = typeSelect.getAttribute('data-initial-name');
    var typeKey = null;
    var typeRequest = 0;
    var ticketTypes = {};
    var catalogEventId = '';
    if (editForm) editForm.appendChild(slotControl);

    function readJson(field, fallback) {
        try { return JSON.parse(field.value) || fallback; } catch (e) { return fallback; }
    }
    function selections() {
        var map = readJson(editForm.selected_ticket_type_map, {});
        return map && !Array.isArray(map) ? map : {};
    }
    function updateSelection(seats, map, prices, summary) {
        editForm.selected_seat_ids.value = JSON.stringify(seats);
        editForm.selected_ticket_type_map.value = JSON.stringify(map);
        editForm.selected_ticket_price_map.value = JSON.stringify(prices);
        editForm.quantity.value = Object.keys(map).length;
        editForm.event_seat_id.value = seats[0] || '';
        editForm.assigned_seats_summary.value = summary;
        lastQuoteKey = '';
        refreshQuote(editForm);
    }
    window.getRegistrationActiveTicket = function () {
        return editForm.event_id && editForm.event_id.value === catalogEventId ? ticketTypes[typeSelect.value] || null : null;
    };
    window.getRegistrationTicketTypes = function (eventId) {
        return editForm.event_id && editForm.event_id.value === eventId && catalogEventId === eventId ? ticketTypes : {};
    };
    window.getRegistrationSeatTicket = function (seatId) {
        return selections()[seatId] || originalType || '';
    };
    window.setRegistrationEventSeats = function (seats) {
        var old = selections(), oldPrices = readJson(editForm.selected_ticket_price_map, {});
        var map = {}, prices = {};
        seats.forEach(function (seat) {
            map[seat.id] = seat.ticketTypeId || seat.ticket_type_id || old[seat.id] || originalType;
            if (seat.price !== undefined) prices[seat.id] = seat.price;
            else if (oldPrices[seat.id] !== undefined) prices[seat.id] = oldPrices[seat.id];
        });
        updateSelection(seats.map(function (seat) { return seat.id; }), map, prices,
            seats.map(function (seat) { return seat.name; }).join(', '));
    };
    document.getElementById('crmevent-ga-add').addEventListener('click', function () {
        var active = window.getRegistrationActiveTicket();
        var count = Number(document.getElementById('crmevent-ga-quantity').value);
        var map = selections(), prices = readJson(editForm.selected_ticket_price_map, {});
        var seats = readJson(editForm.selected_seat_ids, []);
        if (seats.length || !active || !active.seat_type_prices
            || !Object.prototype.hasOwnProperty.call(active.seat_type_prices, 'Standard')
            || !Number.isInteger(count) || count < 1 || Object.keys(map).length + count > 1000) {
            document.getElementById('crmevent-selection-status').textContent = 'Select a compatible ticket type and quantity; GA tickets cannot be combined with seats.';
            return;
        }
        var next = 1;
        for (var i = 0; i < count; i++) {
            while (map['GA-' + next]) next++;
            map['GA-' + next] = active.id;
            prices['GA-' + next] = active.seat_type_prices.Standard;
        }
        document.getElementById('crmevent-selection-status').textContent = '';
        updateSelection([], map, prices, 'General Admission x ' + Object.keys(map).length);
    });
    document.getElementById('crmevent-ga-clear').addEventListener('click', function () {
        if (!readJson(editForm.selected_seat_ids, []).length) updateSelection([], {}, {}, '');
    });

    function refreshTicketTypes(eventId, channel) {
        var key = eventId + '|' + channel;
        if (key === typeKey) return;
        typeKey = key;
        var request = ++typeRequest;
        ticketTypes = {};
        catalogEventId = '';
        typeSelect.disabled = true;
        typeSelect.replaceChildren(new Option(eventId ? 'Loading ticket types...' : 'Select an event first', ''));
        document.getElementById('crmevent-ticket-type-status').textContent = '';
        if (!eventId) return;
        fetch('index.php?entryPoint=crmevent_ticket_types&event_id=' + encodeURIComponent(eventId)
            + '&channel=' + encodeURIComponent(channel))
            .then(function (response) {
                if (!response.ok) throw new Error('Unable to load ticket types.');
                return response.json();
            })
            .then(function (data) {
                if (request !== typeRequest) return;
                typeSelect.replaceChildren(new Option('-- Select a ticket type --', ''));
                var previous = eventId === originalEvent ? originalType : '';
                var found = false;
                ticketTypes = {};
                data.ticket_types.forEach(function (type) {
                    ticketTypes[type.id] = type;
                    var selected = previous !== '' && type.id === previous;
                    typeSelect.add(new Option(type.name, type.id, selected, selected));
                    found = found || selected;
                });
                catalogEventId = eventId;
                if (previous && !found) typeSelect.add(new Option(originalTypeName + ' (previous selection)', previous, true, true));
                typeSelect.disabled = false;
            })
            .catch(function () {
                if (request !== typeRequest) return;
                document.getElementById('crmevent-ticket-type-status').textContent = ' Unable to load ticket types; reload before saving.';
                typeSelect.replaceChildren(new Option('-- Ticket types unavailable --', ''));
            });
    }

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
        var map = selections();
        var selectionJson = JSON.stringify(map);
        var output = document.getElementById('crmevent-staff-quote');
        var key = [eventId, ticketTypeId, quantity, selectionJson, form.selected_seat_ids.value].join('|');
        if (key === lastQuoteKey) return;
        lastQuoteKey = key;
        if (!eventId || !Object.keys(map).length) {
            output.textContent = 'Select a ticket type and quantity to see the suggested total.';
            return;
        }
        output.textContent = 'Calculating suggested total...';
        var data = new URLSearchParams();
        data.set('event_id', eventId);
        data.set('selected_seat_ids', form.selected_seat_ids.value || '[]');
        data.set('selected_ticket_type_map', selectionJson);
        data.set('registration_id', form.record ? form.record.value : '');
        fetch('index.php?entryPoint=crmevent_fee_quote', { method: 'POST', body: data })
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
            if (form.event_seat_id) form.event_seat_id.value = '';
            if (form.selected_seat_ids) form.selected_seat_ids.value = '';
            if (form.selected_ticket_type_map) form.selected_ticket_type_map.value = '{}';
            if (form.selected_ticket_price_map) form.selected_ticket_price_map.value = '{}';
            if (form.assigned_seats_summary) form.assigned_seats_summary.value = '';
        }
        lastEventId = eid;

        var channel = form.package_subscription_id && form.package_subscription_id.value ? 'package' : 'single';
        refreshTicketTypes(eid, channel);
        refreshQuote(form);
    }

    var initialMap = selections();
    var initialSeats = readJson(editForm.selected_seat_ids, []);
    if (!Array.isArray(initialSeats)) initialSeats = [];
    if (!Object.keys(initialMap).length && originalType && existingRegistration) {
        if (initialSeats.length) initialSeats.forEach(function (id) { initialMap[id] = originalType; });
        else for (var n = 1; n <= Number(editForm.quantity.value); n++) initialMap['GA-' + n] = originalType;
        editForm.selected_ticket_type_map.value = JSON.stringify(initialMap);
    }
    if (!editForm.selected_seat_ids.value) editForm.selected_seat_ids.value = '[]';
    setInterval(syncTicketTypeSqsFilter, 400);
})();
</script>
HTML;
    }
}