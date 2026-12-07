const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const script = path.join(__dirname, '../assets/js/booking-desk.js');
assert.ok(fs.existsSync(script), 'Booking editor must provide live extension totals');
function render(mode, checkout, overrides = {}) {
  const events = {};
  const fields = {
    room_id: {value: '1', selectedOptions: [{dataset: {capacity: '10', rate: '3000'}}]},
    num_guests: {max: '10'}, check_in: {value: '2027-01-10'},
    check_out: {value: checkout, setCustomValidity(value) {this.error = value;}}
  };
  const output = {textContent: ''};
  const form = {
    dataset: {bookingEditor: mode, currentRoom: '1', currentIn: '2027-01-10', currentOut: '2027-01-11', total: '3000', paid: '1000', ...overrides},
    elements: {namedItem: name => fields[name]},
    querySelector: () => output
  };
  vm.runInNewContext(fs.readFileSync(script, 'utf8'), {
    document: {querySelectorAll: selector => selector === '[data-booking-editor]' ? [form] : [], addEventListener: (name, fn) => {events[name] = fn;}},
    Intl, Date, Number, Math
  });
  return {form, fields, output, events};
}
let view = render('extend', '2027-01-12');
assert.match(view.output.textContent, /1 extra night/);
assert.match(view.output.textContent, /6,000/);
assert.match(view.output.textContent, /5,000/);
assert.match(view.output.textContent, /No new reservation fee/);
assert.equal(view.fields.check_out.error, '');
view = render('extend', '2027-01-14');
assert.match(view.output.textContent, /3 extra nights/);
assert.match(view.output.textContent, /12,000/);
assert.match(view.output.textContent, /11,000/);
for (const date of ['2027-01-11', '2027-01-09', '']) {
  view = render('extend', date);
  assert.ok(view.fields.check_out.error);
}
view = render('edit', '2027-01-11', {total: '4500'});
assert.match(view.output.textContent, /4,500/);
view.fields.room_id.value = '2';
view.fields.room_id.selectedOptions = [{dataset: {capacity: '4', rate: '2000'}}];
view.events.change({target: {closest: () => view.form}});
assert.equal(view.fields.num_guests.max, '4');
assert.match(view.output.textContent, /2,000/);
view.fields.check_out.value = '2027-01-12';
view.events.input({target: {closest: () => view.form}});
assert.match(view.output.textContent, /4,000/);
console.log('PASS extension pricing, invalid dates, unchanged historical total and room capacity preview');
function payment(value) {
  const events = {};
  const field = {value, dataset: {max: '10000'}, addEventListener: (name, fn) => {events[name] = fn;},
    setCustomValidity(value) {this.error = value;}, reportValidity() {this.reported = true;}};
  vm.runInNewContext(fs.readFileSync(script, 'utf8'), {
    document: {querySelectorAll: selector => selector === '[data-payment-amount]' ? [field] : [], addEventListener() {}},
    Intl, Date, Number, Math
  });
  return {field, events};
}
let pay = payment('3000');
assert.equal(pay.field.value, '3,000.00', 'Display uses grouped peso decimals');
pay.field.value = '1234.50';
pay.events.blur();
assert.equal(pay.field.value, '1,234.50');
pay.field.value = '8000';
let prevented = false;
pay.events.keydown({key: 'Enter', preventDefault() {prevented = true;}});
assert.equal(pay.field.value, '8,000.00');
assert.ok(prevented, 'Enter formats rather than submitting money');
for (const value of ['3,00', '1e3', '-5', '', '0', '10000.01', '1.234', '3000abc']) {
  pay.field.value = value;
  pay.events.input();
  assert.ok(pay.field.error, 'Invalid or over-balance amount rejected: ' + value);
}
pay.field.value = '0.01';
pay.events.blur();
assert.equal(pay.field.error, '');
assert.equal(pay.field.value, '0.01');
console.log('PASS currency formatting on load/blur/Enter, no Enter-submit, decimals and invalid amount rejection');
const refundEvents = {};
const refundFields = {cancel_reason: {value: 'guest'}, refund_method: {}, refund_proof: {}, admin_password: {}};
const refundOutput = {textContent: ''};
const refundForm = {
  dataset: {paid: '1000', fee: '1000'},
  elements: {namedItem: name => refundFields[name]},
  querySelector: () => refundOutput,
  addEventListener: (name, fn) => {refundEvents[name] = fn;}
};
vm.runInNewContext(fs.readFileSync(script, 'utf8'), {
  document: {querySelectorAll: selector => selector === '[data-refund-form]' ? [refundForm] : [], addEventListener() {}},
  Intl, Date, Number, Math
});
assert.equal(refundFields.refund_proof.required, false, 'Zero refund must not demand nonexistent transfer proof');
assert.match(refundOutput.textContent, /No money/);
refundFields.cancel_reason.value = 'homestay';
refundEvents.change();
assert.equal(refundFields.refund_proof.required, true, 'Positive refund requires new proof');
assert.equal(refundFields.admin_password.required, true);
assert.equal(refundFields.refund_method.required, true);
assert.match(refundOutput.textContent, /1,000/);
assert.match(refundForm.dataset.guardMsg, /1,000/);
refundFields.cancel_reason.value = 'guest';
refundEvents.change();
assert.equal(refundFields.refund_proof.required, false);
assert.equal(refundFields.admin_password.required, false);
console.log('PASS refund requirements and confirmation follow the selected cancellation reason');
