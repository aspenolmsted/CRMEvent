<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

defined('_JEXEC') or die;

use Alliance\Component\Crmevent\Site\Helper\RegistrationFields;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;

$package = $this->package ?? null;
if (!is_array($package)) {
    if (!empty($this->needsLogin)) {
        $returnUrl = base64_encode(Uri::getInstance()->toString());
        ?>
        <div class="container my-4">
            <div class="alert alert-info">
                <?php echo Text::_('COM_CRMEVENT_LOGIN_PACKAGE_MAPS'); ?>
                <a href="<?php echo Route::_('index.php?option=com_users&view=login&return=' . $returnUrl); ?>">
                    <?php echo Text::_('COM_CRMEVENT_LOGIN'); ?>
                </a>
            </div>
        </div>
        <?php
    } else {
        ?>
        <div class="container my-4">
            <div class="alert alert-warning"><?php echo Text::_('COM_CRMEVENT_PACKAGE_UNAVAILABLE'); ?></div>
        </div>
        <?php
    }
    return;
}

$params = ComponentHelper::getParams('com_crmevent');
$paymentGateway = strtolower(trim((string) $params->get('payment_gateway', 'stripe')));
$stripePubKey = trim((string) $params->get('stripe_publishable_key', ''));
$packageId = htmlspecialchars((string) ($package['id'] ?? ''), ENT_QUOTES, 'UTF-8');
$events = array_values(array_filter($package['events'] ?? array(), 'is_array'));
$payload = array(
    'events' => $events,
    'fee_settings' => $package['fee_settings'] ?? array(),
    'minimum_programs' => max(0, (int) ($package['minimum_programs'] ?? 0)),
    'program_rule' => !empty($package['program_rule']),
    'overlay_eligible' => !empty($package['overlay_eligible']),
    'subscriber_view' => !empty($this->isSubscriberView),
);

