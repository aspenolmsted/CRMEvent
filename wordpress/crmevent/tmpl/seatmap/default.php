<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */
/**
 * @package     Joomla.Site
 * @subpackage  com_crmevent
 */

defined('ABSPATH') || exit;

use Alliance\CrmEvent\Compat\ComponentHelper;
use Alliance\CrmEvent\Compat\HTMLHelper;
use Alliance\CrmEvent\Compat\Route;
use Alliance\CrmEvent\Compat\Text;
use Alliance\CrmEvent\Compat\Uri;

$crmeventParams = ComponentHelper::getParams('com_crmevent');
$crmeventPaymentGateway = strtolower(trim((string) $crmeventParams->get('payment_gateway', 'stripe')));
$crmeventStripePubKey = trim((string) $crmeventParams->get('stripe_publishable_key', ''));

$crmeventMapData = $this->mapData ?? [];
$crmeventEvent = $crmeventMapData['event'] ?? ($this->event ?? []);
$crmeventVenueName = $crmeventMapData['venue_name'] ?? ($this->venueName ?? ($crmeventEvent['venue_name'] ?? ''));
$crmeventLayout = $crmeventMapData['layout'] ?? ($this->layout ?? []);
$crmeventSeats = $crmeventMapData['seats'] ?? ($this->seats ?? []);
$crmeventTicketTypes = $crmeventMapData['ticket_types'] ?? ($this->ticketTypes ?? []);
$crmeventSeatTypes = [];
foreach ($crmeventSeats as $crmeventSeat) {
    $crmeventSeatType = trim((string) ($crmeventSeat['seat_type'] ?? '')) ?: 'Standard';
    $crmeventSeatTypes[$crmeventSeatType] = $crmeventSeatType;
}
ksort($crmeventSeatTypes);
$crmeventSeatTypes = array_values($crmeventSeatTypes);

// Normalize overview_image path if stored as a relative SuiteCRM path
if (!empty($crmeventLayout['overview_image']) && strpos($crmeventLayout['overview_image'], 'http') !== 0) {
    $crmeventSuiteBase = rtrim((string) $crmeventParams->get('suitecrm_url', Uri::root()), '/');
    // If Joomla lives in /joomla under the SuiteCRM root, strip /joomla when resolving /custom/...
    if (preg_match('#/joomla/?$#i', $crmeventSuiteBase)) {
        $crmeventSuiteBase = preg_replace('#/joomla/?$#i', '', $crmeventSuiteBase);
    }
    $crmeventLayout['overview_image'] = $crmeventSuiteBase . '/' . ltrim($crmeventLayout['overview_image'], '/');
}

if (!empty($crmeventLayout['areas']) && is_array($crmeventLayout['areas'])) {
    $crmeventSuiteBase = rtrim((string) $crmeventParams->get('suitecrm_url', Uri::root()), '/');
    if (preg_match('#/joomla/?$#i', $crmeventSuiteBase)) {
        $crmeventSuiteBase = preg_replace('#/joomla/?$#i', '', $crmeventSuiteBase);
    }
    foreach ($crmeventLayout['areas'] as &$crmeventAreaItem) {
        if (!empty($crmeventAreaItem['background_image']) && strpos($crmeventAreaItem['background_image'], 'http') !== 0) {
            $crmeventAreaItem['background_image'] = $crmeventSuiteBase . '/' . ltrim($crmeventAreaItem['background_image'], '/');
        }
    }
    unset($crmeventAreaItem);
}

$crmeventPayload = [
    'event'        => $crmeventEvent,
    'venue_name'   => $crmeventVenueName,
    'layout'       => $crmeventLayout,
    'seats'        => $crmeventSeats,
    'ticket_types' => $crmeventTicketTypes,
];

