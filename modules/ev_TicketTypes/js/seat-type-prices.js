(function () {
    function setup() {
        var field = document.getElementById('seat_type_prices');
        var seat = document.getElementById('seat_type');
        var price = document.getElementById('price');
        if (!field || !seat || !price || field.getAttribute('data-crmevent-prices-ready')) return;

        var raw = field.value.trim();
        var values;
        try {
            values = raw ? JSON.parse(raw) : {};
            if (!values || Array.isArray(values) || typeof values !== 'object') return;
            if (Object.keys(values).some(function (key) {
                return !key.trim() || typeof values[key] !== 'number' || !Number.isFinite(values[key]) || values[key] < 0;
            })) return;
        } catch (e) {
            return;
        }
        field.setAttribute('data-crmevent-prices-ready', '1');
        values = Object.assign(Object.create(null), values);

        var wrapper = document.createElement('div');
        var status = document.createElement('p');
        var configure = document.createElement('button');
        var legacy = document.createElement('button');
        var rows = document.createElement('div');
        configure.type = legacy.type = 'button';
        configure.textContent = 'Configure prices by seat type';
        legacy.textContent = 'Use single Seat Type and Ticket Price';
        wrapper.appendChild(status);
        wrapper.appendChild(configure);
        wrapper.appendChild(legacy);
        wrapper.appendChild(rows);
        field.parentNode.insertBefore(wrapper, field.nextSibling);
        field.style.display = 'none';

        var active = raw !== '';
        function render() {
            status.textContent = active ? 'Only checked seat types are available at these prices.' : 'Using the single Seat Type and Ticket Price above.';
            configure.style.display = active ? 'none' : '';
            legacy.style.display = active ? '' : 'none';
            rows.textContent = '';
            if (!active) return;
            var labels = Object.create(null);
            Array.prototype.forEach.call(seat.options, function (option) {
                if (option.value) labels[option.value] = option.textContent;
            });
            Object.keys(values).forEach(function (key) {
                if (!Object.prototype.hasOwnProperty.call(labels, key)) labels[key] = key;
            });
            Object.keys(labels).forEach(function (key) {
                var row = document.createElement('div');
                var label = document.createElement('label');
                var check = document.createElement('input');
                var amount = document.createElement('input');
                check.type = 'checkbox';
                check.checked = Object.prototype.hasOwnProperty.call(values, key);
                amount.type = 'number';
                amount.min = '0';
                amount.step = 'any';
                amount.value = check.checked ? values[key] : '';
                amount.disabled = !check.checked;
                amount.setAttribute('aria-label', labels[key] + ' price');
                label.appendChild(check);
                label.appendChild(document.createTextNode(' ' + labels[key] + ' '));
                row.appendChild(label);
                row.appendChild(amount);
                rows.appendChild(row);
                function update() {
                    if (check.checked) {
                        values[key] = amount.value === '' ? null : Number(amount.value);
                    } else {
                        delete values[key];
                    }
                    amount.disabled = !check.checked;
                    field.value = JSON.stringify(values);
                }
                check.addEventListener('change', update);
                amount.addEventListener('input', update);
            });
        }
        configure.addEventListener('click', function () {
            var amount = price.value.trim();
            if (!seat.value || !/^\d+(?:\.\d+)?$/.test(amount) || !Number.isFinite(Number(amount))) {
                window.alert('Enter a non-negative, unformatted Ticket Price and select a Seat Type first.');
                return;
            }
            values = Object.create(null);
            values[seat.value] = Number(amount);
            field.value = JSON.stringify(values);
            active = true;
            render();
        });
        legacy.addEventListener('click', function () {
            field.value = '';
            values = Object.create(null);
            active = false;
            render();
        });
        render();
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', setup);
    } else {
        setup();
    }
    if (window.MutationObserver && !window.crmEventPricingObserver) {
        window.crmEventPricingObserver = new MutationObserver(setup);
        window.crmEventPricingObserver.observe(document.documentElement, {childList: true, subtree: true});
    }
}());
