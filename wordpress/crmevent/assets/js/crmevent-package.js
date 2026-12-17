document.addEventListener('DOMContentLoaded', function () {
    'use strict';
    var dataNode = document.getElementById('crmevent-package-data');
    var svg = document.getElementById('crmevent-package-map');
    if (!dataNode || !svg) return;

    var config;
    try { config = JSON.parse(dataNode.getAttribute('data-config') || '{}'); } catch (error) {
        console.error('CRMEvent: Invalid package map payload', error);
        return;
    }
    var payload = config.payload || {};
    var events = Array.isArray(payload.events) ? payload.events : [];
    if (!events.length) return;

    var activeIndex = 0;
    var minimumPrograms = Math.max(0, parseInt(payload.minimum_programs, 10) || 0);
    var programRule = !!payload.program_rule || minimumPrograms > 0;
    var activeArea = null;
    var overlayMode = !!payload.overlay_eligible;
    var selectedByEvent = {};
    var typesByEvent = {};
    var activeTypeByEvent = {};
    var includedOptional = {};
    var gaQty = {};
    var timeslotsByEvent = {};
    events.forEach(function (item) {
        var id = String(item.event_id);
        selectedByEvent[id] = new Set((item.selected_seat_ids || []).map(String));
        typesByEvent[id] = {};
        activeTypeByEvent[id] = item.ticket_types && item.ticket_types.length ? String(item.ticket_types[0].id) : '';
        gaQty[id] = 0;
        includedOptional[id] = selectedByEvent[id].size > 0;
    });

    var currency = String(config.currency || 'USD');
    var gateway = String(config.gateway || 'none');
    var publishableKey = String(config.publishable_key || '');
    var overlayLabel = String(config.overlay_label || 'Overlay Map');
    var individualMapLabel = String(config.individual_map_label || 'Individual Map');
    var stripe = null;
    var cardElement = null;
    var isSubmitting = false;
    var paymentToken = document.getElementById('crmevent-package-payment-token');
    var paymentSection = document.getElementById('crmevent-package-payment');
    var cardErrors = document.getElementById('crmevent-package-card-errors');
    if (gateway === 'stripe' && document.getElementById('crmevent-package-card') && typeof Stripe === 'function' && publishableKey) {
        stripe = Stripe(publishableKey);
        cardElement = stripe.elements().create('card', {hidePostalCode: false});
        cardElement.mount('#crmevent-package-card');
        cardElement.on('change', function (event) {
            if (cardErrors) cardErrors.textContent = event.error ? event.error.message : '';
        });
    } else if (gateway === 'stripe' && cardErrors) {
        cardErrors.textContent = 'Stripe publishable key is missing or Stripe could not be initialized.';
    }

    function currentEvent() { return events[activeIndex]; }
    function render() { renderMap(); }
    function eventId(item) { return String(item.event_id); }
    function selected(item) { return selectedByEvent[eventId(item)]; }
    function ticketTypes(item) { return Array.isArray(item.ticket_types) ? item.ticket_types : []; }
    function seats(item) { return Array.isArray(item.seats) ? item.seats : []; }
    function isGa(item) { return !!item.general_admission; }
    function selCount(item) { return isGa(item) ? (gaQty[eventId(item)] || 0) : selectedByEvent[eventId(item)].size; }
    function ticketById(item, id) {
        return ticketTypes(item).find(function (type) { return String(type.id) === String(id); }) || null;
    }
    function activeTicket(item) { return ticketById(item, activeTypeByEvent[eventId(item)]); }
    function priceForSeat(type, seatType) {
        if (!type) return null;
        var prices = type.seat_type_prices;
        var price;
        if (prices && typeof prices === 'object') {
            if (!Object.prototype.hasOwnProperty.call(prices, seatType)) return null;
            price = prices[seatType];
        } else {
            if (prices != null && prices !== '') return null;
            if (String(type.seat_type || 'Standard') !== seatType) return null;
            price = type.price;
        }
        return (typeof price === 'number' || typeof price === 'string') && String(price).trim() !== '' && isFinite(Number(price)) && Number(price) >= 0
            ? Math.round(Number(price) * 100 + 1e-8) / 100 : null;
    }
    function getSeatType(seat) { return String(seat.seat_type || 'Standard'); }
    function clearSvg() { while (svg.firstChild) svg.removeChild(svg.firstChild); }
    function svgEl(tag, attrs) {
        var node = document.createElementNS('http://www.w3.org/2000/svg', tag);
        Object.keys(attrs || {}).forEach(function (key) { node.setAttribute(key, attrs[key]); });
        return node;
    }
    function parsePolygon(value) {
        return String(value || '').trim().split(/\s+/).map(function (pair) {
            var coordinates = pair.split(',');
            return {x: Number(coordinates[0]), y: Number(coordinates[1])};
        }).filter(function (point) { return isFinite(point.x) && isFinite(point.y); });
    }
    function insidePolygon(x, y, points) {
        var inside = false;
        for (var i = 0, j = points.length - 1; i < points.length; j = i++) {
            var a = points[i], b = points[j];
            if (((a.y > y) !== (b.y > y)) && (x < (b.x - a.x) * (y - a.y) / ((b.y - a.y) || 1e-9) + a.x)) inside = !inside;
        }
        return inside;
    }
    function areaSeats(item, area) {
        var sectionNames = Array.isArray(area.sections) ? area.sections : [];
        var points = parsePolygon(area.polygon);
        return seats(item).filter(function (seat) {
            if (seat.area_id && String(seat.area_id) === String(area.id)) return true;
            var section = String(seat.section_name || '');
            if (sectionNames.length) return sectionNames.indexOf(section) !== -1;
            return points.length >= 3 && insidePolygon(Number(seat.pos_x), Number(seat.pos_y), points);
        });
    }
    function selectEvent(index) {
        activeIndex = index;
        activeArea = null;
        render();
        updateCart();
    }

    function renderRoster() {
        var roster = document.getElementById('crmevent-package-roster');
        if (!roster) return;
        roster.innerHTML = '';
        events.forEach(function (item, index) {
            var id = eventId(item);
            var row = document.createElement('li');
            row.className = 'list-group-item d-flex align-items-center gap-2 py-2' + (index === activeIndex ? ' list-group-item-primary' : '');
            var main = document.createElement('div');
            main.className = 'flex-grow-1 small';
            var date = String((item.event && item.event.date_start) || '');
            main.textContent = String(item.event_name || (item.event && item.event.name) || 'Event') + (date ? ' — ' + date : '');
            var programName = String(item.program_name || '');
            if (programName) {
                main.appendChild(document.createElement('br'));
                var program = document.createElement('span');
                program.className = 'text-muted';
                program.textContent = 'Program: ' + programName;
                main.appendChild(program);
            }
            var badge = document.createElement('span');
            if (item.required) {
                badge.className = 'badge bg-secondary';
                badge.textContent = 'Required';
            } else {
                var box = document.createElement('input');
                box.type = 'checkbox';
                box.className = 'form-check-input mt-0';
                box.checked = !!includedOptional[id];
                box.title = 'Include this optional event';
                box.addEventListener('change', function () {
                    includedOptional[id] = box.checked;
                    if (!box.checked) {
                        selectedByEvent[id].clear();
                        gaQty[id] = 0;
                        typesByEvent[id] = {};
                        render();
                        updateCart();
                    } else {
                        selectEvent(index);
                    }
                });
                row.appendChild(box);
                badge.className = 'badge bg-info text-dark';
                badge.textContent = 'Optional';
            }
            main.appendChild(document.createTextNode(' '));
            main.appendChild(badge);
            row.appendChild(main);
            if (item.required || includedOptional[id]) {
                var view = document.createElement('button');
                view.type = 'button';
                view.className = 'btn btn-sm btn-outline-primary';
                view.textContent = selCount(item) ? (isGa(item) ? 'Tickets (' : 'Seats (') + selCount(item) + ')' : (isGa(item) ? 'Choose quantity' : 'Choose seats');
                view.addEventListener('click', function () { selectEvent(index); });
                row.appendChild(view);
            }
            roster.appendChild(row);
        });
    }

    function renderTabs() {
        var tabs = document.getElementById('crmevent-package-event-tabs');
        tabs.innerHTML = '';
        var modes = document.getElementById('crmevent-package-map-modes');
        modes.innerHTML = '';
        var legend = document.getElementById('crmevent-package-overlay-legend');
        if (legend) legend.innerHTML = '';
        var colors = ['#7c3aed', '#ea580c', '#0891b2', '#be123c', '#4d7c0f', '#9333ea', '#0f766e'];
        if (payload.overlay_eligible && events.length > 1) {
            [
                {label: overlayLabel, value: true},
                {label: individualMapLabel, value: false}
            ].forEach(function (mode) {
                var button = document.createElement('button');
                button.type = 'button';
                button.className = 'btn ' + (overlayMode === mode.value ? 'btn-primary' : 'btn-outline-primary');
                button.textContent = mode.label;
                button.addEventListener('click', function () {
                    overlayMode = mode.value;
                    render();
                });
                modes.appendChild(button);
            });
        }
        events.forEach(function (item, index) {
            var id = eventId(item);
            var count = selCount(item);
            var button = document.createElement('button');
            button.type = 'button';
            button.className = 'btn btn-sm ' + (index === activeIndex ? 'btn-primary' : 'btn-outline-primary');
            button.style.borderColor = colors[index % colors.length];
            button.textContent = String(item.event_name || (item.event && item.event.name) || 'Event')
                + (item.required ? ' *' : ' (optional)')
                + (count ? ' (' + count + ')' : '');
            button.addEventListener('click', function () { selectEvent(index); });
            tabs.appendChild(button);
            if (legend && overlayMode && payload.overlay_eligible) {
                var label = document.createElement('span');
                label.className = 'small';
                label.style.color = colors[index % colors.length];
                label.textContent = String(item.event_name || (item.event && item.event.name) || 'Event');
                legend.appendChild(label);
            }
        });
        var active = currentEvent();
        document.getElementById('crmevent-package-map-caption').textContent =
            String((active.event && active.event.date_start) || '') + (overlayMode && payload.overlay_eligible ? ' — overlay compares seat availability across events' : '');
    }

    function renderTicketTypes() {
        var container = document.getElementById('crmevent-package-ticket-types');
        if (!container) return;
        var item = currentEvent();
        container.innerHTML = '';
        (function () {
            var label = document.createElement('label');
            label.className = 'form-label small mb-1';
            label.htmlFor = 'crmevent-package-type';
            label.textContent = 'Active ticket type';
            var select = document.createElement('select');
            select.id = label.htmlFor;
            select.className = 'form-select form-select-sm mb-2';
            var options = ticketTypes(item);
            options.forEach(function (type) {
                var option = document.createElement('option');
                option.value = String(type.id);
                var priceTypes = type.seat_type_prices && typeof type.seat_type_prices === 'object'
                    ? Object.keys(type.seat_type_prices) : [String(type.seat_type || 'Standard')];
                var labels = priceTypes.map(function (seatType) {
                    var price = priceForSeat(type, seatType);
                    return price === null ? '' : seatType + ': ' + currency + ' ' + price.toFixed(2);
                }).filter(Boolean);
                option.textContent = String(type.name) + (labels.length ? ' — ' + labels.join(', ') : ' — no eligible seats');
                select.appendChild(option);
            });
            select.value = activeTypeByEvent[eventId(item)];
            select.addEventListener('change', function () {
                activeTypeByEvent[eventId(item)] = select.value;
                updateCart();
                renderMap();
            });
            container.appendChild(label);
            if (!options.length) {
                var warning = document.createElement('div');
                warning.className = 'text-danger small mb-2';
                warning.textContent = 'No active ticket type is configured for this event.';
                container.appendChild(warning);
            } else {
                container.appendChild(select);
            }
        }());
    }

    function shouldShowSeat(seat, item) {
        return !activeArea || areaSeats(item, activeArea).some(function (areaSeat) {
            return String(areaSeat.id) === String(seat.id);
        });
    }
    function isTicketable(item, seat) {
        return seat.seat_status === 'Available' && priceForSeat(activeTicket(item), getSeatType(seat)) !== null;
    }
    function renderGaPanel(item, panel) {
        var id = eventId(item);
        panel.innerHTML = '';
        var title = document.createElement('h2');
        title.className = 'h5';
        title.textContent = String(item.event_name || 'Event') + ' — General Admission';
        var note = document.createElement('p');
        note.className = 'text-muted small';
        note.textContent = 'Increase the total to add tickets of the active type. Decreasing it removes the last tickets.';
        panel.appendChild(title);
        panel.appendChild(note);
        if (item.event && Number(item.event.timeslot_enabled_c) === 1 && !payload.subscriber_view) {
            var slotSelect = document.createElement('select');
            slotSelect.className = 'form-select mb-3';
            slotSelect.setAttribute('aria-label', 'Time slot');
            var placeholder = document.createElement('option');
            placeholder.value = ''; placeholder.textContent = 'Select a time slot'; slotSelect.appendChild(placeholder);
            (item.timeslots || []).forEach(function (slot) {
                var slotTime = Date.parse(String(slot.start || '').replace(' ', 'T') + 'Z');
                if (!slotTime || slotTime <= Date.now()) return;
                var option = document.createElement('option');
                option.value = String(slot.start || '');
                option.textContent = String(slot.label || slot.start || '') + ' (' + Number(slot.remaining || 0) + ' available)';
                option.disabled = Number(slot.remaining || 0) <= 0;
                slotSelect.appendChild(option);
            });
            slotSelect.value = timeslotsByEvent[id] || '';
            slotSelect.addEventListener('change', function () { timeslotsByEvent[id] = slotSelect.value; updateCart(); });
            panel.appendChild(slotSelect);
        }
        if (payload.subscriber_view) {
            return;
        }
        var input = document.createElement('input');
        input.type = 'number';
        input.min = '0';
        input.max = '10000';
        input.step = '1';
        input.className = 'form-control mx-auto';
        input.style.maxWidth = '140px';
        input.value = String(gaQty[id] || 0);
        input.setAttribute('aria-label', 'General admission quantity');
        input.addEventListener('input', function () {
            var value = Math.min(10000, Math.max(0, parseInt(input.value, 10) || 0));
            input.value = String(value);
            var old = gaQty[id] || 0;
            if (value > old && priceForSeat(activeTicket(item), 'Standard') === null) {
                input.value = String(old);
                return;
            }
            for (var i = old; i > value; i--) delete typesByEvent[id]['GA-' + i];
            for (var j = old + 1; j <= value; j++) typesByEvent[id]['GA-' + j] = String(activeTicket(item).id);
            gaQty[id] = value;
            if (!item.required) includedOptional[id] = value > 0;
            updateCart();
        });
        panel.appendChild(input);
    }

    function renderMap() {
        clearSvg();
        var areaNavReset = document.getElementById('crmevent-package-area-nav');
        if (areaNavReset) areaNavReset.innerHTML = '';
        try {
            renderTabs();
            renderRoster();
            renderTicketTypes();
        } catch (error) {
            console.error('CRMEvent: package controls failed to render', error);
        }
        var item = currentEvent();
        var gaPanel = document.getElementById('crmevent-package-ga');
        var mapWrap = document.getElementById('crmevent-package-map-wrap');
        var areaNavEl = document.getElementById('crmevent-package-area-nav');
        if (isGa(item)) {
            mapWrap.style.display = 'none';
            gaPanel.style.display = 'block';
            areaNavEl.innerHTML = '';
            renderGaPanel(item, gaPanel);
            return;
        }
        mapWrap.style.display = '';
        gaPanel.style.display = 'none';
        var layout = item.layout || {};
        var width = Number(layout.overview_width) || 900;
        var height = Number(layout.overview_height) || 560;
        svg.setAttribute('viewBox', '0 0 ' + width + ' ' + height);
        if (activeArea) {
            if (activeArea.background_image) {
                svg.appendChild(svgEl('image', {href: activeArea.background_image, x: 0, y: 0, width: width, height: height}));
            }
        } else if (layout.overview_image) {
            svg.appendChild(svgEl('image', {href: layout.overview_image, x: 0, y: 0, width: width, height: height}));
        }

        var itemLayouts = Array.isArray(layout.items) ? layout.items : [];
        itemLayouts.forEach(function (layoutItem) {
            if (activeArea && layoutItem.area_id && String(layoutItem.area_id) !== String(activeArea.id)) return;
            if (layoutItem.type === 'stage') {
                var stageX = Number(layoutItem.x || 0), stageY = Number(layoutItem.y || 0);
                svg.appendChild(svgEl('rect', {x: stageX - 120, y: stageY - 25, width: 240, height: 50, rx: 6, fill: '#1e293b'}));
                var stageLabel = svgEl('text', {x: stageX, y: stageY + 5, 'text-anchor': 'middle', fill: '#fff', 'font-size': 13, 'font-weight': 700});
                stageLabel.textContent = layoutItem.label || 'STAGE';
                svg.appendChild(stageLabel);
            } else if (layoutItem.label) {
                var sectionLabel = svgEl('text', {x: Number(layoutItem.x || 0), y: Number(layoutItem.y || 0) - 24, 'text-anchor': 'middle', fill: '#334155', 'font-size': 12, 'font-weight': 700});
                sectionLabel.textContent = layoutItem.label;
                svg.appendChild(sectionLabel);
            }
        });

        if (!activeArea && Array.isArray(layout.areas)) {
            layout.areas.forEach(function (area) {
                var points = parsePolygon(area.polygon);
                if (points.length < 3) return;
                var polygon = svgEl('polygon', {
                    points: points.map(function (point) { return Math.round(point.x) + ',' + Math.round(point.y); }).join(' '),
                    fill: 'rgba(16,185,129,.10)', stroke: '#059669', 'stroke-width': 2, style: 'cursor:pointer'
                });
                polygon.addEventListener('click', function () {
                    activeArea = area;
                    render();
                });
                svg.appendChild(polygon);
            });
        }

        var hasAreas = Array.isArray(layout.areas) && layout.areas.length > 0;
        var visibleEvents = (hasAreas && !activeArea) ? [] : [item];
        var maxEventCount = visibleEvents.length;
        var colorsRing = ['#7c3aed', '#ea580c', '#0891b2', '#be123c', '#4d7c0f', '#9333ea', '#0f766e'];
        visibleEvents.forEach(function (eventItem, visibleIndex) {
            seats(eventItem).forEach(function (seat) {
                if (!shouldShowSeat(seat, eventItem)) return;
                var selectedSet = selected(eventItem);
                var available = seat.seat_status === 'Available';
                var activeSelected = selectedSet.has(String(seat.id));
                var canSelect = activeSelected || isTicketable(eventItem, seat);
                var cx = Number(seat.pos_x || 0);
                var cy = Number(seat.pos_y || 0);
                var radius = 9;
                if (overlayMode && payload.overlay_eligible) {
                    events.forEach(function (other, otherIndex) {
                        if (other === eventItem || isGa(other)) return;
                        var match = seats(other).some(function (otherSeat) {
                            return Number(otherSeat.pos_x) === cx && Number(otherSeat.pos_y) === cy
                                && selected(other).has(String(otherSeat.id));
                        });
                        if (match) {
                            svg.appendChild(svgEl('circle', {cx: cx, cy: cy, r: 12, fill: 'none', stroke: colorsRing[otherIndex % 7], 'stroke-width': 3, 'pointer-events': 'none'}));
                        }
                    });
                }
                var circle = svgEl('circle', {
                    cx: cx, cy: cy, r: radius,
                    fill: activeSelected ? '#2563eb' : (canSelect ? '#10b981' : '#94a3b8'),
                    stroke: '#0f172a',
                    'stroke-width': activeSelected ? 2 : 1,
                    style: canSelect ? 'cursor:pointer' : 'cursor:not-allowed'
                });
                var title = svgEl('title', {});
                title.textContent = String(eventItem.event_name || 'Event') + ' — ' + String(seat.name || seat.id)
                    + ' — ' + (activeSelected ? 'Selected' : (canSelect ? 'Available' : 'Unavailable or incompatible with active ticket type'));
                circle.appendChild(title);
                if (canSelect && !payload.subscriber_view) {
                    circle.addEventListener('click', function () {
                        if (overlayMode && payload.overlay_eligible) {
                            var targets = events.filter(function (candidate) {
                                return !isGa(candidate) && (candidate === eventItem || candidate.required || includedOptional[eventId(candidate)]);
                            });
                            var cxKey = Number(seat.pos_x || 0), cyKey = Number(seat.pos_y || 0);
                            var picks = [];
                            var ambiguous = false;
                            targets.forEach(function (candidate) {
                                var matches = seats(candidate).filter(function (s) {
                                    return Number(s.pos_x || 0) === cxKey && Number(s.pos_y || 0) === cyKey;
                                });
                                if (matches.length !== 1) ambiguous = true;
                                if (matches.length === 1) picks.push({item: candidate, seat: matches[0]});
                            });
                            var removing = selectedSet.has(String(seat.id));
                            var sourceType = activeTypeByEvent[eventId(eventItem)];
                            if (!removing && (ambiguous || picks.length !== targets.length || !picks.every(function (p) {
                                var key = String(p.seat.id);
                                return (!selected(p.item).has(key) || typesByEvent[eventId(p.item)][key] === sourceType)
                                    && p.seat.seat_status === 'Available'
                                    && priceForSeat(ticketById(p.item, sourceType), getSeatType(p.seat)) !== null;
                            }))) {
                                document.getElementById('crmevent-package-counts').textContent = 'Seat copy conflict: a matching seat is missing, unavailable, incompatible with the source ticket type, or already assigned a different ticket type.';
                                return;
                            }
                            picks.forEach(function (p) {
                                if (!p.item.required) includedOptional[eventId(p.item)] = true;
                                var set = selected(p.item);
                                var key = String(p.seat.id);
                                if (removing) {
                                    set.delete(key);
                                    delete typesByEvent[eventId(p.item)][key];
                                } else if (!set.has(key)) {
                                    set.add(key);
                                    typesByEvent[eventId(p.item)][key] = sourceType;
                                }
                            });
                            updateCart();
                            renderMap();
                            return;
                        }
                        if (!eventItem.required) includedOptional[eventId(eventItem)] = true;
                        if (selectedSet.has(String(seat.id))) {
                            selectedSet.delete(String(seat.id));
                            delete typesByEvent[eventId(eventItem)][String(seat.id)];
                        } else {
                            var currentCounts = events.filter(function (candidate) {
                                return eventId(candidate) !== eventId(eventItem) && selCount(candidate) > 0;
                            })
                                .map(function (candidate) { return selCount(candidate); });
                            var requiredCount = currentCounts.length ? currentCounts[0] : null;
                            if (requiredCount !== null && selectedSet.size >= requiredCount) {
                                document.getElementById('crmevent-package-counts').textContent = 'Choose the same number of seats for each selected event.';
                                return;
                            }
                            selectedSet.add(String(seat.id));
                            typesByEvent[eventId(eventItem)][String(seat.id)] = String(activeTicket(eventItem).id);
                        }
                        updateCart();
                        renderMap();
                    });
                }
                svg.appendChild(circle);
                if (visibleIndex === 0) {
                    var seatLabel = String(seat.name || '').split('-').pop();
                    var seatText = svgEl('text', {
                        x: Number(seat.pos_x || 0),
                        y: Number(seat.pos_y || 0) + 3,
                        'text-anchor': 'middle',
                        fill: '#fff',
                        'font-size': 7,
                        'font-weight': 700,
                        'pointer-events': 'none'
                    });
                    seatText.textContent = seatLabel;
                    svg.appendChild(seatText);
                }
            });
        });

        var areaNav = document.getElementById('crmevent-package-area-nav');
        areaNav.innerHTML = '';
        if (activeArea) {
            var back = document.createElement('button');
            back.type = 'button';
            back.className = 'btn btn-sm btn-outline-primary';
            back.textContent = 'Full venue map';
            back.addEventListener('click', function () { activeArea = null; render(); });
            areaNav.appendChild(back);
            var title = document.createElement('span');
            title.className = 'small align-self-center';
            title.textContent = 'Section: ' + String(activeArea.label || activeArea.id || '');
            areaNav.appendChild(title);
        } else if (Array.isArray(layout.areas) && layout.areas.length) {
            layout.areas.forEach(function (area) {
                var button = document.createElement('button');
                button.type = 'button';
                button.className = 'btn btn-sm btn-outline-secondary';
                button.textContent = 'View ' + String(area.label || area.id || 'section');
                button.addEventListener('click', function () { activeArea = area; render(); });
                areaNav.appendChild(button);
            });
        }
    }

    function updateCart() {
        var total = 0;
        var selectedEvents = [];
        var seatCount = null;
        var valid = true;
        var list = document.getElementById('crmevent-package-selected-list');
        list.innerHTML = '';
        var counts = [];
        events.forEach(function (item) {
            var id = eventId(item);
            var ids = Array.from(selectedByEvent[id]);
            if (isGa(item)) {
                var qty = gaQty[id] || 0;
                if (item.required && qty === 0) valid = false;
                if (qty > 0) {
                    if (item.event && Number(item.event.timeslot_enabled_c) === 1 && !timeslotsByEvent[id]) valid = false;
                    selectedEvents.push(item);
                    counts.push(qty);
                    if (seatCount === null) seatCount = qty;
                    else if (seatCount !== qty) valid = false;
                    for (var gaIndex = 1; gaIndex <= qty; gaIndex++) {
                        var gaTicket = ticketById(item, typesByEvent[id]['GA-' + gaIndex]);
                        var gaPrice = priceForSeat(gaTicket, 'Standard');
                        if (gaPrice === null) { valid = false; continue; }
                        total += gaPrice;
                        var gaRow = document.createElement('li');
                        gaRow.className = 'list-group-item px-0 py-1 small';
                        gaRow.textContent = String(item.event_name || 'Event') + ' — General Admission / ' + String(gaTicket.name)
                            + ' (' + currency + ' ' + gaPrice.toFixed(2) + ')';
                        list.appendChild(gaRow);
                    }
                }
                return;
            }
            if (item.required && ids.length === 0) valid = false;
            if (ids.length) {
                selectedEvents.push(item);
                counts.push(ids.length);
                if (seatCount === null) seatCount = ids.length;
                else if (seatCount !== ids.length) valid = false;
            }
            ids.forEach(function (seatId) {
                var seat = seats(item).find(function (entry) { return String(entry.id) === seatId; });
                var ticket = ticketById(item, typesByEvent[id][seatId]);
                var price = seat ? priceForSeat(ticket, getSeatType(seat)) : null;
                if (!seat || seat.seat_status !== 'Available' || price === null) { valid = false; return; }
                total += price;
                var row = document.createElement('li');
                row.className = 'list-group-item px-0 py-1 small';
                row.textContent = String(item.event_name || 'Event') + ' — ' + String(seat.name || seat.id)
                    + ' / ' + String(ticket.name) + ' (' + currency + ' ' + price.toFixed(2) + ')';
                list.appendChild(row);
            });
        });

        var requiredCount = events.filter(function (item) { return item.required; }).length;
        var selectedCount = selectedEvents.length;
        var allRequiredSelected = events.every(function (item) { return !item.required || selCount(item) > 0; });
        var selectedPrograms = {};
        var duplicatePrograms = {};
        var missingProgram = false;
        selectedEvents.forEach(function (item) {
            var programId = String(item.program_id || '');
            var programName = String(item.program_name || 'Unassigned program');
            if (!programId) {
                missingProgram = true;
            } else if (selectedPrograms[programId]) {
                duplicatePrograms[programName] = true;
            } else {
                selectedPrograms[programId] = true;
            }
        });
        var distinctProgramCount = Object.keys(selectedPrograms).length;
        var countText = selectedCount + ' event(s) selected. Seats per event: ' + (seatCount || 0)
            + '. Required events: ' + requiredCount + '.';
        if (programRule) {
            countText += ' Programs selected: ' + distinctProgramCount + ' of ' + minimumPrograms + ' minimum.';
            if (distinctProgramCount < minimumPrograms) {
                countText += ' Select events from at least ' + minimumPrograms + ' different programs.';
                valid = false;
            }
            if (missingProgram) {
                countText += ' Every selected event must belong to a program.';
                valid = false;
            }
            if (Object.keys(duplicatePrograms).length) {
                countText += ' Do not select more than one event from: ' + Object.keys(duplicatePrograms).join(', ') + '.';
                valid = false;
            }
        }
        if (counts.some(function (count) { return count !== counts[0]; })) {
            countText += ' Each selected event must have the same seat quantity.';
            valid = false;
        }
        var feeSettings = payload.fee_settings || {};
        var ticketFee = feeSettings.ticket || {type: 'fixed', value: 0};
        var transactionFee = feeSettings.transaction || {type: 'fixed', value: 0};
        var fee = seatCount ? (
            Math.round((ticketFee.type === 'percent' ? total * Number(ticketFee.value) / 100 : seatCount * Number(ticketFee.value)) * 100 + 1e-8)
            + Math.round((transactionFee.type === 'percent' ? total * Number(transactionFee.value) / 100 : Number(transactionFee.value)) * 100 + 1e-8)
        ) / 100 : 0;
        document.getElementById('crmevent-package-fee').textContent = currency + ' ' + fee.toFixed(2);
        total = Math.round(total * 100 + 1e-8) / 100 + fee;
        document.getElementById('crmevent-package-expected-total').value = total.toFixed(2);
        document.getElementById('crmevent-package-counts').textContent = countText;
        document.getElementById('crmevent-package-total').textContent = currency + ' ' + total.toFixed(2);
        document.getElementById('crmevent-package-seats-json').value = JSON.stringify(selectedByEventToObject());
        document.getElementById('crmevent-package-types-json').value = JSON.stringify(typesByEvent);
        document.getElementById('crmevent-package-ga-json').value = JSON.stringify(gaQty);
        document.getElementById('crmevent-package-timeslots-json').value = JSON.stringify(timeslotsByEvent);
        if (paymentSection) paymentSection.style.display = gateway === 'stripe' && total > 0 ? 'block' : 'none';
        document.getElementById('crmevent-package-submit').disabled = !valid || !allRequiredSelected || selectedCount === 0;
        renderTabs();
        renderRoster();
        if (!list.children.length) {
            var hint = document.createElement('li');
            hint.className = 'list-group-item text-muted small px-0';
            hint.textContent = 'Select seats for each required event; optional events can be skipped.';
            list.appendChild(hint);
        }
    }
    function selectedByEventToObject() {
        var result = {};
        Object.keys(selectedByEvent).forEach(function (id) { result[id] = Array.from(selectedByEvent[id]); });
        return result;
    }

    var packageForm = document.getElementById('crmevent-package-form');
    if (packageForm) packageForm.addEventListener('submit', function (event) {
        var form = event.currentTarget;
        if (isSubmitting) { event.preventDefault(); return; }
        if (gateway === 'stripe' && Number(document.getElementById('crmevent-package-total').textContent.replace(/[^\d.]/g, '')) > 0
            && paymentToken && paymentToken.value === '') {
            event.preventDefault();
            if (!stripe || !cardElement) {
                if (cardErrors) cardErrors.textContent = 'Stripe is not initialized.';
                return;
            }
            isSubmitting = true;
            document.getElementById('crmevent-package-submit').disabled = true;
            stripe.createPaymentMethod({
                type: 'card',
                card: cardElement,
                billing_details: {
                    name: (document.getElementById('crmevent-package-first-name').value + ' ' + document.getElementById('crmevent-package-last-name').value).trim(),
                    email: document.getElementById('crmevent-package-email').value.trim()
                }
            }).then(function (result) {
                if (result.error) {
                    isSubmitting = false;
                    document.getElementById('crmevent-package-submit').disabled = false;
                    if (cardErrors) cardErrors.textContent = result.error.message;
                    return;
                }
                paymentToken.value = result.paymentMethod.id;
                form.submit();
            }).catch(function (error) {
                isSubmitting = false;
                document.getElementById('crmevent-package-submit').disabled = false;
                if (cardErrors) cardErrors.textContent = error.message || 'Unable to tokenize the card.';
            });
        }
    });

    render();
    if (!payload.subscriber_view) updateCart();
});
