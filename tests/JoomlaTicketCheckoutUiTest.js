const fs = require('fs');
const vm = require('vm');
const assert = require('assert');

class Element {
    constructor(tag = 'div') {
        this.tagName = tag;
        this.children = [];
        this.attributes = {};
        this.style = {};
        this.listeners = {};
        this.value = '';
        this.className = '';
        this.hidden = false;
        this.disabled = false;
        this.checked = false;
        this._text = '';
        this._innerHTML = '';
        this.parentNode = null;
        this._selected = false;
    }
    set innerHTML(value) {
        this._innerHTML = String(value);
        this._text = '';
        this.children = [];
    }
    get innerHTML() { return this._innerHTML; }
    get firstChild() { return this.children[0] || null; }
    get textContent() {
        return this._text + this.children.map(child => child.textContent || '').join('');
    }
    set textContent(value) {
        this._text = String(value);
        this.children = [];
    }
    get options() { return this.tagName === 'select' ? this.children : undefined; }
    get selected() { return this._selected; }
    set selected(value) {
        this._selected = !!value;
        if (this._selected && this.parentNode && this.parentNode.tagName === 'select') {
            this.parentNode.value = this.value;
        }
    }
    get selectedIndex() {
        if (this.tagName !== 'select') return -1;
        return this.children.findIndex(option => option.value === this.value);
    }
    set selectedIndex(index) {
        if (this.tagName !== 'select') return;
        this.value = index >= 0 && this.children[index] ? this.children[index].value : '';
    }
    appendChild(child) {
        child.parentNode = this;
        this.children.push(child);
        if (this.tagName === 'select' && this.children.length === 1) this.value = child.value;
        return child;
    }
    removeChild(child) {
        const index = this.children.indexOf(child);
        if (index >= 0) this.children.splice(index, 1);
        child.parentNode = null;
        return child;
    }
    remove() {
        if (this.parentNode) this.parentNode.removeChild(this);
    }
    setAttribute(name, value) { this.attributes[name] = String(value); }
    getAttribute(name) { return Object.prototype.hasOwnProperty.call(this.attributes, name) ? this.attributes[name] : null; }
    addEventListener(name, callback) { this.listeners[name] = callback; }
    fire(name) {
        if (this.listeners[name]) this.listeners[name]({
            currentTarget: this,
            target: this,
            preventDefault() {},
            stopPropagation() {}
        });
    }
}

function createHarness(templatePath, payload, options = {}) {
    const elements = {};
    const get = id => {
        if (options.missing && options.missing.has(id)) return null;
        if (!elements[id]) elements[id] = new Element(id.includes('svg') || id.includes('map') ? 'svg' : 'div');
        return elements[id];
    };
    const contentId = templatePath.includes('seatmap') ? 'crmevent-map-data' : 'crmevent-package-data';
    get(contentId).textContent = JSON.stringify(payload);
    let activeTypeSelect;
    if (templatePath.includes('seatmap')) {
        activeTypeSelect = elements['crmevent-active-ticket-type'] = new Element('select');
        payload.ticket_types.forEach(type => {
            const option = new Element('option');
            option.value = String(type.id);
            option.textContent = type.name;
            activeTypeSelect.appendChild(option);
        });
    }
    const document = {
        getElementById: get,
        createElement: tag => new Element(tag),
        createElementNS: (namespace, tag) => new Element(tag),
        createTextNode: text => {
            const node = new Element('#text');
            node.textContent = text;
            return node;
        },
        addEventListener(name, callback) {
            if (name === 'DOMContentLoaded') this.ready = callback;
        }
    };
    const source = fs.readFileSync(templatePath, 'utf8');
    let script = source.match(/<script>\s*([\s\S]*?)<\/script>/);
    assert(script, `No inline checkout script found in ${templatePath}`);
    script = script[1];
    if (templatePath.includes('seatmap')) {
        script = script
            .replace('<?php echo json_encode($paymentGateway); ?>', '"none"')
            .replace('<?php echo json_encode($stripePubKey); ?>', '""');
    } else {
        script = script
            .replace("<?php echo json_encode((string) $params->get('currency', 'USD')); ?>", '"USD"')
            .replace('<?php echo json_encode($paymentGateway); ?>', '"none"')
            .replace('<?php echo json_encode($stripePubKey); ?>', '""')
            .replace("<?php echo json_encode(Text::_('COM_CRMEVENT_OVERLAY_MAP')); ?>", '"Overlay"')
            .replace("<?php echo json_encode(Text::_('COM_CRMEVENT_INDIVIDUAL_MAP')); ?>", '"Individual"');
    }
    assert(!script.includes('<?php'), 'Unreplaced PHP expression remains in test script');
    const overlayFile = 'joomla\\com_crmevent\\media\\js\\package-overlay.js';
    const window = {};
    if (!templatePath.includes('seatmap')) {
        vm.runInNewContext(fs.readFileSync(overlayFile, 'utf8'), {window});
    }
    const context = {
        document, window, console, Set, Map, Array, Object, Number, String, Math, JSON, Date, isFinite
    };
    vm.runInNewContext(script, context);
    document.ready();
    return {get, document, activeTypeSelect, window};
}

