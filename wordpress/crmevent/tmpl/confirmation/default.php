<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

defined('ABSPATH') || exit;

use Alliance\CrmEvent\Compat\Uri;
?>
<div class="com-crmevent-confirmation" style="max-width: 680px; margin: 24px auto; padding: 24px; background: #ffffff; border: 1px solid #cbd5e1; border-radius: 8px; box-shadow: 0 2px 8px rgba(15, 23, 42, 0.06);">
    <div style="padding: 12px 16px; background: #dcfce7; border: 1px solid #86efac; color: #166534; border-radius: 6px; font-weight: 600; margin-bottom: 18px;">
        <?php echo !empty($this->packageConfirmation) ? 'Package subscription confirmed! Your event seats have been reserved.' : 'Registration Confirmed! Your seats have been reserved.'; ?>
    </div>

    <?php if (!empty($this->packageConfirmation)) : ?>
        <p><strong>Package:</strong> <?php echo esc_html((string) ($this->packageConfirmation['package_name'] ?? 'Event package')); ?></p>
        <p><strong>Subscription Reference:</strong> <?php echo esc_html((string) ($this->packageConfirmation['subscription_id'] ?? '')); ?></p>
        <?php foreach (($this->packageConfirmation['registrations'] ?? array()) as $crmeventRegistration) : ?>
            <?php if (!empty($crmeventRegistration['event_id'])) : ?>
                <p class="mb-1">
                    <?php echo esc_html((string) ($crmeventRegistration['event_name'] ?? 'Event')); ?>
                    <?php if (!empty($crmeventRegistration['timeslot_start'])) : ?> — <?php echo esc_html((string) $crmeventRegistration['timeslot_start']); ?> UTC<?php endif; ?>
                    — <?php echo esc_html(implode(', ', array_map('strval', $crmeventRegistration['seats'] ?? array()))); ?>
                    <a href="<?php echo esc_url(Uri::base() . 'index.php?option=com_crmevent&view=seatmap&event_id=' . urlencode((string) $crmeventRegistration['event_id'])); ?>">View map</a>
                </p>
            <?php endif; ?>
        <?php endforeach; ?>
    <?php else : ?>
    <p style="color: #334155; font-size: 15px; margin-bottom: 10px;">
        <strong>Registration Reference:</strong> <?php echo esc_html($this->registrationId); ?>
    </p>
    <?php endif; ?>
    <?php if (!empty($this->singleConfirmation['timeslot_start'])) : ?>
        <p><strong>Time slot:</strong> <?php echo esc_html((string) $this->singleConfirmation['timeslot_start']); ?> UTC</p>
    <?php endif; ?>

    <?php if ($this->txRef !== '') : ?>
        <p style="color: #334155; font-size: 15px; margin-bottom: 18px;">
            <strong>Payment Transaction ID:</strong> <?php echo esc_html($this->txRef); ?>
        </p>
    <?php endif; ?>

    <div style="display: flex; gap: 12px; margin-top: 20px;">
        <?php if (!empty($this->packageConfirmation['subscription_id'])) : ?>
            <a href="<?php echo esc_url(Uri::base() . 'index.php?option=com_crmevent&view=package&subscription_id=' . urlencode((string) $this->packageConfirmation['subscription_id'])); ?>" class="btn btn-primary">
                View Package Maps
            </a>
        <?php endif; ?>
        <?php if ($this->eventId !== '') : ?>
            <a href="<?php echo esc_url(Uri::base() . 'index.php?option=com_crmevent&view=seatmap&event_id=' . urlencode($this->eventId)); ?>" class="btn btn-primary">
                Back to Event Seat Map
            </a>
        <?php endif; ?>
        <a href="<?php echo esc_url(Uri::base() . 'index.php?option=com_crmevent&view=events'); ?>" class="btn btn-secondary">
            View All Events
        </a>
    </div>
</div>