<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
?>
<div class="com-crmevent-packages container my-4">
    <h1 class="h3 mb-3"><?php echo Text::_('COM_CRMEVENT_PACKAGES'); ?></h1>
    <?php if (empty($this->packages)) : ?>
        <div class="alert alert-info"><?php echo Text::_('COM_CRMEVENT_NO_PACKAGES'); ?></div>
    <?php else : ?>
        <div class="row g-3">
            <?php foreach ($this->packages as $package) : ?>
                <div class="col-md-6 col-xl-4">
                    <article class="card h-100 shadow-sm">
                        <div class="card-body d-flex flex-column">
                            <h2 class="h5"><?php echo htmlspecialchars((string) ($package['name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></h2>
                            <?php if (!empty($package['description'])) : ?>
                                <p class="text-muted"><?php echo nl2br(htmlspecialchars((string) $package['description'], ENT_QUOTES, 'UTF-8')); ?></p>
                            <?php endif; ?>
                            <?php if (!empty($package['prorate_after_start'])) : ?>
                                <p class="small"><?php echo Text::_('COM_CRMEVENT_PACKAGE_PRORATION_INFO'); ?></p>
                            <?php endif; ?>
                            <?php if (empty($package['prorate_after_start']) && (int) ($package['minimum_programs'] ?? 0) > 0) : ?>
                                <p class="small mb-2">
                                    <?php echo Text::sprintf(
                                        'COM_CRMEVENT_PACKAGE_PROGRAM_RULE',
                                        (int) $package['minimum_programs']
                                    ); ?>
                                </p>
                            <?php endif; ?>
                            <ul class="small ps-3 mb-3">
                                <?php foreach (($package['events'] ?? array()) as $event) : ?>
                                    <li>
                                        <?php echo htmlspecialchars((string) ($event['event_name'] ?? $event['event_id']), ENT_QUOTES, 'UTF-8'); ?>
                                        <?php echo !empty($event['required']) ? '(' . Text::_('COM_CRMEVENT_REQUIRED') . ')' : '(' . Text::_('COM_CRMEVENT_OPTIONAL') . ')'; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                            <a class="btn btn-primary mt-auto"
                               href="<?php echo Route::_('index.php?option=com_crmevent&view=package&package_id=' . urlencode((string) $package['id'])); ?>">
                                <?php echo Text::_('COM_CRMEVENT_VIEW_PACKAGE'); ?>
                            </a>
                        </div>
                    </article>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
