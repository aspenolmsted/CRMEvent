<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once('include/MVC/View/SugarView.php');

class ev_EventSeatsViewSeatpicker extends SugarView
{
    public function display()
    {
        global $db;

        $eventId = $_REQUEST['event_id'] ?? '';
        $returnMode = ($_REQUEST['return_mode'] ?? '') === 'package' ? 'package' : 'registration';
        $subscriptionId = preg_replace('/[^a-zA-Z0-9\-]/', '', (string) ($_REQUEST['subscription_id'] ?? ''));
        $registrationId = preg_replace('/[^a-zA-Z0-9\-]/', '', (string) ($_REQUEST['registration_id'] ?? ''));
        $event = BeanFactory::getBean('FP_events', $eventId);
        if (!$event || empty($event->id)) {
            echo '<div class="alert alert-warning" style="padding:15px;">Please select an Event first before opening the visual seat picker.</div>';
            return;
        }

        $eid = $db->quote($event->id);
        $res = $db->query("
            SELECT es.id, es.name, es.section_name, es.seat_status, es.registration_id,
                   vs.pos_x, vs.pos_y, vs.seat_type
            FROM ev_event_seats es
            LEFT JOIN ev_venue_seats vs ON es.venue_seat_id = vs.id
            WHERE es.event_id = '{$eid}' AND es.deleted = 0
            ORDER BY es.name ASC
        ");

        $seats = [];
        while ($row = $db->fetchByAssoc($res)) {
            $seats[] = $row;
        }
        if ($returnMode === 'registration' && $registrationId !== '') {
            $registration = BeanFactory::getBean('ev_Registrations', $registrationId);
            if ($registration && !empty($registration->id) && $registration->ACLAccess('edit')
                && (string) $registration->event_id === (string) $event->id) {
                foreach ($seats as &$seat) {
                    if ((string) ($seat['registration_id'] ?? '') === $registrationId) {
                        $seat['seat_status'] = 'Available';
                    }
                }
                unset($seat);
            }
        }
        if ($subscriptionId !== '') {
            $sid = $db->quote($subscriptionId);
            $ownRes = $db->query("
                SELECT id
                FROM ev_registrations
                WHERE package_subscription_id = '{$sid}'
                  AND event_id = '{$eid}'
                  AND deleted = 0
                LIMIT 1
            ");
            $ownRegistration = $ownRes ? $db->fetchByAssoc($ownRes) : null;
            $ownRegistrationId = (string) ($ownRegistration['id'] ?? '');
            foreach ($seats as &$seat) {
                if ($ownRegistrationId !== '' && (string) ($seat['registration_id'] ?? '') === $ownRegistrationId) {
                    $seat['seat_status'] = 'Available';
                }
            }
            unset($seat);
        }

        $layoutJson = '{"items":[]}';
        if (!empty($event->venue_id_c)) {
            $venue = BeanFactory::getBean('ev_Venues', $event->venue_id_c);
            if ($venue && !empty($venue->layout_json)) {
                $layoutJson = $venue->layout_json;
            }
        }

        $seatsJson = htmlspecialchars(json_encode($seats), ENT_QUOTES, 'UTF-8');
        $safeLayout = htmlspecialchars($layoutJson, ENT_QUOTES, 'UTF-8');
        $eventName = htmlspecialchars($event->name, ENT_QUOTES, 'UTF-8');
        ?>
<div style="padding: 15px; font-family: Arial, sans-serif;">
    <h3 style="margin-top: 0;">Select Seats for: <?php echo $eventName; ?></h3>
    <p><label for="picker_ticket_type">Ticket type for new seats: </label>
        <select id="picker_ticket_type"><option value="">-- Select a ticket type --</option></select>
        <span id="picker_ticket_status" role="status"></span>
    </p>
    <div style="margin-bottom: 10px; display: flex; gap: 15px; font-size: 13px; align-items: center;">
        <span><strong style="color: #10b981;">&#9679;</strong> Available</span>
        <span><strong style="color: #2563eb;">&#9679;</strong> Selected</span>
        <span><strong style="color: #f59e0b;">&#9679;</strong> Held</span>
        <span><strong style="color: #94a3b8;">&#9679;</strong> Reserved / Blocked</span>
        <span style="color: #64748b;">(<?php echo count($seats); ?> total seats)</span>
    </div>

    <div style="margin-bottom: 10px; padding: 10px 12px; background: #f1f5f9; border: 1px solid #cbd5e1; border-radius: 4px; display: flex; justify-content: space-between; align-items: center;">
        <div id="selectionSummary" style="font-size: 13px; font-weight: bold; color: #1e293b;">
            Selected (0): None — click one or more green seats below
        </div>
        <div style="display: flex; gap: 8px;">
            <button type="button" class="button" onclick="clearSelectedSeats()">Clear</button>
            <button type="button" class="button primary" onclick="confirmSelectedSeats()">Confirm Selected Seats</button>
        </div>
    </div>

    <input type="hidden" id="picker_seats_data" value="<?php echo $seatsJson; ?>" />
    <input type="hidden" id="picker_layout_data" value="<?php echo $safeLayout; ?>" />
    <input type="hidden" id="picker_return_mode" value="<?php echo htmlspecialchars($returnMode, ENT_QUOTES, 'UTF-8'); ?>" />
    <input type="hidden" id="picker_event_id" value="<?php echo htmlspecialchars($eventId, ENT_QUOTES, 'UTF-8'); ?>" />
    <div style="border: 2px solid #cbd5e1; background: #ffffff; width: 900px; height: 520px; overflow: auto; border-radius: 4px;">
        <svg id="seatPickerCanvas" width="900" height="520"></svg>
    </div>
</div>
<script>
(function() {
    function decodeJsonInput(id, fallback) {
        var el = document.getElementById(id);
        if (!el) return fallback;
        var ta = document.createElement('textarea');
        ta.innerHTML = el.value;
        try {
            return JSON.parse(ta.value) || fallback;
        } catch (e) {
            return fallback;
        }
    }

    var seats = decodeJsonInput('picker_seats_data', []);
    var layout = decodeJsonInput('picker_layout_data', { items: [] });
    var svg = document.getElementById('seatPickerCanvas');
    var selectedSeats = [];
    var circleMap = {};
    var returnMode = document.getElementById('picker_return_mode').value;
    var pickerEventId = document.getElementById('picker_event_id').value;
    var typeSelect = document.getElementById('picker_ticket_type');
    var ticketTypes = {};
    var typeSignature = '';
    var typeTouched = false;

    if (window.opener && !window.opener.closed) {
        var doc = window.opener.document;
        var existingCsvEl = doc.getElementById('selected_seat_ids') || (doc.forms['EditView'] && doc.forms['EditView'].selected_seat_ids);
        var singleIdEl = doc.getElementById('event_seat_id') || (doc.forms['EditView'] && doc.forms['EditView'].event_seat_id);
        var preIds = [];
        if (existingCsvEl && existingCsvEl.value) {
            try { preIds = JSON.parse(existingCsvEl.value); } catch (e) { preIds = existingCsvEl.value.split(','); }
            if (!Array.isArray(preIds)) preIds = [];
            preIds = preIds.map(function(s) { return String(s).trim(); }).filter(Boolean);
        } else if (singleIdEl && singleIdEl.value) {
            preIds = [singleIdEl.value.trim()];
        }
        if (returnMode === 'package') {
            preIds = Array.prototype.map.call(
                doc.querySelectorAll('.seatbox[data-event="' + pickerEventId + '"]:checked'),
                function (input) { return input.value; }
            );
        }
        preIds.forEach(function(pid) {
            var match = seats.find(function(st) { return st.id === pid; });
            if (match && match.seat_status === 'Available') {
                var existing = { id: match.id, name: match.name, seat_type: match.seat_type || 'Standard' };
                if (returnMode === 'package' && typeof window.opener.getPackageSeatTicket === 'function') {
                    existing.ticketTypeId = window.opener.getPackageSeatTicket(pickerEventId, match.id) || '';
                } else if (returnMode === 'registration' && typeof window.opener.getRegistrationSeatTicket === 'function') {
                    existing.ticketTypeId = window.opener.getRegistrationSeatTicket(match.id) || '';
                }
                selectedSeats.push(existing);
            }
        });
    }

    function openerActiveTicket() {
        if (!window.opener || window.opener.closed) return null;
        if (returnMode === 'package') {
            return typeof window.opener.getPackageActiveTicket === 'function'
                ? window.opener.getPackageActiveTicket(pickerEventId) : null;
        }
        return typeof window.opener.getRegistrationActiveTicket === 'function'
            ? window.opener.getRegistrationActiveTicket() : null;
    }

    function refreshTicketTypes() {
        var opener = window.opener;
        var types = {};
        if (opener && !opener.closed) {
            if (returnMode === 'package' && typeof opener.getPackageTicketTypes === 'function') {
                types = opener.getPackageTicketTypes(pickerEventId) || {};
            } else if (returnMode === 'registration' && typeof opener.getRegistrationTicketTypes === 'function') {
                types = opener.getRegistrationTicketTypes(pickerEventId) || {};
            }
        }
        var signature = JSON.stringify(types);
        if (signature === typeSignature) return;
        typeSignature = signature;
        var previous = typeSelect.value;
        var initial = !typeTouched && openerActiveTicket();
        ticketTypes = types;
        typeSelect.replaceChildren(new Option('-- Select a ticket type --', ''));
        Object.keys(types).forEach(function (id) {
            var type = types[id];
            if (!type || !type.id || !type.seat_type_prices) return;
            var prices = Object.keys(type.seat_type_prices).filter(function (seatType) {
                var price = type.seat_type_prices[seatType];
                return typeof price === 'number' && isFinite(price) && price >= 0;
            }).map(function (seatType) {
                return seatType + ': $' + type.seat_type_prices[seatType].toFixed(2);
            });
            typeSelect.add(new Option(type.name + ' (' + (prices.join(', ') || 'no seats available') + ')', type.id));
        });
        var desired = previous || (initial && initial.id) || '';
        typeSelect.value = Object.prototype.hasOwnProperty.call(types, desired) ? desired : '';
        document.getElementById('picker_ticket_status').textContent = Object.keys(types).length
            ? '' : ' No ticket types available. Check the event selection in the original window.';
        updateSummary();
    }

    function activeTicket() {
        return ticketTypes[typeSelect.value] || null;
    }

    function compatible(seat) {
        var active = activeTicket();
        var seatType = seat.seat_type || 'Standard';
        var price = active && active.seat_type_prices && active.seat_type_prices[seatType];
        return !!(active && active.seat_type_prices
            && Object.prototype.hasOwnProperty.call(active.seat_type_prices, seatType)
            && typeof price === 'number' && isFinite(price) && price >= 0);
    }

    typeSelect.addEventListener('change', function () {
        typeTouched = true;
        updateSummary();
    });

    function updateSummary() {
        var summaryEl = document.getElementById('selectionSummary');
        if (selectedSeats.length === 0) {
            summaryEl.textContent = 'Selected (0): None — click one or more green seats below';
        } else {
            var names = selectedSeats.map(function(s) {
                var type = ticketTypes[s.ticketTypeId];
                return s.name + (type ? ' (' + type.name + ')' : '');
            }).join(', ');
            summaryEl.textContent = 'Selected (' + selectedSeats.length + '): ' + names;
        }

        Object.keys(circleMap).forEach(function(seatId) {
            var isSel = selectedSeats.some(function(s) { return s.id === seatId; });
            var item = circleMap[seatId];
            var allowed = compatible(item.seat);
            item.circle.setAttribute('fill', isSel ? '#2563eb' : (allowed ? '#10b981' : '#94a3b8'));
            item.circle.setAttribute('r', isSel ? 12 : 10);
            item.group.style.cursor = isSel || allowed ? 'pointer' : 'not-allowed';
        });
    }

    if (layout && Array.isArray(layout.items)) {
        layout.items.forEach(function(item) {
            var g = document.createElementNS('http://www.w3.org/2000/svg', 'g');
            g.setAttribute('transform', 'translate(' + (item.x || 0) + ',' + (item.y || 0) + ')');

            if (item.type === 'stage') {
                var rect = document.createElementNS('http://www.w3.org/2000/svg', 'rect');
                rect.setAttribute('x', -120);
                rect.setAttribute('y', -25);
                rect.setAttribute('width', 240);
                rect.setAttribute('height', 50);
                rect.setAttribute('rx', 6);
                rect.setAttribute('fill', '#1e293b');
                g.appendChild(rect);

                var txt = document.createElementNS('http://www.w3.org/2000/svg', 'text');
                txt.setAttribute('text-anchor', 'middle');
                txt.setAttribute('dy', '5');
                txt.setAttribute('fill', '#ffffff');
                txt.setAttribute('font-size', '13');
                txt.setAttribute('font-weight', 'bold');
                txt.textContent = item.label || 'STAGE';
                g.appendChild(txt);
            } else if (item.type === 'table') {
                var circle = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
                circle.setAttribute('r', 24);
                circle.setAttribute('fill', '#f1f5f9');
                circle.setAttribute('stroke', '#94a3b8');
                circle.setAttribute('stroke-width', '1.5');
                g.appendChild(circle);

                var lbl = document.createElementNS('http://www.w3.org/2000/svg', 'text');
                lbl.setAttribute('text-anchor', 'middle');
                lbl.setAttribute('dy', '4');
                lbl.setAttribute('font-size', '10');
                lbl.setAttribute('fill', '#475569');
                lbl.textContent = item.label || '';
                g.appendChild(lbl);
            } else if (item.type === 'grid') {
                var title = document.createElementNS('http://www.w3.org/2000/svg', 'text');
                title.setAttribute('text-anchor', 'middle');
                title.setAttribute('x', 0);
                title.setAttribute('y', -18);
                title.setAttribute('font-size', '11');
                title.setAttribute('font-weight', 'bold');
                title.setAttribute('fill', '#334155');
                title.textContent = item.label || '';
                g.appendChild(title);
            }
            svg.appendChild(g);
        });
    }

    if (seats.length === 0) {
        var emptyTxt = document.createElementNS('http://www.w3.org/2000/svg', 'text');
        emptyTxt.setAttribute('x', 450);
        emptyTxt.setAttribute('y', 250);
        emptyTxt.setAttribute('text-anchor', 'middle');
        emptyTxt.setAttribute('fill', '#64748b');
        emptyTxt.setAttribute('font-size', '14');
        emptyTxt.textContent = 'No seats found for this event. Ensure a Venue with generated seats is attached to the Event and re-save the Event.';
        svg.appendChild(emptyTxt);
        return;
    }

    seats.forEach(function(seat, idx) {
        var x = parseInt(seat.pos_x, 10) || (60 + (idx % 15) * 50);
        var y = parseInt(seat.pos_y, 10) || (60 + Math.floor(idx / 15) * 50);
        var isAvail = seat.seat_status === 'Available';

        var g = document.createElementNS('http://www.w3.org/2000/svg', 'g');
        g.setAttribute('transform', 'translate(' + x + ',' + y + ')');
        g.style.cursor = isAvail ? 'pointer' : 'not-allowed';

        var circle = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
        circle.setAttribute('r', 10);
        circle.setAttribute('fill', isAvail ? '#10b981' : (seat.seat_status === 'Held' ? '#f59e0b' : '#94a3b8'));
        circle.setAttribute('stroke', '#ffffff');
        circle.setAttribute('stroke-width', '1.5');
        g.appendChild(circle);

        var title = document.createElementNS('http://www.w3.org/2000/svg', 'title');
        title.textContent = seat.name + ' (' + seat.seat_status + ')';
        g.appendChild(title);

        if (isAvail) {
            circleMap[seat.id] = { circle: circle, group: g, seat: seat };
            g.addEventListener('click', function() {
                var existingIdx = selectedSeats.findIndex(function(s) { return s.id === seat.id; });
                if (existingIdx >= 0) {
                    selectedSeats.splice(existingIdx, 1);
                } else {
                    var active = activeTicket();
                    var seatType = seat.seat_type || 'Standard';
                    if (!compatible(seat)) {
                        alert('Select a ticket type compatible with this seat before adding it.');
                        return;
                    }
                    selectedSeats.push({ id: seat.id, name: seat.name, seat_type: seatType, ticketTypeId: active.id, ticket_type_id: active.id, price: active.seat_type_prices[seatType] });
                }
                updateSummary();
            });
        }

        svg.appendChild(g);
    });

    window.clearSelectedSeats = function() {
        selectedSeats = [];
        updateSummary();
    };

    window.confirmSelectedSeats = function() {
        if (window.opener && !window.opener.closed) {
            if (returnMode === 'package') {
                if (typeof window.opener.setPackageEventSeats === 'function') {
                    window.opener.setPackageEventSeats(pickerEventId, selectedSeats);
                    window.close();
                } else {
                    alert('The original package window cannot accept seats. Reload it and try again.');
                }
                return;
            }
            if (typeof window.opener.setRegistrationEventSeats === 'function') {
                var form = window.opener.document.forms['EditView'];
                if (form && form.event_id && form.event_id.value !== pickerEventId) {
                    alert('The event changed in the original window. Reopen the seat picker.');
                    return;
                }
                window.opener.setRegistrationEventSeats(selectedSeats);
                window.close();
                return;
            }
            alert('The original registration window cannot accept seats. Reload it and try again.');
        }
    };

    updateSummary();
    refreshTicketTypes();
    window.setInterval(refreshTicketTypes, 500);
})();
</script>
        <?php
    }
}