<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$fakeTransport = !function_exists('mail');
$outbox = [];
$mailAccept = true;
if ($fakeTransport) {
    function mail($to, $subject, $body, $headers) {
        global $outbox, $mailAccept;
        $outbox[] = compact('to', 'subject', 'body', 'headers');
        return $mailAccept;
    }
}
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/money.php';

$failures = 0;
function check($ok, $label) {
    global $failures;
    if (!$ok) $failures++;
    fwrite(STDOUT, ($ok ? 'PASS ' : 'FAIL ') . $label . PHP_EOL);
}
if (!function_exists('booking_receipt_message') || !function_exists('booking_payment_summary')) {
    check(false, 'Booking mail must separate pending acknowledgement from verified receipt');
    exit(1);
}
$GLOBALS['__eav_settings'] = ['reservation_fee' => '999'];
$b = ['id' => 42, 'guest_name' => 'Mail test', 'room_name' => 'Test room',
    'email' => 'mail-test@example.invalid', 'check_in' => '2027-01-10', 'check_out' => '2027-01-11',
    'num_guests' => 2, 'total_amount' => 3000, 'reservation_fee' => 1000, 'amount_paid' => 0,
    'payment_status' => 'Unpaid', 'booking_status' => 'Confirmed', 'payment_type' => 'Advance',
    'payment_method' => 'GCash', 'payment_verified_at' => null, 'hold_expires_at' => '2027-01-01 12:00:00'];
$message = booking_receipt_message($b);
check(str_contains($message['subject'], 'Booking acknowledgement'), 'Unverified booking is not a payment receipt');
check(str_contains($message['body'], 'Expected balance on arrival: ₱2,000.00 once the reservation fee is verified'), 'Pending balance deducts stored fee conditionally, not current policy');
check(str_contains($message['body'], 'included in the total, not an extra charge'), 'Fee is explicitly included in the stay total');
check(str_contains($message['body'], 'Reservation fee: ₱1,000.00 — awaiting verification'), 'Pending proof never claims money received');
check(!str_contains($message['body'], 'Payment status: Unpaid') && !str_contains($message['body'], 'Balance on arrival: ₱3,000.00'), 'Pending acknowledgement avoids misleading arrival debt');
check(str_contains($message['body'], 'Jan 1, 2027') && !str_contains($message['body'], 'reserved for 24 hours'), 'Acknowledgement uses original hold deadline, not a new hold');
foreach ([[500, 'Part Paid', '₱2,500.00'], [1000, 'Part Paid', '₱2,000.00'], [3000, 'Fully Paid', '₱0.00']] as [$paid, $status, $balance]) {
    $paidBooking = array_replace($b, ['amount_paid' => $paid, 'payment_status' => $status, 'payment_verified_at' => '2026-12-07 12:00:00', 'hold_expires_at' => null]);
    $message = booking_receipt_message($paidBooking, $paid, 'Bank');
    check(str_contains($message['subject'], 'Payment receipt') && str_contains($message['body'], 'Remaining balance: ' . $balance), "Verified $paid uses actual ledger balance");
    check(str_contains($message['body'], 'Payment received: ' . peso($paid) . ' via Bank'), "Receipt identifies actual payment and method for $paid");
    check(!str_contains($message['body'], 'awaiting verification') && !str_contains($message['body'], 'Expected balance'), "Verified $paid has no pending estimate");
}
foreach (['CheckedIn', 'CheckedOut', 'Completed'] as $stayStatus) {
    $unverified = booking_payment_summary(array_replace($b, ['booking_status' => $stayStatus]));
    check($unverified['pending'] && $unverified['title'] !== 'Payment receipt', "Unverified $stayStatus never claims a verified payment");
}
$small = booking_payment_summary(array_replace($b, ['total_amount' => 800]));
check($small['expected_balance'] === 0.0 && $small['fee'] === 800.0, 'Fee estimate cannot exceed total or produce a negative balance');
$cancelled = booking_payment_summary(array_replace($b, ['booking_status' => 'Declined', 'cancel_reason' => 'expired']));
check(!$cancelled['pending'] && $cancelled['title'] === 'Booking summary', 'Cancelled booking does not promise pending reserved dates');

