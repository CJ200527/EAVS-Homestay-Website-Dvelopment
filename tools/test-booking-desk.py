import datetime
import html
import http.cookiejar
import json
import os
import re
import subprocess
import urllib.error
import urllib.parse
import urllib.request
import uuid

BASE = 'http://localhost/EAVS%20Homestay%20Website%20Development'
MIRROR = r'C:\xampp\htdocs\EAVS Homestay Website Development'
PROOF_DIR = os.path.join(MIRROR, 'uploads', 'proofs')
MYSQL = r'C:\xampp\mysql\bin\mysql.exe'
FIXTURE = 'desk-bot'
opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
opener.open(BASE + '/admin/login.php', urllib.parse.urlencode({'username': 'admin', 'password': '123'}).encode()).read()
page = opener.open(BASE + '/admin/bookings.php').read().decode()
assert 'New walk-in booking' in page, 'Local demo login failed'
assert not re.search(r'Warning:|Fatal error:|Notice:|\?>', page), 'Rendered PHP leak'

new_form = page.split('id="newBook"', 1)[1].split('</form>', 1)[0]
expected = ['nb_room', 'nb_guests', 'nb_ci', 'nb_co', 'nb_guest', 'nb_phone', 'nb_email']
positions = [new_form.index('id="' + key + '"') for key in expected]
assert positions == sorted(positions), 'Add field order must be room/guests, dates, name/phone, email'
for key in expected[:-1]:
    assert re.search(r'class="eavm-field span-6"><label[^>]*for="' + key + '"', new_form), key + ' must share an equal-width row'
assert 'class="eavm-field span-12"><label class="form-label" for="nb_email"' in new_form
print('PASS add booking field order and equal-width rows')

edits = re.findall(r'<div class="modal fade" id="e(\d+)"(.*?)</form>', page, re.S)
assert edits, 'Need an existing editable local booking to inspect'
for bid, form in edits:
    keys = ['eb_room', 'eb_guests', 'eb_ci', 'eb_co', 'eb_guest', 'eb_phone', 'eb_email']
    positions = [form.index('id="' + key + bid + '"') for key in keys]
    assert positions == sorted(positions), 'Edit form order differs from Add'
    for key in ['eb_guest', 'eb_phone', 'eb_email']:
        field = re.search(r'<input[^>]*id="' + key + bid + r'"[^>]*>', form).group(0)
        assert 'readonly' not in field and 'name=' in field, 'Contact fields must be editable'
    assert 'modal-dialog-scrollable' in form and 'data-guard="1"' in form
    assert 'name="expected_booking"' in form
    assert 'id="change' + bid + '"' in page, 'Edit must first open a chooser'
assert 'Extend stay' in page and 'Only check-out can be changed' in page
extensions = re.findall(r'<div class="modal fade" id="extend(\d+)"(.*?)</form>', page, re.S)
for bid, form in extensions:
    for key in ['room', 'guests', 'ci', 'guest', 'phone', 'email']:
        field = re.search(r'<(?:input|select)[^>]*id="xb_' + key + bid + r'"[^>]*>', form).group(0)
        assert 'readonly' in field or 'disabled' in field, 'Extension must lock ' + key
    assert 'name="check_out"' in form and 'data-extension-preview' in form
    assert 'name="booking_change" value="extend"' in form
def multipart(fields, proof_path=None, proof_field='proof'):
    boundary = '----deskbot' + uuid.uuid4().hex
    chunks = []
    for key, value in fields:
        chunks.append(('--' + boundary + '\r\nContent-Disposition: form-data; name="' + key + '"\r\n\r\n' + str(value) + '\r\n').encode())
    if proof_path:
        chunks.append(('--' + boundary + '\r\nContent-Disposition: form-data; name="' + proof_field + '"; filename="pay.jpg"\r\nContent-Type: image/jpeg\r\n\r\n').encode())
        with open(proof_path, 'rb') as fh:
            chunks.append(fh.read())
        chunks.append(b'\r\n')
    chunks.append(b'--' + boundary.encode() + b'--\r\n')
    return b''.join(chunks), 'multipart/form-data; boundary=' + boundary


def admin_post(fields, proof_path=None, proof_field='proof'):
    body, ctype = multipart(fields, proof_path, proof_field)
    req = urllib.request.Request(BASE + '/admin/bookings.php', data=body, headers={'Content-Type': ctype})
    return opener.open(req).read().decode()


