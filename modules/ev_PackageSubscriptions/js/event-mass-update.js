window.crmEventAddMassTimes = function (labels) {
    var container = document.getElementById('massupdate_form');
    var form = document.getElementById('MassUpdate');
    if (!container || !form || !labels || document.getElementById('mass_timeslot_start_c')) {
        return;
    }
    var buttons = container.querySelector('#update_button');
    if (!buttons) {
        return;
    }
    var table = document.createElement('table');
    table.className = 'edit view';
    table.style.width = '100%';
    var row = table.insertRow();
    ['start', 'end'].forEach(function (boundary, index) {
        var field = 'timeslot_' + boundary + '_c';
        var label = document.createElement('label');
        label.htmlFor = 'mass_' + field;
        label.textContent = labels[index];
        row.insertCell().appendChild(label);
        var input = document.createElement('input');
        input.type = 'time';
        input.id = 'mass_' + field;
        input.name = field;
        input.step = '60';
        row.insertCell().appendChild(input);
    });
    buttons.closest('table').before(table);
};