$paidB = array_replace($b, ['amount_paid' => 1500, 'payment_status' => 'Part Paid', 'payment_verified_at' => '2026-12-07 12:00:00']);
$payMsg = booking_payment_message($paidB, 500, 'GCash');
check(str_contains($payMsg['subject'], 'Payment received') && str_contains($payMsg['subject'], booking_ref(42)), 'Recorded payment email is labelled Payment received with its reference');
check(str_contains($payMsg['body'], 'Amount received: ₱500.00 via GCash') && str_contains($payMsg['body'], 'Total payments verified: ₱1,500.00') && str_contains($payMsg['body'], 'Remaining balance: ₱1,500.00'), 'Recorded payment email states amount, running total and balance');
check(str_contains($payMsg['body'], 'another email follows after each payment until the stay is fully paid'), 'Partial payment email promises follow-ups until fully paid');
$fullMsg = booking_payment_message(array_replace($paidB, ['amount_paid' => 3000, 'payment_status' => 'Fully Paid']), 1500, 'Bank');
check(str_contains($fullMsg['subject'], 'Fully paid') && str_contains($fullMsg['body'], 'Remaining balance: ₱0.00 — fully paid') && !str_contains($fullMsg['body'], 'another email follows'), 'Final payment email confirms Fully paid and stops promising follow-ups');
$guestCancel = booking_cancel_message($paidB, 'guest', 0, '', 'Plans changed');
check(str_contains($guestCancel['subject'], 'Booking cancelled at guest request') && str_contains($guestCancel['body'], 'non-refundable') && !str_contains($guestCancel['body'], 'waiting for the refund'), 'Guest cancellation without refund explains the non-refundable fee');
$guestRefund = booking_cancel_message($paidB, 'guest', 500, 'GCash', 'Plans changed');
check(str_contains($guestRefund['body'], 'Refund: ₱500.00 via GCash') && str_contains($guestRefund['body'], 'waiting for the refund'), 'Guest cancellation with refund tells the guest a refund is waiting');
$homestayCancel = booking_cancel_message($paidB, 'homestay', 1500, 'Bank', 'Overbooking');
check(str_contains($homestayCancel['subject'], 'Booking cancelled by the homestay') && str_contains($homestayCancel['body'], 'Refund: ₱1,500.00 via Bank') && str_contains($homestayCancel['body'], 'Reason: Overbooking'), 'Homestay cancellation is a distinct email with full refund and reason');
$emptyHomestay = booking_cancel_message($b, 'homestay', 0, '', 'Closure');
check(str_contains($emptyHomestay['body'], 'No refund is due because no payment was recorded'), 'Homestay cancellation without money avoids implying a refund');
$checkinMsg = booking_checkin_message(array_replace($paidB, ['booking_status' => 'CheckedIn']));
check(str_contains($checkinMsg['subject'], 'Checked in') && str_contains($checkinMsg['body'], 'Remaining balance: ₱1,500.00') && str_contains($checkinMsg['body'], 'front desk'), 'Check-in email welcomes the guest and states the remaining balance');
$checkoutMsg = booking_checkout_message(array_replace($paidB, ['booking_status' => 'CheckedOut', 'amount_paid' => 3000, 'payment_status' => 'Fully Paid']));
check(str_contains($checkoutMsg['subject'], 'Checked out') && str_contains($checkoutMsg['body'], 'settled in full'), 'Check-out email thanks the guest and confirms a settled stay');

