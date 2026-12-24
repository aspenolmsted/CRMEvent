<?php

/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

$h = static function ($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); };
?>
<div class="com-crmevent-renewal container my-4">
    <h1 class="h3"><?php echo Text::_('COM_CRMEVENT_RENEWAL_TITLE'); ?></h1>
    <?php if ($this->error !== '') : ?>
        <div class="alert alert-danger" role="alert"><?php echo Text::_($this->error); ?></div>
    <?php elseif ($this->quote !== null) : ?>
        <p><?php echo Text::_('COM_CRMEVENT_RENEWAL_TOTAL'); ?>: <?php echo $h($this->quote['currency'] . ' ' . $this->quote['total']); ?>
            (<?php echo Text::_('COM_CRMEVENT_RENEWAL_FEES'); ?>: <?php echo $h($this->quote['fee']); ?>)</p>
        <form id="crmevent-renewal-form" action="<?php echo $h(Route::_('index.php?option=com_crmevent&task=renewal.embeddedStart', false)); ?>" method="post">
            <input type="hidden" name="subscription_id" value="<?php echo $h($this->subscriptionId); ?>">
            <input type="hidden" name="expected_total" value="<?php echo $h($this->quote['total']); ?>">
            <input type="hidden" name="expected_fee" value="<?php echo $h($this->quote['fee']); ?>">
            <input type="hidden" name="expected_currency" value="<?php echo $h($this->quote['currency']); ?>">
            <input type="hidden" name="payment_method_token" id="crmevent-renewal-token">
            <?php echo HTMLHelper::_('form.token'); ?>
            <label for="crmevent-renewal-card"><?php echo Text::_('COM_CRMEVENT_RENEWAL_CARD'); ?></label>
            <div id="crmevent-renewal-card"></div>
            <div id="crmevent-renewal-error" role="alert"></div>
            <button type="submit" class="btn btn-primary" id="crmevent-renewal-submit"><?php echo Text::_('COM_CRMEVENT_RENEWAL_SUBMIT'); ?></button>
        </form>
        <script src="https://js.stripe.com/v3/"></script>
        <script>
        (function () {
            var form = document.getElementById('crmevent-renewal-form');
            var token = document.getElementById('crmevent-renewal-token');
            var button = document.getElementById('crmevent-renewal-submit');
            var output = document.getElementById('crmevent-renewal-error');
            if (typeof Stripe !== 'function') { output.textContent = <?php echo json_encode(Text::_('COM_CRMEVENT_RENEWAL_STRIPE_UNAVAILABLE'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>; button.disabled = true; return; }
            var stripe = Stripe(<?php echo json_encode($this->publishableKey, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>);
            var card = stripe.elements().create('card', {hidePostalCode: false});
            card.mount('#crmevent-renewal-card');
            var busy = false;
            form.addEventListener('submit', function (event) {
                if (busy) { event.preventDefault(); return; }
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
                    output.textContent = <?php echo json_encode(Text::_('COM_CRMEVENT_RENEWAL_CARD_ERROR'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
                    busy = false;
                    button.disabled = false;
                });
            });
        }());
        </script>
    <?php endif; ?>
    <p><a href="<?php echo $h(Route::_('index.php?option=com_crmevent&view=subscriptions', false)); ?>"><?php echo Text::_('COM_CRMEVENT_RENEWAL_RETURN'); ?></a></p>
</div>
