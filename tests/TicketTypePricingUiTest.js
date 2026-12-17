if (!String.prototype.trim) String.prototype.trim = function () { return this.replace(/^\s+|\s+$/g, ''); };
if (!Array.prototype.forEach) Array.prototype.forEach = function (callback) { for (var i = 0; i < this.length; i++) callback(this[i], i); };
if (!Array.prototype.some) Array.prototype.some = function (callback) { for (var i = 0; i < this.length; i++) if (callback(this[i], i)) return true; return false; };
if (!Array.isArray) Array.isArray = function (value) { return Object.prototype.toString.call(value) === '[object Array]'; };
if (!Object.keys) Object.keys = function (value) { var keys = []; for (var key in value) if (Object.prototype.hasOwnProperty.call(value, key)) keys.push(key); return keys; };
if (!Object.create) Object.create = function () { return {}; };
if (!Object.assign) Object.assign = function (target, source) { for (var key in source) if (Object.prototype.hasOwnProperty.call(source, key)) target[key] = source[key]; return target; };
if (!Number.isFinite) Number.isFinite = function (value) { return typeof value === 'number' && isFinite(value); };
if (typeof JSON === 'undefined') JSON = {stringify: function (value) {
    var parts = [];
    for (var key in value) if (Object.prototype.hasOwnProperty.call(value, key)) parts.push('"' + key + '":' + value[key]);
    return '{' + parts.join(',') + '}';
}};
function element() {
    return {
        children: [], style: {}, attributes: {}, events: {},
        appendChild: function (child) { this.children.push(child); },
        getAttribute: function (key) { return this.attributes[key]; },
        setAttribute: function (key, value) { this.attributes[key] = value; },
        addEventListener: function (name, callback) { this.events[name] = callback; }
    };
}
var observerCallback;
function MutationObserver(callback) { observerCallback = callback; this.observe = function () {}; }
var window = {MutationObserver: MutationObserver, alert: function (message) { throw new Error(message); }};
var elements = {};
var document = {
    readyState: 'complete',
    documentElement: {},
    getElementById: function (id) { return elements[id]; },
    createElement: element,
    createTextNode: function (text) { return {textContent: text}; }
};
var file = new ActiveXObject('Scripting.FileSystemObject').OpenTextFile('modules\\ev_TicketTypes\\js\\seat-type-prices.js', 1);
eval(file.ReadAll());
file.Close();
if (!observerCallback) throw new Error('AJAX observer was not installed.');
function ajaxForm() {
    var parent = {insertions: 0, insertBefore: function (child) { this.wrapper = child; this.insertions++; }};
    var field = element();
    field.value = '';
    field.parentNode = parent;
    var seat = {value: 'Standard', options: [{value: 'Standard', textContent: 'Standard'}, {value: 'VIP', textContent: 'VIP'}]};
    elements = {seat_type_prices: field, seat_type: seat, price: {value: '15.00'}};
    observerCallback();
    if (parent.insertions !== 1 || field.style.display !== 'none') throw new Error('Late AJAX form was not enhanced.');
    observerCallback();
    if (parent.insertions !== 1) throw new Error('AJAX form was enhanced twice.');
    parent.wrapper.children[1].events.click();
    if (field.value !== '{"Standard":15}') throw new Error('Legacy price was not preserved.');
    return field;
}
ajaxForm();
ajaxForm();
WScript.Echo('Ticket type AJAX editor tests passed');