require __DIR__ . '/../config/db.php';
$conn->query('CREATE TEMPORARY TABLE mail_test_bookings LIKE bookings');
$conn->query('CREATE TEMPORARY TABLE mail_test_events LIKE booking_events');
$conn->query('CREATE TEMPORARY TABLE bookings LIKE mail_test_bookings');
$conn->query('CREATE TEMPORARY TABLE booking_events LIKE mail_test_events');
$conn->query("INSERT INTO bookings (id,room_id,guest_name,phone,email,num_guests,check_in,check_out,total_amount,reservation_fee,amount_paid,payment_type,payment_method,payment_status,booking_status,hold_expires_at) VALUES (42,1,'Mail test','+63 900 000 0001','mail-test@example.invalid',2,'2027-01-10','2027-01-11',3000,1000,0,'Advance','GCash','Unpaid','Confirmed','2027-01-01 12:00:00')");
$conn->query("UPDATE bookings SET proof_image='original-proof.jpg' WHERE id=42");
$blocked = money_record_payment($conn, 42, 1000, 'GCash', 'test', null, '', 'test', null, 0, 'record');
check(!$blocked['ok'], 'Record payment is locked until the reservation fee is verified');
$invalidAction = money_record_payment($conn, 42, 1000, 'GCash', 'test', null, '', 'test', null, 0, 'other');
check(!$invalidAction['ok'], 'Unknown payment action cannot change the ledger');
$first = money_record_payment($conn, 42, 1000, 'GCash', 'test', null, '', 'test', null, 0, 'verify');
check($first['ok'] && $first['paid'] === 1000.0, 'First verification records only the reservation fee');
check(isset($first['booking']) && (float)$first['booking']['amount_paid'] === 1000.0, 'Payment result preserves its committed booking snapshot for email');
$repeat = money_record_payment($conn, 42, 1000, 'GCash', 'test', null, '', 'test', null, 0);
check(!$repeat['ok'], 'Repeated stale verification cannot credit the same payment twice');
$row = $conn->query('SELECT amount_paid,hold_expires_at FROM bookings WHERE id=42')->fetch_assoc();
$ledger = $conn->query("SELECT COUNT(*) AS n,SUM(amount) AS paid FROM booking_events WHERE booking_id=42 AND kind='payment'")->fetch_assoc();
check((float)$row['amount_paid'] === 1000.0 && (float)$ledger['paid'] === 1000.0 && (int)$ledger['n'] === 1 && $row['hold_expires_at'] === null, 'One verified payment equals one ledger entry and clears hold');
$zero = money_record_payment($conn, 42, 0, 'Cash', null, null, '', 'test', null, 1000);
check(!$zero['ok'], 'Zero payment has no ledger effect');
$last = money_record_payment($conn, 42, 5000, 'GCash', null, 'balance-proof.jpg', '', 'test', null, 1000, 'record');
check($last['ok'] && $last['applied'] === 2000.0 && $last['paid'] === 3000.0, 'Verified booking records the balance before check-in without deducting the fee again');
$conn->query("UPDATE bookings SET booking_status='CheckedIn',total_amount=6000,payment_status='Part Paid' WHERE id=42");
$afterCheckIn = money_record_payment($conn, 42, 500, 'GCash', 'new-transfer', 'test-proof.jpg', str_repeat('Detailed note. ', 50), 'test', null, 3000, 'record');
check($afterCheckIn['ok'] && $afterCheckIn['paid'] === 3500.0, 'Checked-in guest can record a new payment');
$afterVerify = money_record_payment($conn, 42, 500, 'Bank', 'new-transfer', null, '', 'test', null, 3500, 'verify');
check(!$afterVerify['ok'], 'Repeat verify is rejected even with a fresh expected-paid token');
$actionNotes = $conn->query("SELECT note,proof_image FROM booking_events WHERE booking_id=42 AND kind='payment' ORDER BY id")->fetch_all(MYSQLI_ASSOC);
check(count($actionNotes) === 3 && str_starts_with($actionNotes[0]['note'], 'Payment verified.') && str_starts_with($actionNotes[2]['note'], 'Payment recorded.'), 'History has only the initial verification and later recorded payments');
check(strlen($actionNotes[2]['note']) > 200, 'Long multiline-sized payment note survives ledger storage');
check($actionNotes[0]['proof_image'] === 'original-proof.jpg' && $actionNotes[2]['proof_image'] === 'test-proof.jpg', 'Verification uses original proof while later event keeps its separate proof');
check($conn->query('SELECT proof_image FROM bookings WHERE id=42')->fetch_assoc()['proof_image'] === 'original-proof.jpg', 'Later payments never replace the original booking proof');
foreach (['verify', 'record'] as $action) {
    foreach (['Cash', 'Maya', 'other'] as $method) {
        $beforePaid = (float)$conn->query('SELECT amount_paid FROM bookings WHERE id=42')->fetch_assoc()['amount_paid'];
        $result = money_record_payment($conn, 42, 1, $method, 'test', 'test-proof.jpg', '', 'test', null, $beforePaid, $action);
        $afterPaid = (float)$conn->query('SELECT amount_paid FROM bookings WHERE id=42')->fetch_assoc()['amount_paid'];
        check(!$result['ok'] && $beforePaid === $afterPaid, "$action rejects $method without crediting money");
    }
}
// All following fixtures shadow real tables on this connection only.
function money_test_fixture($conn, $paid = 0, $status = 'Confirmed', $verified = false, $fee = 1000, $total = 3000, $proof = 'original-proof.jpg') {
    $conn->query('DELETE FROM booking_events WHERE booking_id=43');
    $conn->query('DELETE FROM bookings WHERE id=43');
    $stamp = $verified ? '2026-12-07 12:00:00' : null;
    $paymentStatus = $paid > 0 ? 'Part Paid' : 'Unpaid';
    $st = $conn->prepare("INSERT INTO bookings (id,room_id,guest_name,phone,num_guests,check_in,check_out,total_amount,reservation_fee,amount_paid,payment_type,payment_method,payment_status,booking_status,proof_image,payment_verified_at,hold_expires_at) VALUES (43,1,'Rules test','+63 900 000 0001',2,'2027-01-10','2027-01-11',?,?,?,'Advance','GCash',?,?,?,?,'2027-01-01 12:00:00')");
    $st->bind_param('dddssss', $total, $fee, $paid, $paymentStatus, $status, $proof, $stamp);
    $st->execute();
    if ($paid > 0) money_event($conn, 43, 'payment', $paid, 'GCash', null, $proof, 'Fixture payment', 'test');
}
function money_test_snapshot($conn) {
    return [
        $conn->query('SELECT * FROM bookings WHERE id=43')->fetch_assoc(),
        $conn->query('SELECT * FROM booking_events WHERE booking_id=43 ORDER BY id')->fetch_all(MYSQLI_ASSOC)
    ];
}
function money_test_rejected($conn, $label, $call) {
    $before = money_test_snapshot($conn);
    $result = $call();
    check(!$result['ok'] && money_test_snapshot($conn) === $before, $label . ' (booking and ledger unchanged)');
}
foreach ([500, 999, 1001, 5000] as $wrongAmount) {
    money_test_fixture($conn);
    money_test_rejected($conn, "Verify rejects amount $wrongAmount instead of stored fee", fn() => money_record_payment($conn, 43, $wrongAmount, 'GCash', null, null, '', 'test', null, 0, 'verify'));
}
check(money_payment_action_problem(array_replace($b, ['reservation_fee' => null, 'proof_image' => 'original-proof.jpg']), 'verify') !== '', 'Verify gate rejects missing legacy stored fee without policy fallback');
foreach ([0, -1] as $badFee) {
    money_test_fixture($conn, 0, 'Confirmed', false, $badFee);
    money_test_rejected($conn, 'Verify rejects missing/nonpositive stored fee', fn() => money_record_payment($conn, 43, 1000, 'GCash', null, null, '', 'test', null, 0, 'verify'));
}
money_test_fixture($conn, 0, 'Confirmed', false, 1000, 3000, null);
money_test_rejected($conn, 'Verify requires original booking proof', fn() => money_record_payment($conn, 43, 1000, 'GCash', null, null, '', 'test', null, 0, 'verify'));
money_test_fixture($conn);
money_test_rejected($conn, 'Verify rejects replacement proof', fn() => money_record_payment($conn, 43, 1000, 'GCash', null, 'replacement.jpg', '', 'test', null, 0, 'verify'));
foreach ([[1000, false], [0, true]] as [$paid, $verified]) {
    money_test_fixture($conn, $paid, 'Confirmed', $verified);
    money_test_rejected($conn, 'Verify rejects either prior money or verification timestamp', fn() => money_record_payment($conn, 43, 1000, 'GCash', null, null, '', 'test', null, $paid, 'verify'));
}
money_test_fixture($conn, 0, 'Confirmed', false, 1000, 800);
$smallPayment = money_record_payment($conn, 43, 800, 'Bank', null, null, '', 'test', null, 0, 'verify');
check($smallPayment['ok'] && $smallPayment['paid'] === 800.0 && $smallPayment['booking']['payment_method'] === 'GCash', 'Verify caps stored fee at total and preserves booked method');
foreach (['Confirmed', 'CheckedIn', 'CheckedOut', 'Completed'] as $status) {
    money_test_fixture($conn, 0, $status);
    money_test_rejected($conn, "$status cannot record before initial verification", fn() => money_record_payment($conn, 43, 500, 'Bank', null, 'later.jpg', '', 'test', null, 0, 'record'));
    money_test_fixture($conn, 1000, $status, true);
    money_test_rejected($conn, "$status record requires fresh proof", fn() => money_record_payment($conn, 43, 500, 'Bank', null, null, '', 'test', null, 1000, 'record'));
    money_test_fixture($conn, 1000, $status, true);
    money_test_rejected($conn, "$status record cannot reuse original proof", fn() => money_record_payment($conn, 43, 500, 'Bank', null, 'original-proof.jpg', '', 'test', null, 1000, 'record'));
    money_test_fixture($conn, 1000, $status, true);
    money_test_rejected($conn, "$status rejects stale record preview", fn() => money_record_payment($conn, 43, 500, 'Bank', null, 'later.jpg', '', 'test', null, 0, 'record'));
    $record = money_record_payment($conn, 43, 500, 'Bank', null, 'later.jpg', '', 'test', null, 1000, 'record');
    [$row, $events] = money_test_snapshot($conn);
    check($record['ok'] && (float)$row['amount_paid'] === 1500.0 && $row['proof_image'] === 'original-proof.jpg' && $events[1]['proof_image'] === 'later.jpg', "$status allows later payment with separate event proof");
}
money_test_fixture($conn);
$fixturePay = money_record_payment($conn, 43, 1000, 'Cash', null, 'walk-in.jpg', '', 'test');
[$row, $events] = money_test_snapshot($conn);
check($fixturePay['ok'] && $row['proof_image'] === 'original-proof.jpg' && $events[0]['proof_image'] === 'walk-in.jpg', 'Null-action walk-in caller keeps original booking proof immutable');
money_test_fixture($conn, 0, 'Confirmed', false, 1000, 3000, null);
$legacyPay = money_record_payment($conn, 43, 1000, 'Cash', null, 'legacy-payment.jpg', '', 'test');
check($legacyPay['ok'] && money_test_snapshot($conn)[0]['proof_image'] === null, 'Null-action payment never invents missing legacy booking proof');

