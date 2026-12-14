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

check(mail_is_placeholder('email@gmail.com') === true, 'Placeholder email@gmail.com is skipped for alerts');
check(mail_is_placeholder('test@example.com') === true && mail_is_placeholder('user123@yahoo.com') === true, 'Common test/placeholder addresses are skipped');
check(mail_is_placeholder('kuji27v@gmail.com') === false && mail_is_placeholder('cetrinjr27valdehueza@gmail.com') === false, 'Real staff addresses are accepted');

$GLOBALS['__eav_settings'] = [
    'check_in_time' => '2:00 PM', 'check_out_time' => '11:00 AM',
    'alert_guest_checkin' => '1', 'alert_checkin' => '1', 'alert_email' => '1',
    'homestay_name' => "EAV's Homestay", 'homestay_address' => 'Camiguin',
    'homestay_phone' => '+63 966 419 7812', 'homestay_email' => 'owner@eavs.test',
];
$_SERVER['HTTP_HOST'] = 'eavs.alwaysdata.net';

$today = '2027-03-10';
$base = ['id' => 901, 'guest_name' => 'Notify Guest', 'room_name' => 'Room 1', 'email' => 'guest123@gmail.com',
    'phone' => '+63 900 000 0000', 'num_guests' => 2, 'check_in' => $today, 'check_out' => '2027-03-11',
    'total_amount' => 3000, 'reservation_fee' => 1000, 'amount_paid' => 1000,
    'payment_status' => 'Part Paid', 'booking_status' => 'Confirmed'];
$sch = checkin_notify_schedule($base);
$at = strtotime($today . ' 2:00 PM');
check($sch && $sch['at'] === $at && $sch['pre_at'] === $at - 600, 'Schedule is 10 minutes before the configured check-in time');
check(checkin_notify_schedule(['check_in' => 'bad-date']) === null, 'Invalid dates have no schedule');

$preMsg = booking_checkin_reminder_message($base, 'pre');
check(str_contains($preMsg['subject'], 'Check-in in 10 minutes — BKNG-901'), 'Pre alert subject names phase and reference');
check(str_contains($preMsg['body'], 'about 10 minutes') && str_contains($preMsg['body'], 'Balance to settle on arrival: ₱2,000.00'), 'Pre alert body includes countdown and balance');
$dueMsg = booking_checkin_reminder_message($base, 'due');
check(str_contains($dueMsg['subject'], "It's check-in time — BKNG-901") && str_contains($dueMsg['body'], 'Check-in is open now!'), 'Due alert subject and body announce check-in time');

$item = checkin_notify_item($base);
check($item && $item['pre_at'] === $at - 600 && $item['due_at'] === $at && $item['ref'] === 'BKNG-901' && $item['pre_sent'] === false, 'Feed item exposes unix/ISO times and sent flags');

require __DIR__ . '/../config/db.php';
$conn->query('CREATE TEMPORARY TABLE shadow_rooms LIKE rooms');
$conn->query('CREATE TEMPORARY TABLE shadow_admins LIKE admins');
$conn->query('CREATE TEMPORARY TABLE shadow_bookings LIKE bookings');
$conn->query('CREATE TEMPORARY TABLE rooms LIKE shadow_rooms');
$conn->query('CREATE TEMPORARY TABLE admins LIKE shadow_admins');
$conn->query('CREATE TEMPORARY TABLE bookings LIKE shadow_bookings');
$conn->query("INSERT INTO rooms (id, room_name, color, capacity, price_per_night, status) VALUES (1, 'Room 1', 'ocean', 10, 3000, 'active')");
$conn->query("INSERT INTO admins (id, username, password_hash, role, active, pending, name, email) VALUES (1, 'owner', 'x', 'owner', 1, 0, 'Owner', 'kuji27v@gmail.com')");
$conn->query("INSERT INTO admins (id, username, password_hash, role, active, pending, name, email) VALUES (2, 'merly', 'x', 'admin', 1, 0, 'Merly', 'email@gmail.com')");
check(checkin_notify_columns_ready($conn), 'Notification stamp columns exist');
$recipients = alert_recipients($conn);
check($recipients === ['kuji27v@gmail.com'], 'Alert recipients exclude placeholder admins');

