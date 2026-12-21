const fs = require('fs');
const vm = require('vm');
const assert = require('assert');

class Element {
    constructor(tag = 'div') {
        this.tagName = tag;
        this.children = [];
        this.attributes = {};
        this.style = {};
        this.dataset = {};
        this.listeners = {};
        this.value = '';
        this.textContent = '';
    }
    set innerHTML(value) { this.children = []; }
    get firstChild() { return this.children[0]; }
    appendChild(child) {
        this.children.push(child);
        if (this.tagName === 'select' && this.children.length === 1) this.value = child.value;
        return child;
    }
    removeChild(child) { this.children.splice(this.children.indexOf(child), 1); }
    setAttribute(key, value) { this.attributes[key] = String(value); }
    getAttribute(key) { return this.attributes[key] || ''; }
    addEventListener(name, fn) { this.listeners[name] = fn; }
    fire(name) { if (this.listeners[name]) this.listeners[name]({currentTarget: this, preventDefault() {}}); }
}

function setup(file, config, ga) {
    const elements = {};
    const get = id => elements[id] || (elements[id] = new Element());
    const dataId = file.includes('seatmap') ? 'crmevent-map-data' : 'crmevent-package-data';
    get(dataId).setAttribute('data-config', JSON.stringify(config));
    const select = get('crmevent-ticket-type');
    select.value = 'adult';
    if (ga) get('crmevent-ga-quantity').value = '0';
    const missing = new Set(['crmevent-card-element', 'crmevent-package-card', 'crmevent-timeslot']);
    if (!ga) missing.add('crmevent-ga-quantity');
    let ready;
    const document = {
        getElementById: id => missing.has(id) ? null : get(id),
        querySelectorAll: selector => selector === '.crmevent-ticket-type' ? [select] : [],
        createElement: tag => new Element(tag),
        createElementNS: (ns, tag) => new Element(tag),
        createTextNode: text => ({textContent: text}),
        addEventListener: (event, fn) => { if (event === 'DOMContentLoaded') ready = fn; }
    };
    vm.runInNewContext(fs.readFileSync(file, 'utf8'), {document, console, Set, Map, Array, Object, Number, String, Math, JSON, Date, isFinite});
    ready();
    return {get, select};
}

const types = [
    {id: 'adult', name: 'Adult', seat_type_prices: {Standard: 10, Premium: 25}},
    {id: 'child', name: 'Child', seat_type: 'Standard', price: 5}
];
const seats = [
    {id: 's1', name: 'S1', seat_type: 'Standard', seat_status: 'Available', pos_x: 10, pos_y: 10},
    {id: 's2', name: 'S2', seat_type: 'Premium', seat_status: 'Available', pos_x: 30, pos_y: 10},
    {id: 's3', name: 'S3', seat_type: 'Standard', seat_status: 'Available', pos_x: 50, pos_y: 10}
];
const single = setup('wordpress\\crmevent\\trunk\\assets\\js\\crmevent-seatmap.js', {payload: {seats, ticket_types: types}, gateway: 'none'}, false);
function singleSeat(index) { return single.get('crmevent-seatmap-svg').children.filter(e => e.tagName === 'g')[index]; }
singleSeat(0).fire('click');
single.select.value = 'child'; single.select.fire('change');
assert(!singleSeat(1).listeners.click, 'incompatible seat must not be selectable');
singleSeat(2).fire('click');
assert.deepStrictEqual(JSON.parse(single.get('crmevent-ticket-type-ids').value), {s1: 'adult', s3: 'child'});
assert.strictEqual(single.get('crmevent-expected-total').value, '15.00');
singleSeat(0).fire('click');
assert.deepStrictEqual(JSON.parse(single.get('crmevent-ticket-type-ids').value), {s3: 'child'});
const emptyMap = setup('wordpress\\crmevent\\trunk\\assets\\js\\crmevent-seatmap.js', {
    payload: {seats, ticket_types: [{id: 'adult', seat_type: 'Standard', price: 10, seat_type_prices: {}}]}, gateway: 'none'
}, false);
assert(!emptyMap.get('crmevent-seatmap-svg').children.filter(e => e.tagName === 'g')[0].listeners.click, 'explicit empty price map must not use legacy pricing');

const ga = setup('wordpress\\crmevent\\trunk\\assets\\js\\crmevent-seatmap.js', {payload: {ticket_types: types}, gateway: 'none'}, true);
ga.get('crmevent-ga-quantity').value = '1'; ga.get('crmevent-ga-quantity').fire('input');
ga.select.value = 'child'; ga.select.fire('change');
ga.get('crmevent-ga-quantity').value = '2'; ga.get('crmevent-ga-quantity').fire('input');
assert.deepStrictEqual(JSON.parse(ga.get('crmevent-ticket-type-ids').value), {'GA-1': 'adult', 'GA-2': 'child'});
assert.strictEqual(ga.get('crmevent-expected-total').value, '15.00');

