<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

defined('ABSPATH') || exit;

use Alliance\CrmEvent\Compat\ComponentHelper;
use Alliance\CrmEvent\Compat\HTMLHelper;
use Alliance\CrmEvent\Compat\Route;
use Alliance\CrmEvent\Compat\Uri;
use Alliance\CrmEvent\Site\Helper\RegistrationFields;

$crmeventPackage = $this->package ?? null;
if (!is_array($crmeventPackage)) {
    if (!empty($this->needsLogin)) {
        $crmeventReturnUrl = base64_encode(Uri::getInstance()->toString());
        ?>
        <div class="container my-4">
            <div class="alert alert-info">
                <?php echo esc_html(__('Log in with the email address used to purchase this package to view its seating maps.', 'crmevent')); ?>
                <a href="<?php echo esc_url(Route::_('index.php?option=com_users&view=login&return=' . $crmeventReturnUrl)); ?>">
                    <?php echo esc_html(__('Log in', 'crmevent')); ?>
                </a>
            </div>
        </div>
        <?php
    } else {
        ?>
        <div class="container my-4">
            <div class="alert alert-warning"><?php echo esc_html(__('This package or subscription is unavailable.', 'crmevent')); ?></div>
        </div>
        <?php
    }
    return;
}

$crmeventParams = ComponentHelper::getParams('com_crmevent');
$crmeventPaymentGateway = strtolower(trim((string) $crmeventParams->get('payment_gateway', 'stripe')));
$crmeventStripePubKey = trim((string) $crmeventParams->get('stripe_publishable_key', ''));
$crmeventPackageId = (string) ($crmeventPackage['id'] ?? '');
$crmeventEvents = array_values(array_filter($crmeventPackage['events'] ?? array(), 'is_array'));
$crmeventPayload = array(
    'events' => $crmeventEvents,
    'fee_settings' => $crmeventPackage['fee_settings'] ?? array(),
    'minimum_programs' => max(0, (int) ($crmeventPackage['minimum_programs'] ?? 0)),
    'program_rule' => !empty($crmeventPackage['program_rule']),
    'overlay_eligible' => !empty($crmeventPackage['overlay_eligible']),
    'subscriber_view' => !empty($this->isSubscriberView),
);

