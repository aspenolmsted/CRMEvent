(function () {
    ['timeslot_start_c', 'timeslot_end_c'].forEach(function (field) {
        YAHOO.util.Event.onAvailable(field + '_minutes', function () {
            var input = document.getElementById(field);
            var hours = document.getElementById(field + '_hours');
            var minutes = document.getElementById(field + '_minutes');
            var original = input.getAttribute('value') || '';
            if (!hours || !/^\d{2}.\d{2}/.test(original)) {
                return;
            }
            var minute = original.substring(3, 5);
            if (!Array.prototype.some.call(minutes.options, function (option) { return option.value === minute; })) {
                minutes.add(new Option(minute, minute));
            }
            hours.value = original.substring(0, 2);
            minutes.value = minute;
            var meridiem = document.getElementById(field + '_meridiem');
            var match = original.match(/(am|pm)/i);
            if (meridiem && match) {
                for (var i = 0; i < meridiem.options.length; i++) {
                    if (meridiem.options[i].value.toLowerCase() === match[1].toLowerCase()) {
                        meridiem.selectedIndex = i;
                        break;
                    }
                }
            }
            window['combo_' + field].update();
            var ready = document.createElement('input');
            ready.type = 'hidden';
            ready.name = field + '_crmevent_ready';
            ready.value = '1';
            input.form.appendChild(ready);
        });
    });
}());
