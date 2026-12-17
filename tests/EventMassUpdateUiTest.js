if (!Array.prototype.forEach) {
    Array.prototype.forEach = function (callback) {
        for (var i = 0; i < this.length; i++) callback(this[i], i);
    };
}
var added;
var cells = [];
var buttons = { closest: function () { return { before: function (table) { added = table; } }; } };
var container = { querySelector: function () { return buttons; } };
var nodes = { massupdate_form: container, MassUpdate: {} };
var document = {
    getElementById: function (id) { return nodes[id] || null; },
    createElement: function (tag) {
        if (tag === 'table') {
            return { style: {}, insertRow: function () {
                return { insertCell: function () {
                    var cell = { appendChild: function (node) { this.node = node; if (node.id) nodes[node.id] = node; } };
                    cells.push(cell);
                    return cell;
                } };
            } };
        }
        return {};
    }
};
var window = {};
var file = new ActiveXObject('Scripting.FileSystemObject').OpenTextFile(
    'modules\\ev_PackageSubscriptions\\js\\event-mass-update.js', 1
);
var source = file.ReadAll();
file.Close();
eval(source);
window.crmEventAddMassTimes(['Daily start', 'Daily end']);
if (!added || cells.length !== 4
    || cells[0].node.textContent !== 'Daily start'
    || cells[1].node.name !== 'timeslot_start_c'
    || cells[1].node.type !== 'time'
    || cells[3].node.name !== 'timeslot_end_c'
    || cells[3].node.type !== 'time') {
    throw new Error('Mass-update time controls were not inserted correctly.');
}
eval(source);
window.crmEventAddMassTimes(['Daily start', 'Daily end']);
if (cells.length !== 4) throw new Error('Duplicate mass-update controls were inserted.');
WScript.Echo('Event mass update UI tests passed');