function insert_booking($conn, $id, $checkIn, $status = 'Confirmed', $pre = null, $due = null) {
    $st = $conn->prepare("INSERT INTO bookings (id, room_id, guest_name, phone, email, num_guests, check_in, check_out, total_amount, reservation_fee, amount_paid, payment_type, payment_method, payment_status, booking_status, checkin_notify_pre_at, checkin_notify_due_at) VALUES (?,1,'Notify Guest','+63 900 000 0000','guest123@gmail.com',2,?,'2027-03-11',3000,1000,1000,'Advance','GCash','Part Paid',?,?,?)");
    $st->bind_param('issss', $id, $checkIn, $status, $pre, $due);
    $st->execute(); $st->close();
}
insert_booking($conn, 901, $today);

$outbox = [];
$res = checkin_notifications_run($conn, $at - 600 - 1);
check($res['pre'] === 0 && $res['due'] === 0 && count($outbox) === 0, 'Nothing fires before the 10-minute window');

$res = checkin_notifications_run($conn, $at - 600 + 5);
check($res['pre'] === 1 && $res['due'] === 0 && $res['admin'] === 1, 'T-10 fires once guest and admin alerts');
check(count($outbox) === 2, 'Pre alert sends guest + one admin mail');
$guestMails = array_values(array_filter($outbox, fn($m) => $m['to'] === 'guest123@gmail.com'));
$adminMails = array_values(array_filter($outbox, fn($m) => $m['to'] === 'kuji27v@gmail.com'));
$placeholderMails = array_filter($outbox, fn($m) => $m['to'] === 'email@gmail.com');
check(count($guestMails) === 1 && str_contains($guestMails[0]['subject'], 'Check-in in 10 minutes'), 'Guest receives the pre alert email');
check(count($adminMails) === 1 && str_contains($adminMails[0]['subject'], 'Check-in in 10 minutes: BKNG-901'), 'Admin receives the pre alert email');
check(count($placeholderMails) === 0, 'Placeholder admin never receives alert mail');
$stamps = $conn->query('SELECT checkin_notify_pre_at, checkin_notify_due_at FROM bookings WHERE id=901')->fetch_assoc();
check(!empty($stamps['checkin_notify_pre_at']) && empty($stamps['checkin_notify_due_at']), 'Pre stamp saved, due still pending');

$outbox = [];
$res = checkin_notifications_run($conn, $at - 600 + 60);
check($res['pre'] === 0 && count($outbox) === 0, 'Repeated run inside pre window is idempotent');

$res = checkin_notifications_run($conn, $at);
check($res['due'] === 1 && $res['pre'] === 0 && $res['admin'] === 1, 'At check-in time the due alert fires');
$dueGuest = array_values(array_filter($outbox, fn($m) => $m['to'] === 'guest123@gmail.com'));
$dueAdmin = array_values(array_filter($outbox, fn($m) => $m['to'] === 'kuji27v@gmail.com'));
check(count($dueGuest) === 1 && str_contains($dueGuest[0]['subject'], "It's check-in time") && count($dueAdmin) === 1, 'Due alert emails guest and admin');
$stamps = $conn->query('SELECT checkin_notify_pre_at, checkin_notify_due_at FROM bookings WHERE id=901')->fetch_assoc();
check(!empty($stamps['checkin_notify_pre_at']) && !empty($stamps['checkin_notify_due_at']), 'Both stamps saved after due');
$outbox = [];
$res = checkin_notifications_run($conn, $at + 60);
check($res['pre'] === 0 && $res['due'] === 0 && count($outbox) === 0, 'Repeated run after due is idempotent');