$crmeventSuiteBase = rtrim((string) $crmeventParams->get('suitecrm_url', Uri::root()), '/');
if (preg_match('#/joomla/?$#i', $crmeventSuiteBase)) {
    $crmeventSuiteBase = preg_replace('#/joomla/?$#i', '', $crmeventSuiteBase);
}
foreach ($crmeventPayload['events'] as &$crmeventEventData) {
    $crmeventLayout = $crmeventEventData['layout'] ?? array();
    if (!empty($crmeventLayout['overview_image']) && strpos($crmeventLayout['overview_image'], 'http') !== 0) {
        $crmeventLayout['overview_image'] = $crmeventSuiteBase . '/' . ltrim($crmeventLayout['overview_image'], '/');
    }
    if (!empty($crmeventLayout['areas']) && is_array($crmeventLayout['areas'])) {
        foreach ($crmeventLayout['areas'] as &$crmeventArea) {
            if (!empty($crmeventArea['background_image']) && strpos($crmeventArea['background_image'], 'http') !== 0) {
                $crmeventArea['background_image'] = $crmeventSuiteBase . '/' . ltrim($crmeventArea['background_image'], '/');
            }
        }
        unset($crmeventArea);
    }
    $crmeventEventData['layout'] = $crmeventLayout;
}
unset($crmeventEventData);
?>
<div class="com-crmevent-package container my-4">
    <div class="mb-3">
        <a href="<?php echo esc_url(Route::_('index.php?option=com_crmevent&view=packages')); ?>" class="small">&larr; <?php echo esc_html(__('All packages', 'crmevent')); ?></a>
        <h1 class="h3 mt-2"><?php echo esc_html((string) ($crmeventPackage['name'] ?? '')); ?></h1>
        <?php if (!empty($crmeventPackage['description'])) : ?>
            <p class="text-muted"><?php echo nl2br(esc_html((string) $crmeventPackage['description'])); ?></p>
        <?php endif; ?>
        <?php if (!empty($crmeventPackage['prorated'])) : ?>
            <div class="alert alert-info py-2"><?php echo esc_html(__('Prorated: Events that have started are excluded; the total is based on the remaining event prices.', 'crmevent')); ?></div>
        <?php endif; ?>
        <?php if (!empty($crmeventPackage['overlay_eligible'])) : ?>
            <div class="alert alert-info py-2"><?php echo esc_html(__('This package shares a venue and layout. The map compares seat availability across events; select the same number of seats for each included event.', 'crmevent')); ?></div>
        <?php else : ?>
            <div class="alert alert-info py-2"><?php echo esc_html(__('This package includes different venue maps. Choose an event above to select its seats; the same seat quantity is required for every selected event.', 'crmevent')); ?></div>
        <?php endif; ?>
        <?php if ((int) ($crmeventPackage['minimum_programs'] ?? 0) > 0) : ?>
            <div class="alert alert-secondary py-2 mb-0">
                <?php // translators: %d is the minimum number of distinct programs. ?>
                <?php echo esc_html(sprintf(__('Select at least %d different programs. You may select only one event from each program.', 'crmevent'),
                    (int) $crmeventPackage['minimum_programs']
                )); ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card shadow-sm">
                <div class="card-header bg-white">
                    <div class="d-flex flex-wrap gap-2" id="crmevent-package-event-tabs"></div>
                    <div class="btn-group btn-group-sm mt-2" id="crmevent-package-map-modes"></div>
                    <div class="small text-muted mt-2" id="crmevent-package-map-caption"></div>
                </div>
                <div class="card-body p-2 bg-light">
                    <div id="crmevent-package-ga" class="p-4 bg-white border rounded text-center" style="display:none"></div>
                    <div id="crmevent-package-map-wrap" style="width:100%; overflow:auto;">
                        <svg id="crmevent-package-map" xmlns="http://www.w3.org/2000/svg"
                             viewBox="0 0 900 600"
                             style="width:100%;height:auto;display:block;background:#fff;border:1px solid #e2e8f0;border-radius:6px;"></svg>
                    </div>
                    <div id="crmevent-package-area-nav" class="d-flex flex-wrap gap-2 mt-2"></div>
                </div>
                <div class="card-footer bg-white small">
                    <span class="me-3"><span class="badge" style="background:#10b981">&nbsp;</span> <?php echo esc_html(__('Available', 'crmevent')); ?></span>
                    <span class="me-3"><span class="badge" style="background:#2563eb">&nbsp;</span> <?php echo esc_html(__('Selected', 'crmevent')); ?></span>
                    <span><span class="badge" style="background:#94a3b8">&nbsp;</span> <?php echo esc_html(__('Unavailable', 'crmevent')); ?></span>
                    <div id="crmevent-package-overlay-legend" class="d-flex flex-wrap gap-2 mt-2"></div>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <?php if ($this->isSubscriberView) : ?>
                <div class="card shadow-sm">
                    <div class="card-header bg-white fw-semibold"><?php echo esc_html(__('Your package subscription', 'crmevent')); ?></div>
                    <div class="card-body">
                        <p><?php echo esc_html(__('Your event registrations are shown on the map. Manage each ticket from My Tickets.', 'crmevent')); ?></p>
                        <p class="mb-1"><strong><?php echo esc_html(__('Status:', 'crmevent')); ?></strong>
                            <?php echo esc_html((string) ($crmeventPackage['subscription']['subscription_status'] ?? '')); ?>
                        </p>
                        <p><strong><?php echo esc_html(__('Seats per event:', 'crmevent')); ?></strong>
                            <?php echo (int) ($crmeventPackage['subscription']['quantity'] ?? 0); ?>
                        </p>
                        <a class="btn btn-outline-primary" href="<?php echo esc_url(Route::_('index.php?option=com_crmevent&view=tickets')); ?>">
                            <?php echo esc_html(__('My Tickets', 'crmevent')); ?>
                        </a>
                    </div>
                </div>
            <?php else : ?>
            <div class="card shadow-sm">
                <div class="card-header bg-white fw-semibold"><?php echo esc_html(__('Select package seats', 'crmevent')); ?></div>
                <div class="card-body">
                    <form id="crmevent-package-form" action="<?php echo esc_url(Route::_('index.php?option=com_crmevent&task=registration.purchasePackage')); ?>" method="post">
                        <div class="fw-semibold small mb-1"><?php echo esc_html(__('Package events (check optional events to include them)', 'crmevent')); ?></div>
                        <ul id="crmevent-package-roster" class="list-group mb-3"></ul>
                        <div id="crmevent-package-counts" class="small mb-2"></div>
                        <div id="crmevent-package-ticket-types" class="mb-3"></div>
                        <ul id="crmevent-package-selected-list" class="list-group list-group-flush mb-3"></ul>

                        <div class="border-top pt-3 mb-3">
                            <div class="row g-2 mb-2">
                                <div class="col-6">
                                    <label for="crmevent-package-first-name" class="form-label small"><?php echo esc_html(__('First name', 'crmevent')); ?> *</label>
                                    <input type="text" name="first_name" id="crmevent-package-first-name" class="form-control form-control-sm" required>
                                </div>
                                <div class="col-6">
                                    <label for="crmevent-package-last-name" class="form-label small"><?php echo esc_html(__('Last name', 'crmevent')); ?> *</label>
                                    <input type="text" name="last_name" id="crmevent-package-last-name" class="form-control form-control-sm" required>
                                </div>
                            </div>
                            <div class="mb-2">
                                <label for="crmevent-package-email" class="form-label small"><?php echo esc_html(__('Email', 'crmevent')); ?> *</label>
                                <input type="email" name="email" id="crmevent-package-email" class="form-control form-control-sm" required>
                            </div>
                            <div class="row g-2">
                                <div class="<?php echo RegistrationFields::showBadgeName() ? 'col-6' : 'col-12'; ?>">
                                    <label for="crmevent-package-phone" class="form-label small"><?php echo esc_html(__('Phone', 'crmevent')); ?></label>
                                    <input type="tel" name="phone" id="crmevent-package-phone" class="form-control form-control-sm">
                                </div>
                                <?php if (RegistrationFields::showBadgeName()) : ?>
                                    <div class="col-6">
                                        <label for="crmevent-package-badge" class="form-label small"><?php echo esc_html(__('Badge name', 'crmevent')); ?></label>
                                        <input type="text" name="badge_name" id="crmevent-package-badge" class="form-control form-control-sm">
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <?php RegistrationFields::render(); ?>

                        <?php if ($crmeventPaymentGateway === 'stripe') : ?>
                            <div id="crmevent-package-payment" class="border-top pt-3 mb-3" style="display:none">
                                <label class="form-label small" for="crmevent-package-card"><?php echo esc_html(__('Credit card', 'crmevent')); ?> *</label>
                                <div id="crmevent-package-card" class="form-control form-control-sm py-2"></div>
                                <div id="crmevent-package-card-errors" class="text-danger small mt-1" role="alert"></div>
                            </div>
                        <?php endif; ?>

                        <input type="hidden" name="package_id" value="<?php echo esc_attr($crmeventPackageId); ?>">
                        <input type="hidden" name="selected_seats_by_event" id="crmevent-package-seats-json" value="{}">
                        <input type="hidden" name="ticket_types_by_event" id="crmevent-package-types-json" value="{}">
                        <input type="hidden" name="ticket_types_by_event_format" value="per_seat">
                        <input type="hidden" name="ga_quantities_by_event" id="crmevent-package-ga-json" value="{}">
                        <input type="hidden" name="timeslots_by_event" id="crmevent-package-timeslots-json" value="{}">
                        <input type="hidden" name="payment_method_token" id="crmevent-package-payment-token" value="">
                        <input type="hidden" name="expected_total" id="crmevent-package-expected-total" value="">
                        <div class="d-flex justify-content-between"><span><?php echo esc_html(__('Fees', 'crmevent')); ?></span><span id="crmevent-package-fee">$0.00</span></div>
                        <div class="d-flex justify-content-between align-items-center border-top pt-3 mb-3">
                            <span class="fw-semibold"><?php echo esc_html(__('Total', 'crmevent')); ?></span>
                            <span class="fs-5 fw-bold" id="crmevent-package-total">$0.00</span>
                        </div>
                        <button type="submit" id="crmevent-package-submit" class="btn btn-primary w-100" disabled>
                            <?php echo esc_html(__('Purchase package', 'crmevent')); ?>
                        </button>
                        <?php echo HTMLHelper::_('form.token'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTMLHelper returns WordPress-generated nonce field markup. ?>
                    </form>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if ($crmeventPaymentGateway === 'stripe' && $crmeventStripePubKey !== '') : ?>
    <?php wp_enqueue_script('crmevent-stripe'); ?>
<?php endif; ?>
<div id="crmevent-package-data" data-config="<?php echo esc_attr(wp_json_encode(array(
    'payload' => $crmeventPayload,
    'currency' => (string) $crmeventParams->get('currency', 'USD'),
    'gateway' => $crmeventPaymentGateway,
    'publishable_key' => $crmeventStripePubKey,
    'overlay_label' => __('Overlay maps', 'crmevent'),
    'individual_map_label' => __('Individual map', 'crmevent'),
), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)); ?>" hidden></div>
<?php wp_enqueue_script('crmevent-package'); ?>
