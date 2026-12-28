<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

defined('ABSPATH') || exit;

use Alliance\CrmEvent\Compat\Route;
?>
<div class="com-crmevent-packages container my-4">
    <h1 class="h3 mb-3"><?php echo esc_html(__('Event Packages', 'crmevent')); ?></h1>
    <?php if (empty($this->packages)) : ?>
        <div class="alert alert-info"><?php echo esc_html(__('No event packages are currently available.', 'crmevent')); ?></div>
    <?php else : ?>
        <div class="row g-3">
            <?php foreach ($this->packages as $crmeventPackage) : ?>
                <div class="col-md-6 col-xl-4">
                    <article class="card h-100 shadow-sm">
                        <div class="card-body d-flex flex-column">
                            <h2 class="h5"><?php echo esc_html((string) ($crmeventPackage['name'] ?? '')); ?></h2>
                            <?php if (!empty($crmeventPackage['description'])) : ?>
                                <p class="text-muted"><?php echo nl2br(esc_html((string) $crmeventPackage['description'])); ?></p>
                            <?php endif; ?>
                            <?php if (!empty($crmeventPackage['prorate_after_start'])) : ?>
                                <p class="small"><?php echo esc_html(__('Proration is enabled. View the package for currently available events.', 'crmevent')); ?></p>
                            <?php endif; ?>
                            <?php if (empty($crmeventPackage['prorate_after_start']) && (int) ($crmeventPackage['minimum_programs'] ?? 0) > 0) : ?>
                                <p class="small mb-2">
                                    <?php // translators: %d is the minimum number of distinct programs. ?>
                                    <?php echo esc_html(sprintf(__('Select at least %d different programs. You may select only one event from each program.', 'crmevent'),
                                        (int) $crmeventPackage['minimum_programs']
                                    )); ?>
                                </p>
                            <?php endif; ?>
                            <ul class="small ps-3 mb-3">
                                <?php foreach (($crmeventPackage['events'] ?? array()) as $crmeventEvent) : ?>
                                    <li>
                                        <?php echo esc_html((string) ($crmeventEvent['event_name'] ?? $crmeventEvent['event_id'])); ?>
                                        <?php echo !empty($crmeventEvent['required']) ? '(' . esc_html(__('required', 'crmevent')) . ')' : '(' . esc_html(__('optional', 'crmevent')) . ')'; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                            <a class="btn btn-primary mt-auto"
                               href="<?php echo esc_url(Route::_('index.php?option=com_crmevent&view=package&package_id=' . urlencode((string) $crmeventPackage['id']))); ?>">
                                <?php echo esc_html(__('Choose Package Seats', 'crmevent')); ?>
                            </a>
                        </div>
                    </article>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
