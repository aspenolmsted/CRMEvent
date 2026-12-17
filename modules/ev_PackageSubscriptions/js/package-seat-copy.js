window.copyPackageSeats = function (sourceId, button) {
    var events = crmeventQuoteData.events;
    var source = events[sourceId];
    var form = document.forms.enrollForm;
    var output = button.nextElementSibling;
    var selected = Array.prototype.filter.call(document.querySelectorAll('.seatbox'), function (box) {
        return box.dataset.event === sourceId && box.checked && source.seats[box.value];
    });
    if (!selected.length) {
        output.textContent = 'Select seats in the source event first.';
        return;
    }
    var sourceInclude = form.elements['inc[' + sourceId + ']'];
    if (sourceInclude) sourceInclude.checked = true;

    function key(seat) {
        return JSON.stringify([String(seat.section_name || '').trim().toLowerCase(), String(seat.name || '').trim().toLowerCase()]);
    }
    var missing = [];
    var copied = 0;
    Object.keys(events).forEach(function (eventId) {
        var target = events[eventId];
        if (eventId === sourceId || target.general_admission) return;
        var boxes = Array.prototype.filter.call(document.querySelectorAll('.seatbox'), function (box) {
            return box.dataset.event === eventId;
        });
        selected.forEach(function (sourceBox) {
            var sourceSeat = source.seats[sourceBox.value];
            var typeId = window.getPackageSeatTicket(sourceId, sourceBox.value);
            var matches = Object.keys(target.seats).filter(function (id) {
                return key(target.seats[id]) === key(sourceSeat);
            });
            var box = matches.length === 1 && (typeof window.ensurePackageSeatBox === 'function'
                ? window.ensurePackageSeatBox(eventId, matches[0])
                : boxes.find(function (item) { return item.value === matches[0]; }));
            var type = target.types[typeId];
            if (!box || box.disabled || !typeId || !type
                || !Object.prototype.hasOwnProperty.call(type.seat_type_prices, target.seats[box.value].seat_type)
                || (box.checked && window.getPackageSeatTicket(eventId, box.value) !== typeId)) {
                missing.push(target.name + ': ' + (sourceSeat.section_name ? sourceSeat.section_name + ' ' : '') + sourceSeat.name);
                return;
            }
            if (!box.checked) {
                box.checked = true;
                window.setPackageSeatTicket(eventId, box.value, typeId);
                copied++;
            }
            var include = form.elements['inc[' + eventId + ']'];
            if (include) include.checked = true;
        });
    });
    output.textContent = 'Copied ' + copied + ' seat selection(s).'
        + (missing.length ? ' Could not copy: ' + missing.join('; ') + '.' : '');
    form.dispatchEvent(new Event('change', {bubbles: true}));
};
