<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

defined('ABSPATH') || exit;

use Alliance\CrmEvent\Compat\HTMLHelper;
use Alliance\CrmEvent\Compat\Route;
use Alliance\CrmEvent\Compat\Text;

?>
<div class="com-crmevent-renewal container my-4">
    <h1 class="h3"><?php echo esc_html(Text::_('COM_CRMEVENT_RENEWAL_TITLE')); ?></h1>
    <?php if (!$this->isLoggedIn) : ?>
        <div class="alert alert-info" role="alert"><?php echo esc_html(Text::_('COM_CRMEVENT_LOGIN_VIEW_SUBSCRIPTIONS')); ?></div>
    <?php elseif ($this->error !== '') : ?>
        <div class="alert alert-danger" role="alert"><?php echo esc_html(Text::_($this->error)); ?></div>
    <?php elseif ($this->quote !== null) : ?>
        <p>
            <?php echo esc_html(Text::_('COM_CRMEVENT_RENEWAL_TOTAL')); ?>
            <?php echo esc_html($this->quote['currency'] . ' ' . $this->quote['total']); ?>
            (<?php echo esc_html(Text::_('COM_CRMEVENT_RENEWAL_FEES')); ?>: <?php echo esc_html($this->quote['fee']); ?>)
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
                <label for="crmevent-renewal-card" class="form-label"><?php echo esc_html(Text::_('COM_CRMEVENT_RENEWAL_CARD')); ?></label>
                <div id="crmevent-renewal-card" class="form-control py-2"></div>
                <div id="crmevent-renewal-error" class="text-danger small mt-1" role="alert"></div>
            </div>
            <button type="submit" class="btn btn-primary" id="crmevent-renewal-submit" disabled>
                <?php echo esc_html(Text::_('COM_CRMEVENT_RENEWAL_SUBMIT')); ?>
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
                output.textContent = <?php echo wp_json_encode(Text::_('COM_CRMEVENT_RENEWAL_STRIPE_UNAVAILABLE'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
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
                    output.textContent = <?php echo wp_json_encode(Text::_('COM_CRMEVENT_RENEWAL_CARD_ERROR'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
                    busy = false;
                    button.disabled = false;
                });
            });
        }());
        </script>
    <?php endif; ?>
    <p>
        <a href="<?php echo esc_url(Route::_('index.php?option=com_crmevent&view=subscriptions')); ?>">
            <?php echo esc_html(Text::_('COM_CRMEVENT_RENEWAL_RETURN')); ?>
        </a>
    </p>
</div>