$_SESSION['admin_role'] = 'owner';
foreach (['Cash', 'Maya', 'other', null] as $method) {
    money_test_fixture($conn, 2500, 'Confirmed', true);
    money_test_rejected($conn, 'Positive refund rejects unsupported method', fn() => money_cancel_booking($conn, 43, 'guest', $method, 'refund.jpg', 'Guest cancelled', 'test', 2500));
}
foreach ([null, '', '   '] as $proof) {
    money_test_fixture($conn, 2500, 'Confirmed', true);
    money_test_rejected($conn, 'Positive refund requires proof', fn() => money_cancel_booking($conn, 43, 'guest', 'GCash', $proof, 'Guest cancelled', 'test', 2500));
}
foreach (['', '   ', str_repeat('x', 201)] as $note) {
    foreach ([0, 2500] as $paid) {
        money_test_fixture($conn, $paid, 'Confirmed', $paid > 0);
        money_test_rejected($conn, 'Every cancellation requires a 1..200 character reason note', fn() => money_cancel_booking($conn, 43, 'guest', 'GCash', 'refund.jpg', $note, 'test', $paid));
    }
}
money_test_fixture($conn, 2500, 'Confirmed', true);
$_SESSION['admin_role'] = 'staff';
money_test_rejected($conn, 'Nonowner cannot refund', fn() => money_cancel_booking($conn, 43, 'guest', 'GCash', 'refund.jpg', 'Guest cancelled', 'test', 2500));
$_SESSION['admin_role'] = 'owner';
money_test_rejected($conn, 'Refund rejects stale preview including previously zero refund', fn() => money_cancel_booking($conn, 43, 'guest', 'GCash', 'refund.jpg', 'Guest cancelled', 'test', 1000));
foreach (['guest' => 1500.0, 'homestay' => 2500.0] as $reason => $expectedRefund) {
    foreach (['GCash', 'Bank'] as $method) {
        money_test_fixture($conn, 2500, 'Confirmed', true);
        $refund = money_cancel_booking($conn, 43, $reason, $method, 'refund.jpg', 'Reason retained', 'test', 2500);
        [$row, $events] = money_test_snapshot($conn);
        check($refund['ok'] && $refund['refund'] === $expectedRefund && (float)$row['amount_paid'] === 2500 - $expectedRefund && $row['booking_status'] === 'Declined', "$reason refund via $method uses stored fee, not current policy");
        check(count($events) === 3 && (float)$events[1]['amount'] === -$expectedRefund && $events[1]['proof_image'] === 'refund.jpg' && $events[1]['reference'] === null && $events[1]['note'] === 'Reason retained' && $row['proof_image'] === 'original-proof.jpg', 'Refund has separate proof, retained note, no reference and balanced ledger');
        money_test_rejected($conn, 'Repeat cancellation cannot move money', fn() => money_cancel_booking($conn, 43, $reason, $method, 'again.jpg', 'Repeat', 'test', 2500 - $expectedRefund));
        money_test_rejected($conn, 'Declined booking cannot accept payment', fn() => money_record_payment($conn, 43, 500, 'GCash', null, 'later.jpg', '', 'test'));
    }
}
foreach ([0, 500, 1000] as $paid) {
    money_test_fixture($conn, $paid, 'Confirmed', $paid > 0);
    $_SESSION['admin_role'] = 'staff';
    $zeroRefund = money_cancel_booking($conn, 43, 'guest', null, null, 'No refund due', 'test', $paid);
    [$row, $events] = money_test_snapshot($conn);
    check($zeroRefund['ok'] && $zeroRefund['refund'] === 0.0 && (float)$row['amount_paid'] === (float)$paid && count($events) === ($paid > 0 ? 2 : 1) && str_contains($events[count($events) - 1]['note'], 'No refund due'), 'Zero refund needs neither owner nor method/proof but retains reason note');
}
$_SESSION['admin_role'] = 'owner';
// Reject real INSERTs, once on payment/refund and once after refund on status.
// CHECK constraints are added only to our connection-local temporary table.
foreach (['payment', 'refund', 'status'] as $failedKind) {
    money_test_fixture($conn, $failedKind === 'payment' ? 0 : 2500, 'Confirmed', $failedKind !== 'payment');
    $before = money_test_snapshot($conn);
    $conn->query("ALTER TABLE booking_events ADD CONSTRAINT test_event_failure CHECK (booking_id <> 43 OR kind <> '$failedKind')");
    $thrown = false;
    try {
        $result = $failedKind === 'payment'
            ? money_record_payment($conn, 43, 1000, 'GCash', null, null, '', 'test', null, 0, 'verify')
            : money_cancel_booking($conn, 43, 'guest', 'GCash', 'refund.jpg', 'Cancelled', 'test', 2500);
    } catch (mysqli_sql_exception $e) {
        $thrown = true;
        $result = ['ok' => true];
    }
    check(!$thrown && !$result['ok'] && !empty($result['msg']) && money_test_snapshot($conn) === $before, "$failedKind INSERT failure returns friendly error and atomically rolls back booking and events");
    $conn->rollback(); // Also recover the old implementation during the red run.
    $conn->query('ALTER TABLE booking_events DROP CONSTRAINT test_event_failure');
}
check(function_exists('money_payment_amount'), 'Payment amount parser supports display formatting safely');
if (function_exists('money_payment_amount')) {
    foreach (['3000' => 3000.0, '3,000.00' => 3000.0, '1,234.50' => 1234.5, '0.01' => 0.01] as $input => $expected) {
        check(money_payment_amount((string)$input) === $expected, "Payment parser accepts $input exactly");
    }
    foreach (['3,00', '3.000,00', '1e3', '3000oops', '-5', '1.234', '', []] as $input) {
        check(money_payment_amount($input) === null, 'Malformed amount cannot become a different payment');
    }
}
foreach (['localhost', '127.0.0.1:80', '[::1]:80', '::1', ''] as $host) {
    $_SERVER['HTTP_HOST'] = $host;
    check(booking_receipt_mail($b) === false, "Local host [$host] never sends email");
    check(booking_payment_mail(array_replace($b, ['amount_paid' => 1000]), 500, 'GCash') === false && booking_checkin_mail($b) === false && booking_cancel_mail($b, 'guest', 0, '', 'x') === false, "Local host [$host] never sends payment, check-in or cancellation email");
}
if ($fakeTransport) {
    check(count($outbox) === 0, 'No local mail reaches the transport');
    $_SERVER['HTTP_HOST'] = 'mail-test.example.invalid';
    check(booking_receipt_mail($b) === true && count($outbox) === 1, 'Booking action submits one acknowledgement to mail transport');
    check(str_contains($outbox[0]['subject'], 'Booking acknowledgement') && str_contains($outbox[0]['body'], '₱2,000.00 once'), 'Creation snapshot stays an acknowledgement even after later payments');
    $snapshot = $first['booking']; $snapshot['room_name'] = 'Test room';
    check(booking_receipt_mail($snapshot, 1000, 'GCash') === true && count($outbox) === 2, 'Verified action submits one payment receipt');
    check(str_contains($outbox[1]['body'], 'Remaining balance: ₱2,000.00') && !str_contains($outbox[1]['body'], 'Remaining balance: ₱0.00'), 'Later full payment cannot rewrite the earlier payment receipt');
    check($outbox[1]['to'] === 'mail-test@example.invalid' && str_contains($outbox[1]['headers'], 'charset=UTF-8'), 'Receipt retains guest recipient and peso-safe encoding');
    $mailAccept = false;
    check(booking_receipt_mail($snapshot, 1000, 'GCash') === false, 'Rejected mail submission returns failure without changing money');
    $before = count($outbox);
    check(booking_receipt_mail(array_replace($b, ['email' => 'bad-address'])) === false && count($outbox) === $before, 'Invalid guest email never reaches transport');
    check(booking_receipt_mail(array_replace($b, ['booking_status' => 'Declined'])) === false && count($outbox) === $before, 'Cancelled booking never sends a payment acknowledgement');
    $mailAccept = true;
    $before = count($outbox);
    check(booking_payment_mail($snapshot, 1000, 'GCash') === true && count($outbox) === $before + 1, 'Recorded payment submits a payment email to the guest');
    check(str_contains($outbox[$before]['subject'], 'Payment received') && str_contains($outbox[$before]['body'], 'another email follows'), 'Payment email is the follow-up format, not a login or receipt');
    $before = count($outbox);
    check(booking_cancel_mail($snapshot, 'guest', 0, '', 'Plans changed') === true && count($outbox) === $before + 1 && str_contains($outbox[$before]['subject'], 'guest request'), 'Guest cancellation submits a cancellation email');
    $before = count($outbox);
    check(booking_checkin_mail($snapshot) === true && count($outbox) === $before + 1 && str_contains($outbox[$before]['subject'], 'Checked in'), 'Check-in submits a check-in email');
    $before = count($outbox);
    check(booking_checkout_mail($snapshot) === true && count($outbox) === $before + 1 && str_contains($outbox[$before]['subject'], 'Checked out'), 'Check-out submits a check-out email');
    $before = count($outbox);
    check(booking_payment_mail(array_replace($snapshot, ['booking_status' => 'Declined']), 500, 'GCash') === false && count($outbox) === $before, 'Cancelled booking never sends a payment email');
} else {
    fwrite(STDOUT, 'SKIP transport cases: run php -d disable_functions=mail tools/test-booking-mail.php' . PHP_EOL);
}
$conn->close();
exit($failures ? 1 : 0);
