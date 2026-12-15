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
$isGa = trim((string) ($crmeventEvent['venue_id_c'] ?? '')) === '' || empty($crmeventSeats);
if ($isGa) { $crmeventSeatTypes = array('Standard'); }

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
    'fee_settings' => $crmeventMapData['fee_settings'] ?? [],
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
        <div class="col-lg-8" <?php echo $isGa ? 'style="display:none"' : ''; ?>>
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
                        <?php if ($isGa) : ?>
                            <label for="crmevent-ga-quantity" class="form-label">General admission tickets</label>
                            <input type="number" id="crmevent-ga-quantity" name="ga_quantity" class="form-control mb-3" min="1" max="10000" step="1" value="1" required>
                        <?php endif; ?>
                        <?php if (!empty($crmeventEvent['timeslot_enabled_c'])) : ?>
                            <label for="crmevent-timeslot" class="form-label">Time slot</label>
                            <select id="crmevent-timeslot" name="timeslot_start" class="form-select mb-3" required>
                                <option value="">Select a time slot</option>
                                <?php foreach (($crmeventMapData['timeslots'] ?? array()) as $slot) : ?>
                                    <?php if ((strtotime((string) ($slot['start'] ?? '') . ' UTC') ?: 0) <= time()) { continue; } ?>
                                    <option value="<?php echo esc_attr((string) ($slot['start'] ?? '')); ?>" <?php echo (int) ($slot['remaining'] ?? 0) <= 0 ? 'disabled' : ''; ?>><?php echo esc_html((string) ($slot['label'] ?? $slot['start'] ?? '')); ?> (<?php echo (int) ($slot['remaining'] ?? 0); ?> available)</option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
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
                        <input type="hidden" name="expected_total" id="crmevent-expected-total" value="">

                        <div class="d-flex justify-content-between"><span><?php echo esc_html(Text::_('COM_CRMEVENT_FEES')); ?></span><span id="crmevent-fee">$0.00</span></div>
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

<?php if ($crmeventPaymentGateway === 'stripe' && $crmeventStripePubKey !== '') : ?>
    <?php wp_enqueue_script('crmevent-stripe'); ?>
<?php endif; ?>
<div id="crmevent-map-data" data-config="<?php echo esc_attr(wp_json_encode(array(
    'payload' => $crmeventPayload,
    'gateway' => $crmeventPaymentGateway,
    'publishable_key' => $crmeventStripePubKey,
), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)); ?>" hidden></div>
<?php wp_enqueue_script('crmevent-seatmap'); ?>
