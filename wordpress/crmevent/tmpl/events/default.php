<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

defined('ABSPATH') || exit;

use Alliance\CrmEvent\Compat\Route;
use Alliance\CrmEvent\Compat\Text;
?>
<div class="com-crmevent-events">
    <h2><?php echo esc_html(Text::_('COM_CRMEVENT_UPCOMING_EVENTS')); ?></h2>
    <p>
        <a class="btn btn-outline-primary" href="<?php echo esc_url(Route::_('index.php?option=com_crmevent&view=tickets')); ?>">
            <?php echo esc_html(Text::_('COM_CRMEVENT_MY_TICKETS')); ?>
        </a>
        <a class="btn btn-outline-primary" href="<?php echo esc_url(Route::_('index.php?option=com_crmevent&view=packages')); ?>">
            <?php echo esc_html(Text::_('COM_CRMEVENT_PACKAGES')); ?>
        </a>
    </p>

    <?php if (empty($this->events)) : ?>
        <div class="alert alert-info"><?php echo esc_html(Text::_('COM_CRMEVENT_NO_PUBLIC_EVENTS')); ?></div>
    <?php else : ?>
        <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 20px;">
            <?php foreach ($this->events as $crmeventEvent) : ?>
                <div style="border: 1px solid #cbd5e1; border-radius: 6px; padding: 18px; background: #ffffff;">
                    <h3 style="margin-top: 0;"><?php echo esc_html($crmeventEvent['name']); ?></h3>
                    <p style="color: #475569; font-size: 14px; margin: 6px 0;">
                        <strong><?php echo esc_html(Text::_('COM_CRMEVENT_STARTS')); ?></strong> <?php echo esc_html($crmeventEvent['date_start']); ?>
                    </p>
                    <?php if (empty($crmeventEvent['timeslot_enabled_c'])) : ?>
                    <p style="color: #475569; font-size: 14px; margin: 6px 0;">
                        <strong><?php echo esc_html(Text::_('COM_CRMEVENT_SEATS_AVAILABLE')); ?></strong>
                        <?php echo (int) ($crmeventEvent['seats_remaining_c'] ?? 0); ?> / <?php echo (int) ($crmeventEvent['capacity_c'] ?? 0); ?>
                    </p>
                    <?php endif; ?>
                    <?php if (!empty($crmeventEvent['description'])) : ?>
                        <p style="font-size: 14px; color: #334155;">
                            <?php echo nl2br(esc_html($crmeventEvent['description'])); ?>
                        </p>
                    <?php endif; ?>
                    <a class="btn btn-primary"
                       href="<?php echo esc_url(Route::_('index.php?option=com_crmevent&view=seatmap&event_id=' . urlencode($crmeventEvent['id']))); ?>">
                        <?php echo esc_html(Text::_('COM_CRMEVENT_SELECT_REGISTER')); ?>
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
