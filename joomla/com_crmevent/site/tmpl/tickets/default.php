<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Language\Text;

$currency = (string) \Joomla\CMS\Component\ComponentHelper::getParams('com_crmevent')->get('currency', 'USD');
?>
<div class="com-crmevent-tickets container my-4">
    <h1 class="h3 mb-4"><?php echo Text::_('COM_CRMEVENT_MY_TICKETS'); ?></h1>

    <?php if (!$this->isLoggedIn) : ?>
        <div class="alert alert-info">
            <?php echo Text::_('COM_CRMEVENT_LOGIN_VIEW_TICKETS'); ?>
            <?php // Joomla's com_users login controller requires the return URL to be base64-encoded. ?>
            <a href="<?php echo Route::_('index.php?option=com_users&view=login&return=' . base64_encode(Uri::getInstance()->toString())); ?>">
                <?php echo Text::_('COM_CRMEVENT_LOGIN'); ?>
            </a>
        </div>
    <?php elseif (empty($this->registrations)) : ?>
        <div class="alert alert-info">
            <?php echo Text::_('COM_CRMEVENT_NO_REGISTRATIONS'); ?>
            <strong><?php echo htmlspecialchars($this->accountEmail, ENT_QUOTES, 'UTF-8'); ?></strong>.
            <?php if ($this->matchingContactCount === 0) : ?>
                <?php echo Text::_('COM_CRMEVENT_NO_CONTACTS'); ?>
            <?php else : ?>
                SuiteCRM returned <?php echo (int) $this->matchingContactCount; ?>
                <?php echo Text::_('COM_CRMEVENT_MATCHING_CONTACTS'); ?>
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
                $eventStart = strtotime(!empty($registration['timeslot_start']) ? (string) $registration['timeslot_start'] . ' UTC' : (string) ($event['date_start'] ?? ''));
                $isFutureEvent = $eventStart !== false && $eventStart > time();
                ?>
                <article class="card shadow-sm">
                    <div class="card-body">
                        <div class="d-flex flex-wrap justify-content-between gap-3">
                            <div>
                                <h2 class="h5 mb-1"><?php echo htmlspecialchars((string) ($event['name'] ?? $registration['name'] ?? 'Event registration'), ENT_QUOTES, 'UTF-8'); ?></h2>
                                <?php if (!empty($registration['timeslot_start']) || !empty($event['date_start'])) : ?>
                                    <p class="text-muted mb-2"><?php echo htmlspecialchars((string) (($registration['timeslot_start'] ?? '') ?: $event['date_start']), ENT_QUOTES, 'UTF-8'); ?><?php echo !empty($registration['timeslot_start']) ? ' UTC' : ''; ?></p>
                                <?php endif; ?>
                                <?php if (!empty($registration['package_subscription_id'])) : ?>
                                    <p class="small mb-2">
                                        <a href="<?php echo Route::_('index.php?option=com_crmevent&view=package&subscription_id=' . urlencode((string) $registration['package_subscription_id'])); ?>">
                                            <?php echo Text::_('COM_CRMEVENT_VIEW_PACKAGE_MAPS'); ?>
                                        </a>
                                    </p>
                                <?php endif; ?>
                                <p class="mb-2"><strong><?php echo Text::_('COM_CRMEVENT_STATUS'); ?></strong> <?php echo htmlspecialchars($status, ENT_QUOTES, 'UTF-8'); ?></p>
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
                                                <span class="text-muted">(<?php echo Text::_('COM_CRMEVENT_PER_SEAT_UNAVAILABLE'); ?>)</span>
                                            <?php endif; ?>

                                            <?php if ($isFutureEvent && in_array($status, array('Confirmed', 'Paid'), true) && empty($registration['checked_in_at']) && !empty($ticket['price_available'])) : ?>
                                                <div class="d-flex flex-wrap gap-2 mt-1">
                                                    <form action="<?php echo Route::_('index.php?option=com_crmevent&task=ticket.returnTicket'); ?>" method="post">
                                                        <input type="hidden" name="registration_id" value="<?php echo htmlspecialchars((string) $registration['id'], ENT_QUOTES, 'UTF-8'); ?>">
                                                        <input type="hidden" name="seat_id" value="<?php echo htmlspecialchars((string) $ticket['seat_id'], ENT_QUOTES, 'UTF-8'); ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger" onclick="return confirm('<?php echo Text::_('COM_CRMEVENT_RETURN_CONFIRM'); ?>');">
                                                            <?php echo Text::_('COM_CRMEVENT_RETURN_DONATION'); ?>
                                                        </button>
                                                        <?php echo HTMLHelper::_('form.token'); ?>
                                                    </form>
                                                    <a class="btn btn-sm btn-outline-primary"
                                                       href="<?php echo Route::_('index.php?option=com_crmevent&view=exchange&registration_id=' . urlencode((string) $registration['id']) . '&seat_id=' . urlencode((string) $ticket['seat_id'])); ?>">
                                                        <?php echo Text::_('COM_CRMEVENT_EXCHANGE_TICKET'); ?>
                                                    </a>
                                                </div>
                                            <?php endif; ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                                <?php if (empty($ticketList)) : ?>
                                    <p class="mb-0">
                                        <strong><?php echo Text::_('COM_CRMEVENT_TICKET_COUNT'); ?></strong> <?php echo (int) ($registration['quantity'] ?? 0); ?>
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
                                         aria-label="<?php echo Text::_('COM_CRMEVENT_QR_LABEL'); ?>"></div>
                                         <div class="small text-muted mt-1"><?php echo Text::_('COM_CRMEVENT_QR_LABEL'); ?></div>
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