def guest_booking_post(phone, ci, co, proof_path):
    body, ctype = multipart([('room_id', '1'), ('guest_name', FIXTURE), ('phone', phone),
                             ('email', 'desk-bot@example.com'), ('num_guests', '2'),
                             ('check_in', ci), ('check_out', co), ('payment_type', 'Advance'),
                             ('payment_method', 'GCash'), ('agree_terms', '1')], proof_path)
    req = urllib.request.Request(BASE + '/booking.php', data=body, headers={'Content-Type': ctype})
    return opener.open(req).read().decode()


def fixture_paid():
    return subprocess.check_output(
        [MYSQL, '-u', 'root', '-N', '-e',
         "USE eavs_homestay; SELECT amount_paid FROM bookings WHERE id=" + fixture_id + ";"]
    ).decode().strip()

proofs_before = set(os.listdir(PROOF_DIR))
day = datetime.date.today() + datetime.timedelta(days=200)
ci, co = day.isoformat(), (day + datetime.timedelta(days=2)).isoformat()
try:
    created = guest_booking_post('09000000021', ci, co, os.path.join(MIRROR, 'assets', 'images', 'logo.jpg'))
    assert 'receiptModal' in created, 'Fixture guest booking did not confirm'
    fixture_id = subprocess.check_output(
        [MYSQL, '-u', 'root', '-N', '-e',
         "USE eavs_homestay; SELECT id FROM bookings WHERE guest_name='" + FIXTURE + "' ORDER BY id DESC LIMIT 1;"]
    ).decode().strip()
    assert fixture_id, 'Fixture booking row not found'

    page = opener.open(BASE + '/admin/bookings.php').read().decode()
    assert 'Verify a payment' in page and 'Record a payment' in page
    assert 'Verify the initial reservation fee before recording later payments' in page
    assert 'name="payment_action" value="verify"' in page
    fixture_verify = re.search(r'<div class="modal fade" id="verify' + fixture_id + r'"(.*?)</form>', page, re.S)
    assert fixture_verify, 'Unverified fixture must offer Verify'
    assert 'data-saved-proof' in fixture_verify.group(1) and 'type="file"' not in fixture_verify.group(1)
    assert re.search(r'<input[^>]*name="amount"[^>]*readonly', fixture_verify.group(1))
    print('PASS Edit/Extend and Verify/Record choosers, locked extension fields and guarded saves')

    payments = re.findall(r'<div class="modal fade" id="(verify|record)(\d+)"(.*?)</form>', page, re.S)
    assert payments, 'Need payment forms'
    for mode, bid, form in payments:
        assert 'data-payment-form' in form
        assert 'data-payment-amount' in form and 'inputmode="decimal"' in form
        assert '<textarea' in form and 'maxlength="2000"' in form
        method = re.search(r'<select[^>]*name="method"[^>]*>(.*?)</select>', form, re.S).group(1)
        assert re.findall(r'<option value="([^"]+)"', method) == ['GCash', 'Bank']
        assert 'Bank transfer' in method
        assert form.index('name="method"') < form.index('name="amount"') < form.index('name="note"')
        if mode == 'verify':
            assert form.index('payment-proof') < form.index('name="method"')
            assert 'type="file"' not in form, 'Verification must never replace the original booking proof'
            assert re.search(r'<input[^>]*name="amount"[^>]*readonly', form), 'Verification amount must be locked to the stored fee'
        else:
            assert 'data-saved-proof' not in form
            assert form.index('name="amount"') < form.index('name="proof"') < form.index('name="note"')
            assert re.search(r'<input[^>]*name="proof"[^>]*required', form)
    print('PASS digital payment layout, immutable verification proof, locked fee and shared confirmation cards')

    csrf = re.search(r'name="booking_csrf" value="([a-f0-9]+)"', page).group(1)
    verify_fields = [('record_payment', fixture_id), ('payment_action', 'verify'),
                     ('method', 'GCash'), ('expected_paid', '0.00'), ('booking_csrf', csrf)]
    wrong_fee = admin_post(verify_fields + [('amount', '2000')])
    assert 'Verify only the stored reservation fee' in wrong_fee, 'Verify must reject anything but the stored fee'
    assert fixture_paid() == '0.00', 'Wrong-fee verification must not move money'
    replaced = admin_post(verify_fields + [('amount', '1000')], os.path.join(MIRROR, 'assets', 'images', 'logo.jpg'))
    assert 'original booking proof cannot be replaced' in replaced, 'Verify must reject a replacement proof'
    assert fixture_paid() == '0.00', 'Replacement-proof verification must not move money'
    try:
        opener.open(BASE + '/admin/bookings.php', urllib.parse.urlencode({
            'cancel_booking': fixture_id, 'cancel_reason': 'guest', 'cancel_note': 'guard check',
        }).encode())
        raise AssertionError('Cancellation without CSRF must be rejected')
    except urllib.error.HTTPError as error:
        assert error.code == 403
    assert fixture_paid() == '0.00', 'Rejected cancellation must not move money'
    print('PASS wrong fee, replaced proof and missing CSRF are rejected without money moving')
    opener.open(BASE + '/admin/bookings.php', urllib.parse.urlencode({
        'record_payment': fixture_id, 'payment_action': 'verify', 'amount': '1000',
        'method': 'GCash', 'expected_paid': '0.00', 'booking_csrf': csrf,
    }).encode()).read()
    page = opener.open(BASE + '/admin/bookings.php').read().decode()
    fixture_record = re.search(r'<div class="modal fade" id="record' + fixture_id + r'"(.*?)</form>', page, re.S)
    assert fixture_record, 'A verified booking must offer Record before check-in'
    record_form = fixture_record.group(1)
    assert 'type="file"' in record_form and 'data-saved-proof' not in record_form
    assert record_form.index('name="amount"') < record_form.index('name="proof"') < record_form.index('name="note"')
    assert re.search(r'<input[^>]*name="proof"[^>]*required', record_form)
    assert 'any time after the reservation fee is verified' in page
    record_choice = re.search(r'<button[^>]*data-bs-target="#record' + fixture_id + r'"[^>]*>', page)
    assert record_choice and 'disabled' not in record_choice.group(0), 'The Record chooser must be enabled before check-in'
    print('PASS verified booking unlocks Record before check-in with a required fresh proof')
    opener.open(BASE + '/admin/bookings.php', urllib.parse.urlencode({
        'booking_action': 'CheckedIn', 'id': fixture_id,
    }).encode()).read()
    page = opener.open(BASE + '/admin/bookings.php').read().decode()

    # The Pay column must follow the money ledger, not the original payment type.
    def pay_cell(markup, bid):
        client = 'Client-' + str(int(bid)).zfill(3)
        seg = re.search(r'<b class="client-no">' + client + r'</b>(.*?)</tr>', markup, re.S)
        assert seg, client + ' row missing from the register'
        cell = re.search(r'<span class="nights-chip">.*?</span></td>\s*<td>(.*?)</td>', seg.group(1), re.S)
        assert cell, 'Pay cell missing for ' + client
        return cell.group(1).strip(), seg.group(1)

    assert pay_cell(page, fixture_id)[0] == 'Partial', 'A verified deposit with a remaining balance must read Partial'
    full_balance = admin_post([('record_payment', fixture_id), ('payment_action', 'record'),
                               ('method', 'GCash'), ('expected_paid', '1000.00'),
                               ('amount', '5000'), ('reference', 'BOT-BAL'),
                               ('note', 'verify-bot balance'), ('booking_csrf', csrf)],
                              os.path.join(MIRROR, 'assets', 'images', 'logo.jpg'))
    assert fixture_paid() == '6000.00', 'Recording the balance must settle the booking'
    page = opener.open(BASE + '/admin/bookings.php').read().decode()
    label, fixture_row = pay_cell(page, fixture_id)
    assert label == 'Paid', 'A settled booking must read Paid, got ' + label
    assert 'Fully Paid' in fixture_row and 'Balance ' not in fixture_row
    print('PASS pay column reads Partial then Paid as money is recorded')

    # Cancel/refund belongs to live stays only; finished or declined stays must not offer it.
    cx_ids = set(re.findall(r'id="cx(\d+)"', page))
    db = subprocess.check_output([MYSQL, '-u', 'root', '-N', '-e',
                                  'USE eavs_homestay; SELECT id,booking_status FROM bookings;']).decode()
    for line in db.strip().splitlines():
        bid, status = line.split('\t')
        live = status in ('Confirmed', 'CheckedIn')
        assert (bid in cx_ids) == live, 'Client-' + bid + ' (' + status + ') cancel modal visibility is wrong'
        if bid.isdigit() and int(bid) < 100000:
            try:
                segment = pay_cell(page, bid)[1]
            except AssertionError:
                continue
            assert (('data-bs-target="#cx' + bid + '"') in segment) == live, \
                'Client-' + bid + ' (' + status + ') cancel action visibility is wrong'
    print('PASS cancel and refund are offered only for live stays')

    # The server must reject a cancellation POST against a finished stay, not just hide the button.
    finished = [line.split('\t')[0] for line in db.strip().splitlines()
                if line.split('\t')[1] in ('CheckedOut', 'Completed')]
    assert finished, 'Need a finished stay in the local demo to test the server guard'
    fid = finished[0]
    state_before = subprocess.check_output(
        [MYSQL, '-u', 'root', '-N', '-e',
         "USE eavs_homestay; SELECT CONCAT(amount_paid,':',booking_status) FROM bookings WHERE id=" + fid + ";"]
    ).decode().strip()
    paid_now = state_before.split(':')[0]
    blocked = admin_post([('cancel_booking', fid), ('cancel_reason', 'guest'),
                          ('cancel_note', 'server guard check'), ('refund_method', 'GCash'),
                          ('expected_paid', paid_now), ('admin_password', '123'),
                          ('booking_csrf', csrf)],
                         os.path.join(MIRROR, 'assets', 'images', 'logo.jpg'), 'refund_proof')
    assert 'Only a confirmed or checked-in stay can be cancelled' in blocked
    state_after = subprocess.check_output(
        [MYSQL, '-u', 'root', '-N', '-e',
         "USE eavs_homestay; SELECT CONCAT(amount_paid,':',booking_status) FROM bookings WHERE id=" + fid + ";"]
    ).decode().strip()
    assert state_after == state_before, 'Finished stay changed despite the cancel guard'
    print('PASS the server refuses to cancel a finished stay')
