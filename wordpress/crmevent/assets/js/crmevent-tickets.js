document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.crmevent-return-form').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            var message = form.getAttribute('data-confirm-message');
            if (message && !window.confirm(message)) {
                event.preventDefault();
            }
        });
    });

    document.querySelectorAll('.crmevent-ticket-qr[data-qr-value]').forEach(function (container) {
        var value = container.getAttribute('data-qr-value');
        if (!value || typeof qrcode !== 'function') {
            return;
        }
        var qr = qrcode(0, 'M');
        qr.addData(value);
        qr.make();
        container.innerHTML = qr.createSvgTag({cellSize: 4, margin: 4, scalable: true});
        var svg = container.querySelector('svg');
        if (svg) {
            svg.setAttribute('width', '160');
            svg.setAttribute('height', '160');
        }
    });
});
