const assert = require('assert');
const fs = require('fs');
const vm = require('vm');

class Element {
    constructor() {
        this.children = [];
        this.style = {};
        this.attributes = {};
        this.events = {};
        this._text = '';
        this.value = '';
    }
    appendChild(child) { this.children.push(child); }
    insertBefore(child) { this.children.push(child); }
    setAttribute(name, value) { this.attributes[name] = value; }
    getAttribute(name) { return this.attributes[name]; }
    addEventListener(name, callback) { this.events[name] = callback; }
    set textContent(value) { this._text = value; this.children = []; }
    get textContent() { return this._text; }
}

let elements = {};
let observer;
let observers = 0;
class MutationObserver {
    constructor(callback) { this.callback = callback; observer = this; observers++; }
    observe() {}
}
const document = {
    readyState: 'complete',
    documentElement: {},
    getElementById(id) { return elements[id]; },
    createElement() { return new Element(); },
    createTextNode(value) { return {textContent: value}; }
};
const window = {MutationObserver, alert(message) { throw new Error(message); }};
const context = vm.createContext({document, window, MutationObserver});
const source = fs.readFileSync('modules/ev_TicketTypes/js/seat-type-prices.js', 'utf8');
vm.runInContext(source, context);
assert(observer, 'The AJAX observer was not installed.');

function form(raw = '') {
    const parent = new Element();
    const field = new Element();
    field.value = raw;
    field.parentNode = parent;
    elements = {
        seat_type_prices: field,
        seat_type: {value: 'Standard', options: [
            {value: 'Standard', textContent: 'Standard'},
            {value: 'VIP', textContent: 'VIP'}
        ]},
        price: {value: '15.25'}
    };
    observer.callback();
    assert.strictEqual(parent.children.length, 1);
    observer.callback();
    assert.strictEqual(parent.children.length, 1, 'Observer initialized a field twice.');
    return {field, wrapper: parent.children[0]};
}

const first = form();
assert.strictEqual(first.field.value, '', 'Opening the editor must preserve legacy mode.');
first.wrapper.children[1].events.click();
assert.deepStrictEqual(JSON.parse(first.field.value), {Standard: 15.25});
const rows = first.wrapper.children[3].children;
const vipCheck = rows[1].children[0].children[0];
const vipAmount = rows[1].children[1];
vipCheck.checked = true;
vipCheck.events.change();
assert.strictEqual(JSON.parse(first.field.value).VIP, null, 'An unfinished price must not silently become zero.');
vipAmount.value = '32.5';
vipAmount.events.input();
assert.deepStrictEqual(JSON.parse(first.field.value), {Standard: 15.25, VIP: 32.5});
first.wrapper.children[2].events.click();
assert.strictEqual(first.field.value, '', 'Restoring legacy mode must clear the field.');

const existing = form('{"Old Seat":9,"VIP":0}');
assert.strictEqual(existing.wrapper.children[3].children.length, 3, 'Retired seat type must remain editable.');
assert.deepStrictEqual(JSON.parse(existing.field.value), {'Old Seat': 9, VIP: 0});
vm.runInContext(source, context);
assert.strictEqual(observers, 1, 'Repeated AJAX script evaluation installed duplicate observers.');
console.log('Ticket type pricing widget Node tests passed.');
