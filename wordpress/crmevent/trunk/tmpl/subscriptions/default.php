<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

defined('ABSPATH') || exit;

use Alliance\CrmEvent\Compat\Route;
use Alliance\CrmEvent\Compat\Uri;

$crmeventReturnUrl = base64_encode(Uri::getInstance()->toString());
?>
<div class="com-crmevent-subscriptions container my-4">
    <h1 class="h3 mb-4"><?php echo esc_html(__('My Subscriptions', 'crmevent')); ?></h1>
    <?php if (!$this->isLoggedIn) : ?>
        <div class="alert alert-info">
            <?php echo esc_html(__('Log in to view package subscriptions associated with your account email.', 'crmevent')); ?>
            <a href="<?php echo esc_url(Route::_('index.php?option=com_users&view=login&return=' . $crmeventReturnUrl)); ?>">
                <?php echo esc_html(__('Log in', 'crmevent')); ?>
            </a>
        </div>
    <?php else : ?>
        <div class="alert alert-warning">
            <?php echo esc_html($this->renewalsEnabled
                ? __('Online renewal is available for eligible unpaid rollover subscriptions.', 'crmevent')
                : __('Online subscription renewal is unavailable. Contact the event organizer if you need help renewing.', 'crmevent')); ?>
        </div>
        <?php if ($this->renewalsEnabled && $this->loadError === '' && !empty($this->subscriptions)
            && !$this->renewalFieldsAvailable) : ?>
            <div class="alert alert-warning" role="status">
                <?php echo esc_html(__('Your subscriptions are listed, but renewal eligibility details could not be loaded. Online renewal is unavailable until the site administrator updates SuiteCRM.', 'crmevent')); ?>
                <?php if ($this->renewalFieldsError !== '' && current_user_can('manage_options')) : ?>
                    <details class="mt-2">
                        <summary><?php echo esc_html(__('Technical details (site administrators)', 'crmevent')); ?></summary>
                        <code><?php echo esc_html($this->renewalFieldsError); ?></code>
                    </details>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <?php if ($this->loadError !== '') : ?>
            <div class="alert alert-danger" role="alert">
                <?php echo esc_html($this->loadError); ?>
                <?php if ($this->loadErrorDetail !== '' && current_user_can('manage_options')) : ?>
                    <details class="mt-2">
                        <summary><?php echo esc_html(__('Technical details (site administrators)', 'crmevent')); ?></summary>
                        <code><?php echo esc_html($this->loadErrorDetail); ?></code>
                    </details>
                <?php endif; ?>
            </div>
        <?php elseif (empty($this->subscriptions)) : ?>
            <div class="alert alert-info">
                <?php echo esc_html(__('No SuiteCRM subscriptions were found for the account email', 'crmevent')); ?>
                <strong><?php echo esc_html($this->accountEmail); ?></strong>.
            </div>
        <?php else : ?>
            <div class="d-grid gap-3">
                <?php foreach ($this->subscriptions as $crmeventSubscription) : ?>
                    <article class="card">
                        <div class="card-body">
                            <h2 class="h5"><?php echo esc_html((string) ($crmeventSubscription['name'] ?? '')); ?></h2>
                            <p class="mb-1"><strong><?php echo esc_html(__('Status:', 'crmevent')); ?></strong>
                                <?php echo esc_html((string) ($crmeventSubscription['subscription_status'] ?? '')); ?>
                            </p>
                            <p class="mb-0"><strong><?php echo esc_html(__('Tickets:', 'crmevent')); ?></strong>
                                <?php echo (int) ($crmeventSubscription['quantity'] ?? 0); ?>
                            </p>
                            <a class="btn btn-primary mt-3"
                               href="<?php echo esc_url(Route::_('index.php?option=com_crmevent&view=package&subscription_id=' . urlencode((string) ($crmeventSubscription['id'] ?? '')))); ?>">
                                <?php echo esc_html(__('View package seating maps', 'crmevent')); ?>
                            </a>
                            <?php if ($this->renewalsEnabled && ($crmeventSubscription['subscription_status'] ?? '') === 'Pending'
                                && !empty($crmeventSubscription['rolled_over_from_id'])
                                && is_numeric($crmeventSubscription['amount_paid'] ?? null)
                                && (float) $crmeventSubscription['amount_paid'] === 0.0) : ?>
                                <a class="btn btn-primary mt-3"
                                   href="<?php echo esc_url(Route::_('index.php?option=com_crmevent&view=renewal&subscription_id=' . urlencode((string) ($crmeventSubscription['id'] ?? '')))); ?>">
                                    <?php echo esc_html(__('Renew subscription', 'crmevent')); ?>
                                </a>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
