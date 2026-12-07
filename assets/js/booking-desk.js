(function () {
  var money = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' });
  function update(form) {
    var fields = form.elements;
    var room = fields.namedItem('room_id');
    var option = room.selectedOptions[0];
    var checkout = fields.namedItem('check_out');
    var out = Date.parse(checkout.value + 'T00:00:00Z');
    var currentOut = Date.parse(form.dataset.currentOut + 'T00:00:00Z');
    var checkin = fields.namedItem('check_in').value;
    var start = Date.parse(checkin + 'T00:00:00Z');
    var total = Number(form.dataset.total);
    var paid = Number(form.dataset.paid);
    var extending = form.dataset.bookingEditor === 'extend';
    var output = form.querySelector(extending ? '[data-extension-preview]' : '[data-edit-preview]');
    if (option) fields.namedItem('num_guests').max = option.dataset.capacity;
    var valid = Number.isFinite(out) && Number.isFinite(start) && out > start && (!extending || out > currentOut);
    checkout.setCustomValidity(valid ? '' : (extending ? 'Choose a later check-out date.' : 'Check-out must be after check-in.'));
    if (!valid) {
      output.textContent = extending ? 'Choose a later check-out date to preview the extension.' : 'Choose valid stay dates to preview the total.';
      return;
    }
    var added = Math.round((out - currentOut) / 86400000);
    if (extending) total += added * 3000;
    else if (option && (room.value !== form.dataset.currentRoom || checkin !== form.dataset.currentIn || checkout.value !== form.dataset.currentOut)) {
      total = Math.round((out - start) / 86400000) * Number(option.dataset.rate);
    }
    output.textContent = (extending ? added + ' extra night' + (added === 1 ? '' : 's') + ' × ' + money.format(3000) + ' = ' + money.format(added * 3000) + '. ' : '') +
      'Total: ' + money.format(total) + '. Remaining balance: ' + money.format(Math.max(0, total - paid)) + '. ' +
      (extending ? 'No new reservation fee.' : 'Existing payments and reservation fee stay unchanged.');
    if (extending) form.dataset.guardMsg = output.textContent + ' Save this later check-out? Availability will be checked again.';
  }
  var amountFormat = new Intl.NumberFormat('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  document.querySelectorAll('[data-payment-amount]').forEach(function (input) {
    function validate(format) {
      var text = input.value.trim();
      var valid = /^(?:[0-9]+|[1-9][0-9]{0,2}(?:,[0-9]{3})+)(?:\.[0-9]{1,2})?$/.test(text);
      var value = valid ? Number(text.replace(/,/g, '')) : NaN;
      var max = Number(input.dataset.max);
      var error = !Number.isFinite(value) || value <= 0 ? 'Enter a valid amount greater than zero, such as 3,000.00.' :
        (value > max ? 'Amount cannot exceed the remaining balance of ' + money.format(max) + '.' : '');
      input.setCustomValidity(error);
      if (!error && format) input.value = amountFormat.format(value);
    }
    input.addEventListener('input', function () { validate(false); });
    input.addEventListener('blur', function () { validate(true); });
    input.addEventListener('keydown', function (e) {
      if (e.key !== 'Enter') return;
      e.preventDefault();
      validate(true);
      input.reportValidity();
    });
    validate(true);
  });
  document.querySelectorAll('[data-refund-form]').forEach(function (form) {
    function updateRefund() {
      var fields = form.elements;
      var paid = Number(form.dataset.paid);
      var refund = fields.namedItem('cancel_reason').value === 'homestay' ? paid : Math.max(0, paid - Number(form.dataset.fee));
      fields.namedItem('refund_proof').required = refund > 0;
      fields.namedItem('refund_method').required = refund > 0;
      var password = fields.namedItem('admin_password');
      if (password) password.required = refund > 0;
      form.querySelector('[data-refund-hint]').textContent = refund > 0 ? 'Attach the GCash or Bank transfer receipt for ' + money.format(refund) + '.' : 'No money is being refunded. No transfer proof is needed.';
      form.dataset.guardMsg = 'Cancel this booking and release its dates? Refund: ' + money.format(refund) + '. The refund proof and reason will be saved permanently in history. Confirm only after any refund transfer has been completed.';
    }
    form.addEventListener('change', updateRefund);
    updateRefund();
  });
  document.querySelectorAll('[data-booking-editor]').forEach(update);
  ['input', 'change'].forEach(function (event) {
    document.addEventListener(event, function (e) {
      var form = e.target.closest('[data-booking-editor]');
      if (form) update(form);
    });
  });
})();