insert_booking($conn, 902, $today);
$outbox = [];
$res = checkin_notifications_run($conn, $at + 120);
$stamps2 = $conn->query('SELECT checkin_notify_pre_at, checkin_notify_due_at FROM bookings WHERE id=902')->fetch_assoc();
$guest902 = array_values(array_filter($outbox, fn($m) => $m['to'] === 'guest123@gmail.com'));
check($res['pre'] === 0 && $res['due'] === 1 && count($guest902) === 1 && str_contains($guest902[0]['subject'], "It's check-in time"), 'Late run skips T-10 and sends only the due alert');
check(!empty($stamps2['checkin_notify_pre_at']) && !empty($stamps2['checkin_notify_due_at']), 'Late run stamps both phases');

$GLOBALS['__eav_settings']['alert_guest_checkin'] = '0';
insert_booking($conn, 903, $today);
$outbox = [];
$res = checkin_notifications_run($conn, $at + 200);
$guest903 = array_filter($outbox, fn($m) => $m['to'] === 'guest123@gmail.com');
$admin903 = array_filter($outbox, fn($m) => $m['subject'] !== '' && str_contains($m['subject'], 'Check-in time now: BKNG-903'));
check(count($guest903) === 0 && count($admin903) === 1 && $res['due'] === 1, 'Guest toggle off silences guest mail but keeps admin alert');
$GLOBALS['__eav_settings']['alert_guest_checkin'] = '1';

$mailAccept = false;
insert_booking($conn, 904, $today);
$outbox = [];
$res = checkin_notifications_run($conn, $at + 300);
$stamps4 = $conn->query('SELECT checkin_notify_pre_at, checkin_notify_due_at FROM bookings WHERE id=904')->fetch_assoc();
check($res['due'] === 0 && empty($stamps4['checkin_notify_due_at']), 'Failed transport leaves phase unstamped for retry');
$mailAccept = true;
$outbox = [];
$res = checkin_notifications_run($conn, $at + 360);
$stamps4 = $conn->query('SELECT checkin_notify_pre_at, checkin_notify_due_at FROM bookings WHERE id=904')->fetch_assoc();
check($res['due'] === 1 && !empty($stamps4['checkin_notify_due_at']), 'Retry after transport recovery sends and stamps');

insert_booking($conn, 905, '2027-03-12');
insert_booking($conn, 906, $today, 'CheckedIn');
$outbox = [];
$res = checkin_notifications_run($conn, $at + 400);
$ids = array_column($conn->query('SELECT id FROM bookings WHERE (id IN (905,906) AND (checkin_notify_pre_at IS NOT NULL OR checkin_notify_due_at IS NOT NULL))')->fetch_all(MYSQLI_ASSOC), 'id');
check($res['due'] === 0 && count($outbox) === 0 && empty($ids), 'Other dates and non-Confirmed bookings are ignored');

$feed = checkin_notifications_feed($conn, $at);
$feedIds = array_column($feed, 'booking_id');
check(in_array(901, $feedIds, true) && !in_array(905, $feedIds, true) && !in_array(906, $feedIds, true), 'Feed lists today Confirmed bookings only');
$one = checkin_notifications_feed($conn, $at, 902);
check(count($one) === 1 && $one[0]['booking_id'] === 902, 'Single-booking feed works for guest receipt page');

insert_booking($conn, 907, $today);
$outbox = [];
$dry = checkin_cron_run($conn, true);
$stamps7 = $conn->query('SELECT checkin_notify_pre_at, checkin_notify_due_at FROM bookings WHERE id=907')->fetch_assoc();
check($dry['notifications']['ready'] === true && count($outbox) === 0 && empty($stamps7['checkin_notify_pre_at']) && empty($stamps7['checkin_notify_due_at']), 'Dry run sends and writes nothing');
check(is_array($dry['feed']) && isset($dry['notifications']['pre'], $dry['notifications']['due'], $dry['notifications']['admin']), 'Dry run payload keeps the feed and notification counters');

fwrite(STDOUT, PHP_EOL . ($failures === 0 ? 'All check-in notification tests passed.' : $failures . ' test(s) failed.') . PHP_EOL);
exit($failures === 0 ? 0 : 1);
