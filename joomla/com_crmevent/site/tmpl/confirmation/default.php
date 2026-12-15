<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

defined('_JEXEC') or die;

use Joomla\CMS\Uri\Uri;
?>
<div class="com-crmevent-confirmation" style="max-width: 680px; margin: 24px auto; padding: 24px; background: #ffffff; border: 1px solid #cbd5e1; border-radius: 8px; box-shadow: 0 2px 8px rgba(15, 23, 42, 0.06);">
    <div style="padding: 12px 16px; background: #dcfce7; border: 1px solid #86efac; color: #166534; border-radius: 6px; font-weight: 600; margin-bottom: 18px;">
        <?php echo !empty($this->packageConfirmation) ? 'Package subscription confirmed! Your event seats have been reserved.' : 'Registration Confirmed! Your seats have been reserved.'; ?>
    </div>

    <?php if (!empty($this->packageConfirmation)) : ?>
        <p><strong>Package:</strong> <?php echo htmlspecialchars((string) ($this->packageConfirmation['package_name'] ?? 'Event package'), ENT_QUOTES, 'UTF-8'); ?></p>
        <p><strong>Subscription Reference:</strong> <?php echo htmlspecialchars((string) ($this->packageConfirmation['subscription_id'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></p>
        <?php foreach (($this->packageConfirmation['registrations'] ?? array()) as $registration) : ?>
            <?php if (!empty($registration['event_id'])) : ?>
                <p class="mb-1">
                    <?php echo htmlspecialchars((string) ($registration['event_name'] ?? 'Event'), ENT_QUOTES, 'UTF-8'); ?>
                    <?php if (!empty($registration['timeslot_start'])) : ?> — <?php echo htmlspecialchars((string) $registration['timeslot_start'], ENT_QUOTES, 'UTF-8'); ?> UTC<?php endif; ?>
                    — <?php echo htmlspecialchars(implode(', ', array_map('strval', $registration['seats'] ?? array())), ENT_QUOTES, 'UTF-8'); ?>
                    <a href="<?php echo Uri::base() . 'index.php?option=com_crmevent&view=seatmap&event_id=' . urlencode((string) $registration['event_id']); ?>">View map</a>
                </p>
            <?php endif; ?>
        <?php endforeach; ?>
    <?php else : ?>
    <p style="color: #334155; font-size: 15px; margin-bottom: 10px;">
        <strong>Registration Reference:</strong> <?php echo htmlspecialchars($this->registrationId, ENT_QUOTES, 'UTF-8'); ?>
    </p>
    <?php endif; ?>
    <?php if (!empty($this->singleConfirmation['timeslot_start'])) : ?>
        <p><strong>Time slot:</strong> <?php echo htmlspecialchars((string) $this->singleConfirmation['timeslot_start'], ENT_QUOTES, 'UTF-8'); ?> UTC</p>
    <?php endif; ?>

    <?php if ($this->txRef !== '') : ?>
        <p style="color: #334155; font-size: 15px; margin-bottom: 18px;">
            <strong>Payment Transaction ID:</strong> <?php echo $this->txRef; ?>
        </p>
    <?php endif; ?>

    <div style="display: flex; gap: 12px; margin-top: 20px;">
        <?php if (!empty($this->packageConfirmation['subscription_id'])) : ?>
            <a href="<?php echo Uri::base() . 'index.php?option=com_crmevent&view=package&subscription_id=' . urlencode((string) $this->packageConfirmation['subscription_id']); ?>" class="btn btn-primary">
                View Package Maps
            </a>
        <?php endif; ?>
        <?php if ($this->eventId !== '') : ?>
            <a href="<?php echo Uri::base() . 'index.php?option=com_crmevent&view=seatmap&event_id=' . urlencode($this->eventId); ?>" class="btn btn-primary">
                Back to Event Seat Map
            </a>
        <?php endif; ?>
        <a href="<?php echo Uri::base() . 'index.php?option=com_crmevent&view=events'; ?>" class="btn btn-secondary">
            View All Events
        </a>
    </div>
</div>