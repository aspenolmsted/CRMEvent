<?php
/**
 * @package     Joomla.Site
 * @subpackage  com_crmevent
 */

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Router\Route;

/** @var \Joomla\Component\Crmevent\Site\View\Seatmap\HtmlView $this */

$mapData = $this->mapData ?? [
    'event'        => [],
    'venue_name'   => '',
    'layout'       => ['items' => []],
    'seats'        => [],
    'ticket_types' => [],
];

$eventData  = is_array($mapData['event'] ?? null) ? $mapData['event'] : (array) ($this->event ?? []);
$eventId    = (string) ($eventData['id'] ?? Factory::getApplication()->input->getString('event_id', ''));
$eventTitle = htmlspecialchars((string) ($eventData['name'] ?? 'Event Seat Map'), ENT_QUOTES, 'UTF-8');
$venueName  = htmlspecialchars((string) ($mapData['venue_name'] ?? ''), ENT_QUOTES, 'UTF-8');
$actionUrl  = Route::_('index.php?option=com_crmevent&task=seatmap.reserve&event_id=' . urlencode($eventId));

$mapJson = json_encode($mapData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
if ($mapJson === false) {
    $mapJson = '{"layout":{"items":[]},"seats":[],"ticket_types":[]}';
}

$js = <<<'JS'
document.addEventListener('DOMContentLoaded', function() {
    'use strict';

    var dataEl = document.getElementById('crmevent-map-data');
    var svg = document.getElementById('crmevent-seatmap-svg');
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

    var layoutItems = (mapData.layout && Array.isArray(mapData.layout.items)) ? mapData.layout.items : [];
    var seats = Array.isArray(mapData.seats) ? mapData.seats : [];
    var ticketTypes = Array.isArray(mapData.ticket_types) ? mapData.ticket_types : [];
    var defaultPrice = (ticketTypes.length > 0 && ticketTypes[0].price !== undefined)
        ? Number(ticketTypes[0].price)
        : 0;
    var defaultTicketTypeId = (ticketTypes.length > 0 && ticketTypes[0].id)
        ? String(ticketTypes[0].id)
        : '';

    var selectedIds = new Set();
    var seatById = new Map();
    seats.forEach(function(s) {
        seatById.set(String(s.id), s);
    });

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

    var bounds = { minX: Infinity, minY: Infinity, maxX: -Infinity, maxY: -Infinity };
    function expandBounds(x, y, w, h) {
        if (x < bounds.minX) bounds.minX = x;
        if (y < bounds.minY) bounds.minY = y;
        if (x + w > bounds.maxX) bounds.maxX = x + w;
        if (y + h > bounds.maxY) bounds.maxY = y + h;
    }

    // 1. Render stage and non-grid layout items
    layoutItems.forEach(function(item) {
        if (item.type === 'grid') {
            return;
        }

        var cx = Number(item.x !== undefined ? item.x : (item.pos_x || 0));
        var cy = Number(item.y !== undefined ? item.y : (item.pos_y || 0));
        var w = Number(item.width || item.w || (item.type === 'stage' ? 260 : 120));
        var h = Number(item.height || item.h || 40);
        var fill = item.color || item.fill || '#e2e8f0';
        var label = item.label || item.name || item.text || '';

        var rx = (item.type === 'stage') ? (cx - w / 2) : cx;
        var ry = cy;

        expandBounds(rx, ry, w, h);

        var rect = createSvgEl('rect', {
            x: rx,
            y: ry,
            width: w,
            height: h,
            rx: 6,
            fill: fill,
            stroke: '#94a3b8',
            'stroke-width': 1
        });
        svg.appendChild(rect);

        if (label) {
            var txt = createSvgEl('text', {
                x: rx + w / 2,
                y: ry + h / 2 + 4,
                'text-anchor': 'middle',
                fill: '#1e293b',
                'font-size': 12,
                'font-weight': '600'
            });
            txt.textContent = label;
            svg.appendChild(txt);
        }
    });

    // 2. Render interactive seats
    var seatRadius = 12;
    seats.forEach(function(seat) {
        var cx = Number(seat.pos_x !== undefined ? seat.pos_x : (seat.x || 0));
        var cy = Number(seat.pos_y !== undefined ? seat.pos_y : (seat.y || 0));
        expandBounds(cx - seatRadius, cy - seatRadius, seatRadius * 2, seatRadius * 2);

        var idKey = String(seat.id);
        var isAvailable = (seat.seat_status === 'Available');
        var priceNum = (seat.price !== undefined) ? Number(seat.price) : defaultPrice;

        var group = createSvgEl('g', {
            style: isAvailable ? 'cursor: pointer;' : 'cursor: not-allowed; opacity: 0.72;'
        });

        var circle = createSvgEl('circle', {
            cx: cx,
            cy: cy,
            r: seatRadius,
            fill: isAvailable ? '#10b981' : '#94a3b8',
            stroke: '#0f172a',
            'stroke-width': 1
        });

        var titleEl = createSvgEl('title');
        titleEl.textContent = seat.name
            + (priceNum > 0 ? ' - $' + priceNum.toFixed(2) : '')
            + ' [' + seat.seat_status + ']';

        var labelText = createSvgEl('text', {
            x: cx,
            y: cy + 3.2,
            'text-anchor': 'middle',
            fill: '#ffffff',
            'font-size': 8,
            'font-weight': '700',
            'pointer-events': 'none'
        });
        var rawName = String(seat.name || '');
        var parts = rawName.split(' ');
        labelText.textContent = parts.length > 0 ? parts[parts.length - 1] : rawName;

        group.appendChild(titleEl);
        group.appendChild(circle);
        group.appendChild(labelText);

        if (isAvailable) {
            group.addEventListener('click', function() {
                if (selectedIds.has(idKey)) {
                    selectedIds.delete(idKey);
                    circle.setAttribute('fill', '#10b981');
                } else {
                    selectedIds.add(idKey);
                    circle.setAttribute('fill', '#2563eb');
                }
                refreshSummary();
            });
        }

        svg.appendChild(group);
    });

    // 3. Render section headers above each grid section
    layoutItems.forEach(function(item) {
        if (item.type !== 'grid') {
            return;
        }
        var label = item.label || item.name || '';
        if (!label) {
            return;
        }

        var lx = Number(item.x !== undefined ? item.x : (item.pos_x || 0));
        var ly = Number(item.y !== undefined ? item.y : (item.pos_y || 0)) - 26;

        expandBounds(lx - 60, ly - 14, 120, 20);

        var secTxt = createSvgEl('text', {
            x: lx,
            y: ly,
            'text-anchor': 'middle',
            fill: '#334155',
            'font-size': 12,
            'font-weight': '700',
            'letter-spacing': '0.03em'
        });
        secTxt.textContent = label;
        svg.appendChild(secTxt);
    });

    if (isFinite(bounds.minX) && isFinite(bounds.minY)) {
        var pad = 25;
        var vx = Math.min(0, Math.floor(bounds.minX - pad));
        var vy = Math.min(0, Math.floor(bounds.minY - pad));
        var vw = Math.max(900, Math.ceil(bounds.maxX + pad) - vx);
        var vh = Math.ceil(bounds.maxY + pad) - vy;
        svg.setAttribute('viewBox', vx + ' ' + vy + ' ' + vw + ' ' + vh);
    }

    function refreshSummary() {
        var listEl = document.getElementById('crmevent-selected-list');
        var countEl = document.getElementById('crmevent-selected-count');
        var totalEl = document.getElementById('crmevent-total-price');
        var hiddenEl = document.getElementById('crmevent-hidden-inputs');
        var submitBtn = document.getElementById('crmevent-submit-btn');
        var ticketSelect = document.getElementById('crmevent-ticket-type');

        var activePrice = defaultPrice;
        if (ticketSelect && ticketSelect.selectedOptions && ticketSelect.selectedOptions[0]) {
            activePrice = Number(ticketSelect.selectedOptions[0].dataset.price || defaultPrice);
        }

        listEl.innerHTML = '';
        hiddenEl.innerHTML = '';

        var total = 0;
        var count = 0;

        selectedIds.forEach(function(id) {
            var seat = seatById.get(id);
            if (!seat) {
                return;
            }
            count++;
            var price = (seat.price !== undefined) ? Number(seat.price) : activePrice;
            total += price;

            var li = document.createElement('li');
            li.className = 'list-group-item d-flex justify-content-between align-items-center px-0 py-2';

            var info = document.createElement('span');
            info.textContent = seat.name;

            var priceSpan = document.createElement('span');
            priceSpan.className = 'fw-semibold';
            priceSpan.textContent = '$' + price.toFixed(2);

            li.appendChild(info);
            li.appendChild(priceSpan);
            listEl.appendChild(li);

            var input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'seat_ids[]';
            input.value = id;
            hiddenEl.appendChild(input);
        });

        if (count === 0) {
            var emptyLi = document.createElement('li');
            emptyLi.className = 'list-group-item text-muted small px-0';
            emptyLi.textContent = 'Click available green seats on the map to select them.';
            listEl.appendChild(emptyLi);
        }

        countEl.textContent = String(count);
        totalEl.textContent = '$' + total.toFixed(2);
        submitBtn.disabled = (count === 0);
    }

    var ticketSelectEl = document.getElementById('crmevent-ticket-type');
    if (ticketSelectEl) {
        ticketSelectEl.addEventListener('change', refreshSummary);
    }
});
JS;

Factory::getApplication()->getDocument()->getWebAssetManager()->addInlineScript($js);
?>

<div class="com-crmevent-seatmap container my-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div>
            <h1 class="h3 mb-1"><?php echo $eventTitle; ?></h1>
            <?php if ($venueName !== '') : ?>
                <div class="text-muted small"><?php echo $venueName; ?></div>
            <?php endif; ?>
        </div>

        <div class="crmevent-legend d-flex flex-wrap align-items-center gap-3 small">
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
                <div class="card-body p-2 bg-light rounded">
                    <div id="crmevent-canvas-wrapper" style="width:100%; overflow:auto;">
                        <svg id="crmevent-seatmap-svg"
                             xmlns="http://www.w3.org/2000/svg"
                             viewBox="0 0 900 600"
                             style="width:100%; height:auto; display:block; background:#ffffff; border:1px solid #e2e8f0; border-radius:6px;">
                        </svg>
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
                    <form id="crmevent-seat-form" action="<?php echo $actionUrl; ?>" method="post">
                        <?php if (!empty($mapData['ticket_types'])) : ?>
                            <div class="mb-3">
                                <label for="crmevent-ticket-type" class="form-label small fw-semibold">Ticket Type</label>
                                <select name="ticket_type_id" id="crmevent-ticket-type" class="form-select form-select-sm">
                                    <?php foreach ($mapData['ticket_types'] as $tt) : ?>
                                        <option value="<?php echo htmlspecialchars((string) ($tt['id'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                                                data-price="<?php echo (float) ($tt['price'] ?? 0); ?>">
                                            <?php echo htmlspecialchars((string) ($tt['name'] ?? 'Ticket'), ENT_QUOTES, 'UTF-8'); ?>
                                            ($<?php echo number_format((float) ($tt['price'] ?? 0), 2); ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php endif; ?>

                        <ul id="crmevent-selected-list" class="list-group list-group-flush mb-3">
                            <li class="list-group-item text-muted small px-0" id="crmevent-empty-msg">
                                Click available green seats on the map to select them.
                            </li>
                        </ul>

                        <div id="crmevent-hidden-inputs"></div>

                        <div class="d-flex justify-content-between align-items-center border-top pt-3 mb-3">
                            <span class="fw-semibold">Total</span>
                            <span class="fs-5 fw-bold" id="crmevent-total-price">$0.00</span>
                        </div>

                        <button type="submit"
                                id="crmevent-submit-btn"
                                class="btn btn-primary w-100"
                                disabled>
                            Continue to Checkout
                        </button>

                        <input type="hidden" name="event_id" value="<?php echo htmlspecialchars($eventId, ENT_QUOTES, 'UTF-8'); ?>">
                        <?php echo HTMLHelper::_('form.token'); ?>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script type="application/json" id="crmevent-map-data"><?php echo $mapJson; ?></script>