const ticketTypes = [
    {id: 'adult', name: 'Adult', seat_type_prices: {Standard: 10, Premium: 25}},
    {id: 'student', name: 'Student', seat_type: 'Standard', price: 5}
];
const seats = [
    {id: 's1', name: 'S1', seat_type: 'Standard', seat_status: 'Available', pos_x: 10, pos_y: 10},
    {id: 's2', name: 'S2', seat_type: 'Premium', seat_status: 'Available', pos_x: 30, pos_y: 10},
    {id: 's3', name: 'S3', seat_type: 'Standard', seat_status: 'Available', pos_x: 50, pos_y: 10}
];
const single = createHarness('joomla\\com_crmevent\\site\\tmpl\\seatmap\\default.php', {
    layout: {items: [], areas: [], overview_width: 900, overview_height: 600},
    seats,
    ticket_types: ticketTypes,
    fee_settings: {}
});
const seatGroups = () => single.get('crmevent-seatmap-svg').children.filter(node => node.tagName === 'g');
seatGroups()[0].fire('click');
single.activeTypeSelect.value = 'student';
single.activeTypeSelect.fire('change');
assert.strictEqual(seatGroups()[1].listeners.click, undefined, 'Student must not select an incompatible Premium seat.');
seatGroups()[2].fire('click');
assert.deepStrictEqual(JSON.parse(single.get('crmevent-ticket-type-ids').value), {s1: 'adult', s3: 'student'});
assert.strictEqual(single.get('crmevent-expected-total').value, '15.00', 'Switching types must preserve the first Adult assignment.');

const ga = createHarness('joomla\\com_crmevent\\site\\tmpl\\seatmap\\default.php', {
    event: {venue_id_c: ''},
    layout: {items: [], areas: []},
    seats: [],
    ticket_types: [
        {id: 'adult', name: 'Adult', seat_type_prices: {Standard: 10}},
        {id: 'student', name: 'Student', seat_type_prices: {Standard: 5}}
    ],
    fee_settings: {}
});
const gaInputs = () => {
    const container = ga.get('crmevent-ga-ticket-quantities');
    const result = [];
    container.children.forEach(row => row.children.forEach(label => label.children.forEach(node => {
        if (node.tagName === 'input') result.push(node);
    })));
    return result;
};
const adultQty = gaInputs().find(input => input.getAttribute('aria-label') === 'Adult quantity');
const studentQty = gaInputs().find(input => input.getAttribute('aria-label') === 'Student quantity');
adultQty.value = '1';
adultQty.fire('input');
studentQty.value = '2';
studentQty.fire('input');
assert.deepStrictEqual(JSON.parse(ga.get('crmevent-ticket-type-ids').value), {
    'GA-1': 'adult', 'GA-2': 'student', 'GA-3': 'student'
});
assert.strictEqual(ga.get('crmevent-expected-total').value, '20.00', 'Mixed GA ticket types must be priced per ticket.');

const packageEvents = [
    {
        event_id: 'source', event_name: 'Source', required: true, event: {},
        layout: {items: [], areas: [], overview_width: 900, overview_height: 600},
        seats: [{id: 'source-seat', name: 'S1', seat_type: 'Standard', seat_status: 'Available', pos_x: 10, pos_y: 10}],
        ticket_types: ticketTypes
    },
    {
        event_id: 'target', event_name: 'Target', required: true, event: {},
        layout: {items: [], areas: [], overview_width: 900, overview_height: 600},
        seats: [{id: 'target-seat', name: 'T1', seat_type: 'Premium', seat_status: 'Available', pos_x: 10, pos_y: 10}],
        ticket_types: [
            {id: 'adult', name: 'Adult', seat_type_prices: {Standard: 10, Premium: 30}},
            {id: 'student', name: 'Student', seat_type_prices: {Standard: 5, Premium: 8}}
        ]
    }
];
const pkg = createHarness('joomla\\com_crmevent\\site\\tmpl\\package\\default.php', {
    events: packageEvents,
    overlay_eligible: true,
    fee_settings: {}
});
pkg.get('crmevent-package-event-tabs').children[1].fire('click');
let packageTypeSelect = pkg.get('crmevent-package-ticket-types').children.find(node => node.tagName === 'select');
packageTypeSelect.value = 'student';
packageTypeSelect.fire('change');
assert.strictEqual(pkg.window.getPackageActiveTicket('target').id, 'student');
assert.strictEqual(pkg.window.getPackageTicketTypes('target').adult.id, 'adult');
pkg.get('crmevent-package-event-tabs').children[0].fire('click');
const packageCircles = () => pkg.get('crmevent-package-map').children.filter(node => node.tagName === 'circle' && node.listeners.click);
packageCircles()[0].fire('click');
assert.deepStrictEqual(JSON.parse(pkg.get('crmevent-package-types-json').value), {
    source: {'source-seat': 'adult'},
    target: {'target-seat': 'adult'}
}, 'Overlay must copy the source Adult ID, not the target event’s active Student ID.');

