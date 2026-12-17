if (!Array.prototype.forEach) Array.prototype.forEach = function (callback) {
    for (var i = 0; i < this.length; i++) callback(this[i], i);
};
if (!Array.prototype.filter) Array.prototype.filter = function (callback) {
    var result = [];
    for (var i = 0; i < this.length; i++) if (callback(this[i], i)) result.push(this[i]);
    return result;
};
if (!Array.prototype.some) Array.prototype.some = function (callback) {
    for (var i = 0; i < this.length; i++) if (callback(this[i], i)) return true;
    return false;
};
if (!Array.isArray) Array.isArray = function (value) {
    return Object.prototype.toString.call(value) === '[object Array]';
};
var window = {};
var fso = new ActiveXObject('Scripting.FileSystemObject');
var helperFile = fso.OpenTextFile('joomla\\com_crmevent\\media\\js\\package-overlay.js', 1);
eval(helperFile.ReadAll());
helperFile.Close();

function priceForSeatType(type, seatType) {
    var prices = type.seat_type_prices || {};
    return Object.prototype.hasOwnProperty.call(prices, seatType) ? Number(prices[seatType]) : null;
}
function eventId(event) { return String(event.event_id); }
function seats(event) { return event.seats; }
function ticketTypes(event) { return event.ticket_types; }

var sourceType = {id: 'type-shared', seat_type_prices: {Standard: 10, Balcony: 15}};
var source = {
    event_id: 'source',
    event_name: 'Source',
    seats: [{id: 's-1', pos_x: 100, pos_y: 200, seat_type: 'Standard', seat_status: 'Available'}],
    ticket_types: [sourceType],
    active_ticket_type_id: 'type-shared'
};
var firstTarget = {
    event_id: 'target-1',
    event_name: 'Target 1',
    seats: [{id: 't-1', pos_x: 100, pos_y: 200, seat_type: 'Standard', seat_status: 'Available'}],
    ticket_types: [
        {id: 'type-shared', seat_type_prices: {Standard: 20}},
        {id: 'target-active', seat_type_prices: {Standard: 99}}
    ],
    active_ticket_type_id: 'target-active'
};
var secondTarget = {
    event_id: 'target-2',
    event_name: 'Target 2',
    seats: [{id: 't-2', pos_x: 100, pos_y: 200, seat_type: 'Balcony', seat_status: 'Available'}],
    ticket_types: [
        {id: 'type-shared', seat_type_prices: {Balcony: 30}},
        {id: 'other-active', seat_type_prices: {Balcony: 55}}
    ],
    active_ticket_type_id: 'other-active'
};
var assignments = {source: {}, 'target-1': {}, 'target-2': {}};
var common = {
    sourceSeat: source.seats[0],
    sourceTicketTypeId: source.active_ticket_type_id,
    targets: [source, firstTarget, secondTarget],
    getEventId: eventId,
    getSeats: seats,
    getTicketTypes: ticketTypes,
    getAssignedTypeId: function (id, seatId) { return assignments[id][seatId] || ''; },
    getTicketTypeSeatPrice: priceForSeatType
};

var plan = window.CRMEventPackageOverlay.plan(common);
if (!plan.valid || plan.picks.length !== 3
    || plan.picks.some(function (pick) { return pick.ticketTypeId !== 'type-shared'; })) {
    throw new Error('Overlay did not copy the source ticket type to every matching event seat.');
}

assignments['target-1']['t-1'] = 'target-active';
plan = window.CRMEventPackageOverlay.plan(common);
if (plan.valid || plan.picks.length !== 2
    || assignments['target-1']['t-1'] !== 'target-active'
    || plan.conflicts.join(' ').indexOf('different ticket type') < 0) {
    throw new Error('Overlay overwrote a conflicting selection or silently accepted a partial copy.');
}

assignments['target-1']['t-1'] = '';
secondTarget.ticket_types = [{id: 'other-active', seat_type_prices: {Balcony: 55}}];
plan = window.CRMEventPackageOverlay.plan(common);
if (plan.valid || plan.conflicts.join(' ').indexOf('missing or incompatible') < 0) {
    throw new Error('Overlay did not report a copied ticket type that is missing or incompatible.');
}

secondTarget.ticket_types = [{id: 'type-shared', seat_type_prices: {Balcony: 30}}];
secondTarget.seats = [];
plan = window.CRMEventPackageOverlay.plan(common);
if (plan.valid || plan.conflicts.join(' ').indexOf('no matching seat') < 0) {
    throw new Error('Overlay did not report a missing target seat before making selections.');
}

WScript.Echo('Joomla package overlay ticket type tests passed');