$suiteBase = rtrim((string) $params->get('suitecrm_url', Uri::root()), '/');
if (preg_match('#/joomla/?$#i', $suiteBase)) {
    $suiteBase = preg_replace('#/joomla/?$#i', '', $suiteBase);
}
foreach ($payload['events'] as &$eventData) {
    $layout = $eventData['layout'] ?? array();
    if (!empty($layout['overview_image']) && strpos($layout['overview_image'], 'http') !== 0) {
        $layout['overview_image'] = $suiteBase . '/' . ltrim($layout['overview_image'], '/');
    }
    if (!empty($layout['areas']) && is_array($layout['areas'])) {
        foreach ($layout['areas'] as &$area) {
            if (!empty($area['background_image']) && strpos($area['background_image'], 'http') !== 0) {
                $area['background_image'] = $suiteBase . '/' . ltrim($area['background_image'], '/');
            }
        }
        unset($area);
    }
    $eventData['layout'] = $layout;
}
unset($eventData);
?>
<div class="com-crmevent-package container my-4">
    <div class="mb-3">
        <a href="<?php echo Route::_('index.php?option=com_crmevent&view=packages'); ?>" class="small">&larr; <?php echo Text::_('COM_CRMEVENT_ALL_PACKAGES'); ?></a>
        <h1 class="h3 mt-2"><?php echo htmlspecialchars((string) ($package['name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></h1>
        <?php if (!empty($package['description'])) : ?>
            <p class="text-muted"><?php echo nl2br(htmlspecialchars((string) $package['description'], ENT_QUOTES, 'UTF-8')); ?></p>
        <?php endif; ?>
        <?php if (!empty($package['prorated'])) : ?>
            <div class="alert alert-info py-2"><?php echo Text::_('COM_CRMEVENT_PACKAGE_PRORATED'); ?></div>
        <?php endif; ?>
        <?php if (!empty($package['overlay_eligible'])) : ?>
            <div class="alert alert-info py-2"><?php echo Text::_('COM_CRMEVENT_PACKAGE_OVERLAY_INFO'); ?></div>
        <?php else : ?>
            <div class="alert alert-info py-2"><?php echo Text::_('COM_CRMEVENT_PACKAGE_INDIVIDUAL_MAPS_INFO'); ?></div>
        <?php endif; ?>
        <?php if ((int) ($package['minimum_programs'] ?? 0) > 0) : ?>
            <div class="alert alert-secondary py-2 mb-0">
                <?php echo Text::sprintf(
                    'COM_CRMEVENT_PACKAGE_PROGRAM_RULE',
                    (int) $package['minimum_programs']
                ); ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card shadow-sm">
                <div class="card-header bg-white">
                    <div class="d-flex flex-wrap gap-2" id="crmevent-package-event-tabs"></div>
                    <div class="btn-group btn-group-sm mt-2" id="crmevent-package-map-modes"></div>
                    <div class="small text-muted mt-2" id="crmevent-package-map-caption"></div>
                </div>
                <div class="card-body p-2 bg-light">
                    <div id="crmevent-package-ga" class="p-4 bg-white border rounded text-center" style="display:none"></div>
                    <div id="crmevent-package-map-wrap" style="width:100%; overflow:auto;">
                        <svg id="crmevent-package-map" xmlns="http://www.w3.org/2000/svg"
                             viewBox="0 0 900 600"
                             style="width:100%;height:auto;display:block;background:#fff;border:1px solid #e2e8f0;border-radius:6px;"></svg>
                    </div>
                    <div id="crmevent-package-area-nav" class="d-flex flex-wrap gap-2 mt-2"></div>
                </div>
                <div class="card-footer bg-white small">
                    <span class="me-3"><span class="badge" style="background:#10b981">&nbsp;</span> <?php echo Text::_('COM_CRMEVENT_AVAILABLE'); ?></span>
                    <span class="me-3"><span class="badge" style="background:#2563eb">&nbsp;</span> <?php echo Text::_('COM_CRMEVENT_SELECTED'); ?></span>
                    <span><span class="badge" style="background:#94a3b8">&nbsp;</span> <?php echo Text::_('COM_CRMEVENT_UNAVAILABLE'); ?></span>
                    <div id="crmevent-package-overlay-legend" class="d-flex flex-wrap gap-2 mt-2"></div>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <?php if ($this->isSubscriberView) : ?>
                <div class="card shadow-sm">
                    <div class="card-header bg-white fw-semibold"><?php echo Text::_('COM_CRMEVENT_PACKAGE_SUBSCRIPTION'); ?></div>
                    <div class="card-body">
                        <p><?php echo Text::_('COM_CRMEVENT_PACKAGE_SUBSCRIBER_VIEW'); ?></p>
                        <p class="mb-1"><strong><?php echo Text::_('COM_CRMEVENT_STATUS'); ?></strong>
                            <?php echo htmlspecialchars((string) ($package['subscription']['subscription_status'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                        </p>
                        <p><strong><?php echo Text::_('COM_CRMEVENT_PACKAGE_SEATS_PER_EVENT'); ?></strong>
                            <?php echo (int) ($package['subscription']['quantity'] ?? 0); ?>
                        </p>
                        <a class="btn btn-outline-primary" href="<?php echo Route::_('index.php?option=com_crmevent&view=tickets'); ?>">
                            <?php echo Text::_('COM_CRMEVENT_MY_TICKETS'); ?>
                        </a>
                    </div>
                </div>
            <?php else : ?>
            <div class="card shadow-sm">
                <div class="card-header bg-white fw-semibold"><?php echo Text::_('COM_CRMEVENT_PACKAGE_SELECTION'); ?></div>
                <div class="card-body">
                    <form id="crmevent-package-form" action="<?php echo Route::_('index.php?option=com_crmevent&task=registration.purchasePackage'); ?>" method="post">
                        <div class="fw-semibold small mb-1"><?php echo Text::_('COM_CRMEVENT_PACKAGE_EVENTS'); ?></div>
                        <ul id="crmevent-package-roster" class="list-group mb-3"></ul>
                        <div id="crmevent-package-counts" class="small mb-2"></div>
                        <div id="crmevent-package-ticket-types" class="mb-3"></div>
                        <ul id="crmevent-package-selected-list" class="list-group list-group-flush mb-3"></ul>

                        <div class="border-top pt-3 mb-3">
                            <div class="row g-2 mb-2">
                                <div class="col-6">
                                    <label for="crmevent-package-first-name" class="form-label small"><?php echo Text::_('COM_CRMEVENT_FIRST_NAME'); ?> *</label>
                                    <input type="text" name="first_name" id="crmevent-package-first-name" class="form-control form-control-sm" required>
                                </div>
                                <div class="col-6">
                                    <label for="crmevent-package-last-name" class="form-label small"><?php echo Text::_('COM_CRMEVENT_LAST_NAME'); ?> *</label>
                                    <input type="text" name="last_name" id="crmevent-package-last-name" class="form-control form-control-sm" required>
                                </div>
                            </div>
                            <div class="mb-2">
                                <label for="crmevent-package-email" class="form-label small"><?php echo Text::_('COM_CRMEVENT_EMAIL'); ?> *</label>
                                <input type="email" name="email" id="crmevent-package-email" class="form-control form-control-sm" required>
                            </div>
                            <div class="row g-2">
                                <div class="<?php echo RegistrationFields::showBadgeName() ? 'col-6' : 'col-12'; ?>">
                                    <label for="crmevent-package-phone" class="form-label small"><?php echo Text::_('COM_CRMEVENT_PHONE'); ?></label>
                                    <input type="tel" name="phone" id="crmevent-package-phone" class="form-control form-control-sm">
                                </div>
                                <?php if (RegistrationFields::showBadgeName()) : ?>
                                    <div class="col-6">
                                        <label for="crmevent-package-badge" class="form-label small"><?php echo Text::_('COM_CRMEVENT_BADGE_NAME'); ?></label>
                                        <input type="text" name="badge_name" id="crmevent-package-badge" class="form-control form-control-sm">
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <?php RegistrationFields::render(); ?>

                        <?php if ($paymentGateway === 'stripe') : ?>
                            <div id="crmevent-package-payment" class="border-top pt-3 mb-3" style="display:none">
                                <label class="form-label small" for="crmevent-package-card"><?php echo Text::_('COM_CRMEVENT_CREDIT_CARD'); ?> *</label>
                                <div id="crmevent-package-card" class="form-control form-control-sm py-2"></div>
                                <div id="crmevent-package-card-errors" class="text-danger small mt-1" role="alert"></div>
                            </div>
                        <?php endif; ?>

                        <input type="hidden" name="package_id" value="<?php echo $packageId; ?>">
                        <input type="hidden" name="selected_seats_by_event" id="crmevent-package-seats-json" value="{}">
                        <input type="hidden" name="ticket_types_by_event" id="crmevent-package-types-json" value="{}">
                        <input type="hidden" name="ga_quantities_by_event" id="crmevent-package-ga-json" value="{}">
                        <input type="hidden" name="timeslots_by_event" id="crmevent-package-timeslots-json" value="{}">
                        <input type="hidden" name="payment_method_token" id="crmevent-package-payment-token" value="">
                        <input type="hidden" name="expected_total" id="crmevent-package-expected-total" value="">
                        <div class="d-flex justify-content-between"><span><?php echo Text::_('COM_CRMEVENT_FEES'); ?></span><span id="crmevent-package-fee">$0.00</span></div>
                        <div class="d-flex justify-content-between align-items-center border-top pt-3 mb-3">
                            <span class="fw-semibold"><?php echo Text::_('COM_CRMEVENT_TOTAL'); ?></span>
                            <span class="fs-5 fw-bold" id="crmevent-package-total">$0.00</span>
                        </div>
                        <button type="submit" id="crmevent-package-submit" class="btn btn-primary w-100" disabled>
                            <?php echo Text::_('COM_CRMEVENT_PURCHASE_PACKAGE'); ?>
                        </button>
                        <?php echo HTMLHelper::_('form.token'); ?>
                    </form>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if ($paymentGateway === 'stripe' && $stripePubKey !== '') : ?>
    <script src="https://js.stripe.com/v3/"></script>
<?php endif; ?>
<script type="application/json" id="crmevent-package-data"><?php echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?></script>
<script src="<?php echo htmlspecialchars(Uri::root() . 'media/com_crmevent/js/package-overlay.js', ENT_QUOTES, 'UTF-8'); ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    'use strict';
    var dataNode = document.getElementById('crmevent-package-data');
    var svg = document.getElementById('crmevent-package-map');
    if (!dataNode || !svg) return;

    var payload;
    try { payload = JSON.parse(dataNode.textContent || '{}'); } catch (error) {
        console.error('CRMEvent: Invalid package map payload', error);
        return;
    }
    var events = Array.isArray(payload.events) ? payload.events : [];
    if (!events.length) return;

    var activeIndex = 0;
    var minimumPrograms = Math.max(0, parseInt(payload.minimum_programs, 10) || 0);
    var programRule = !!payload.program_rule || minimumPrograms > 0;
    var activeArea = null;
    var overlayMode = !!payload.overlay_eligible;
    var selectedByEvent = {};
    var typesByEvent = {};
    var activeTicketByEvent = {};
    var includedOptional = {};
    var gaQty = {};
    var gaTypeQtyByEvent = {};
    var timeslotsByEvent = {};
    events.forEach(function (item) {
        var id = String(item.event_id);
        selectedByEvent[id] = new Set((item.selected_seat_ids || []).map(String));
        typesByEvent[id] = {};
        gaTypeQtyByEvent[id] = {};
        gaQty[id] = 0;
        includedOptional[id] = selectedByEvent[id].size > 0;
    });

    var currency = <?php echo json_encode((string) $params->get('currency', 'USD')); ?>;
    var gateway = <?php echo json_encode($paymentGateway); ?>;
    var publishableKey = <?php echo json_encode($stripePubKey); ?>;
    var overlayLabel = <?php echo json_encode(Text::_('COM_CRMEVENT_OVERLAY_MAP')); ?>;
    var individualMapLabel = <?php echo json_encode(Text::_('COM_CRMEVENT_INDIVIDUAL_MAP')); ?>;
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
    window.getPackageTicketTypes = function (requestedEventId) {
        var item = events.find(function (candidate) {
            return eventId(candidate) === String(requestedEventId);
        });
        if (!item) return {};
        if (item.types && typeof item.types === 'object' && !Array.isArray(item.types)) {
            return item.types;
        }
        return ticketTypes(item).reduce(function (catalog, type) {
            if (type && type.id !== undefined && type.id !== null) {
                catalog[String(type.id)] = type;
            }
            return catalog;
        }, {});
    };
    function isGa(item) { return !!item.general_admission; }
    function selCount(item) { return isGa(item) ? (gaQty[eventId(item)] || 0) : selectedByEvent[eventId(item)].size; }
    function getSeatType(seat) { return String(seat.seat_type || 'Standard'); }
    function ticketTypeSeatPrice(type, seatType) {
        if (!type) return null;
        var hasPriceMap = Object.prototype.hasOwnProperty.call(type, 'seat_type_prices');
        var prices = type.seat_type_prices;
        var useLegacyPrice = !hasPriceMap || prices === null || prices === undefined;
        if (typeof prices === 'string') {
            if (!prices.trim()) useLegacyPrice = true;
            else {
                try { prices = JSON.parse(prices); } catch (e) { return null; }
            }
        }
        if (!useLegacyPrice) {
            if (!prices || typeof prices !== 'object' || Array.isArray(prices)) return null;
            if (!Object.keys(prices).length) return null;
            var validPrices = Object.keys(prices).every(function(key) {
                var value = prices[key];
                return (typeof value === 'number' || (typeof value === 'string' && value.trim() !== ''))
                    && isFinite(Number(value)) && Number(value) >= 0;
            });
            if (!validPrices) return null;
            if (!Object.prototype.hasOwnProperty.call(prices, seatType)) return null;
            var mappedPrice = Number(prices[seatType]);
            return isFinite(mappedPrice) && mappedPrice >= 0 ? mappedPrice : null;
        }
        var legacySeatType = String(type.seat_type || 'Standard');
        var legacyPrice = Number(type.price);
        return legacySeatType === seatType && isFinite(legacyPrice) && legacyPrice >= 0 ? legacyPrice : null;
    }
    function activeTicket(item) {
        var selectedId = activeTicketByEvent[eventId(item)];
        return ticketTypes(item).find(function (type) { return String(type.id) === String(selectedId); }) || null;
    }
    window.getPackageActiveTicket = function (requestedEventId) {
        var item = events.find(function (candidate) {
            return eventId(candidate) === String(requestedEventId);
        });
        return item ? activeTicket(item) : null;
    };
    function selectedTicket(item, seatId) {
        var selectedId = typesByEvent[eventId(item)][String(seatId)];
        return ticketTypes(item).find(function (type) { return String(type.id) === String(selectedId); }) || null;
    }
    events.forEach(function (item) {
        var supportedSeatTypes = isGa(item) ? ['Standard'] : seats(item).map(getSeatType);
        var uniqueSeatTypes = supportedSeatTypes.filter(function (seatType, index) {
            return supportedSeatTypes.indexOf(seatType) === index;
        });
        var firstCompatible = ticketTypes(item).find(function (type) {
            return uniqueSeatTypes.some(function (seatType) {
                return ticketTypeSeatPrice(type, seatType) !== null;
            });
        });
        if (firstCompatible) activeTicketByEvent[eventId(item)] = String(firstCompatible.id);
    });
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
                        gaTypeQtyByEvent[id] = {};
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
        var seatTypes = {};
        seats(item).forEach(function (seat) { seatTypes[getSeatType(seat)] = true; });
        if (isGa(item)) seatTypes = {Standard: true};
        container.innerHTML = '';
        var compatibleTypes = ticketTypes(item).filter(function (type) {
            return Object.keys(seatTypes).some(function (seatType) {
                return ticketTypeSeatPrice(type, seatType) !== null;
            });
        });
        var label = document.createElement('label');
        label.className = 'form-label small mb-1';
        label.htmlFor = 'crmevent-package-active-ticket-type';
        label.textContent = 'Active ticket type';
        container.appendChild(label);
        if (!compatibleTypes.length) {
            var warning = document.createElement('div');
            warning.className = 'text-danger small mb-2';
            warning.textContent = 'No active ticket type is configured for this event’s seat types.';
            container.appendChild(warning);
            return;
        }
        var select = document.createElement('select');
        select.id = label.htmlFor;
        select.className = 'form-select form-select-sm';
        compatibleTypes.forEach(function (type) {
            var option = document.createElement('option');
            option.value = String(type.id);
            option.textContent = String(type.name || 'Ticket') + ' — ' + Object.keys(seatTypes).filter(function (seatType) {
                return ticketTypeSeatPrice(type, seatType) !== null;
            }).map(function (seatType) {
                return seatType + ': ' + currency + ' ' + ticketTypeSeatPrice(type, seatType).toFixed(2);
            }).join(', ');
            select.appendChild(option);
        });
        var activeId = String(activeTicketByEvent[eventId(item)] || '');
        if (compatibleTypes.some(function (type) { return String(type.id) === activeId; })) select.value = activeId;
        else activeTicketByEvent[eventId(item)] = select.value = String(compatibleTypes[0].id);
        select.addEventListener('change', function () {
            activeTicketByEvent[eventId(item)] = select.value;
            updateCart();
            renderMap();
        });
        container.appendChild(select);
        var note = document.createElement('div');
        note.className = 'form-text';
        note.textContent = 'Choose a ticket type, then select compatible seats. Existing assignments are preserved when you switch ticket types.';
        container.appendChild(note);
    }

    function shouldShowSeat(seat, item) {
        return !activeArea || areaSeats(item, activeArea).some(function (areaSeat) {
            return String(areaSeat.id) === String(seat.id);
        });
    }
    function isTicketable(item, seat) {
        return seat.seat_status === 'Available'
            && ticketTypeSeatPrice(activeTicket(item), getSeatType(seat)) !== null;
    }
    function renderGaPanel(item, panel) {
        var id = eventId(item);
        panel.innerHTML = '';
        var title = document.createElement('h2');
        title.className = 'h5';
        title.textContent = String(item.event_name || 'Event') + ' — General Admission';
        var note = document.createElement('p');
        note.className = 'text-muted small';
        note.textContent = 'This event has no seating chart. Choose a quantity for each ticket type.';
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
        ticketTypes(item).forEach(function (type) {
        var price = ticketTypeSeatPrice(type, 'Standard');
        if (price === null) return;
        var label = document.createElement('label');
        label.className = 'form-label small mb-2';
        label.textContent = String(type.name || 'Ticket') + ' — ' + currency + ' ' + price.toFixed(2);
        var input = document.createElement('input');
        input.type = 'number';
        input.min = '0';
        input.max = '10000';
        input.step = '1';
        input.className = 'form-control form-control-sm';
        input.value = String(gaTypeQtyByEvent[id][String(type.id)] || 0);
        input.setAttribute('aria-label', String(type.name || 'Ticket') + ' quantity');
        input.addEventListener('input', function () {
            var otherQty = Object.keys(gaTypeQtyByEvent[id]).reduce(function (sum, ticketId) {
                return sum + (ticketId === String(type.id) ? 0 : Math.max(0, parseInt(gaTypeQtyByEvent[id][ticketId], 10) || 0));
            }, 0);
            var value = Math.min(Math.max(0, 10000 - otherQty), Math.max(0, parseInt(input.value, 10) || 0));
            input.value = String(value);
            gaTypeQtyByEvent[id][String(type.id)] = value;
            var mapping = {};
            var next = 1;
            ticketTypes(item).forEach(function (gaType) {
                var quantity = Math.max(0, parseInt(gaTypeQtyByEvent[id][String(gaType.id)], 10) || 0);
                for (var n = 0; n < quantity; n++, next++) mapping['GA-' + next] = String(gaType.id);
            });
            typesByEvent[id] = mapping;
            gaQty[id] = next - 1;
            if (!item.required) includedOptional[id] = gaQty[id] > 0;
            updateCart();
        });
        label.appendChild(input);
        panel.appendChild(label);
        });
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
                var activeTicketMatchesSeat = isTicketable(eventItem, seat);
                var canSelect = activeSelected || activeTicketMatchesSeat;
                var cx = Number(seat.pos_x || 0);
                var cy = Number(seat.pos_y || 0);
                var radius = 9;
                if (overlayMode && payload.overlay_eligible) {
                    var blockedElsewhere = events.some(function (other) {
                        if (other === eventItem || isGa(other)) return false;
                        if (!(other.required || includedOptional[eventId(other)])) return false;
                        var twin = seats(other).filter(function (s) {
                            return Number(s.pos_x || 0) === cx && Number(s.pos_y || 0) === cy;
                        })[0];
                        var sourceType = activeTicket(eventItem);
                        var targetType = sourceType && ticketTypes(other).filter(function (type) {
                            return String(type.id) === String(sourceType.id);
                        })[0];
                        var assignedTypeId = twin ? String(typesByEvent[eventId(other)][String(twin.id)] || '') : '';
                        return !twin || twin.seat_status !== 'Available'
                            || !targetType || ticketTypeSeatPrice(targetType, getSeatType(twin)) === null
                            || (!!assignedTypeId && assignedTypeId !== String((sourceType || {}).id || ''));
                    });
                    if (blockedElsewhere && !activeSelected) {
                        available = false;
                    }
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
                    fill: activeSelected ? '#2563eb' : (available ? '#10b981' : '#94a3b8'),
                    stroke: '#0f172a',
                    'stroke-width': activeSelected ? 2 : 1,
                    style: canSelect ? 'cursor:pointer' : 'cursor:not-allowed'
                });
                var title = svgEl('title', {});
                title.textContent = String(eventItem.event_name || 'Event') + ' — ' + String(seat.name || seat.id)
                    + ' — ' + (activeSelected ? 'Selected' : (available ? 'Available' : 'Unavailable'))
                    + (available && !activeSelected && !activeTicketMatchesSeat
                        ? ' — no compatible active ticket type for ' + getSeatType(seat) : '');
                circle.appendChild(title);
                if (canSelect && !payload.subscriber_view) {
                    circle.addEventListener('click', function () {
                        if (overlayMode && payload.overlay_eligible) {
                            var targets = events.filter(function (candidate) {
                                return !isGa(candidate) && (candidate === eventItem || candidate.required || includedOptional[eventId(candidate)]);
                            });
                            var removing = selectedSet.has(String(seat.id));
                            var overlayPlan;
                            if (removing) {
                                var assignedSourceTypeId = String(typesByEvent[eventId(eventItem)][String(seat.id)] || '');
                                var removalPicks = [];
                                var removalConflicts = [];
                                targets.forEach(function (candidate) {
                                    var matches = seats(candidate).filter(function (candidateSeat) {
                                        return Number(candidateSeat.pos_x || 0) === Number(seat.pos_x || 0)
                                            && Number(candidateSeat.pos_y || 0) === Number(seat.pos_y || 0);
                                    });
                                    if (matches.length !== 1) {
                                        removalConflicts.push(String(candidate.event_name || 'Event') + ': matching seat is missing or ambiguous.');
                                        return;
                                    }
                                    var targetSeat = matches[0];
                                    var targetSeatId = String(targetSeat.id);
                                    if (!selected(candidate).has(targetSeatId)
                                        || String(typesByEvent[eventId(candidate)][targetSeatId] || '') !== assignedSourceTypeId) {
                                        removalConflicts.push(String(candidate.event_name || 'Event') + ': copied selection conflicts with the source ticket type.');
                                        return;
                                    }
                                    removalPicks.push({item: candidate, seat: targetSeat, seatId: targetSeatId});
                                });
                                if (removalConflicts.length || removalPicks.length !== targets.length) {
                                    document.getElementById('crmevent-package-counts').textContent = removalConflicts.join(' ');
                                    return;
                                }
                                overlayPlan = {valid: true, picks: removalPicks};
                            } else {
                                var sourceType = activeTicket(eventItem);
                                overlayPlan = window.CRMEventPackageOverlay.plan({
                                    sourceSeat: seat,
                                    sourceTicketTypeId: sourceType ? sourceType.id : '',
                                    targets: targets,
                                    getEventId: eventId,
                                    getSeats: seats,
                                    getTicketTypes: ticketTypes,
                                    getAssignedTypeId: function (targetEventId, targetSeatId) {
                                        return typesByEvent[targetEventId][targetSeatId] || '';
                                    },
                                    getTicketTypeSeatPrice: ticketTypeSeatPrice
                                });
                                if (!overlayPlan.valid) {
                                    document.getElementById('crmevent-package-counts').textContent = overlayPlan.conflicts.join(' ');
                                    return;
                                }
                            }
                            overlayPlan.picks.forEach(function (pick) {
                                var targetEvent = pick.item || pick.event;
                                var targetEventId = pick.eventId || eventId(targetEvent);
                                var targetSeatId = pick.seatId;
                                if (!targetEvent.required) includedOptional[targetEventId] = true;
                                var set = selected(targetEvent);
                                if (removing) {
                                    set.delete(targetSeatId);
                                    delete typesByEvent[targetEventId][targetSeatId];
                                } else {
                                    set.add(targetSeatId);
                                    typesByEvent[targetEventId][targetSeatId] = pick.ticketTypeId;
                                }
                            });
                            updateCart();
                            renderMap();
                            return;
                        }
                        if (!eventItem.required) includedOptional[eventId(eventItem)] = true;
                        var selectedSeatId = String(seat.id);
                        if (selectedSet.has(selectedSeatId)) {
                            selectedSet.delete(selectedSeatId);
                            delete typesByEvent[eventId(eventItem)][selectedSeatId];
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
                            selectedSet.add(selectedSeatId);
                            typesByEvent[eventId(eventItem)][selectedSeatId] = String((activeTicket(eventItem) || {}).id || '');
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
                    var gaTypeMap = typesByEvent[id] || {};
                    var assignedGaIds = Object.keys(gaTypeMap);
                    if (assignedGaIds.length !== qty) valid = false;
                    var gaByType = {};
                    assignedGaIds.forEach(function (seatId) {
                        var gaTicket = selectedTicket(item, seatId);
                        var gaPrice = ticketTypeSeatPrice(gaTicket, 'Standard');
                        if (gaPrice === null) { valid = false; return; }
                        var ticketId = String(gaTicket.id);
                        if (!gaByType[ticketId]) gaByType[ticketId] = {ticket: gaTicket, count: 0, amount: 0};
                        gaByType[ticketId].count++;
                        gaByType[ticketId].amount += Math.round(gaPrice * 100 + 1e-8) / 100;
                        total += Math.round(gaPrice * 100 + 1e-8) / 100;
                    });
                    Object.keys(gaByType).forEach(function (ticketId) {
                        var group = gaByType[ticketId];
                        var gaRow = document.createElement('li');
                        gaRow.className = 'list-group-item px-0 py-1 small';
                        gaRow.textContent = String(item.event_name || 'Event') + ' — General Admission: '
                            + String(group.ticket.name || 'Ticket') + ' x ' + group.count
                            + ' (' + currency + ' ' + group.amount.toFixed(2) + ')';
                        list.appendChild(gaRow);
                    });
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
                var ticket = selectedTicket(item, seatId);
                var price = ticketTypeSeatPrice(ticket, seat ? getSeatType(seat) : '');
                if (!seat || seat.seat_status !== 'Available' || price === null) { valid = false; return; }
                total += Math.round(price * 100 + 1e-8) / 100;
                var row = document.createElement('li');
                row.className = 'list-group-item px-0 py-1 small';
                row.textContent = String(item.event_name || 'Event') + ' — ' + String(seat.name || seat.id)
                    + ' — ' + String(ticket.name || 'Ticket') + ' (' + currency + ' ' + (Math.round(price * 100 + 1e-8) / 100).toFixed(2) + ')';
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
</script>
