function control(value) {
    return {
        value: value || '',
        callbacks: {},
        addEventListener: function (name, callback) { this.callbacks[name] = callback; }
    };
}
function row(name, program, date, checkbox) {
    var attrs = {'data-name': name, 'data-program': program, 'data-date': date};
    return {
        style: {},
        getAttribute: function (name) { return attrs[name]; },
        querySelector: function () { return checkbox; }
    };
}
var first = {checked: false, disabled: false, addEventListener: function () {}};
var second = {checked: false, disabled: false, addEventListener: function () {}};
var assigned = null;
var rows = [
    row('First Concert', 'program-1', '2026-06-30', first),
    row('Second Concert', 'program-1', '2026-07-02', second),
    row('Existing Concert', 'program-1', '2026-07-03', assigned)
];
var search = control(), program = control(), from = control(), to = control();
var select = control(), clear = control(), count = {};
var elements = {
    'assign-events-table': {tBodies: [{rows: rows}]},
    'assign-search': search, 'assign-program': program, 'assign-from': from, 'assign-to': to,
    'assign-select-visible': select, 'assign-clear': clear, 'assign-count': count
};
var document = {getElementById: function (id) { return elements[id]; }};
if (!String.prototype.trim) String.prototype.trim = function () { return this.replace(/^\s+|\s+$/g, ''); };
var file = new ActiveXObject('Scripting.FileSystemObject').OpenTextFile('modules\\ev_TicketTypes\\js\\assign-events.js', 1);
eval(file.ReadAll());
file.Close();
search.value = 'first';
search.callbacks.input();
select.callbacks.click();
if (!first.checked || second.checked || rows[1].style.display !== 'none' || count.textContent !== '1') throw new Error('Search selection failed.');
search.value = '';
from.value = '2026-07-01';
to.value = '2026-07-02';
program.value = 'program-1';
from.callbacks.change();
select.callbacks.click();
if (!first.checked || !second.checked || rows[0].style.display !== 'none' || rows[2].style.display !== 'none' || count.textContent !== '2') {
    throw new Error('Date filtering or preservation of hidden selections failed.');
}
clear.callbacks.click();
if (first.checked || second.checked || count.textContent !== '0') throw new Error('Clear did not clear hidden selections.');
WScript.Echo('Ticket type bulk assignment UI tests passed');
