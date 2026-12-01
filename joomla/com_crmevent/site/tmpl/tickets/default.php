<?php

defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;

$currency = (string) \Joomla\CMS\Component\ComponentHelper::getParams('com_crmevent')->get('currency', 'USD');
?>
<div class="com-crmevent-tickets container my-4">
    <h1 class="h3 mb-4">My Tickets</h1>

    <?php if (!$this->isLoggedIn) : ?>
        <div class="alert alert-info">
            Log in to Joomla to view tickets associated with your account email.
            <a href="<?php echo Route::_('index.php?option=com_users&view=login&return=' . base64_encode(Uri::getInstance()->toString())); ?>">
                Log in
            </a>
        </div>
    <?php elseif (empty($this->registrations)) : ?>
        <div class="alert alert-info">
            No SuiteCRM registrations were found for the Joomla account email
            <strong><?php echo htmlspecialchars($this->accountEmail, ENT_QUOTES, 'UTF-8'); ?></strong>.
            <?php if ($this->matchingContactCount === 0) : ?>
                SuiteCRM returned no Contacts linked to this email address.
            <?php else : ?>
                SuiteCRM returned <?php echo (int) $this->matchingContactCount; ?> matching Contact(s), but no
                registrations linked to those Contacts as attendee or purchaser. Check that the API user can read
                Registrations and that their contact IDs match.
            <?php endif; ?>
        </div>
    <?php else : ?>
        <div class="d-grid gap-3">
            <?php foreach ($this->registrations as $registration) : ?>
                <?php
                $event = $registration['event'] ?? array();
                $ticketList = $registration['tickets'] ?? array();
                $status = (string) ($registration['registration_status'] ?? '');
                $ticketToken = (string) ($registration['checkin_token'] ?? '');
                $eventStart = strtotime((string) ($event['date_start'] ?? ''));
                $isFutureEvent = $eventStart !== false && $eventStart > time();
                ?>
                <article class="card shadow-sm">
                    <div class="card-body">
                        <div class="d-flex flex-wrap justify-content-between gap-3">
                            <div>
                                <h2 class="h5 mb-1"><?php echo htmlspecialchars((string) ($event['name'] ?? $registration['name'] ?? 'Event registration'), ENT_QUOTES, 'UTF-8'); ?></h2>
                                <?php if (!empty($event['date_start'])) : ?>
                                    <p class="text-muted mb-2"><?php echo htmlspecialchars((string) $event['date_start'], ENT_QUOTES, 'UTF-8'); ?></p>
                                <?php endif; ?>
                                <p class="mb-2"><strong>Status:</strong> <?php echo htmlspecialchars($status, ENT_QUOTES, 'UTF-8'); ?></p>
                                <ul class="mb-0">
                                    <?php foreach ($ticketList as $ticket) : ?>
                                        <li class="mb-2">
                                            <?php echo htmlspecialchars((string) $ticket['seat_name'], ENT_QUOTES, 'UTF-8'); ?>
                                            <?php if (!empty($ticket['ticket_type_name'])) : ?>
                                                <span class="text-muted">— <?php echo htmlspecialchars((string) $ticket['ticket_type_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                                            <?php endif; ?>
                                            <?php if (!empty($ticket['price_available'])) : ?>
                                                <span class="text-muted">(<?php echo htmlspecialchars($currency . ' ' . number_format((float) $ticket['price'], 2), ENT_QUOTES, 'UTF-8'); ?>)</span>
                                            <?php else : ?>
                                                <span class="text-muted">(per-seat purchase value unavailable)</span>
                                            <?php endif; ?>

                                            <?php if ($isFutureEvent && in_array($status, array('Confirmed', 'Paid'), true) && empty($registration['checked_in_at']) && !empty($ticket['price_available'])) : ?>
                                                <div class="d-flex flex-wrap gap-2 mt-1">
                                                    <form action="<?php echo Route::_('index.php?option=com_crmevent&task=ticket.returnTicket'); ?>" method="post">
                                                        <input type="hidden" name="registration_id" value="<?php echo htmlspecialchars((string) $registration['id'], ENT_QUOTES, 'UTF-8'); ?>">
                                                        <input type="hidden" name="seat_id" value="<?php echo htmlspecialchars((string) $ticket['seat_id'], ENT_QUOTES, 'UTF-8'); ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger" onclick="return confirm('Return this ticket? Its paid value will be donated to the event and will not be refunded.');">
                                                            Return as donation
                                                        </button>
                                                        <?php echo HTMLHelper::_('form.token'); ?>
                                                    </form>
                                                    <a class="btn btn-sm btn-outline-primary"
                                                       href="<?php echo Route::_('index.php?option=com_crmevent&view=exchange&registration_id=' . urlencode((string) $registration['id']) . '&seat_id=' . urlencode((string) $ticket['seat_id'])); ?>">
                                                        Exchange ticket
                                                    </a>
                                                </div>
                                            <?php endif; ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                                <?php if (empty($ticketList)) : ?>
                                    <p class="mb-0">
                                        <strong>Tickets:</strong> <?php echo (int) ($registration['quantity'] ?? 0); ?>
                                        <?php if (!empty($registration['assigned_seats_summary'])) : ?>
                                            — <?php echo htmlspecialchars((string) $registration['assigned_seats_summary'], ENT_QUOTES, 'UTF-8'); ?>
                                        <?php endif; ?>
                                    </p>
                                <?php endif; ?>
                            </div>

                            <?php if ($ticketToken !== '' && ((int) ($registration['quantity'] ?? 0) > 0) && in_array($status, array('Confirmed', 'Paid'), true)) : ?>
                                <div class="text-center">
                                    <div class="crmevent-ticket-qr"
                                         data-qr-value="<?php echo htmlspecialchars($ticketToken, ENT_QUOTES, 'UTF-8'); ?>"
                                         role="img"
                                         aria-label="Check-in QR code"></div>
                                    <div class="small text-muted mt-1">Check-in QR code</div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<script src="<?php echo Uri::root(true); ?>/media/com_crmevent/js/qrcode.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.crmevent-ticket-qr[data-qr-value]').forEach(function (container) {
        var value = container.getAttribute('data-qr-value');
        if (!value || typeof qrcode !== 'function') {
            return;
        }
        var qr = qrcode(0, 'M');
        qr.addData(value);
        qr.make();
        container.innerHTML = qr.createSvgTag({cellSize: 4, margin: 4, scalable: true});
        var svg = container.querySelector('svg');
        if (svg) {
            svg.setAttribute('width', '160');
            svg.setAttribute('height', '160');
        }
    });
});
</script>
