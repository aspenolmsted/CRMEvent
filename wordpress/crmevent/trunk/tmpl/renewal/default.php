<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

defined('ABSPATH') || exit;

use Alliance\CrmEvent\Compat\HTMLHelper;
use Alliance\CrmEvent\Compat\Route;

?>
<div class="com-crmevent-renewal container my-4">
    <h1 class="h3"><?php echo esc_html(__('Renew package subscription', 'crmevent')); ?></h1>
    <?php if (!$this->isLoggedIn) : ?>
        <div class="alert alert-info" role="alert"><?php echo esc_html(__('Log in to view package subscriptions associated with your account email.', 'crmevent')); ?></div>
    <?php elseif ($this->error !== '') : ?>
        <div class="alert alert-danger" role="alert"><?php echo esc_html($this->error); ?></div>
    <?php elseif ($this->quote !== null) : ?>
        <p>
            <?php echo esc_html(__('Renewal total:', 'crmevent')); ?>
            <?php echo esc_html($this->quote['currency'] . ' ' . $this->quote['total']); ?>
            (<?php echo esc_html(__('Fees', 'crmevent')); ?>: <?php echo esc_html($this->quote['fee']); ?>)
        </p>
        <form id="crmevent-renewal-form"
              action="<?php echo esc_url(Route::_('index.php?option=com_crmevent&task=renewal.embeddedStart')); ?>"
              method="post">
            <input type="hidden" name="subscription_id" value="<?php echo esc_attr($this->subscriptionId); ?>">
            <input type="hidden" name="expected_total" value="<?php echo esc_attr($this->quote['total']); ?>">
            <input type="hidden" name="expected_fee" value="<?php echo esc_attr($this->quote['fee']); ?>">
            <input type="hidden" name="expected_currency" value="<?php echo esc_attr($this->quote['currency']); ?>">
            <input type="hidden" name="payment_method_token" id="crmevent-renewal-token" value="">
            <?php echo HTMLHelper::_('form.token'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTMLHelper returns WordPress-generated nonce markup. ?>
            <div class="mb-3">
                <label for="crmevent-renewal-card" class="form-label"><?php echo esc_html(__('Credit card', 'crmevent')); ?></label>
                <div id="crmevent-renewal-card" class="form-control py-2"></div>
                <div id="crmevent-renewal-error" class="text-danger small mt-1" role="alert"></div>
            </div>
            <button type="submit" class="btn btn-primary" id="crmevent-renewal-submit" disabled>
                <?php echo esc_html(__('Pay renewal', 'crmevent')); ?>
            </button>
        </form>
        <?php wp_enqueue_script('crmevent-stripe'); ?>
        <script>
        (function () {
            var form = document.getElementById('crmevent-renewal-form');
            var token = document.getElementById('crmevent-renewal-token');
            var button = document.getElementById('crmevent-renewal-submit');
            var output = document.getElementById('crmevent-renewal-error');
            if (typeof Stripe !== 'function') {
                output.textContent = <?php echo wp_json_encode(__('Card payment is unavailable. Please contact the organizer.', 'crmevent'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
                return;
            }
            var stripe = Stripe(<?php echo wp_json_encode($this->publishableKey, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>);
            var card = stripe.elements().create('card', {hidePostalCode: false});
            card.mount('#crmevent-renewal-card');
            button.disabled = false;
            var busy = false;
            form.addEventListener('submit', function (event) {
                if (busy) {
                    event.preventDefault();
                    return;
                }
                if (token.value) return;
                event.preventDefault();
                busy = true;
                button.disabled = true;
                stripe.createPaymentMethod({type: 'card', card: card}).then(function (result) {
                    if (result.error) {
                        output.textContent = result.error.message;
                        busy = false;
                        button.disabled = false;
                        return;
                    }
                    token.value = result.paymentMethod.id;
                    form.submit();
                }).catch(function () {
                    output.textContent = <?php echo wp_json_encode(__('The card could not be verified. Please try again.', 'crmevent'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
                    busy = false;
                    button.disabled = false;
                });
            });
        }());
        </script>
    <?php endif; ?>
    <p>
        <a href="<?php echo esc_url(Route::_('index.php?option=com_crmevent&view=subscriptions')); ?>">
            <?php echo esc_html(__('Return to My Subscriptions', 'crmevent')); ?>
        </a>
    </p>
</div>