const conflictPackageEvents = JSON.parse(JSON.stringify(packageEvents));
const conflict = createHarness('joomla\\com_crmevent\\site\\tmpl\\package\\default.php', {
    events: conflictPackageEvents,
    overlay_eligible: true,
    fee_settings: {}
});
conflict.get('crmevent-package-map-modes').children[1].fire('click');
conflict.get('crmevent-package-event-tabs').children[1].fire('click');
packageTypeSelect = conflict.get('crmevent-package-ticket-types').children.find(node => node.tagName === 'select');
packageTypeSelect.value = 'student';
packageTypeSelect.fire('change');
conflict.get('crmevent-package-map').children.find(node => node.tagName === 'circle' && node.listeners.click).fire('click');
conflict.get('crmevent-package-event-tabs').children[0].fire('click');
conflict.get('crmevent-package-map-modes').children[0].fire('click');
conflict.get('crmevent-package-map').children.find(node => node.tagName === 'circle' && node.listeners.click).fire('click');
assert(conflict.get('crmevent-package-counts').textContent.includes('different ticket type'), 'Overlay must report conflicting preexisting assignments.');
assert.deepStrictEqual(JSON.parse(conflict.get('crmevent-package-types-json').value), {
    source: {},
    target: {'target-seat': 'student'}
}, 'A conflicting overlay selection must not partially select or overwrite seats.');

const exchangeSource = fs.readFileSync('joomla\\com_crmevent\\site\\tmpl\\exchange\\default.php', 'utf8');
let exchangeScript = exchangeSource.match(/<script>\s*([\s\S]*?)<\/script>/);
assert(exchangeScript, 'No inline exchange script found');
exchangeScript = exchangeScript[1]
    .replace('<?php echo json_encode($oldPrice); ?>', '15')
    .replace('<?php echo json_encode($currency); ?>', '"USD"')
    .replace('<?php echo json_encode($paymentGateway); ?>', '"none"')
    .replace('<?php echo json_encode($stripePubKey); ?>', '""');
assert(!exchangeScript.includes('<?php'), 'Unreplaced PHP expression remains in exchange script');
const exchangeElements = {
    'crmevent-target-seat': new Element('select'),
    'crmevent-target-ticket-type': new Element('select'),
    'crmevent-exchange-due': new Element('span'),
    'crmevent-exchange-donation': new Element('span'),
    'crmevent-payment-section': new Element('div'),
    'crmevent-exchange-form': new Element('form'),
    'crmevent-exchange-submit': new Element('button')
};
[
    {value: 'seat-standard', seatType: 'Standard'},
    {value: 'seat-premium', seatType: 'Premium'}
].forEach(seat => {
    const option = new Element('option');
    option.value = seat.value;
    option.setAttribute('data-seat-type', seat.seatType);
    exchangeElements['crmevent-target-seat'].appendChild(option);
});
[
    {id: 'adult', name: 'Adult', legacySeatType: 'Standard', legacyPrice: '10', prices: '{"Standard":20,"Premium":40}'},
    {id: 'student', name: 'Student', legacySeatType: 'Standard', legacyPrice: '5'}
].forEach(type => {
    const option = new Element('option');
    option.value = type.id;
    option.setAttribute('data-name', type.name);
    option.setAttribute('data-seat-type', type.legacySeatType);
    option.setAttribute('data-price', type.legacyPrice);
    if (type.prices) option.setAttribute('data-seat-type-prices', type.prices);
    exchangeElements['crmevent-target-ticket-type'].appendChild(option);
});
let exchangeReady;
const exchangeDocument = {
    getElementById: id => exchangeElements[id] || null,
    addEventListener(name, callback) { if (name === 'DOMContentLoaded') exchangeReady = callback; }
};
vm.runInNewContext(exchangeScript, {
    document: exchangeDocument, console, Array, Object, Number, String, Math, isFinite
});
exchangeReady();
exchangeElements['crmevent-target-seat'].value = 'seat-premium';
exchangeElements['crmevent-target-seat'].fire('change');
assert.strictEqual(exchangeElements['crmevent-target-ticket-type'].value, 'adult');
assert.strictEqual(exchangeElements['crmevent-target-ticket-type'].options[1].disabled, true, 'Exchange UI must reject incompatible types.');
assert.strictEqual(exchangeElements['crmevent-exchange-due'].textContent, 'USD 25.00', 'Exchange UI must price the target Premium seat from the per-seat map.');

console.log('Joomla ticket checkout UI tests passed');
