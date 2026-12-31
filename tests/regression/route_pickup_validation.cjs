const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const source = fs.readFileSync(require.resolve('../../public/js/route-builder.js'), 'utf8');
let popup;
const context = {
    RouteBuilder: function () {},
    window: {Swal: {fire: options => { popup = options.text; }}, FormData: class { get() { return 'value'; } }},
    document: {getElementById: () => null}
};
vm.createContext(context);
vm.runInContext(source.slice(source.indexOf('    RouteBuilder.prototype.validateForm ='), source.indexOf('    RouteBuilder.prototype.submitForm =')), context);
const builder = {pickupEntries: [], form: {querySelectorAll: () => []}, startBindings: {point: {}}, endBindings: {point: {}}};
const validate = () => context.RouteBuilder.prototype.validateForm.call(builder);
assert.equal(validate(), false);
assert.equal(popup, 'Please select at least one pickup point.');
builder.pickupEntries = [{point: null}];
assert.equal(validate(), false);
builder.pickupEntries = [{point: {lat: 23, lng: 72}}];
assert.equal(validate(), true);
delete context.window.Swal;
context.window.alert = message => { popup = message; };
builder.pickupEntries = [];
assert.equal(validate(), false);
assert.equal(popup, 'Please select at least one pickup point.');

vm.runInContext(source.slice(source.indexOf('    RouteBuilder.prototype.loadInitialData ='),
    source.indexOf('    RouteBuilder.prototype.normalizeIncomingRouteJson =')), context);
const fields = ['school_id', 'name', 'route_state', 'route_city', 'driver_id', 'bus_id'];
const errors = Object.fromEntries(fields.map(id => [id, {}]));
context.document.getElementById = id => ({id});
context.getFieldErrorElement = field => errors[field.id];
builder.form.querySelectorAll = () => Object.values(errors);
builder.normalizeIncomingRouteJson = route => route || {};
builder.addPickupRow = point => builder.pickupEntries.push({point});
for (const mode of ['create', 'edit']) {
    popup = null;
    builder.pickupEntries = [];
    const saved = mode === 'edit' ? {pickup_points: [{lat: 23, lng: 72}]} : null;
    context.RouteBuilder.prototype.loadInitialData.call(builder, saved);
    let filled = true;
    context.window.FormData = class { get() { return filled ? 'value' : ''; } };
    if (saved) {
        assert.equal(validate(), true, 'Edit accepts an existing pickup');
        builder.pickupEntries.pop();
    }
    filled = false;
    const notifications = [];
    context.window.notify = (_, message) => notifications.push(message);
    builder.startBindings.point = builder.endBindings.point = null;
    assert.equal(validate(), false);
    assert.deepEqual(notifications, [], mode + ': no map alerts while fields are invalid');
    for (const id of fields) assert.ok(errors[id].textContent, mode + ': ' + id);
    assert.equal(popup, null, mode + ': field errors must come first');
    filled = true;
    assert.equal(validate(), false);
    assert.deepEqual(notifications, ['Please choose a start point.', 'Please choose an end point.']);
    assert.equal(popup, null);
    builder.startBindings.point = builder.endBindings.point = {};
    assert.equal(validate(), false);
    assert.equal(popup, 'Please select at least one pickup point.');
    assert.ok(Object.values(errors).every(error => !error.textContent));
}
