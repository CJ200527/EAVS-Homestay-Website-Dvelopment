<?php
// CLI-only integration tests. All writes target connection-local temporary tables.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$failures = 0;
$checks = 0;
function check_change($ok, $label) {
    global $failures, $checks;
    $checks++;
    if (!$ok) $failures++;
    fwrite(STDOUT, ($ok ? 'PASS ' : 'FAIL ') . $label . PHP_EOL);
}
$implementation = __DIR__ . '/../config/booking-save.php';
if (!is_file($implementation)) {
    check_change(false, 'Booking change implementation exists');
    exit(1);
}
require_once $implementation;
if (!function_exists('booking_change_token') || !function_exists('booking_save_changes')) {
    check_change(false, 'Booking change API exists');
    exit(1);
}
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
require __DIR__ . '/../config/db.php';
// LIKE copies columns/indexes, not foreign keys. Shadow every table before fixtures.
foreach (['rooms', 'bookings', 'booking_events'] as $table) {
    $conn->query("CREATE TEMPORARY TABLE change_test_$table LIKE $table");
    $conn->query("CREATE TEMPORARY TABLE $table LIKE change_test_$table");
}
$conn->query("INSERT INTO rooms (id,room_name,color,capacity,price_per_night,status) VALUES
    (1,'Original','blue',10,4200,'active'), (2,'Smaller','cream',4,4500,'active'),
    (3,'Inactive','wood',10,3000,'pending')");
function change_fixture($changes = []) {
    global $conn;
    $b = array_replace([
        'id' => 1, 'room_id' => 1, 'guest_name' => 'Original Guest', 'phone' => '+63 917 123 4567',
        'email' => 'guest@example.invalid', 'num_guests' => 2, 'check_in' => '2027-01-10',
        'check_out' => '2027-01-12', 'total_amount' => 6000, 'reservation_fee' => 750,
        'amount_paid' => 6000, 'payment_type' => 'Full', 'payment_method' => 'GCash',
        'payment_status' => 'Fully Paid', 'booking_status' => 'Confirmed',
        'payment_verified_at' => '2026-12-01 12:00:00', 'proof_image' => 'uploads/proofs/test-only.jpg',
        'hold_expires_at' => null, 'cancel_reason' => null,
    ], $changes);
    $conn->query('DELETE FROM booking_events');
    $conn->query('DELETE FROM bookings');
    $fields = implode(',', array_keys($b));
    $marks = implode(',', array_fill(0, count($b), '?'));
    $st = $conn->prepare("INSERT INTO bookings ($fields) VALUES ($marks)");
    $values = array_values($b);
    $st->bind_param(str_repeat('s', count($values)), ...$values);
    $st->execute(); $st->close();
    if ((float)$b['amount_paid'] > 0) {
        money_event($conn, 1, 'payment', $b['amount_paid'], 'GCash', 'original-payment', $b['proof_image'], 'Original payment', 'fixture');
    }
    return change_row();
}
function change_row() {
    global $conn;
    return $conn->query('SELECT * FROM bookings WHERE id=1')->fetch_assoc();
}
function change_save($mode, $changes, $original = null) {
    global $conn;
    $original = $original ?? change_row();
    $input = array_replace($original, ['expected_booking' => booking_change_token($original)], $changes);
    return booking_save_changes($conn, 1, $mode, $input, 'Booking change test');
}
function change_events() {
    global $conn;
    return $conn->query('SELECT * FROM booking_events ORDER BY id')->fetch_all(MYSQLI_ASSOC);
}
function change_rejected($mode, $input, $label, $needle = '') {
    $before = change_row(); $events = change_events();
    $result = change_save($mode, $input);
    check_change(!$result['ok'] && ($needle === '' || stripos($result['msg'], $needle) !== false), $label);
    check_change(change_row() === $before && change_events() === $events, "$label leaves booking and ledger unchanged");
}
function change_blocker($status = 'Confirmed', $room = 1) {
    global $conn;
    $st = $conn->prepare("INSERT INTO bookings (id,room_id,guest_name,phone,num_guests,check_in,check_out,booking_status) VALUES (2,?,'Other guest','+63 917 123 4567',1,'2027-01-13','2027-01-16',?)");
    $st->bind_param('is', $room, $status); $st->execute(); $st->close();
}

$b = change_fixture();
$typed = $b;
foreach (['room_id', 'num_guests'] as $key) $typed[$key] = (int)$typed[$key];
foreach (['total_amount', 'reservation_fee', 'amount_paid'] as $key) $typed[$key] = (float)$typed[$key];
check_change(booking_change_token($typed) === booking_change_token($b), 'Tokens normalize mysqli strings and PHP numeric values');
foreach (['room_id','guest_name','phone','email','num_guests','check_in','check_out','total_amount','reservation_fee','amount_paid','payment_type','payment_method','booking_status','payment_verified_at'] as $key) {
    $changed = $b;
    $changed[$key] = in_array($key, ['room_id','num_guests','total_amount','reservation_fee','amount_paid'], true) ? (float)$b[$key] + 1 : (string)$b[$key] . 'x';
    check_change(booking_change_token($changed) !== booking_change_token($b), "Token detects changes to $key");
}
$r = change_save('extend', ['check_out' => '2027-01-13']);
$after = change_row();
check_change($r['ok'] && $after['check_out'] === '2027-01-13' && (float)$after['total_amount'] === 9000.0, 'One-night extension adds exactly 3000, not current room rate');
check_change((float)$after['reservation_fee'] === 750.0 && (float)$after['amount_paid'] === 6000.0 && $after['payment_status'] === 'Part Paid', 'Extension preserves fee and paid, reopens fully paid balance');
$events = change_events(); $audit = end($events);
check_change(count($events) === 2 && $audit['kind'] === 'status' && (float)$audit['amount'] === 0.0 && $audit['actor'] === 'Booking change test', 'Extension appends one attributed zero-value status event');
check_change(str_contains($audit['note'], '2027-01-12') && str_contains($audit['note'], '2027-01-13') && str_contains($audit['note'], '1 night') && str_contains($audit['note'], '3,000') && stripos($audit['note'], 'no new reservation fee') !== false, 'Extension audit explains old/new checkout, added nights/cost and no new fee');
$r = change_save('extend', ['check_out' => '2027-01-13'], $b);
check_change(!$r['ok'] && stripos($r['msg'], 'changed') !== false && count(change_events()) === 2, 'Repeated submitted extension is rejected as stale');

change_fixture(['amount_paid' => 0, 'payment_status' => 'Unpaid', 'payment_verified_at' => null, 'hold_expires_at' => '2027-01-09 12:00:00']);
$r = change_save('extend', ['check_out' => '2027-01-15', 'room_id' => [], 'check_in' => 'bad', 'guest_name' => [], 'phone' => [], 'email' => [], 'num_guests' => 999, 'total_amount' => 1, 'reservation_fee' => 0, 'amount_paid' => 99, 'payment_method' => 'Cash', 'payment_type' => 'Advance', 'booking_status' => 'Completed', 'proof_image' => 'forged', 'hold_expires_at' => null]);
$after = change_row();
check_change($r['ok'] && (float)$after['total_amount'] === 15000.0 && $after['payment_status'] === 'Unpaid', 'Three-night extension costs 9000 and keeps unpaid status');
check_change($after['room_id'] == 1 && $after['check_in'] === '2027-01-10' && $after['guest_name'] === 'Original Guest' && $after['num_guests'] == 2 && $after['payment_type'] === 'Full' && $after['payment_method'] === 'GCash' && $after['booking_status'] === 'Confirmed' && $after['proof_image'] === 'uploads/proofs/test-only.jpg' && $after['hold_expires_at'] === '2027-01-09 12:00:00' && (float)$after['amount_paid'] === 0.0, 'Extension ignores all forged fields except checkout');
foreach (['2027-01-12','2027-01-11','2027-02-30','not-a-date','2027-1-16',[], '0001-01-01'] as $bad) {
    change_fixture(); change_rejected('extend', ['check_out' => $bad], 'Invalid/same/earlier extension date rejected');
}
foreach (['Confirmed','CheckedIn'] as $status) {
    change_fixture(); change_blocker($status);
    change_rejected('extend', ['check_out' => '2027-01-14'], "Extension rejects $status overlap");
    $r = change_save('extend', ['check_out' => '2027-01-13']);
    check_change($r['ok'], "Extension permits checkout exactly at $status arrival");
}
foreach (['Declined','CheckedOut','Completed'] as $status) {
    change_fixture(['booking_status' => $status]);
    change_rejected('extend', ['check_out' => '2027-01-14'], "$status cannot extend or reactivate");
}
change_fixture(['booking_status' => 'CheckedIn']);
check_change(change_save('extend', ['check_out' => '2027-01-14'])['ok'] && change_row()['booking_status'] === 'CheckedIn', 'Checked-in stay can extend without changing status');

change_fixture();
foreach (['', 'bad', str_repeat('a', 64), [], null] as $badToken) change_rejected('edit', ['expected_booking' => $badToken, 'guest_name' => 'Changed Guest'], 'Missing/malformed/stale token rejected');
$missingToken = change_row();
$r = booking_save_changes($conn, 1, 'edit', $missingToken, 'test');
check_change(!$r['ok'], 'Absent expected_booking rejected');
change_rejected('other', [], 'Unknown mode rejected');
$r = booking_save_changes($conn, 9999, 'edit', ['expected_booking' => booking_change_token(change_row())], 'test');
check_change(!$r['ok'], 'Missing booking rejected');
$b = change_row();
$conn->query("UPDATE bookings SET amount_paid=6500 WHERE id=1");
$r = change_save('edit', ['guest_name' => 'Stale contact'], $b);
check_change(!$r['ok'] && change_row()['guest_name'] === 'Original Guest', 'Concurrent payment invalidates rendered edit token');

change_fixture();
$r = change_save('edit', ['guest_name' => "O'Neil Guest", 'phone' => '0918 222 3333', 'email' => 'new@example.invalid', 'num_guests' => '3', 'payment_type' => 'Advance', 'amount_paid' => 0, 'reservation_fee' => 0, 'proof_image' => 'forged']);
$after = change_row();
check_change($r['ok'] && $after['guest_name'] === "O'Neil Guest" && $after['phone'] === '+63 918 222 3333' && $after['email'] === 'new@example.invalid' && $after['num_guests'] == 3, 'Contact edit safely saves apostrophes, normalized PH phone, email and guests');
check_change((float)$after['total_amount'] === 6000.0 && (float)$after['amount_paid'] === 6000.0 && (float)$after['reservation_fee'] === 750.0 && $after['payment_type'] === 'Full' && $after['proof_image'] === 'uploads/proofs/test-only.jpg', 'Identity-only edit retains historical price, legacy Full, fee, paid and proof');
$events = change_events(); $audit = end($events);
check_change($audit['kind'] === 'status' && (float)$audit['amount'] === 0.0 && str_contains($audit['note'], 'Original Guest') && str_contains($audit['note'], "O'Neil Guest"), 'Edit audit contains old and new guest identity');
$r = change_save('edit', ['guest_name' => 'Repeated'], $b);
check_change(!$r['ok'], 'Stale edit token cannot overwrite a newer edit');

foreach ([['guest_name' => 'A'], ['guest_name' => str_repeat('a',121)], ['guest_name' => []], ['email' => 'bad'], ['email' => str_repeat('a',64).'@'.str_repeat('b',63).'.'.str_repeat('c',60).'.com'], ['phone' => '1234'], ['num_guests' => 0], ['num_guests' => 11], ['num_guests' => '2.5'], ['payment_method' => 'Bitcoin']] as $invalid) {
    change_fixture(); change_rejected('edit', $invalid, 'Invalid contact/count/method rejected');
}
change_fixture();
check_change(change_save('edit', ['guest_name' => str_repeat('é',120)])['ok'], 'Name limit counts 120 Unicode characters, not UTF-8 bytes');
foreach (['GCash','Bank'] as $method) {
    change_fixture(['payment_type' => 'Advance']);
    check_change(change_save('edit', ['payment_method' => $method])['ok'] && change_row()['payment_method'] === $method && change_row()['payment_type'] === 'Advance', "$method permitted without altering Advance intent");
}
foreach (['Cash','Maya'] as $method) {
    change_fixture(); change_rejected('edit', ['payment_method' => $method], 'Editing cannot introduce a retired booking method');
    change_fixture(['payment_method' => $method]);
    check_change(change_save('edit', ['guest_name' => 'Legacy Guest'])['ok'] && change_row()['payment_method'] === $method, 'Existing legacy method can be retained');
}
change_fixture();
$r = change_save('edit', ['room_id' => 2]);
check_change($r['ok'] && change_row()['room_id'] == 2 && (float)change_row()['total_amount'] === 9000.0, 'Room move prices both nights using destination room rate');
change_fixture(); change_rejected('edit', ['room_id' => 2, 'num_guests' => 5], 'Move enforces destination capacity');
change_rejected('edit', ['room_id' => 3], 'Move to inactive room rejected');
change_rejected('edit', ['room_id' => 9999], 'Move to missing room rejected');
change_fixture(['room_id' => 3]);
check_change(change_save('edit', ['guest_name' => 'Inactive Guest'])['ok'], 'Retaining current inactive room permits corrections');
change_fixture();
$r = change_save('edit', ['check_out' => '2027-01-13']);
check_change($r['ok'] && (float)change_row()['total_amount'] === 12600.0, 'Date edit recomputes whole stay at current rate');
change_fixture(); change_rejected('edit', ['check_out' => '2027-01-11'], 'Price below actual paid rejected with refund guidance', 'refund');
foreach ([['check_in' => '2027-02-30'], ['check_out' => '2027-01-10'], ['check_in' => []]] as $invalid) change_rejected('edit', $invalid, 'Invalid edit dates rejected');
foreach (['Confirmed','CheckedIn'] as $status) {
    change_fixture(); change_blocker($status, 2);
    change_rejected('edit', ['room_id' => 2, 'check_out' => '2027-01-15'], "Move rejects $status overlap");
}
foreach (['CheckedIn','CheckedOut','Completed'] as $status) {
    change_fixture(['booking_status' => $status]);
    $r = change_save('edit', ['guest_name' => 'Corrected Guest', 'phone' => '0918 222 3333', 'email' => 'corrected@example.invalid', 'num_guests' => 4, 'room_id' => [], 'check_in' => [], 'check_out' => [], 'payment_method' => [], 'payment_type' => [], 'booking_status' => 'Confirmed', 'total_amount' => 1]);
    $after = change_row();
    check_change($r['ok'] && $after['guest_name'] === 'Corrected Guest' && $after['num_guests'] == 4 && $after['room_id'] == 1 && $after['check_in'] === '2027-01-10' && $after['check_out'] === '2027-01-12' && $after['payment_method'] === 'GCash' && $after['payment_type'] === 'Full' && $after['booking_status'] === $status && (float)$after['total_amount'] === 6000.0, "$status permits contact corrections only, ignores forged locked fields");
}
change_fixture(['booking_status' => 'Declined', 'cancel_reason' => 'guest', 'amount_paid' => 750, 'payment_status' => 'Part Paid']);
change_blocker('Confirmed', 2);
$r = change_save('edit', ['room_id' => 2, 'check_out' => '2027-01-15', 'booking_status' => 'Confirmed']);
$after = change_row();
check_change($r['ok'] && $after['room_id'] == 2 && $after['booking_status'] === 'Declined' && $after['cancel_reason'] === 'guest' && (float)$after['total_amount'] === 22500.0, 'Cancelled record can be corrected despite overlap without reserving/reactivating');
$conn->query('DELETE FROM bookings WHERE id=2');
check_change(is_room_available($conn, 2, '2027-01-13', '2027-01-14'), 'Corrected cancelled record still does not block inventory');

// Force a real database failure AFTER the booking update to prove atomic rollback.
change_fixture();
$conn->query("ALTER TABLE booking_events ADD CONSTRAINT change_test_no_status CHECK (kind <> 'status')");
foreach (['edit', 'extend'] as $mode) {
    $before = change_row(); $events = change_events();
    $r = change_save($mode, $mode === 'edit' ? ['guest_name' => 'Must roll back'] : ['check_out' => '2027-01-15']);
    check_change(!$r['ok'] && change_row() === $before && change_events() === $events, "$mode rolls back booking if audit insert fails");
    check_change(!preg_match('/SQL|constraint|booking_events|INSERT|mysqli/i', $r['msg']), "$mode database error hides SQL details");
}
$conn->query('ALTER TABLE booking_events DROP CONSTRAINT change_test_no_status');
check_change(change_save('extend', ['check_out' => '2027-01-13'])['ok'], 'Connection can save again after rollback');
$conn->close();
fwrite(STDOUT, "$checks checks; $failures failures." . PHP_EOL);
exit($failures ? 1 : 0);
