<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Language\Text;

$params = ComponentHelper::getParams('com_crmevent');
$paymentGateway = strtolower(trim((string) $params->get('payment_gateway', 'none')));
$stripePubKey = trim((string) $params->get('stripe_publishable_key', ''));
$currency = (string) $params->get('currency', 'USD');
$mapData = $this->mapData ?? array();
$event = $mapData['event'] ?? array();
$seats = $mapData['seats'] ?? array();
$ticketTypes = $mapData['ticket_types'] ?? array();
$source = $this->sourceTicket ?? array();
$eventId = (string) ($event['id'] ?? '');
$eventName = (string) ($event['name'] ?? '');
$oldPrice = (float) ($source['price'] ?? 0);
?>
<div class="com-crmevent-exchange container my-4">
    <h1 class="h3 mb-4"><?php echo Text::_('COM_CRMEVENT_EXCHANGE_TITLE'); ?></h1>

    <?php if (!$this->isLoggedIn) : ?>
        <div class="alert alert-info"><?php echo Text::_('COM_CRMEVENT_LOGIN_EXCHANGE'); ?></div>
    <?php elseif (empty($source)) : ?>
        <a class="btn btn-outline-secondary" href="<?php echo Route::_('index.php?option=com_crmevent&view=tickets'); ?>"><?php echo Text::_('COM_CRMEVENT_BACK_MY_TICKETS'); ?></a>
    <?php else : ?>
        <div class="card mb-4">
            <div class="card-body">
                <h2 class="h5"><?php echo Text::_('COM_CRMEVENT_CURRENT_TICKET'); ?></h2>
                <div><?php echo htmlspecialchars((string) ($source['event_name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
                <?php if (!empty($source['event_date'])) : ?><div><?php echo htmlspecialchars((string) $source['event_date'], ENT_QUOTES, 'UTF-8'); ?><?php echo !empty($source['timeslot_start']) ? ' UTC' : ''; ?></div><?php endif; ?>
                <div class="text-muted">
                    <?php echo htmlspecialchars((string) ($source['seat_name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                    · <?php echo htmlspecialchars($currency . ' ' . number_format($oldPrice, 2), ENT_QUOTES, 'UTF-8'); ?>
                </div>
            </div>
        </div>

        <form method="get" action="<?php echo Route::_('index.php'); ?>" class="card mb-4">
            <div class="card-body">
                <input type="hidden" name="option" value="com_crmevent">
                <input type="hidden" name="view" value="exchange">
                <input type="hidden" name="registration_id" value="<?php echo htmlspecialchars((string) $source['registration_id'], ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="seat_id" value="<?php echo htmlspecialchars((string) $source['seat_id'], ENT_QUOTES, 'UTF-8'); ?>">
                <label for="crmevent-target-event" class="form-label"><?php echo Text::_('COM_CRMEVENT_UPCOMING_EVENT'); ?></label>
                <div class="d-flex gap-2">
                    <select id="crmevent-target-event" name="target_event_id" class="form-select" required>
                        <option value=""><?php echo Text::_('COM_CRMEVENT_SELECT_EVENT'); ?></option>
                        <?php foreach ($this->events as $targetEvent) : ?>
                            <option value="<?php echo htmlspecialchars((string) $targetEvent['id'], ENT_QUOTES, 'UTF-8'); ?>"
                                <?php echo (string) $targetEvent['id'] === $this->targetEventId ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars((string) $targetEvent['name'] . ' — ' . (string) ($targetEvent['date_start'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn btn-outline-primary" type="submit"><?php echo Text::_('COM_CRMEVENT_LOAD_SEATS'); ?></button>
                </div>
            </div>
        </form>

        <?php if ($eventId !== '') : ?>
            <?php
            if (trim((string) ($event['venue_id_c'] ?? '')) === '' || empty($seats)) {
                $seats = array(array('id' => 'GA-1', 'name' => 'General Admission', 'seat_status' => 'Available', 'seat_type' => 'Standard'));
            }
            $availableSeats = array_values(array_filter($seats, static function (array $seat): bool {
                return (string) ($seat['seat_status'] ?? '') === 'Available';
            }));
            ?>
            <?php if (empty($availableSeats) || empty($ticketTypes)) : ?>
                <div class="alert alert-info"><?php echo Text::_('COM_CRMEVENT_NO_AVAILABLE_SEATS'); ?></div>
            <?php else : ?>
                <form id="crmevent-exchange-form" action="<?php echo Route::_('index.php?option=com_crmevent&task=ticket.exchange'); ?>" method="post" class="card">
                    <div class="card-body">
                        <h2 class="h5"><?php echo htmlspecialchars($eventName, ENT_QUOTES, 'UTF-8'); ?></h2>
                        <input type="hidden" name="registration_id" value="<?php echo htmlspecialchars((string) $source['registration_id'], ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="source_seat_id" value="<?php echo htmlspecialchars((string) $source['seat_id'], ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="target_event_id" value="<?php echo htmlspecialchars($eventId, ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="payment_method_token" id="crmevent-payment-token" value="">
                        <?php if (!empty($event['timeslot_enabled_c'])) : ?>
                            <label for="crmevent-target-timeslot" class="form-label">Replacement time slot</label>
                            <select id="crmevent-target-timeslot" name="target_timeslot_start" class="form-select mb-3" required>
                                <option value="">Select a time slot</option>
                                <?php foreach (($mapData['timeslots'] ?? array()) as $slot) : ?>
                                    <?php if ((strtotime((string) ($slot['start'] ?? '') . ' UTC') ?: 0) <= time()) { continue; } ?>
                                    <option value="<?php echo htmlspecialchars((string) ($slot['start'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" <?php echo (int) ($slot['remaining'] ?? 0) <= 0 ? 'disabled' : ''; ?>><?php echo htmlspecialchars((string) ($slot['label'] ?? $slot['start'] ?? ''), ENT_QUOTES, 'UTF-8'); ?> (<?php echo (int) ($slot['remaining'] ?? 0); ?> available)</option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>

                        <div class="mb-3">
                            <label for="crmevent-target-seat" class="form-label"><?php echo Text::_('COM_CRMEVENT_REPLACEMENT_SEAT'); ?></label>
                            <select id="crmevent-target-seat" name="target_seat_id" class="form-select" required>
                                <?php foreach ($availableSeats as $seat) : ?>
                                    <?php $seatType = trim((string) ($seat['seat_type'] ?? '')) ?: 'Standard'; ?>
                                    <option value="<?php echo htmlspecialchars((string) $seat['id'], ENT_QUOTES, 'UTF-8'); ?>"
                                            data-seat-type="<?php echo htmlspecialchars($seatType, ENT_QUOTES, 'UTF-8'); ?>">
                                        <?php echo htmlspecialchars((string) ($seat['name'] ?? $seat['id']) . ' — ' . $seatType, ENT_QUOTES, 'UTF-8'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label for="crmevent-target-ticket-type" class="form-label"><?php echo Text::_('COM_CRMEVENT_TICKET_TYPE'); ?></label>
                            <select id="crmevent-target-ticket-type" name="target_ticket_type_id" class="form-select" required>
                                <?php foreach ($ticketTypes as $ticketType) : ?>
                                    <?php
                                    $seatType = trim((string) ($ticketType['seat_type'] ?? '')) ?: 'Standard';
                                    $priceMapAttribute = '';
                                    if (array_key_exists('seat_type_prices', $ticketType)) {
                                        $seatTypePrices = $ticketType['seat_type_prices'];
                                        if (is_string($seatTypePrices)) {
                                            $priceMapJson = $seatTypePrices;
                                        } elseif (is_array($seatTypePrices)) {
                                            $priceMapJson = json_encode((object) $seatTypePrices);
                                        } elseif (is_object($seatTypePrices)) {
                                            $priceMapJson = json_encode($seatTypePrices);
                                        } else {
                                            $priceMapJson = json_encode($seatTypePrices);
                                        }
                                        $priceMapAttribute = ' data-seat-type-prices="' . htmlspecialchars((string) $priceMapJson, ENT_QUOTES, 'UTF-8') . '"';
                                    }
                                    $ticketTypeName = (string) ($ticketType['name'] ?? 'Ticket');
                                    ?>
                                    <option value="<?php echo htmlspecialchars((string) ($ticketType['id'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                                            data-name="<?php echo htmlspecialchars($ticketTypeName, ENT_QUOTES, 'UTF-8'); ?>"
                                            data-seat-type="<?php echo htmlspecialchars($seatType, ENT_QUOTES, 'UTF-8'); ?>"
                                            data-price="<?php echo htmlspecialchars((string) ($ticketType['price'] ?? 0), ENT_QUOTES, 'UTF-8'); ?>"<?php echo $priceMapAttribute; ?>>
                                        <?php echo htmlspecialchars($ticketTypeName, ENT_QUOTES, 'UTF-8'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="border-top pt-3 mb-3">
                            <div><strong><?php echo Text::_('COM_CRMEVENT_ADDITIONAL_PAYMENT'); ?></strong> <span id="crmevent-exchange-due"></span></div>
                            <div id="crmevent-exchange-donation" class="text-muted small"></div>
                            <div class="small text-muted"><?php echo Text::_('COM_CRMEVENT_ORIGINAL_VALUE_APPLIED'); ?></div>
                        </div>

                        <?php if ($paymentGateway === 'none') : ?>
                            <div class="alert alert-warning"><?php echo Text::_('COM_CRMEVENT_GATEWAY_NOT_CONFIGURED'); ?></div>
                        <?php elseif ($paymentGateway === 'stripe' && $stripePubKey === '') : ?>
                            <div class="alert alert-warning"><?php echo Text::_('COM_CRMEVENT_STRIPE_NOT_CONFIGURED'); ?></div>
                        <?php endif; ?>

                        <?php if ($paymentGateway === 'stripe' && $stripePubKey !== '') : ?>
                            <div id="crmevent-payment-section" class="mb-3" style="display:none;">
                                <label for="crmevent-card-element" class="form-label"><?php echo Text::_('COM_CRMEVENT_CREDIT_CARD_DIFFERENCE'); ?></label>
                                <div id="crmevent-card-element" class="form-control py-2"></div>
                                <div id="crmevent-card-errors" class="text-danger small mt-1" role="alert"></div>
                            </div>
                        <?php endif; ?>

                        <button type="submit" class="btn btn-primary" id="crmevent-exchange-submit"><?php echo Text::_('COM_CRMEVENT_CONFIRM_EXCHANGE'); ?></button>
                        <?php echo HTMLHelper::_('form.token'); ?>
                    </div>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php if ($paymentGateway === 'stripe' && $stripePubKey !== '' && $eventId !== '') : ?>
    <script src="https://js.stripe.com/v3/"></script>
<?php endif; ?>

<?php if ($eventId !== '') : ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    'use strict';
    var seatSelect = document.getElementById('crmevent-target-seat');
    var typeSelect = document.getElementById('crmevent-target-ticket-type');
    var dueEl = document.getElementById('crmevent-exchange-due');
    var donationEl = document.getElementById('crmevent-exchange-donation');
    var paymentSection = document.getElementById('crmevent-payment-section');
    var form = document.getElementById('crmevent-exchange-form');
    var oldPrice = <?php echo json_encode($oldPrice); ?>;
    var currency = <?php echo json_encode($currency); ?>;
    var gateway = <?php echo json_encode($paymentGateway); ?>;
    var stripeKey = <?php echo json_encode($stripePubKey); ?>;
    var stripe = null;
    var cardElement = null;

    if (!seatSelect || !typeSelect || !form) {
        return;
    }

    if (gateway === 'stripe' && stripeKey && typeof Stripe !== 'undefined') {
        stripe = Stripe(stripeKey);
        cardElement = stripe.elements().create('card');
        cardElement.mount('#crmevent-card-element');
        cardElement.on('change', function (event) {
            var errorEl = document.getElementById('crmevent-card-errors');
            if (errorEl) {
                errorEl.textContent = event.error ? event.error.message : '';
            }
        });
    }

    function getTicketPrice(option, seatType) {
        if (!option) return null;
        var mapAttribute = option.getAttribute('data-seat-type-prices');
        if (mapAttribute !== null && mapAttribute.trim() !== '') {
            var priceMap;
            try { priceMap = JSON.parse(mapAttribute); } catch (error) { return null; }
            if (!priceMap || typeof priceMap !== 'object' || Array.isArray(priceMap)) return null;
            var keys = Object.keys(priceMap);
            if (!keys.length || !keys.every(function (key) {
                var price = priceMap[key];
                return (typeof price === 'number' || (typeof price === 'string' && price.trim() !== ''))
                    && isFinite(Number(price)) && Number(price) >= 0;
            }) || !Object.prototype.hasOwnProperty.call(priceMap, seatType)) return null;
            return Number(priceMap[seatType]);
        }
        var legacySeatType = option.getAttribute('data-seat-type') || 'Standard';
        var legacyPrice = Number(option.getAttribute('data-price'));
        return legacySeatType === seatType && isFinite(legacyPrice) && legacyPrice >= 0 ? legacyPrice : null;
    }

    function updateOptions() {
        var seatType = seatSelect.options[seatSelect.selectedIndex].getAttribute('data-seat-type');
        var firstAvailable = null;
        Array.prototype.forEach.call(typeSelect.options, function (option) {
            var price = getTicketPrice(option, seatType);
            var matches = price !== null;
            option.hidden = !matches;
            option.disabled = !matches;
            if (matches && !firstAvailable) {
                firstAvailable = option;
            }
            var name = option.getAttribute('data-name') || option.textContent;
            option.textContent = matches
                ? name + ' — ' + seatType + ' — ' + currency + ' ' + price.toFixed(2)
                : name;
        });
        if (firstAvailable) {
            firstAvailable.selected = true;
        } else {
            typeSelect.selectedIndex = -1;
        }
        updatePrice();
    }

    function updatePrice() {
        var selected = typeSelect.options[typeSelect.selectedIndex];
        var seatOption = seatSelect.options[seatSelect.selectedIndex];
        var newPrice = selected && seatOption
            ? getTicketPrice(selected, seatOption.getAttribute('data-seat-type'))
            : null;
        var submitButton = document.getElementById('crmevent-exchange-submit');
        if (submitButton) submitButton.disabled = newPrice === null;
        if (newPrice === null) {
            if (dueEl) dueEl.textContent = '—';
            if (donationEl) donationEl.textContent = 'No compatible ticket type is available for this seat.';
            if (paymentSection) paymentSection.style.display = 'none';
            return;
        }
        var due = Math.max(0, newPrice - oldPrice);
        var donation = Math.max(0, oldPrice - newPrice);
        if (dueEl) {
            dueEl.textContent = currency + ' ' + due.toFixed(2);
        }
        if (donationEl) {
            donationEl.textContent = donation > 0 ? currency + ' ' + donation.toFixed(2) + ' will be donated.' : '';
        }
        if (paymentSection) {
            paymentSection.style.display = due > 0 && gateway === 'stripe' ? 'block' : 'none';
        }
    }

    seatSelect.addEventListener('change', updateOptions);
    typeSelect.addEventListener('change', updatePrice);
    updateOptions();

    form.addEventListener('submit', async function (event) {
        var selected = typeSelect.options[typeSelect.selectedIndex];
        var seatOption = seatSelect.options[seatSelect.selectedIndex];
        var selectedPrice = selected && seatOption
            ? getTicketPrice(selected, seatOption.getAttribute('data-seat-type'))
            : null;
        if (selectedPrice === null) {
            event.preventDefault();
            return;
        }
        if (gateway !== 'stripe' || !stripe || !cardElement) {
            return;
        }
        var due = Math.max(0, selectedPrice - oldPrice);
        if (due <= 0) {
            return;
        }
        event.preventDefault();
        var submitButton = document.getElementById('crmevent-exchange-submit');
        var errorEl = document.getElementById('crmevent-card-errors');
        if (submitButton) {
            submitButton.disabled = true;
        }
        var result;
        try {
            result = await stripe.createPaymentMethod({type: 'card', card: cardElement});
        } catch (error) {
            if (errorEl) {
                errorEl.textContent = error.message || 'Unable to initialize the card payment.';
            }
            if (submitButton) {
                submitButton.disabled = false;
            }
            return;
        }
        if (result.error) {
            if (errorEl) {
                errorEl.textContent = result.error.message;
            }
            if (submitButton) {
                submitButton.disabled = false;
            }
            return;
        }
        document.getElementById('crmevent-payment-token').value = result.paymentMethod.id;
        form.submit();
    });
});
</script>
<?php endif; ?>
