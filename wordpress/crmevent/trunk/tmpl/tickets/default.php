<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

defined('ABSPATH') || exit;

use Alliance\CrmEvent\Compat\ComponentHelper;
use Alliance\CrmEvent\Compat\HTMLHelper;
use Alliance\CrmEvent\Compat\Route;
use Alliance\CrmEvent\Compat\Uri;

$crmeventCurrency = (string) ComponentHelper::getParams('com_crmevent')->get('currency', 'USD');
?>
<div class="com-crmevent-tickets container my-4">
    <h1 class="h3 mb-4"><?php echo esc_html(__('My Tickets', 'crmevent')); ?></h1>

    <?php if (!$this->isLoggedIn) : ?>
        <div class="alert alert-info">
            <?php echo esc_html(__('Log in to view tickets associated with your account email.', 'crmevent')); ?>
            <a href="<?php echo esc_url(Route::_('index.php?option=com_users&view=login&return=' . base64_encode(Uri::getInstance()->toString()))); ?>">
                <?php echo esc_html(__('Log in', 'crmevent')); ?>
            </a>
        </div>
    <?php elseif (empty($this->registrations)) : ?>
        <div class="alert alert-info">
            <?php echo esc_html(__('No SuiteCRM registrations were found for the account email', 'crmevent')); ?>
            <strong><?php echo esc_html($this->accountEmail); ?></strong>.
            <?php if ($this->matchingContactCount === 0) : ?>
                <?php echo esc_html(__('SuiteCRM returned no Contacts linked to this email address.', 'crmevent')); ?>
            <?php else : ?>
                SuiteCRM returned <?php echo (int) $this->matchingContactCount; ?>
                <?php echo esc_html(__('matching Contact(s), but no registrations linked to those Contacts as attendee or purchaser. Check that the API user can read Registrations and that their contact IDs match.', 'crmevent')); ?>
            <?php endif; ?>
        </div>
    <?php else : ?>
        <div class="d-grid gap-3">
            <?php foreach ($this->registrations as $crmeventRegistration) : ?>
                <?php
                $crmeventEvent = $crmeventRegistration['event'] ?? array();
                $crmeventTicketList = $crmeventRegistration['tickets'] ?? array();
                $crmeventStatus = (string) ($crmeventRegistration['registration_status'] ?? '');
                $crmeventTicketToken = (string) ($crmeventRegistration['checkin_token'] ?? '');
                $crmeventEventStart = strtotime(!empty($crmeventRegistration['timeslot_start']) ? (string) $crmeventRegistration['timeslot_start'] . ' UTC' : (string) ($crmeventEvent['date_start'] ?? ''));
                $crmeventIsFutureEvent = $crmeventEventStart !== false && $crmeventEventStart > time();
                ?>
                <article class="card shadow-sm">
                    <div class="card-body">
                        <div class="d-flex flex-wrap justify-content-between gap-3">
                            <div>
                                <h2 class="h5 mb-1"><?php echo esc_html((string) ($crmeventEvent['name'] ?? $crmeventRegistration['name'] ?? 'Event registration')); ?></h2>
                                <?php if (!empty($crmeventRegistration['timeslot_start']) || !empty($crmeventEvent['date_start'])) : ?>
                                    <p class="text-muted mb-2"><?php echo esc_html((string) (($crmeventRegistration['timeslot_start'] ?? '') ?: $crmeventEvent['date_start'])); ?><?php echo !empty($crmeventRegistration['timeslot_start']) ? ' UTC' : ''; ?></p>
                                <?php endif; ?>
                                <?php if (!empty($crmeventRegistration['package_subscription_id'])) : ?>
                                    <p class="small mb-2">
                                        <a href="<?php echo esc_url(Route::_('index.php?option=com_crmevent&view=package&subscription_id=' . urlencode((string) $crmeventRegistration['package_subscription_id']))); ?>">
                                            <?php echo esc_html(__('View package seating maps', 'crmevent')); ?>
                                        </a>
                                    </p>
                                <?php endif; ?>
                                <p class="mb-2"><strong><?php echo esc_html(__('Status:', 'crmevent')); ?></strong> <?php echo esc_html($crmeventStatus); ?></p>
                                <ul class="mb-0">
                                    <?php foreach ($crmeventTicketList as $crmeventTicket) : ?>
                                        <li class="mb-2">
                                            <?php echo esc_html((string) $crmeventTicket['seat_name']); ?>
                                            <?php if (!empty($crmeventTicket['ticket_type_name'])) : ?>
                                                <span class="text-muted">— <?php echo esc_html((string) $crmeventTicket['ticket_type_name']); ?></span>
                                            <?php endif; ?>
                                            <?php if (!empty($crmeventTicket['price_available'])) : ?>
                                                <span class="text-muted">(<?php echo esc_html($crmeventCurrency . ' ' . number_format((float) $crmeventTicket['price'], 2)); ?>)</span>
                                            <?php else : ?>
                                                <span class="text-muted">(<?php echo esc_html(__('per-seat purchase value unavailable', 'crmevent')); ?>)</span>
                                            <?php endif; ?>

                                            <?php if ($crmeventIsFutureEvent && in_array($crmeventStatus, array('Confirmed', 'Paid'), true) && empty($crmeventRegistration['checked_in_at']) && !empty($crmeventTicket['price_available'])) : ?>
                                                <div class="d-flex flex-wrap gap-2 mt-1">
                                                    <form class="crmevent-return-form"
                                                          action="<?php echo esc_url(Route::_('index.php?option=com_crmevent&task=ticket.returnTicket')); ?>"
                                                          method="post"
                                                          data-confirm-message="<?php echo esc_attr(__('Return this ticket? Its paid value will be donated to the event and will not be refunded.', 'crmevent')); ?>">
                                                        <input type="hidden" name="registration_id" value="<?php echo esc_attr((string) $crmeventRegistration['id']); ?>">
                                                        <input type="hidden" name="seat_id" value="<?php echo esc_attr((string) $crmeventTicket['seat_id']); ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger">
                                                            <?php echo esc_html(__('Return as donation', 'crmevent')); ?>
                                                        </button>
                                                        <?php echo HTMLHelper::_('form.token'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTMLHelper returns WordPress-generated nonce field markup. ?>
                                                    </form>
                                                    <a class="btn btn-sm btn-outline-primary"
                                                       href="<?php echo esc_url(Route::_('index.php?option=com_crmevent&view=exchange&registration_id=' . urlencode((string) $crmeventRegistration['id']) . '&seat_id=' . urlencode((string) $crmeventTicket['seat_id']))); ?>">
                                                        <?php echo esc_html(__('Exchange ticket', 'crmevent')); ?>
                                                    </a>
                                                </div>
                                            <?php endif; ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                                <?php if (empty($crmeventTicketList)) : ?>
                                    <p class="mb-0">
                                        <strong><?php echo esc_html(__('Tickets:', 'crmevent')); ?></strong> <?php echo (int) ($crmeventRegistration['quantity'] ?? 0); ?>
                                        <?php if (!empty($crmeventRegistration['assigned_seats_summary'])) : ?>
                                            — <?php echo esc_html((string) $crmeventRegistration['assigned_seats_summary']); ?>
                                        <?php endif; ?>
                                    </p>
                                <?php endif; ?>
                            </div>

                            <?php if ($crmeventTicketToken !== '' && ((int) ($crmeventRegistration['quantity'] ?? 0) > 0) && in_array($crmeventStatus, array('Confirmed', 'Paid'), true)) : ?>
                                <div class="text-center">
                                    <div class="crmevent-ticket-qr"
                                         data-qr-value="<?php echo esc_attr($crmeventTicketToken); ?>"
                                         role="img"
                                         aria-label="<?php echo esc_attr(__('Check-in QR code', 'crmevent')); ?>"></div>
                                         <div class="small text-muted mt-1"><?php echo esc_html(__('Check-in QR code', 'crmevent')); ?></div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php wp_enqueue_script('crmevent-tickets'); ?>
