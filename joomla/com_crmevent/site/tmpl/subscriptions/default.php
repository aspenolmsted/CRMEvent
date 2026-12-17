<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
?>
<div class="com-crmevent-subscriptions container my-4">
    <h1 class="h3 mb-4"><?php echo Text::_('COM_CRMEVENT_MY_SUBSCRIPTIONS'); ?></h1>
    <?php if (!$this->isLoggedIn) : ?>
        <div class="alert alert-info">
            <?php echo Text::_('COM_CRMEVENT_LOGIN_VIEW_SUBSCRIPTIONS'); ?>
            <a href="<?php echo htmlspecialchars(Route::_('index.php?option=com_users&view=login&return=' . base64_encode(Uri::getInstance()->toString()), false), ENT_QUOTES, 'UTF-8'); ?>">
                <?php echo Text::_('COM_CRMEVENT_LOGIN'); ?>
            </a>
        </div>
    <?php else : ?>
        <div class="alert alert-warning"><?php echo Text::_($this->renewalsEnabled ? 'COM_CRMEVENT_RENEWAL_WARNING' : 'COM_CRMEVENT_RENEWAL_UNAVAILABLE'); ?></div>
        <?php if ($this->loadError !== '') : ?>
            <div class="alert alert-danger" role="alert"><?php echo Text::_($this->loadError); ?></div>
        <?php elseif (empty($this->subscriptions)) : ?>
            <div class="alert alert-info">
                <?php echo Text::_('COM_CRMEVENT_NO_SUBSCRIPTIONS'); ?>
                <strong><?php echo htmlspecialchars($this->accountEmail, ENT_QUOTES, 'UTF-8'); ?></strong>.
            </div>
        <?php else : ?>
            <div class="d-grid gap-3">
                <?php foreach ($this->subscriptions as $subscription) : ?>
                    <article class="card">
                        <div class="card-body">
                            <h2 class="h5"><?php echo htmlspecialchars((string) ($subscription['name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></h2>
                            <p class="mb-1"><strong><?php echo Text::_('COM_CRMEVENT_STATUS'); ?></strong> <?php echo htmlspecialchars((string) ($subscription['subscription_status'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></p>
                            <p class="mb-0"><strong><?php echo Text::_('COM_CRMEVENT_TICKET_COUNT'); ?></strong> <?php echo (int) ($subscription['quantity'] ?? 0); ?></p>
                            <?php if ($this->renewalsEnabled && ($subscription['subscription_status'] ?? '') === 'Pending'
                                && !empty($subscription['rolled_over_from_id'])
                                && is_numeric($subscription['amount_paid'] ?? null) && (float) $subscription['amount_paid'] === 0.0) : ?>
                                <a class="btn btn-primary mt-3" href="<?php echo htmlspecialchars(Route::_('index.php?option=com_crmevent&view=renewal&subscription_id=' . rawurlencode((string) ($subscription['id'] ?? '')), false), ENT_QUOTES, 'UTF-8'); ?>"><?php echo Text::_('COM_CRMEVENT_RENEWAL_PAY'); ?></a>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
