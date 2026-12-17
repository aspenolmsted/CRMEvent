const fs = require('fs');
const vm = require('vm');
const assert = require('assert');

const source = fs.readFileSync('modules/ev_EventSeats/views/view.seatpicker.php', 'utf8');
const script = source.match(/<script>\s*([\s\S]*?)<\/script>/)[1];

function run(mode) {
    class Element {
        constructor(tag) {
            this.tag = tag;
            this.children = [];
            this.attributes = {};
            this.listeners = {};
            this.style = {};
            this.value = '';
            this.textContent = '';
        }
        setAttribute(name, value) { this.attributes[name] = value; }
        appendChild(child) { this.children.push(child); return child; }
        add(child) { this.children.push(child); }
        replaceChildren(...children) { this.children = children; this.value = ''; }
        addEventListener(name, fn) { this.listeners[name] = fn; }
        fire(name) { this.listeners[name](); }
        set innerHTML(value) { this.value = value; }
    }
    function Option(text, value) {
        const el = new Element('option');
        el.textContent = text;
        el.value = value;
        return el;
    }
    const data = [
        {id: 's1', name: 'A1', seat_status: 'Available', seat_type: 'Standard'},
        {id: 's2', name: 'A2', seat_status: 'Available', seat_type: 'Premium'},
        {id: 's3', name: 'A3', seat_status: 'Available', seat_type: 'Standard'},
    ];
    const elements = {};
    for (const id of ['picker_seats_data', 'picker_layout_data', 'picker_return_mode',
        'picker_event_id', 'picker_ticket_type', 'picker_ticket_status', 'selectionSummary', 'seatPickerCanvas']) {
        elements[id] = new Element(id);
    }
    elements.picker_seats_data.value = JSON.stringify(data);
    elements.picker_layout_data.value = '{"items":[]}';
    elements.picker_return_mode.value = mode;
    elements.picker_event_id.value = 'event';
    const types = {
        adult: {id: 'adult', name: 'Adult', seat_type_prices: {Standard: 10, Premium: 25}},
        student: {id: 'student', name: 'Student', seat_type_prices: {Standard: 5}},
        free: {id: 'free', name: 'Complimentary', seat_type_prices: {Standard: 0}},
        empty: {id: 'empty', name: 'Empty', seat_type_prices: {}},
    };
    const input = {value: '["s1"]'};
    const opener = {
        closed: false,
        document: {
            forms: {EditView: {selected_seat_ids: input}},
            getElementById: id => id === 'selected_seat_ids' ? input : null,
            querySelectorAll: () => [{value: 's1'}],
        },
        getRegistrationTicketTypes: () => types,
        getPackageTicketTypes: () => types,
        getRegistrationActiveTicket: () => types.adult,
        getPackageActiveTicket: () => types.adult,
        getRegistrationSeatTicket: () => 'adult',
        getPackageSeatTicket: () => 'adult',
        setRegistrationEventSeats: seats => { opener.result = seats; },
        setPackageEventSeats: (eventId, seats) => { opener.eventId = eventId; opener.result = seats; },
    };
    const timers = [];
    const alerts = [];
    const window = {opener, setInterval: fn => timers.push(fn), close: () => {}};
    const document = {
        getElementById: id => elements[id],
        createElement: tag => new Element(tag),
        createElementNS: (namespace, tag) => new Element(tag),
    };
    vm.runInNewContext(script, {window, document, Option, alert: message => alerts.push(message)});
    const select = elements.picker_ticket_type;
    assert.strictEqual(select.value, 'adult');
    assert(select.children.some(option => option.textContent.includes('Premium: $25.00')));
    assert(select.children.some(option => option.textContent.includes('Standard: $0.00')));
    assert(select.children.some(option => option.textContent.includes('no seats available')));
    assert.strictEqual(timers.length, 1, 'a picker must not create a timer per click');
    const [s1, s2, s3] = elements.seatPickerCanvas.children;
    select.value = 'student';
    select.fire('change');
    s2.fire('click');
    assert.strictEqual(alerts.length, 1, 'incompatible selection must be rejected');
    s3.fire('click');
    assert(elements.selectionSummary.textContent.includes('A3 (Student)'));
    select.value = 'adult';
    select.fire('change');
    s2.fire('click');
    window.confirmSelectedSeats();
    assert.deepStrictEqual(JSON.parse(JSON.stringify(opener.result.map(seat => [seat.id, seat.ticketTypeId]))),
        [['s1', 'adult'], ['s3', 'student'], ['s2', 'adult']]);
    assert.strictEqual(opener.result[1].price, 5);
    assert.strictEqual(opener.result[2].price, 25);
    if (mode === 'package') assert.strictEqual(opener.eventId, 'event');
    assert.strictEqual(s1.children[0].attributes.fill, '#2563eb');
}
run('registration');
run('package');
console.log('Staff seat picker UI tests passed');