finally:
    subprocess.run([MYSQL, '-u', 'root', '-e',
                    "USE eavs_homestay; DELETE FROM bookings WHERE guest_name='" + FIXTURE + "';"],
                   stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    for name in set(os.listdir(PROOF_DIR)) - proofs_before:
        os.remove(os.path.join(PROOF_DIR, name))

assert 'id="guard1"' in page and 'id="guard2"' in page
assert 'id="guardContinueLabel"' in page and 'confirmation-card' in page
assert 'Highlighted fields can be edited' in page
assert re.search(r'id="cancelAdminPw\d+"', page)
cancellations = re.findall(r'<div class="modal fade" id="cx(\d+)"(.*?)</form>', page, re.S)
assert cancellations
for bid, form in cancellations:
    assert 'enctype="multipart/form-data"' in form
    assert 'name="booking_csrf"' in form and 'name="expected_paid"' in form
    assert 'refund_reference' not in form
    methods = re.search(r'<select[^>]*name="refund_method"[^>]*>(.*?)</select>', form, re.S).group(1)
    assert re.findall(r'<option value="([^"]+)"', methods) == ['GCash', 'Bank']
    assert form.index('name="cancel_note"') < form.index('name="refund_proof"')
    assert 'data-refund-proof' in form and 'data-refund-form' in form
print('PASS cancellation uses digital methods, refund proof and stale-request safeguards')

assert not re.search(r'href="\.\./booking-success\.php', page), 'Register still links to the guest receipt page'
assert 'use Open receipt' not in page
assert 'href="#a-cancel-booking"' in page and 'id="a-cancel-booking"' in page
print('PASS receipt shortcuts removed and cancellation icon replaced')

views = re.findall(r'<div class="modal fade" id="v(\d+)"(.*?)(?=<div class="modal fade" id="e|</td></tr>)', page, re.S)
assert views, 'No receipt view modal rendered'
for bid, view in views:
    assert 'data-booking-receipt' in view and 'rcpt-head' in view and 'rcpt-foot' in view
    assert 'data-save-receipt' in view and 'Save as PNG' in view
    assert 'b-history' in view and 'History' in view
    payload_match = re.search(r'<script[^>]*data-receipt-data[^>]*>(.*?)</script>', view, re.S)
    assert payload_match, 'Receipt export payload missing'
    payload = json.loads(html.unescape(payload_match.group(1)))
    assert str(payload['id']) == bid
    assert 'history' not in payload and 'events' not in payload
    assert payload['logo'] == '../assets/images/logo.jpg'
    assert not payload['img'] or payload['img'].startswith('../')
print('PASS each in-admin folio has its own PNG payload, separate history and correct image paths')

bid = [view for view in views if view[0] != fixture_id][0][0]
receipt = opener.open(BASE + '/booking-success.php?id=' + bid).read().decode()
assert 'data-booking-receipt' in receipt and 'data-save-receipt' in receipt
assert 'data-receipt-data' in receipt and 'assets/js/receipt.js' in receipt
assert 'id="receiptModal"' in receipt and 'id="chimeRetry"' in receipt
print('PASS guest receipt still shares folio/export and retains modal/chime hooks')