$crmeventEventId = (string) ($crmeventEvent['id'] ?? '');
?>
<div class="com-crmevent-seatmap container my-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div>
            <h1 class="h3 mb-1"><?php echo esc_html((string) ($crmeventEvent['name'] ?? 'Event Seating')); ?></h1>
            <?php if ($crmeventVenueName !== '') : ?>
                <div class="text-muted small"><?php echo esc_html((string) $crmeventVenueName); ?></div>
            <?php endif; ?>
        </div>

        <div id="crmevent-seat-legend" class="crmevent-legend d-flex flex-wrap align-items-center gap-3 small">
            <span class="d-inline-flex align-items-center gap-1">
                <span style="display:inline-block;width:14px;height:14px;border-radius:50%;background:#10b981;border:1px solid #0f172a;"></span>
                Available
            </span>
            <span class="d-inline-flex align-items-center gap-1">
                <span style="display:inline-block;width:14px;height:14px;border-radius:50%;background:#2563eb;border:1px solid #0f172a;"></span>
                Selected
            </span>
            <span class="d-inline-flex align-items-center gap-1">
                <span style="display:inline-block;width:14px;height:14px;border-radius:50%;background:#94a3b8;border:1px solid #0f172a;"></span>
                Unavailable
            </span>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-8">
            <div class="card shadow-sm">
                <div id="crmevent-area-nav" class="card-header bg-white py-2 px-3 flex-wrap justify-content-between align-items-center gap-2" style="display: none;">
                    <div class="d-flex align-items-center gap-2">
                        <button type="button" id="crmevent-back-overview" class="btn btn-sm btn-outline-primary" style="display: none;">
                            &larr; Full Venue Map
                        </button>
                        <span id="crmevent-area-title" class="small fw-semibold text-dark"></span>
                    </div>
                    <div id="crmevent-area-pills" class="d-flex flex-wrap gap-1"></div>
                </div>

                <div class="card-body p-2 bg-light rounded">
                    <div id="crmevent-canvas-wrapper" style="width:100%; overflow:auto;">
                        <svg id="crmevent-seatmap-svg" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 900 600" style="width:100%; height:auto; display:block; background:#ffffff; border:1px solid #e2e8f0; border-radius:6px;"></svg>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card shadow-sm">
                <div class="card-header bg-white fw-semibold">
                    Selected Seats (<span id="crmevent-selected-count">0</span>)
                </div>
                <div class="card-body">
                    <form id="crmevent-seat-form" action="<?php echo esc_url(Route::_('index.php?option=com_crmevent&task=registration.register&event_id=' . urlencode($crmeventEventId))); ?>" method="post">
                        <?php if (!empty($crmeventSeatTypes)) : ?>
                            <div class="mb-3">
                                <div class="form-label small fw-semibold">Ticket Type by Seat Type</div>
                                <?php foreach ($crmeventSeatTypes as $crmeventIndex => $crmeventSeatType) : ?>
                                    <?php
                                    $crmeventMatchingTicketTypes = array_values(array_filter($crmeventTicketTypes, static function ($ticketType) use ($crmeventSeatType) {
                                        return (trim((string) ($ticketType['seat_type'] ?? '')) ?: 'Standard') === $crmeventSeatType;
                                    }));
                                    ?>
                                    <div class="mb-2">
                                        <label for="crmevent-ticket-type-<?php echo (int) $crmeventIndex; ?>" class="form-label small mb-1">
                                            <?php echo esc_html($crmeventSeatType); ?>
                                        </label>
                                        <?php if (!empty($crmeventMatchingTicketTypes)) : ?>
                                            <select id="crmevent-ticket-type-<?php echo (int) $crmeventIndex; ?>"
                                                    class="form-select form-select-sm crmevent-ticket-type"
                                                    data-seat-type="<?php echo esc_attr($crmeventSeatType); ?>">
                                                <?php foreach ($crmeventMatchingTicketTypes as $crmeventTicketType) : ?>
                                                    <option value="<?php echo esc_attr((string) $crmeventTicketType['id']); ?>">
                                                        <?php echo esc_html((string) $crmeventTicketType['name']); ?>
                                                        ($<?php echo esc_html(number_format((float) ($crmeventTicketType['price'] ?? 0), 2)); ?>)
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        <?php else : ?>
                                            <div class="form-text text-danger">No active ticket type is configured for this seat type.</div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <ul id="crmevent-selected-list" class="list-group list-group-flush mb-3">
                            <li class="list-group-item text-muted small px-0" id="crmevent-empty-msg">
                                Click available green seats on the map to select them.
                            </li>
                        </ul>

                        <div class="border-top pt-3 mb-3">
                            <div class="row g-2 mb-2">
                                <div class="col-6">
                                    <label for="crmevent-first-name" class="form-label small fw-semibold mb-1">First Name *</label>
                                    <input type="text" name="first_name" id="crmevent-first-name" class="form-control form-control-sm" required>
                                </div>
                                <div class="col-6">
                                    <label for="crmevent-last-name" class="form-label small fw-semibold mb-1">Last Name *</label>
                                    <input type="text" name="last_name" id="crmevent-last-name" class="form-control form-control-sm" required>
                                </div>
                            </div>

                            <div class="mb-2">
                                <label for="crmevent-email" class="form-label small fw-semibold mb-1">Email *</label>
                                <input type="email" name="email" id="crmevent-email" class="form-control form-control-sm" required>
                            </div>

                            <div class="row g-2">
                                <div class="col-6">
                                    <label for="crmevent-phone" class="form-label small fw-semibold mb-1">Phone</label>
                                    <input type="tel" name="phone" id="crmevent-phone" class="form-control form-control-sm">
                                </div>
                                <div class="col-6">
                                    <label for="crmevent-badge-name" class="form-label small fw-semibold mb-1">Badge Name</label>
                                    <input type="text" name="badge_name" id="crmevent-badge-name" class="form-control form-control-sm">
                                </div>
                            </div>
                        </div>

                        <?php if ($crmeventPaymentGateway === 'stripe') : ?>
                            <div id="crmevent-payment-section" class="border-top pt-3 mb-3" style="display: none;">
                                <label for="crmevent-card-element" class="form-label small fw-semibold mb-1">Credit Card *</label>
                                <div id="crmevent-card-element" class="form-control form-control-sm py-2"></div>
                                <div id="crmevent-card-errors" class="text-danger small mt-1" role="alert"></div>
                            </div>
                        <?php endif; ?>

                        <input type="hidden" name="selected_seat_ids" id="crmevent-selected-seat-ids" value="[]">
                        <input type="hidden" name="ticket_type_ids_by_seat_type" id="crmevent-ticket-type-ids" value="{}">
                        <input type="hidden" name="payment_method_token" id="crmevent-payment-token" value="">

                        <div class="d-flex justify-content-between align-items-center border-top pt-3 mb-3">
                            <span class="fw-semibold">Total</span>
                            <span class="fs-5 fw-bold" id="crmevent-total-price">$0.00</span>
                        </div>

                        <button type="submit" id="crmevent-submit-btn" class="btn btn-primary w-100" disabled>
                            Complete Registration
                        </button>

                        <input type="hidden" name="event_id" value="<?php echo esc_attr($crmeventEventId); ?>">
                        <?php echo HTMLHelper::_('form.token'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTMLHelper returns WordPress-generated nonce field markup. ?>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script type="application/json" id="crmevent-map-data"><?php echo wp_json_encode($crmeventPayload, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?></script>
<?php if ($crmeventPaymentGateway === 'stripe' && $crmeventStripePubKey !== '') : ?>
    <?php wp_enqueue_script('crmevent-stripe'); ?>
<?php endif; ?>

<script>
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

    var mapData = {};
    try {
        mapData = JSON.parse(dataEl.textContent || '{}');
    } catch (e) {
        console.error('CRMEvent: Invalid seatmap JSON payload', e);
        return;
    }

    var layout = (mapData.layout && typeof mapData.layout === 'object') ? mapData.layout : {};
    var layoutItems = Array.isArray(layout.items) ? layout.items : [];
    var areas = Array.isArray(layout.areas) ? layout.areas : [];
    var overviewImage = layout.overview_image || '';
    var overviewWidth = Number(layout.overview_width) || 900;
    var overviewHeight = Number(layout.overview_height) || 560;

    var seats = Array.isArray(mapData.seats) ? mapData.seats : [];
    var ticketTypes = Array.isArray(mapData.ticket_types) ? mapData.ticket_types : [];
    var ticketSelectEls = Array.from(document.querySelectorAll('.crmevent-ticket-type'));

    function getSelectedTicketType(seatType) {
        var selectEl = ticketSelectEls.find(function(el) {
            return el.getAttribute('data-seat-type') === seatType;
        });
        if (!selectEl || !selectEl.value) {
            return null;
        }
        return ticketTypes.find(function(ticketType) {
            return String(ticketType.id) === selectEl.value;
        }) || null;
    }

    function seatMatchesTicketType(seat) {
        var seatType = seat && seat.seat_type ? String(seat.seat_type) : 'Standard';
        var ticketType = getSelectedTicketType(seatType);
        var ticketSeatType = ticketType && ticketType.seat_type ? String(ticketType.seat_type) : 'Standard';
        return !!ticketType && seatType === ticketSeatType;
    }

    function getTicketTypeIdsBySeatType(idsArr) {
        var ticketTypeIds = {};
        idsArr.forEach(function(id) {
            var seat = seatById.get(id);
            var seatType = seat && seat.seat_type ? String(seat.seat_type) : 'Standard';
            var ticketType = getSelectedTicketType(seatType);
            if (ticketType) {
                ticketTypeIds[seatType] = String(ticketType.id);
            }
        });
        return ticketTypeIds;
    }

    var selectedIds = new Set();
    var currentTotal = 0;
    var seatById = new Map();
    seats.forEach(function(s) {
        seatById.set(String(s.id), s);
    });

    // Stripe Elements setup
    var paymentGateway = <?php echo wp_json_encode($crmeventPaymentGateway); ?>;
    var stripePubKey = <?php echo wp_json_encode($crmeventStripePubKey); ?>;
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
            } else if (isAvailable) {
                fill = '#10b981';
            }

            var canSelect = isAvailable && seatMatchesTicketType(seat);

            var g = createSvgEl('g', {
                style: canSelect ? 'cursor: pointer;' : 'cursor: not-allowed;'
            });

            var titleEl = createSvgEl('title');
            titleEl.textContent = (seat.name || idStr) + ' (' + seatType + ') - ' + (seat.seat_status || 'Unavailable');
            if (isAvailable && !canSelect) {
                titleEl.textContent += ' - No active ticket type is configured for ' + seatType + ' seats';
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
                    } else {
                        selectedIds.add(idStr);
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
            var ticketType = getSelectedTicketType(seatType);
            return total + (ticketType ? (Number(ticketType.price) || 0) : 0);
        }, 0);
        var ticketTypeIds = getTicketTypeIdsBySeatType(idsArr);
        var allSeatsPriced = idsArr.every(function(id) {
            return seatMatchesTicketType(seatById.get(id));
        });

        if (countEl) countEl.textContent = String(idsArr.length);
        if (hiddenIdsEl) hiddenIdsEl.value = JSON.stringify(idsArr);
        if (hiddenTicketTypesEl) hiddenTicketTypesEl.value = JSON.stringify(ticketTypeIds);
        if (totalEl) totalEl.textContent = '$' + currentTotal.toFixed(2);
        if (submitBtn) submitBtn.disabled = (idsArr.length === 0 || !allSeatsPriced);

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
                    var ticketType = getSelectedTicketType(seatType);
                    var seatPrice = ticketType ? (Number(ticketType.price) || 0) : 0;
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
                        updateCartUI();
                        renderMap();
                    });

                    li.appendChild(labelSpan);
                    li.appendChild(rmBtn);
                    listEl.appendChild(li);
                });
            }
        }
    }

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
</script>