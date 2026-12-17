if (!Array.prototype.forEach) Array.prototype.forEach = function (f) { for (var i = 0; i < this.length; i++) f(this[i], i); };
if (!Array.prototype.filter) Array.prototype.filter = function (f) { var a = []; for (var i = 0; i < this.length; i++) if (f(this[i], i)) a.push(this[i]); return a; };
if (!Array.prototype.find) Array.prototype.find = function (f) { for (var i = 0; i < this.length; i++) if (f(this[i], i)) return this[i]; };
if (!Object.keys) Object.keys = function (o) { var a = []; for (var k in o) if (o.hasOwnProperty(k)) a.push(k); return a; };
if (!String.prototype.trim) String.prototype.trim = function () { return this.replace(/^\s+|\s+$/g, ''); };
var JSON = {stringify: function (parts) { return parts.join('|'); }};
var window = {};
var ticketChoices = {source: {s1: 'adult', s2: 'student'}, target: {other: 'student'}};
window.getPackageSeatTicket = function (eventId, seatId) { return ticketChoices[eventId][seatId] || ''; };
window.setPackageSeatTicket = function (eventId, seatId, typeId) { ticketChoices[eventId][seatId] = typeId; };
var output = {};
var include = {checked: false};
var changed = false;
var form = {elements: {'inc[target]': include}, dispatchEvent: function () { changed = true; }};
var boxes = [
    {dataset: {event: 'source'}, value: 's1', checked: true},
    {dataset: {event: 'source'}, value: 's2', checked: true},
    {dataset: {event: 'target'}, value: 't1', checked: false},
    {dataset: {event: 'target'}, value: 'other', checked: true}
];
var button = {nextElementSibling: output};
var document = {
    forms: {enrollForm: form},
    getElementById: function () { return output; },
    querySelectorAll: function () { return boxes; }
};
var crmeventQuoteData = {events: {
    source: {seats: {s1: {name: '1', section_name: 'A', seat_type: 'Standard'}, s2: {name: '2', section_name: 'A', seat_type: 'Standard'}}},
    target: {name: 'Target', seats: {
        t1: {name: '1', section_name: 'A', seat_type: 'Standard'},
        t2: {name: '2', section_name: 'A', seat_status: 'Sold', seat_type: 'Standard'},
        other: {name: '3', section_name: 'A', seat_type: 'Standard'}
    }, types: {adult: {seat_type_prices: {Standard: 10}}, student: {seat_type_prices: {Standard: 5}}}}
}};
function Event() {}
var file = new ActiveXObject('Scripting.FileSystemObject').OpenTextFile('modules\\ev_PackageSubscriptions\\js\\package-seat-copy.js', 1);
eval(file.ReadAll());
file.Close();
window.copyPackageSeats('source', button);
if (!boxes[2].checked || ticketChoices.target.t1 !== 'adult'
    || !boxes[3].checked || !include.checked || !changed
    || output.textContent.indexOf('Target: A 2') < 0) {
    throw new Error('Seat copy did not preserve selections, include the target, and report unavailable seats.');
}
boxes[0].checked = false;
boxes[1].checked = false;
window.copyPackageSeats('source', button);
if (output.textContent !== 'Select seats in the source event first.') {
    throw new Error('Missing source selections were not reported beside the button.');
}
boxes[0].checked = true;
boxes[2].checked = false;
boxes[2].disabled = true;
window.copyPackageSeats('source', button);
if (boxes[2].checked || output.textContent.indexOf('Target: A 1') < 0) {
    throw new Error('Unavailable seats were not reported.');
}
boxes[2].disabled = false;
crmeventQuoteData.events.target.seats.duplicate = {name: '1', section_name: 'A'};
window.copyPackageSeats('source', button);
if (boxes[2].checked || output.textContent.indexOf('Target: A 1') < 0) {
    throw new Error('Ambiguous seat matches were not reported.');
}
delete crmeventQuoteData.events.target.seats.duplicate;
delete crmeventQuoteData.events.target.types.adult.seat_type_prices.Standard;
window.copyPackageSeats('source', button);
if (boxes[2].checked || output.textContent.indexOf('Target: A 1') < 0) {
    throw new Error('A ticket type invalid for the target seat was not reported.');
}
crmeventQuoteData.events.target.types.adult.seat_type_prices.Standard = 10;
boxes[2].checked = true;
ticketChoices.target.t1 = 'student';
window.copyPackageSeats('source', button);
if (ticketChoices.target.t1 !== 'student' || output.textContent.indexOf('Target: A 1') < 0) {
    throw new Error('A conflicting existing target ticket selection was not preserved and reported.');
}
WScript.Echo('Package seat copy UI tests passed');
