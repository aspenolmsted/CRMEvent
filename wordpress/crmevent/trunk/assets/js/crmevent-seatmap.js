document.addEventListener('DOMContentLoaded', function() {
    'use strict';

    var dataEl = document.getElementById('crmevent-map-data');
    var svg = document.getElementById('crmevent-seatmap-svg');
    var areaNavBar = document.getElementById('crmevent-area-nav');
    var areaNavTitle = document.getElementById('crmevent-area-title');
    var backToOverviewBtn = document.getElementById('crmevent-back-overview');
    var areaQuickPills = document.getElementById('crmevent-area-pills');
    var legendEl = document.getElementById('crmevent-seat-legend');

    if (!dataEl || !svg) {
        return;
    }

    var config = {};
    try {
        config = JSON.parse(dataEl.getAttribute('data-config') || '{}');
    } catch (e) {
        console.error('CRMEvent: Invalid seatmap JSON payload', e);
        return;
    }
    var mapData = config.payload || {};

    var layout = (mapData.layout && typeof mapData.layout === 'object') ? mapData.layout : {};
    var layoutItems = Array.isArray(layout.items) ? layout.items : [];
    var areas = Array.isArray(layout.areas) ? layout.areas : [];
    var overviewImage = layout.overview_image || '';
    var overviewWidth = Number(layout.overview_width) || 900;
    var overviewHeight = Number(layout.overview_height) || 560;

    var seats = Array.isArray(mapData.seats) ? mapData.seats : [];
    var ticketTypes = Array.isArray(mapData.ticket_types) ? mapData.ticket_types : [];
    var ticketSelectEls = Array.from(document.querySelectorAll('.crmevent-ticket-type'));

    function getSelectedTicketType() {
        var selectEl = ticketSelectEls[0];
        if (!selectEl || !selectEl.value) {
            return null;
        }
        return ticketTypes.find(function(ticketType) {
            return String(ticketType.id) === selectEl.value;
        }) || null;
    }

    function priceForSeat(ticketType, seatType) {
        if (!ticketType) return null;
        var prices = ticketType.seat_type_prices;
        if (prices && typeof prices === 'object') {
            if (!Object.prototype.hasOwnProperty.call(prices, seatType)) return null;
            var price = Number(prices[seatType]);
            return (typeof prices[seatType] === 'number' || typeof prices[seatType] === 'string') && String(prices[seatType]).trim() !== '' && isFinite(price) && price >= 0 ? Math.round(price * 100 + 1e-8) / 100 : null;
        }
        if (prices != null && prices !== '') return null;
        var legacyPrice = Number(ticketType.price);
        return String(ticketType.seat_type || 'Standard') === seatType && (typeof ticketType.price === 'number' || typeof ticketType.price === 'string') && String(ticketType.price).trim() !== '' && isFinite(legacyPrice) && legacyPrice >= 0 ? Math.round(legacyPrice * 100 + 1e-8) / 100 : null;
    }

    function seatMatchesTicketType(seat, ticketType) {
        var seatType = seat && seat.seat_type ? String(seat.seat_type) : 'Standard';
        return priceForSeat(ticketType || getSelectedTicketType(), seatType) !== null;
    }

    function assignedTicket(id) {
        return ticketTypes.find(function(type) { return String(type.id) === assignedTypes[id]; }) || null;
    }

    var selectedIds = new Set();
    var assignedTypes = {};
    var gaInput = document.getElementById('crmevent-ga-quantity');
    var slotInput = document.getElementById('crmevent-timeslot');
    var currentTotal = 0;
    var seatById = new Map();
    seats.forEach(function(s) {
        seatById.set(String(s.id), s);
    });

    // Stripe Elements setup
    var paymentGateway = String(config.gateway || 'none');
    var stripePubKey = String(config.publishable_key || '');
    var paymentSectionEl = document.getElementById('crmevent-payment-section');
    var cardErrorsEl = document.getElementById('crmevent-card-errors');
    var paymentTokenInput = document.getElementById('crmevent-payment-token');
    var seatForm = document.getElementById('crmevent-seat-form');
    var submitBtn = document.getElementById('crmevent-submit-btn');
    var stripe = null;
    var cardElement = null;
    var isSubmitting = false;

    if (paymentGateway === 'stripe' && document.getElementById('crmevent-card-element')) {
        if (typeof Stripe !== 'undefined' && stripePubKey) {
            stripe = Stripe(stripePubKey);
            var elements = stripe.elements();
            cardElement = elements.create('card', { hidePostalCode: false });
            cardElement.mount('#crmevent-card-element');
            cardElement.on('change', function(event) {
                if (cardErrorsEl) {
                    cardErrorsEl.textContent = event.error ? event.error.message : '';
                }
            });
        } else if (cardErrorsEl) {
            cardErrorsEl.textContent = 'Stripe publishable key is missing in com_crmevent options.';
        }
    }

    var hasAreaDrilldown = (areas.length > 0);
    var activeArea = null;

    var svgNS = 'http://www.w3.org/2000/svg';
    function createSvgEl(tag, attrs) {
        var el = document.createElementNS(svgNS, tag);
        if (attrs) {
            Object.keys(attrs).forEach(function(k) {
                el.setAttribute(k, attrs[k]);
            });
        }
        return el;
    }

    function parsePoly(str) {
        if (!str) return [];
        return String(str).trim().split(/\s+/).map(function(pair) {
            var p = pair.split(',');
            return { x: Number(p[0] || 0), y: Number(p[1] || 0) };
        }).filter(function(pt) {
            return !isNaN(pt.x) && !isNaN(pt.y);
        });
    }

    function serializePoly(pts) {
        return pts.map(function(p) {
            return Math.round(p.x) + ',' + Math.round(p.y);
        }).join(' ');
    }

    function centroid(pts) {
        if (!pts.length) return { x: overviewWidth / 2, y: overviewHeight / 2 };
        var sx = 0, sy = 0;
        pts.forEach(function(p) {
            sx += p.x;
            sy += p.y;
        });
        return {
            x: Math.round(sx / pts.length),
            y: Math.round(sy / pts.length)
        };
    }

    function pointInPolygon(x, y, pts) {
        var inside = false;
        for (var i = 0, j = pts.length - 1; i < pts.length; j = i++) {
            var xi = pts[i].x, yi = pts[i].y;
            var xj = pts[j].x, yj = pts[j].y;
            var intersect = ((yi > y) !== (yj > y)) &&
                (x < (xj - xi) * (y - yi) / ((yj - yi) || 1e-9) + xi);
            if (intersect) inside = !inside;
        }
        return inside;
    }

    function extractSectionName(seat) {
        if (seat.section) return String(seat.section);
        if (seat.section_name) return String(seat.section_name);
        if (seat.area_name) return String(seat.area_name);
        var raw = String(seat.name || '').trim();
        var idx = raw.lastIndexOf(' ');
        return idx > 0 ? raw.substring(0, idx).trim() : raw;
    }

    function getSeatsForArea(area) {
        var allowedSections = Array.isArray(area.sections) ? area.sections : [];
        var polyPts = parsePoly(area.polygon);

        return seats.filter(function(seat) {
            if (seat.area_id && String(seat.area_id) === String(area.id)) {
                return true;
            }
            if (allowedSections.length > 0) {
                var secName = extractSectionName(seat);
                if (allowedSections.indexOf(secName) !== -1) {
                    return true;
                }
            }
            if (allowedSections.length === 0 && polyPts.length >= 3) {
                var cx = Number(seat.pos_x !== undefined ? seat.pos_x : (seat.x || 0));
                var cy = Number(seat.pos_y !== undefined ? seat.pos_y : (seat.y || 0));
                return pointInPolygon(cx, cy, polyPts);
            }
            return false;
        });
    }

    function getItemsForArea(area) {
        var allowedSections = Array.isArray(area.sections) ? area.sections : [];
        return layoutItems.filter(function(item) {
            if (item.type === 'stage') {
                return true;
            }
            if (item.area_id && String(item.area_id) === String(area.id)) {
                return true;
            }
            var lbl = item.label || item.name || '';
            return (lbl && allowedSections.indexOf(lbl) !== -1);
        });
    }

    function clearSvg() {
        while (svg.firstChild) {
            svg.removeChild(svg.firstChild);
        }
    }

    function updateAreaControls() {
        if (!areaNavBar) return;

        if (!hasAreaDrilldown) {
            areaNavBar.style.display = 'none';
            return;
        }

        areaNavBar.style.display = 'flex';
        if (areaQuickPills) {
            areaQuickPills.innerHTML = '';
            areas.forEach(function(area) {
                var btn = document.createElement('button');
                btn.type = 'button';
                var isCurrent = (activeArea && String(activeArea.id) === String(area.id));
                btn.className = 'btn btn-sm ' + (isCurrent ? 'btn-primary' : 'btn-outline-secondary');
                btn.textContent = area.label || area.id;
                btn.addEventListener('click', function() {
                    activeArea = area;
                    renderMap();
                });
                areaQuickPills.appendChild(btn);
            });
        }

        if (activeArea) {
            if (areaNavTitle) {
                areaNavTitle.textContent = 'Section: ' + (activeArea.label || activeArea.id);
            }
            if (backToOverviewBtn) {
                backToOverviewBtn.style.display = 'inline-flex';
            }
            if (legendEl) {
                legendEl.style.visibility = 'visible';
            }
        } else {
            if (areaNavTitle) {
                areaNavTitle.textContent = 'Select a section on the venue map to zoom in';
            }
            if (backToOverviewBtn) {
                backToOverviewBtn.style.display = 'none';
            }
            if (legendEl) {
                legendEl.style.visibility = 'hidden';
            }
        }
    }

    function renderOverviewMap() {
        clearSvg();
        svg.setAttribute('viewBox', '0 0 ' + overviewWidth + ' ' + overviewHeight);

        if (overviewImage) {
            var bg = createSvgEl('image', {
                href: overviewImage,
                x: 0,
                y: 0,
                width: overviewWidth,
                height: overviewHeight,
                preserveAspectRatio: 'xMidYMid meet'
            });
            svg.appendChild(bg);
        }

        areas.forEach(function(area) {
            var pts = parsePoly(area.polygon);
            if (pts.length < 3) {
                return;
            }

            var areaSeats = getSeatsForArea(area);
            var availCount = areaSeats.filter(function(s) {
                return s.seat_status === 'Available';
            }).length;

            var group = createSvgEl('g', { style: 'cursor: pointer;' });

            var poly = createSvgEl('polygon', {
                points: serializePoly(pts),
                fill: 'rgba(16, 185, 129, 0.24)',
                stroke: '#059669',
                'stroke-width': 2.5
            });

            var titleEl = createSvgEl('title');
            titleEl.textContent = (area.label || area.id) + ' (' + availCount + ' available seats) - Click to zoom in';

            var c = centroid(pts);
            var lx = Number(area.label_x || c.x);
            var ly = Number(area.label_y || c.y);

            var badgeW = Math.max(96, String(area.label || area.id).length * 8 + 24);
            var badgeH = 36;
            var badgeBg = createSvgEl('rect', {
                x: lx - badgeW / 2,
                y: ly - badgeH / 2,
                width: badgeW,
                height: badgeH,
                rx: 6,
                fill: 'rgba(15, 23, 42, 0.85)',
                stroke: '#ffffff',
                'stroke-width': 1,
                'pointer-events': 'none'
            });

            var lbl = createSvgEl('text', {
                x: lx,
                y: ly - 2,
                'text-anchor': 'middle',
                fill: '#ffffff',
                'font-size': 12,
                'font-weight': '700',
                'pointer-events': 'none'
            });
            lbl.textContent = area.label || area.id;

            var subLbl = createSvgEl('text', {
                x: lx,
                y: ly + 11,
                'text-anchor': 'middle',
                fill: '#a7f3d0',
                'font-size': 10,
                'font-weight': '600',
                'pointer-events': 'none'
            });
            subLbl.textContent = availCount + ' available';

            group.addEventListener('mouseenter', function() {
                poly.setAttribute('fill', 'rgba(37, 99, 235, 0.34)');
                poly.setAttribute('stroke', '#1d4ed8');
                poly.setAttribute('stroke-width', 3);
            });

            group.addEventListener('mouseleave', function() {
                poly.setAttribute('fill', 'rgba(16, 185, 129, 0.24)');
                poly.setAttribute('stroke', '#059669');
                poly.setAttribute('stroke-width', 2.5);
            });

            group.addEventListener('click', function() {
                activeArea = area;
                renderMap();
            });

            group.appendChild(titleEl);
            group.appendChild(poly);
            group.appendChild(badgeBg);
            group.appendChild(lbl);
            group.appendChild(subLbl);
            svg.appendChild(group);
        });
    }

    function renderSeatsMap(itemsToRender, seatsToRender, detailBgImage) {
        clearSvg();

        var bounds = { minX: Infinity, minY: Infinity, maxX: -Infinity, maxY: -Infinity };
        function expandBounds(x, y, w, h) {
            if (x < bounds.minX) bounds.minX = x;
            if (y < bounds.minY) bounds.minY = y;
            if (x + w > bounds.maxX) bounds.maxX = x + w;
            if (y + h > bounds.maxY) bounds.maxY = y + h;
        }

        if (detailBgImage) {
            var detailBg = createSvgEl('image', {
                href: detailBgImage,
                x: 0,
                y: 0,
                width: overviewWidth,
                height: overviewHeight,
                preserveAspectRatio: 'xMidYMid meet',
                opacity: '0.35'
            });
            svg.appendChild(detailBg);
            expandBounds(0, 0, overviewWidth, overviewHeight);
        }

        // Render stage and section labels
        itemsToRender.forEach(function(item) {
            if (item.type === 'stage') {
                var sx = Number(item.x || 0);
                var sy = Number(item.y || 0);
                var sw = 240;
                var sh = 50;
                expandBounds(sx - sw / 2, sy - sh / 2, sw, sh);

                svg.appendChild(createSvgEl('rect', {
                    x: sx - sw / 2,
                    y: sy - sh / 2,
                    width: sw,
                    height: sh,
                    rx: 6,
                    fill: '#1e293b'
                }));

                var stText = createSvgEl('text', {
                    x: sx,
                    y: sy + 5,
                    'text-anchor': 'middle',
                    fill: '#ffffff',
                    'font-size': 13,
                    'font-weight': '700',
                    'letter-spacing': '2'
                });
                stText.textContent = item.label || 'STAGE';
                svg.appendChild(stText);
            } else if (item.label) {
                var lx = Number(item.x || 0);
                var ly = Number(item.y || 0) - 24;
                expandBounds(lx - 40, ly - 14, 80, 20);

                var secText = createSvgEl('text', {
                    x: lx,
                    y: ly,
                    'text-anchor': 'middle',
                    fill: '#334155',
                    'font-size': 12,
                    'font-weight': '700'
                });
                secText.textContent = item.label;
                svg.appendChild(secText);
            }
        });

        // Render seats
        var radius = 9;
        seatsToRender.forEach(function(seat) {
            var cx = Number(seat.pos_x !== undefined ? seat.pos_x : (seat.x || 0));
            var cy = Number(seat.pos_y !== undefined ? seat.pos_y : (seat.y || 0));
            expandBounds(cx - radius, cy - radius, radius * 2, radius * 2);

            var idStr = String(seat.id);
            var isAvailable = (seat.seat_status === 'Available');
            var isSelected = selectedIds.has(idStr);
            var seatType = seat.seat_type || 'Standard';

            var fill = '#94a3b8';
            if (isSelected) {
                fill = '#2563eb';
            } else if (isAvailable && seatMatchesTicketType(seat)) {
                fill = '#10b981';
            }

            var canSelect = isAvailable && (isSelected || seatMatchesTicketType(seat));

            var g = createSvgEl('g', {
                style: canSelect ? 'cursor: pointer;' : 'cursor: not-allowed;'
            });

            var titleEl = createSvgEl('title');
            titleEl.textContent = (seat.name || idStr) + ' (' + seatType + ') - ' + (seat.seat_status || 'Unavailable');
            if (isAvailable && !canSelect) {
                titleEl.textContent += ' - Incompatible with the active ticket type';
            }

            var circle = createSvgEl('circle', {
                cx: cx,
                cy: cy,
                r: radius,
                fill: fill,
                stroke: '#0f172a',
                'stroke-width': isSelected ? 2 : 1
            });

            var seatNum = '';
            var dashIdx = String(seat.name || '').lastIndexOf('-');
            if (dashIdx !== -1) {
                seatNum = String(seat.name).substring(dashIdx + 1);
            }

            var txt = createSvgEl('text', {
                x: cx,
                y: cy + 3,
                'text-anchor': 'middle',
                fill: '#ffffff',
                'font-size': 7.5,
                'font-weight': '700',
                'pointer-events': 'none'
            });
            txt.textContent = seatNum;

            if (canSelect) {
                g.addEventListener('click', function() {
                    if (selectedIds.has(idStr)) {
                        selectedIds.delete(idStr);
                        delete assignedTypes[idStr];
                    } else {
                        selectedIds.add(idStr);
                        assignedTypes[idStr] = String(getSelectedTicketType().id);
                    }
                    updateCartUI();
                    renderMap();
                });
            }

            g.appendChild(titleEl);
            g.appendChild(circle);
            g.appendChild(txt);
            svg.appendChild(g);
        });

        if (isFinite(bounds.minX) && isFinite(bounds.minY)) {
            var pad = 35;
            var vx = Math.max(0, Math.floor(bounds.minX - pad));
            var vy = Math.max(0, Math.floor(bounds.minY - pad));
            var vw = Math.max(300, Math.ceil(bounds.maxX - bounds.minX + pad * 2));
            var vh = Math.max(200, Math.ceil(bounds.maxY - bounds.minY + pad * 2));
            svg.setAttribute('viewBox', vx + ' ' + vy + ' ' + vw + ' ' + vh);
        } else {
            svg.setAttribute('viewBox', '0 0 ' + overviewWidth + ' ' + overviewHeight);
        }
    }

    function renderMap() {
        updateAreaControls();

        if (hasAreaDrilldown && !activeArea) {
            renderOverviewMap();
            return;
        }

        if (activeArea) {
            var areaItems = getItemsForArea(activeArea);
            var areaSeats = getSeatsForArea(activeArea);
            renderSeatsMap(areaItems, areaSeats, activeArea.background_image || '');
        } else {
            renderSeatsMap(layoutItems, seats, overviewImage);
        }
    }

    function updateCartUI() {
        var countEl = document.getElementById('crmevent-selected-count');
        var listEl = document.getElementById('crmevent-selected-list');
        var totalEl = document.getElementById('crmevent-total-price');
        var hiddenIdsEl = document.getElementById('crmevent-selected-seat-ids');
        var hiddenTicketTypesEl = document.getElementById('crmevent-ticket-type-ids');

        var idsArr = Array.from(selectedIds);
        currentTotal = idsArr.reduce(function(total, id) {
            var seat = seatById.get(id);
            var seatType = seat && seat.seat_type ? String(seat.seat_type) : 'Standard';
            return total + (priceForSeat(assignedTicket(id), seatType) || 0);
        }, 0);
        var feeSettings = mapData.fee_settings || {};
        var ticketFee = feeSettings.ticket || {type: 'fixed', value: 0};
        var transactionFee = feeSettings.transaction || {type: 'fixed', value: 0};
        var fee = idsArr.length ? (
            Math.round((ticketFee.type === 'percent' ? currentTotal * Number(ticketFee.value) / 100 : idsArr.length * Number(ticketFee.value)) * 100 + 1e-8)
            + Math.round((transactionFee.type === 'percent' ? currentTotal * Number(transactionFee.value) / 100 : Number(transactionFee.value)) * 100 + 1e-8)
        ) / 100 : 0;
        document.getElementById('crmevent-fee').textContent = '$' + fee.toFixed(2);
        currentTotal = Math.round(currentTotal * 100 + 1e-8) / 100 + fee;
        document.getElementById('crmevent-expected-total').value = currentTotal.toFixed(2);
        var allSeatsPriced = idsArr.every(function(id) {
            var seat = seatById.get(id);
            return priceForSeat(assignedTicket(id), seat && seat.seat_type ? String(seat.seat_type) : 'Standard') !== null;
        });

        if (countEl) countEl.textContent = String(idsArr.length);
        if (hiddenIdsEl) hiddenIdsEl.value = JSON.stringify(idsArr);
        if (hiddenTicketTypesEl) hiddenTicketTypesEl.value = JSON.stringify(assignedTypes);
        if (totalEl) totalEl.textContent = '$' + currentTotal.toFixed(2);
        if (submitBtn) submitBtn.disabled = (idsArr.length === 0 || !allSeatsPriced || (slotInput && !slotInput.value));

        if (paymentSectionEl) {
            paymentSectionEl.style.display = (paymentGateway === 'stripe' && currentTotal > 0) ? 'block' : 'none';
        }

        if (listEl) {
            listEl.innerHTML = '';
            if (idsArr.length === 0) {
                var emptyLi = document.createElement('li');
                emptyLi.className = 'list-group-item text-muted small px-0';
                emptyLi.id = 'crmevent-empty-msg';
                emptyLi.textContent = 'Click available green seats on the map to select them.';
                listEl.appendChild(emptyLi);
            } else {
                idsArr.forEach(function(id) {
                    var s = seatById.get(id) || { name: id };
                    var seatType = s.seat_type || 'Standard';
                    var ticketType = assignedTicket(id);
                    var seatPrice = priceForSeat(ticketType, seatType) || 0;
                    var li = document.createElement('li');
                    li.className = 'list-group-item d-flex justify-content-between align-items-center px-0 py-1 small';

                    var labelSpan = document.createElement('span');
                    labelSpan.textContent = (s.name || id) + ' — ' + seatType
                        + (ticketType ? ' / ' + ticketType.name : '')
                        + ' ($' + seatPrice.toFixed(2) + ')';

                    var rmBtn = document.createElement('button');
                    rmBtn.type = 'button';
                    rmBtn.className = 'btn btn-link btn-sm text-danger p-0 text-decoration-none';
                    rmBtn.textContent = 'Remove';
                    rmBtn.addEventListener('click', function() {
                        selectedIds.delete(id);
                        delete assignedTypes[id];
                        updateCartUI();
                        renderMap();
                    });

                    li.appendChild(labelSpan);
                    if (!gaInput) li.appendChild(rmBtn);
                    listEl.appendChild(li);
                });
            }
        }
    }

    function updateGaQuantity() {
        if (!gaInput) return;
        var qty = Math.min(10000, Math.max(0, parseInt(gaInput.value, 10) || 0));
        var oldCount = selectedIds.size;
        if (qty > oldCount && !seatMatchesTicketType({seat_type: 'Standard'})) {
            gaInput.value = String(oldCount);
            return;
        }
        for (var j = oldCount; j > qty; j--) {
            selectedIds.delete('GA-' + j);
            delete assignedTypes['GA-' + j];
        }
        for (var i = 1; i <= qty; i++) {
            var id = 'GA-' + i;
            seatById.set(id, {id: id, name: 'General Admission', seat_type: 'Standard'});
            if (!selectedIds.has(id)) assignedTypes[id] = String(getSelectedTicketType().id);
            selectedIds.add(id);
        }
        updateCartUI();
    }
    if (gaInput) gaInput.addEventListener('input', updateGaQuantity);
    if (slotInput) slotInput.addEventListener('change', updateCartUI);
    updateGaQuantity();

    if (backToOverviewBtn) {
        backToOverviewBtn.addEventListener('click', function() {
            activeArea = null;
            renderMap();
        });
    }

    ticketSelectEls.forEach(function(ticketSelectEl) {
        ticketSelectEl.addEventListener('change', function() {
            updateCartUI();
            renderMap();
        });
    });

    if (seatForm) {
        seatForm.addEventListener('submit', function(e) {
            if (isSubmitting) {
                e.preventDefault();
                return;
            }
            if (selectedIds.size === 0) {
                e.preventDefault();
                return;
            }
            if (paymentGateway === 'stripe' && currentTotal > 0 && paymentTokenInput && paymentTokenInput.value === '') {
                e.preventDefault();
                if (!stripe || !cardElement) {
                    if (cardErrorsEl) cardErrorsEl.textContent = 'Stripe is not initialized.';
                    return;
                }
                isSubmitting = true;
                if (submitBtn) submitBtn.disabled = true;
                if (cardErrorsEl) cardErrorsEl.textContent = '';

                var fullName = (
                    (document.getElementById('crmevent-first-name').value || '') + ' ' +
                    (document.getElementById('crmevent-last-name').value || '')
                ).trim();
                var email = (document.getElementById('crmevent-email').value || '').trim();

                stripe.createPaymentMethod({
                    type: 'card',
                    card: cardElement,
                    billing_details: { name: fullName, email: email }
                }).then(function(result) {
                    if (result.error) {
                        isSubmitting = false;
                        if (submitBtn) submitBtn.disabled = false;
                        if (cardErrorsEl) cardErrorsEl.textContent = result.error.message;
                    } else {
                        paymentTokenInput.value = result.paymentMethod.id;
                        seatForm.submit();
                    }
                });
            }
        });
    }

    updateCartUI();
    renderMap();
});
