<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

defined('ABSPATH') || exit;

use Alliance\CrmEvent\Compat\ComponentHelper;
use Alliance\CrmEvent\Compat\HTMLHelper;
use Alliance\CrmEvent\Compat\Route;
use Alliance\CrmEvent\Compat\Text;

$crmeventParams = ComponentHelper::getParams('com_crmevent');
$crmeventPaymentGateway = strtolower(trim((string) $crmeventParams->get('payment_gateway', 'none')));
$crmeventStripePubKey = trim((string) $crmeventParams->get('stripe_publishable_key', ''));
$crmeventCurrency = (string) $crmeventParams->get('currency', 'USD');
$crmeventMapData = $this->mapData ?? array();
$crmeventEvent = $crmeventMapData['event'] ?? array();
$crmeventSeats = $crmeventMapData['seats'] ?? array();
$crmeventTicketTypes = $crmeventMapData['ticket_types'] ?? array();
$crmeventSource = $this->sourceTicket ?? array();
$crmeventEventId = (string) ($crmeventEvent['id'] ?? '');
$crmeventEventName = (string) ($crmeventEvent['name'] ?? '');
$crmeventOldPrice = (float) ($crmeventSource['price'] ?? 0);
?>
<div class="com-crmevent-exchange container my-4">
    <h1 class="h3 mb-4"><?php echo esc_html(Text::_('COM_CRMEVENT_EXCHANGE_TITLE')); ?></h1>

    <?php if (!$this->isLoggedIn) : ?>
        <div class="alert alert-info"><?php echo esc_html(Text::_('COM_CRMEVENT_LOGIN_EXCHANGE')); ?></div>
    <?php elseif (empty($crmeventSource)) : ?>
        <a class="btn btn-outline-secondary" href="<?php echo esc_url(Route::_('index.php?option=com_crmevent&view=tickets')); ?>"><?php echo esc_html(Text::_('COM_CRMEVENT_BACK_MY_TICKETS')); ?></a>
    <?php else : ?>
        <div class="card mb-4">
            <div class="card-body">
                <h2 class="h5"><?php echo esc_html(Text::_('COM_CRMEVENT_CURRENT_TICKET')); ?></h2>
                <div><?php echo esc_html((string) ($crmeventSource['event_name'] ?? '')); ?></div>
                <div class="text-muted">
                    <?php echo esc_html((string) ($crmeventSource['seat_name'] ?? '')); ?>
                    · <?php echo esc_html($crmeventCurrency . ' ' . number_format($crmeventOldPrice, 2)); ?>
                </div>
            </div>
        </div>

        <form method="get" action="<?php echo esc_url(Route::_('index.php')); ?>" class="card mb-4">
            <div class="card-body">
                <input type="hidden" name="option" value="com_crmevent">
                <input type="hidden" name="view" value="exchange">
                <input type="hidden" name="registration_id" value="<?php echo esc_attr((string) $crmeventSource['registration_id']); ?>">
                <input type="hidden" name="seat_id" value="<?php echo esc_attr((string) $crmeventSource['seat_id']); ?>">
                <label for="crmevent-target-event" class="form-label"><?php echo esc_html(Text::_('COM_CRMEVENT_UPCOMING_EVENT')); ?></label>
                <div class="d-flex gap-2">
                    <select id="crmevent-target-event" name="target_event_id" class="form-select" required>
                        <option value=""><?php echo esc_html(Text::_('COM_CRMEVENT_SELECT_EVENT')); ?></option>
                        <?php foreach ($this->events as $crmeventTargetEvent) : ?>
                            <option value="<?php echo esc_attr((string) $crmeventTargetEvent['id']); ?>"
                                <?php selected((string) $crmeventTargetEvent['id'], $this->targetEventId); ?>>
                                <?php echo esc_html((string) $crmeventTargetEvent['name'] . ' — ' . (string) ($crmeventTargetEvent['date_start'] ?? '')); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn btn-outline-primary" type="submit"><?php echo esc_html(Text::_('COM_CRMEVENT_LOAD_SEATS')); ?></button>
                </div>
            </div>
        </form>

        <?php if ($crmeventEventId !== '') : ?>
            <?php
            $crmeventAvailableSeats = array_values(array_filter($crmeventSeats, static function (array $seat): bool {
                return (string) ($seat['seat_status'] ?? '') === 'Available';
            }));
            ?>
            <?php if (empty($crmeventAvailableSeats) || empty($crmeventTicketTypes)) : ?>
                <div class="alert alert-info"><?php echo esc_html(Text::_('COM_CRMEVENT_NO_AVAILABLE_SEATS')); ?></div>
            <?php else : ?>
                <form id="crmevent-exchange-form" action="<?php echo esc_url(Route::_('index.php?option=com_crmevent&task=ticket.exchange')); ?>" method="post" class="card">
                    <div class="card-body">
                        <h2 class="h5"><?php echo esc_html($crmeventEventName); ?></h2>
                        <input type="hidden" name="registration_id" value="<?php echo esc_attr((string) $crmeventSource['registration_id']); ?>">
                        <input type="hidden" name="source_seat_id" value="<?php echo esc_attr((string) $crmeventSource['seat_id']); ?>">
                        <input type="hidden" name="target_event_id" value="<?php echo esc_attr($crmeventEventId); ?>">
                        <input type="hidden" name="payment_method_token" id="crmevent-payment-token" value="">

                        <div class="mb-3">
                            <label for="crmevent-target-seat" class="form-label"><?php echo esc_html(Text::_('COM_CRMEVENT_REPLACEMENT_SEAT')); ?></label>
                            <select id="crmevent-target-seat" name="target_seat_id" class="form-select" required>
                                <?php foreach ($crmeventAvailableSeats as $crmeventSeat) : ?>
                                    <?php $crmeventSeatType = trim((string) ($crmeventSeat['seat_type'] ?? '')) ?: 'Standard'; ?>
                                    <option value="<?php echo esc_attr((string) $crmeventSeat['id']); ?>"
                                            data-seat-type="<?php echo esc_attr($crmeventSeatType); ?>">
                                        <?php echo esc_html((string) ($crmeventSeat['name'] ?? $crmeventSeat['id']) . ' — ' . $crmeventSeatType); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label for="crmevent-target-ticket-type" class="form-label"><?php echo esc_html(Text::_('COM_CRMEVENT_TICKET_TYPE')); ?></label>
                            <select id="crmevent-target-ticket-type" name="target_ticket_type_id" class="form-select" required>
                                <?php foreach ($crmeventTicketTypes as $crmeventTicketType) : ?>
                                    <?php $crmeventSeatType = trim((string) ($crmeventTicketType['seat_type'] ?? '')) ?: 'Standard'; ?>
                                    <option value="<?php echo esc_attr((string) $crmeventTicketType['id']); ?>"
                                            data-seat-type="<?php echo esc_attr($crmeventSeatType); ?>"
                                            data-price="<?php echo esc_attr((string) ($crmeventTicketType['price'] ?? 0)); ?>">
                                        <?php echo esc_html((string) $crmeventTicketType['name'] . ' — ' . $crmeventSeatType . ' — ' . $crmeventCurrency . ' ' . number_format((float) ($crmeventTicketType['price'] ?? 0), 2)); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="border-top pt-3 mb-3">
                            <div><strong><?php echo esc_html(Text::_('COM_CRMEVENT_ADDITIONAL_PAYMENT')); ?></strong> <span id="crmevent-exchange-due"></span></div>
                            <div id="crmevent-exchange-donation" class="text-muted small"></div>
                            <div class="small text-muted"><?php echo esc_html(Text::_('COM_CRMEVENT_ORIGINAL_VALUE_APPLIED')); ?></div>
                        </div>

                        <?php if ($crmeventPaymentGateway === 'none') : ?>
                            <div class="alert alert-warning"><?php echo esc_html(Text::_('COM_CRMEVENT_GATEWAY_NOT_CONFIGURED')); ?></div>
                        <?php elseif ($crmeventPaymentGateway === 'stripe' && $crmeventStripePubKey === '') : ?>
                            <div class="alert alert-warning"><?php echo esc_html(Text::_('COM_CRMEVENT_STRIPE_NOT_CONFIGURED')); ?></div>
                        <?php endif; ?>

                        <?php if ($crmeventPaymentGateway === 'stripe' && $crmeventStripePubKey !== '') : ?>
                            <div id="crmevent-payment-section" class="mb-3" style="display:none;">
                                <label for="crmevent-card-element" class="form-label"><?php echo esc_html(Text::_('COM_CRMEVENT_CREDIT_CARD_DIFFERENCE')); ?></label>
                                <div id="crmevent-card-element" class="form-control py-2"></div>
                                <div id="crmevent-card-errors" class="text-danger small mt-1" role="alert"></div>
                            </div>
                        <?php endif; ?>

                        <button type="submit" class="btn btn-primary" id="crmevent-exchange-submit"><?php echo esc_html(Text::_('COM_CRMEVENT_CONFIRM_EXCHANGE')); ?></button>
                        <?php echo HTMLHelper::_('form.token'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTMLHelper returns WordPress-generated nonce field markup. ?>
                    </div>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php if ($crmeventEventId !== '' && $crmeventPaymentGateway === 'stripe' && $crmeventStripePubKey !== '') : ?>
    <?php wp_enqueue_script('crmevent-stripe'); ?>
<?php endif; ?>

<?php if ($crmeventEventId !== '') : ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    'use strict';
    var seatSelect = document.getElementById('crmevent-target-seat');
    var typeSelect = document.getElementById('crmevent-target-ticket-type');
    var dueEl = document.getElementById('crmevent-exchange-due');
    var donationEl = document.getElementById('crmevent-exchange-donation');
    var paymentSection = document.getElementById('crmevent-payment-section');
    var form = document.getElementById('crmevent-exchange-form');
    var oldPrice = <?php echo wp_json_encode($crmeventOldPrice); ?>;
    var currency = <?php echo wp_json_encode($crmeventCurrency); ?>;
    var gateway = <?php echo wp_json_encode($crmeventPaymentGateway); ?>;
    var stripeKey = <?php echo wp_json_encode($crmeventStripePubKey); ?>;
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

    function updateOptions() {
        var seatType = seatSelect.options[seatSelect.selectedIndex].getAttribute('data-seat-type');
        var firstAvailable = null;
        Array.prototype.forEach.call(typeSelect.options, function (option) {
            var matches = option.getAttribute('data-seat-type') === seatType;
            option.hidden = !matches;
            option.disabled = !matches;
            if (matches && !firstAvailable) {
                firstAvailable = option;
            }
        });
        if (firstAvailable) {
            firstAvailable.selected = true;
        }
        updatePrice();
    }

    function updatePrice() {
        var selected = typeSelect.options[typeSelect.selectedIndex];
        var newPrice = selected ? parseFloat(selected.getAttribute('data-price') || '0') : 0;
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
        if (gateway !== 'stripe' || !stripe || !cardElement) {
            return;
        }
        var selected = typeSelect.options[typeSelect.selectedIndex];
        var due = Math.max(0, parseFloat(selected.getAttribute('data-price') || '0') - oldPrice);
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
