<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

defined('ABSPATH') || exit;

use Alliance\CrmEvent\Compat\ComponentHelper;
use Alliance\CrmEvent\Compat\HTMLHelper;
use Alliance\CrmEvent\Compat\Route;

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
    <h1 class="h3 mb-4"><?php echo esc_html(__('Exchange Ticket', 'crmevent')); ?></h1>

    <?php if (!$this->isLoggedIn) : ?>
        <div class="alert alert-info"><?php echo esc_html(__('Log in to exchange a ticket.', 'crmevent')); ?></div>
    <?php elseif (empty($crmeventSource)) : ?>
        <a class="btn btn-outline-secondary" href="<?php echo esc_url(Route::_('index.php?option=com_crmevent&view=tickets')); ?>"><?php echo esc_html(__('Back to My Tickets', 'crmevent')); ?></a>
    <?php else : ?>
        <div class="card mb-4">
            <div class="card-body">
                <h2 class="h5"><?php echo esc_html(__('Current ticket', 'crmevent')); ?></h2>
                <div><?php echo esc_html((string) ($crmeventSource['event_name'] ?? '')); ?></div>
                <?php if (!empty($crmeventSource['event_date'])) : ?><div><?php echo esc_html((string) $crmeventSource['event_date']); ?><?php echo !empty($crmeventSource['timeslot_start']) ? ' UTC' : ''; ?></div><?php endif; ?>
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
                <label for="crmevent-target-event" class="form-label"><?php echo esc_html(__('Exchange to upcoming event', 'crmevent')); ?></label>
                <div class="d-flex gap-2">
                    <select id="crmevent-target-event" name="target_event_id" class="form-select" required>
                        <option value=""><?php echo esc_html(__('Select an event', 'crmevent')); ?></option>
                        <?php foreach ($this->events as $crmeventTargetEvent) : ?>
                            <option value="<?php echo esc_attr((string) $crmeventTargetEvent['id']); ?>"
                                <?php selected((string) $crmeventTargetEvent['id'], $this->targetEventId); ?>>
                                <?php echo esc_html((string) $crmeventTargetEvent['name'] . ' — ' . (string) ($crmeventTargetEvent['date_start'] ?? '')); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn btn-outline-primary" type="submit"><?php echo esc_html(__('Load seats', 'crmevent')); ?></button>
                </div>
            </div>
        </form>

        <?php if ($crmeventEventId !== '') : ?>
            <?php
            if (trim((string) ($crmeventEvent['venue_id_c'] ?? '')) === '' || empty($crmeventSeats)) {
                $crmeventSeats = array(array('id' => 'GA-1', 'name' => 'General Admission', 'seat_status' => 'Available', 'seat_type' => 'Standard'));
            }
            $crmeventAvailableSeats = array_values(array_filter($crmeventSeats, static function (array $seat): bool {
                return (string) ($seat['seat_status'] ?? '') === 'Available';
            }));
            ?>
            <?php if (empty($crmeventAvailableSeats) || empty($crmeventTicketTypes)) : ?>
                <div class="alert alert-info"><?php echo esc_html(__('This event currently has no available seats or active ticket types.', 'crmevent')); ?></div>
            <?php else : ?>
                <form id="crmevent-exchange-form" action="<?php echo esc_url(Route::_('index.php?option=com_crmevent&task=ticket.exchange')); ?>" method="post" class="card">
                    <div class="card-body">
                        <h2 class="h5"><?php echo esc_html($crmeventEventName); ?></h2>
                        <input type="hidden" name="registration_id" value="<?php echo esc_attr((string) $crmeventSource['registration_id']); ?>">
                        <input type="hidden" name="source_seat_id" value="<?php echo esc_attr((string) $crmeventSource['seat_id']); ?>">
                        <input type="hidden" name="target_event_id" value="<?php echo esc_attr($crmeventEventId); ?>">
                        <input type="hidden" name="payment_method_token" id="crmevent-payment-token" value="">
                        <?php if (!empty($crmeventEvent['timeslot_enabled_c'])) : ?>
                            <label for="crmevent-target-timeslot" class="form-label">Replacement time slot</label>
                            <select id="crmevent-target-timeslot" name="target_timeslot_start" class="form-select mb-3" required>
                                <option value="">Select a time slot</option>
                                <?php foreach (($crmeventMapData['timeslots'] ?? array()) as $slot) : ?>
                                    <?php if ((strtotime((string) ($slot['start'] ?? '') . ' UTC') ?: 0) <= time()) { continue; } ?>
                                    <option value="<?php echo esc_attr((string) ($slot['start'] ?? '')); ?>" <?php echo (int) ($slot['remaining'] ?? 0) <= 0 ? 'disabled' : ''; ?>><?php echo esc_html((string) ($slot['label'] ?? $slot['start'] ?? '')); ?> (<?php echo (int) ($slot['remaining'] ?? 0); ?> available)</option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>

                        <div class="mb-3">
                            <label for="crmevent-target-seat" class="form-label"><?php echo esc_html(__('Available replacement seat', 'crmevent')); ?></label>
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
                            <label for="crmevent-target-ticket-type" class="form-label"><?php echo esc_html(__('Ticket type', 'crmevent')); ?></label>
                            <select id="crmevent-target-ticket-type" name="target_ticket_type_id" class="form-select" required>
                                <?php foreach ($crmeventTicketTypes as $crmeventTicketType) : ?>
                                    <?php
                                    $crmeventSeatType = trim((string) ($crmeventTicketType['seat_type'] ?? '')) ?: 'Standard';
                                    $crmeventPrices = $crmeventTicketType['seat_type_prices'] ?? null;
                                    if ($crmeventPrices === null || $crmeventPrices === '') {
                                        $crmeventPrices = array($crmeventSeatType => $crmeventTicketType['price'] ?? 0);
                                    }
                                    if (!is_array($crmeventPrices)) { $crmeventPrices = array(); }
                                    ?>
                                    <option value="<?php echo esc_attr((string) $crmeventTicketType['id']); ?>"
                                            data-prices="<?php echo esc_attr(wp_json_encode($crmeventPrices)); ?>">
                                        <?php echo esc_html((string) $crmeventTicketType['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="border-top pt-3 mb-3">
                            <div><strong><?php echo esc_html(__('Additional payment:', 'crmevent')); ?></strong> <span id="crmevent-exchange-due"></span></div>
                            <div id="crmevent-exchange-donation" class="text-muted small"></div>
                            <div class="small text-muted"><?php echo esc_html(__('The original ticket value is applied. Any lower-priced difference is donated; no refunds are issued.', 'crmevent')); ?></div>
                        </div>

                        <?php if ($crmeventPaymentGateway === 'none') : ?>
                            <div class="alert alert-warning"><?php echo esc_html(__('A payment gateway is not configured. Exchanges that require an additional payment cannot be completed.', 'crmevent')); ?></div>
                        <?php elseif ($crmeventPaymentGateway === 'stripe' && $crmeventStripePubKey === '') : ?>
                            <div class="alert alert-warning"><?php echo esc_html(__('Stripe is selected, but its publishable key is not configured. Exchanges requiring payment cannot be completed.', 'crmevent')); ?></div>
                        <?php endif; ?>

                        <?php if ($crmeventPaymentGateway === 'stripe' && $crmeventStripePubKey !== '') : ?>
                            <div id="crmevent-payment-section" class="mb-3" style="display:none;">
                                <label for="crmevent-card-element" class="form-label"><?php echo esc_html(__('Credit card for price difference', 'crmevent')); ?></label>
                                <div id="crmevent-card-element" class="form-control py-2"></div>
                                <div id="crmevent-card-errors" class="text-danger small mt-1" role="alert"></div>
                            </div>
                        <?php endif; ?>

                        <button type="submit" class="btn btn-primary" id="crmevent-exchange-submit"><?php echo esc_html(__('Confirm exchange', 'crmevent')); ?></button>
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

<div id="crmevent-exchange-data" data-config="<?php echo esc_attr(wp_json_encode(array(
    'old_price' => $crmeventOldPrice,
    'currency' => $crmeventCurrency,
    'gateway' => $crmeventPaymentGateway,
    'publishable_key' => $crmeventStripePubKey,
), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)); ?>" hidden></div>
<?php wp_enqueue_script('crmevent-exchange'); ?><?php endif; ?>
