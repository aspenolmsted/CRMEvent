document.addEventListener('DOMContentLoaded', function () {
    'use strict';
    var seatSelect = document.getElementById('crmevent-target-seat');
    var typeSelect = document.getElementById('crmevent-target-ticket-type');
    var dueEl = document.getElementById('crmevent-exchange-due');
    var donationEl = document.getElementById('crmevent-exchange-donation');
    var paymentSection = document.getElementById('crmevent-payment-section');
    var form = document.getElementById('crmevent-exchange-form');
    var configEl = document.getElementById('crmevent-exchange-data');
    var config = {};
    try {
        config = configEl ? JSON.parse(configEl.getAttribute('data-config') || '{}') : {};
    } catch (error) {
        console.error('CRMEvent: Invalid exchange configuration', error);
        return;
    }
    var oldPrice = Number(config.old_price) || 0;
    var currency = String(config.currency || 'USD');
    var gateway = String(config.gateway || 'none');
    var stripeKey = String(config.publishable_key || '');
    var stripe = null;
    var cardElement = null;

    if (!seatSelect || !typeSelect || !form) {
        return;
    }

    if (gateway === 'stripe' && stripeKey && typeof Stripe !== 'undefined') {
        stripe = Stripe(stripeKey);
        cardElement = stripe.elements().create('card');
        cardElement.mount('#crmevent-card-element');
        cardElement.on('change', function (event) {
            var errorEl = document.getElementById('crmevent-card-errors');
            if (errorEl) {
                errorEl.textContent = event.error ? event.error.message : '';
            }
        });
    }

    function updateOptions() {
        var seatType = seatSelect.options[seatSelect.selectedIndex].getAttribute('data-seat-type');
        var firstAvailable = null;
        Array.prototype.forEach.call(typeSelect.options, function (option) {
            var prices = JSON.parse(option.getAttribute('data-prices') || '{}');
            var price = prices[seatType];
            var matches = Object.prototype.hasOwnProperty.call(prices, seatType) && (typeof price === 'number' || typeof price === 'string') && String(price).trim() !== '' && isFinite(Number(price)) && Number(price) >= 0;
            option.setAttribute('data-price', matches ? String(price) : '');
            option.hidden = !matches;
            option.disabled = !matches;
            if (matches && !firstAvailable) {
                firstAvailable = option;
            }
        });
        if (firstAvailable) {
            firstAvailable.selected = true;
        } else {
            typeSelect.selectedIndex = -1;
        }
        updatePrice();
    }

    function updatePrice() {
        var selected = typeSelect.options[typeSelect.selectedIndex];
        var newPrice = selected ? parseFloat(selected.getAttribute('data-price') || '0') : 0;
        var due = Math.max(0, newPrice - oldPrice);
        var donation = Math.max(0, oldPrice - newPrice);
        if (dueEl) {
            dueEl.textContent = currency + ' ' + due.toFixed(2);
        }
        if (donationEl) {
            donationEl.textContent = donation > 0 ? currency + ' ' + donation.toFixed(2) + ' will be donated.' : '';
        }
        if (paymentSection) {
            paymentSection.style.display = due > 0 && gateway === 'stripe' ? 'block' : 'none';
        }
    }

    seatSelect.addEventListener('change', updateOptions);
    typeSelect.addEventListener('change', updatePrice);
    updateOptions();

    form.addEventListener('submit', async function (event) {
        var selectedOption = typeSelect.options[typeSelect.selectedIndex];
        if (!selectedOption || selectedOption.disabled) {
            event.preventDefault();
            return;
        }
        if (gateway !== 'stripe' || !stripe || !cardElement) {
            return;
        }
        var selected = typeSelect.options[typeSelect.selectedIndex];
        var due = Math.max(0, parseFloat(selected.getAttribute('data-price') || '0') - oldPrice);
        if (due <= 0) {
            return;
        }
        event.preventDefault();
        var submitButton = document.getElementById('crmevent-exchange-submit');
        var errorEl = document.getElementById('crmevent-card-errors');
        if (submitButton) {
            submitButton.disabled = true;
        }
        var result;
        try {
            result = await stripe.createPaymentMethod({type: 'card', card: cardElement});
        } catch (error) {
            if (errorEl) {
                errorEl.textContent = error.message || 'Unable to initialize the card payment.';
            }
            if (submitButton) {
                submitButton.disabled = false;
            }
            return;
        }
        if (result.error) {
            if (errorEl) {
                errorEl.textContent = result.error.message;
            }
            if (submitButton) {
                submitButton.disabled = false;
            }
            return;
        }
        document.getElementById('crmevent-payment-token').value = result.paymentMethod.id;
        form.submit();
    });
});
