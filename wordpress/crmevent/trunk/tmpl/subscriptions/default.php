<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

defined('ABSPATH') || exit;

use Alliance\CrmEvent\Compat\Route;
use Alliance\CrmEvent\Compat\Text;
use Alliance\CrmEvent\Compat\Uri;

$crmeventReturnUrl = base64_encode(Uri::getInstance()->toString());
?>
<div class="com-crmevent-subscriptions container my-4">
    <h1 class="h3 mb-4"><?php echo esc_html(Text::_('COM_CRMEVENT_MY_SUBSCRIPTIONS')); ?></h1>
    <?php if (!$this->isLoggedIn) : ?>
        <div class="alert alert-info">
            <?php echo esc_html(Text::_('COM_CRMEVENT_LOGIN_VIEW_SUBSCRIPTIONS')); ?>
            <a href="<?php echo esc_url(Route::_('index.php?option=com_users&view=login&return=' . $crmeventReturnUrl)); ?>">
                <?php echo esc_html(Text::_('COM_CRMEVENT_LOGIN')); ?>
            </a>
        </div>
    <?php else : ?>
        <?php if ($this->loadError !== '') : ?>
            <div class="alert alert-danger" role="alert"><?php echo esc_html(Text::_($this->loadError)); ?></div>
        <?php elseif (empty($this->subscriptions)) : ?>
            <div class="alert alert-info">
                <?php echo esc_html(Text::_('COM_CRMEVENT_NO_SUBSCRIPTIONS')); ?>
                <strong><?php echo esc_html($this->accountEmail); ?></strong>.
            </div>
        <?php else : ?>
            <div class="d-grid gap-3">
                <?php foreach ($this->subscriptions as $crmeventSubscription) : ?>
                    <article class="card">
                        <div class="card-body">
                            <h2 class="h5"><?php echo esc_html((string) ($crmeventSubscription['name'] ?? '')); ?></h2>
                            <p class="mb-1"><strong><?php echo esc_html(Text::_('COM_CRMEVENT_STATUS')); ?></strong>
                                <?php echo esc_html((string) ($crmeventSubscription['subscription_status'] ?? '')); ?>
                            </p>
                            <p class="mb-0"><strong><?php echo esc_html(Text::_('COM_CRMEVENT_TICKET_COUNT')); ?></strong>
                                <?php echo (int) ($crmeventSubscription['quantity'] ?? 0); ?>
                            </p>
                            <a class="btn btn-primary mt-3"
                               href="<?php echo esc_url(Route::_('index.php?option=com_crmevent&view=package&subscription_id=' . urlencode((string) ($crmeventSubscription['id'] ?? '')))); ?>">
                                <?php echo esc_html(Text::_('COM_CRMEVENT_VIEW_PACKAGE_MAPS')); ?>
                            </a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
