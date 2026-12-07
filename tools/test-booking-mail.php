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

require __DIR__ . '/../config/db.php';
$conn->query('CREATE TEMPORARY TABLE mail_test_bookings LIKE bookings');
$conn->query('CREATE TEMPORARY TABLE mail_test_events LIKE booking_events');
$conn->query('CREATE TEMPORARY TABLE bookings LIKE mail_test_bookings');
$conn->query('CREATE TEMPORARY TABLE booking_events LIKE mail_test_events');
$conn->query("INSERT INTO bookings (id,room_id,guest_name,phone,email,num_guests,check_in,check_out,total_amount,reservation_fee,amount_paid,payment_type,payment_method,payment_status,booking_status,hold_expires_at) VALUES (42,1,'Mail test','+63 900 000 0001','mail-test@example.invalid',2,'2027-01-10','2027-01-11',3000,1000,0,'Advance','GCash','Unpaid','Confirmed','2027-01-01 12:00:00')");
$first = money_record_payment($conn, 42, 1000, 'GCash', 'test', null, '', 'test', null, 0);
check($first['ok'] && $first['paid'] === 1000.0, 'First verification records only the reservation fee');
check(isset($first['booking']) && (float)$first['booking']['amount_paid'] === 1000.0, 'Payment result preserves its committed booking snapshot for email');
$repeat = money_record_payment($conn, 42, 1000, 'GCash', 'test', null, '', 'test', null, 0);
check(!$repeat['ok'], 'Repeated stale verification cannot credit the same payment twice');
$row = $conn->query('SELECT amount_paid,hold_expires_at FROM bookings WHERE id=42')->fetch_assoc();
$ledger = $conn->query("SELECT COUNT(*) AS n,SUM(amount) AS paid FROM booking_events WHERE booking_id=42 AND kind='payment'")->fetch_assoc();
check((float)$row['amount_paid'] === 1000.0 && (float)$ledger['paid'] === 1000.0 && (int)$ledger['n'] === 1 && $row['hold_expires_at'] === null, 'One verified payment equals one ledger entry and clears hold');
$zero = money_record_payment($conn, 42, 0, 'Cash', null, null, '', 'test', null, 1000);
check(!$zero['ok'], 'Zero payment has no ledger effect');
$last = money_record_payment($conn, 42, 5000, 'Cash', null, null, '', 'test', null, 1000);
check($last['ok'] && $last['applied'] === 2000.0 && $last['paid'] === 3000.0, 'Later payment caps to real balance without deducting the fee again');
foreach (['localhost', '127.0.0.1:80', '[::1]:80', '::1', ''] as $host) {
    $_SERVER['HTTP_HOST'] = $host;
    check(booking_receipt_mail($b) === false, "Local host [$host] never sends email");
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
} else {
    fwrite(STDOUT, 'SKIP transport cases: run php -d disable_functions=mail tools/test-booking-mail.php' . PHP_EOL);
}
$conn->close();
exit($failures ? 1 : 0);