const events = [
    {event_id: 'e1', required: true, seats, ticket_types: types, event: {}},
    {event_id: 'e2', required: true, seats: seats.map(s => ({...s, id: 't' + s.id.slice(1)})), ticket_types: types, event: {}}
];
const pkg = setup('wordpress\\crmevent\\trunk\\assets\\js\\crmevent-package.js', {payload: {events, overlay_eligible: true}, gateway: 'none'}, false);
function packageSeat(index) { return pkg.get('crmevent-package-map').children.filter(e => e.tagName === 'circle' && e.listeners.click)[index]; }
pkg.get('crmevent-package-event-tabs').children[1].fire('click');
let targetType = pkg.get('crmevent-package-ticket-types').children.find(e => e.tagName === 'select');
targetType.value = 'child'; targetType.fire('change');
pkg.get('crmevent-package-event-tabs').children[0].fire('click');
packageSeat(0).fire('click');
assert.deepStrictEqual(JSON.parse(pkg.get('crmevent-package-types-json').value), {e1: {s1: 'adult'}, e2: {t1: 'adult'}});
const typeSelect = pkg.get('crmevent-package-ticket-types').children.find(e => e.tagName === 'select');
typeSelect.value = 'child'; typeSelect.fire('change');
packageSeat(1).fire('click');
assert.deepStrictEqual(JSON.parse(pkg.get('crmevent-package-types-json').value), {e1: {s1: 'adult', s3: 'child'}, e2: {t1: 'adult', t3: 'child'}});
assert.strictEqual(pkg.get('crmevent-package-expected-total').value, '30.00');

const conflictEvents = [
    {event_id: 'e1', required: true, seats, ticket_types: types, event: {}},
    {event_id: 'e2', required: true, seats: events[1].seats, ticket_types: [types[0]], event: {}}
];
const conflict = setup('wordpress\\crmevent\\trunk\\assets\\js\\crmevent-package.js', {payload: {events: conflictEvents, overlay_eligible: true}, gateway: 'none'}, false);
const conflictSelect = conflict.get('crmevent-package-ticket-types').children.find(e => e.tagName === 'select');
conflictSelect.value = 'child'; conflictSelect.fire('change');
conflict.get('crmevent-package-map').children.find(e => e.tagName === 'circle' && e.listeners.click).fire('click');
assert(conflict.get('crmevent-package-counts').textContent.includes('conflict'), 'copy conflicts must be reported');
assert.deepStrictEqual(JSON.parse(conflict.get('crmevent-package-types-json').value), {e1: {}, e2: {}});

const existing = setup('wordpress\\crmevent\\trunk\\assets\\js\\crmevent-package.js', {payload: {events, overlay_eligible: true}, gateway: 'none'}, false);
existing.get('crmevent-package-map-modes').children[1].fire('click');
existing.get('crmevent-package-event-tabs').children[1].fire('click');
targetType = existing.get('crmevent-package-ticket-types').children.find(e => e.tagName === 'select');
targetType.value = 'child'; targetType.fire('change');
existing.get('crmevent-package-map').children.find(e => e.tagName === 'circle' && e.listeners.click).fire('click');
existing.get('crmevent-package-event-tabs').children[0].fire('click');
existing.get('crmevent-package-map-modes').children[0].fire('click');
existing.get('crmevent-package-map').children.find(e => e.tagName === 'circle' && e.listeners.click).fire('click');
assert(existing.get('crmevent-package-counts').textContent.includes('conflict'), 'preexisting conflicting assignment must be reported');
assert.deepStrictEqual(JSON.parse(existing.get('crmevent-package-types-json').value), {e1: {}, e2: {t1: 'child'}});

const missingEvents = [events[0], {...events[1], seats: events[1].seats.slice(1)}];
const missing = setup('wordpress\\crmevent\\trunk\\assets\\js\\crmevent-package.js', {payload: {events: missingEvents, overlay_eligible: true}, gateway: 'none'}, false);
missing.get('crmevent-package-map').children.find(e => e.tagName === 'circle' && e.listeners.click).fire('click');
assert(missing.get('crmevent-package-counts').textContent.includes('conflict'), 'missing matching seat must be reported');
assert.deepStrictEqual(JSON.parse(missing.get('crmevent-package-types-json').value), {e1: {}, e2: {}});

const incompatibleEvents = [events[0], {...events[1], ticket_types: [{id: 'adult', seat_type_prices: {Standard: 10}}]}];
const incompatible = setup('wordpress\\crmevent\\trunk\\assets\\js\\crmevent-package.js', {payload: {events: incompatibleEvents, overlay_eligible: true}, gateway: 'none'}, false);
incompatible.get('crmevent-package-map').children.filter(e => e.tagName === 'circle' && e.listeners.click)[1].fire('click');
assert(incompatible.get('crmevent-package-counts').textContent.includes('conflict'), 'incompatible target seat type must be reported');
assert.deepStrictEqual(JSON.parse(incompatible.get('crmevent-package-types-json').value), {e1: {}, e2: {}});

const gaPackage = setup('wordpress\\crmevent\\trunk\\assets\\js\\crmevent-package.js', {
    payload: {events: [{event_id: 'ga', required: true, general_admission: true, ticket_types: types, event: {}}]}, gateway: 'none'
}, false);
let packageGaInput = gaPackage.get('crmevent-package-ga').children.find(e => e.tagName === 'input');
packageGaInput.value = '1'; packageGaInput.fire('input');
const gaSelect = gaPackage.get('crmevent-package-ticket-types').children.find(e => e.tagName === 'select');
gaSelect.value = 'child'; gaSelect.fire('change');
packageGaInput = gaPackage.get('crmevent-package-ga').children.find(e => e.tagName === 'input');
packageGaInput.value = '2'; packageGaInput.fire('input');
assert.deepStrictEqual(JSON.parse(gaPackage.get('crmevent-package-types-json').value), {ga: {'GA-1': 'adult', 'GA-2': 'child'}});
assert.strictEqual(gaPackage.get('crmevent-package-expected-total').value, '15.00');
console.log('WordPress checkout UI tests passed');
