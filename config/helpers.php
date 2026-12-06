<?php
// Shared helpers: availability, pricing, formatting, booking state machine
// v0.12 "Instant Reservation": a booking reserves its dates the moment it is
// created, so 'Confirmed' now BLOCKS inventory (previously only Approved/CheckedIn
// blocked, which let two guests pay for the same night before admin approval).
const RESERVATION_FEE = 1000.00;
const CHECK_IN_TIME  = '2:00 PM';
const CHECK_OUT_TIME = '11:00 AM';
const HOLD_HOURS = 24;   // unverified bookings release their dates after this
// Statuses that hold inventory. MUST be rendered as a quoted SQL list
// ('Confirmed','CheckedIn') -- never as one quoted string ('Confirmed,CheckedIn'),
// which is a single value that matches no row and silently disables the guard.
const BLOCKING_STATUSES = ['Confirmed', 'CheckedIn'];
function blocking_status_sql() { return "'" . implode("','", BLOCKING_STATUSES) . "'"; }
const APP_VERSION = '0.24.2';

// ---- System settings (admin Settings page; DB overrides the constants above) --
function settings_all() {
  if (isset($GLOBALS['__eav_settings']) && is_array($GLOBALS['__eav_settings'])) return $GLOBALS['__eav_settings'];
  $out = [];
  $db = $GLOBALS['conn'] ?? null;
  if ($db instanceof mysqli && !$db->connect_error) {
    $res = @$db->query("SELECT skey,svalue FROM settings");
    if ($res) while ($r = $res->fetch_assoc()) $out[$r['skey']] = (string)$r['svalue'];
  }
  $GLOBALS['__eav_settings'] = $out;
  return $out;
}
function setting($key, $default = '') {
  $all = settings_all();
  return array_key_exists($key, $all) && $all[$key] !== '' ? $all[$key] : $default;
}
function setting_num($key, $default = 0) {
  $v = setting($key, (string)$default);
  return is_numeric($v) ? (float)$v : (float)$default;
}
function setting_int($key, $default = 0) { return (int)round(setting_num($key, $default)); }
function setting_bool($key, $default = false) {
  $v = strtolower(trim(setting($key, $default ? '1' : '0')));
  return in_array($v, ['1', 'true', 'yes', 'on'], true);
}
function setting_save($conn, array $pairs) {
  $st = $conn->prepare("INSERT INTO settings (skey,svalue) VALUES (?,?) ON DUPLICATE KEY UPDATE svalue=VALUES(svalue)");
  foreach ($pairs as $k => $v) {
    $k = (string)$k; $v = (string)$v;
    $st->bind_param('ss', $k, $v);
    $st->execute();
  }
  unset($GLOBALS['__eav_settings']);
}

// Public-facing policy values (Settings > Booking rules)
function policy_fee() { return max(0, setting_num('reservation_fee', RESERVATION_FEE)); }
function policy_hold_hours() { return max(1, min(168, setting_int('hold_hours', HOLD_HOURS))); }
function policy_check_in() { $v = trim(setting('check_in_time', CHECK_IN_TIME)); return $v !== '' ? $v : CHECK_IN_TIME; }
function policy_check_out() { $v = trim(setting('check_out_time', CHECK_OUT_TIME)); return $v !== '' ? $v : CHECK_OUT_TIME; }

// Homestay contact details (Settings > Homestay). Guest pages read these.
function site_info($key) {
  $d = [
    'name' => "EAV's Homestay",
    'tagline' => 'Oceanfront 2-room homestay in Camiguin. Ocean blue comfort, warm wood hospitality.',
    'address' => 'Catohugan, Mahinog Camiguin, 9101 Phil.',
    'phone' => '+63 966 419 7812',
    'email' => 'ricardo_macarine82@yahoo.com',
    'facebook' => '',
  ];
  return trim((string)setting('homestay_' . $key, $d[$key] ?? ''));
}
function phone_href($phone) {
  $d = preg_replace('/[^0-9+]/', '', (string)$phone);
  if ($d === '') return '';
  if (strpos($d, '+') !== 0 && strpos($d, '0') === 0) $d = '+63' . substr($d, 1);
  return $d;
}

function nights_between($in, $out) {
    return (int) ((strtotime($out) - strtotime($in)) / 86400);
}
// Strict Y-m-d gate: malformed dates must never reach date math or SQL.
function valid_ymd($s) {
    return is_string($s) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)
        && checkdate((int)substr($s, 5, 2), (int)substr($s, 8, 2), (int)substr($s, 0, 4));
}
function peso($n) {
    return '₱' . number_format((float)$n, 2);
}
// Convenience wrapper so every page uses the same money math.
function peso_compact($n) {
    $n = (float)$n;
    if ($n >= 1000) return '₱' . rtrim(rtrim(number_format($n / 1000, 1), '0'), '.') . 'k';
    return '₱' . number_format($n);
}
function is_room_available($conn, $room_id, $check_in, $check_out, $exclude_id = 0) {
    if (!valid_ymd($check_in) || !valid_ymd($check_out) || $check_in >= $check_out) return false;
    // Overlap rule: existing.check_in < new.check_out AND existing.check_out > new.check_in
    // Confirmed / CheckedIn block inventory. A confirmed booking already paid, so
    // the hold is what stops a second guest from paying for the same night.
    $sql = "SELECT COUNT(*) c FROM bookings WHERE room_id=? AND booking_status IN (" . blocking_status_sql() . ")
            AND check_in < ? AND check_out > ? AND id != ?";
    $st = $conn->prepare($sql);
    $st->bind_param('issi', $room_id, $check_out, $check_in, $exclude_id);
    $st->execute();
    $r = $st->get_result()->fetch_assoc();
    return ((int)$r['c'] === 0);
}
function esc($s) { return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }
// Flash toast (survives one redirect, rendered by admin shell as a toast card)
function flash($msg, $cat='success') {
  require_once __DIR__ . '/session.php';
  $_SESSION['flash'] = ['msg'=>$msg, 'cat'=>$cat];
}
function flash_html() {
  require_once __DIR__ . '/session.php';
  if (empty($_SESSION['flash'])) return '';
$f = $_SESSION['flash']; unset($_SESSION['flash']);
  $cat = in_array($f['cat'],['success','error','danger','info']) ? $f['cat'] : 'info';
  $svg = [
    'success' => '<svg class="toast-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>',
    'danger'  => '<svg class="toast-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>',
    'info'    => '<svg class="toast-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8h.01M11 12h1v4h1"/></svg>',
  ];
  $icon = $svg[$cat === 'error' ? 'danger' : $cat] ?? $svg['info'];
  return '<div class="toast-card toast-'.$cat.'">'.$icon
    . '<span class="toast-message">'.esc($f['msg']).'</span>'
    . '<button type="button" class="toast-close" onclick="this.parentNode.remove()">✕</button></div>';
}
function status_badge($s) {
    $map = ['Confirmed'=>'primary','Declined'=>'danger','Completed'=>'success','CheckedIn'=>'info','CheckedOut'=>'dark',
            'Unpaid'=>'secondary','Part Paid'=>'warning','Fully Paid'=>'success',
            'Awaiting verification'=>'warning','Verified'=>'success','Expired'=>'secondary'];
    $c = $map[$s] ?? 'secondary';
    return '<span class="badge bg-'.$c.'">'.esc($s).'</span>';
}
// Refund preview per the T&C: the reservation fee is never refunded.
// Pass the fee stored on the booking so old bookings keep their original fee.
function refundable_on_cancel($total, $paid, $fee = null) {
    $fee = $fee === null ? policy_fee() : (float)$fee;
    return max(0, (float)$paid - $fee);
}

// ---- Risky-action guard: re-check the signed-in admin's own password ----------
function admin_password_ok($conn, $password) {
    $id = (int)($_SESSION['admin_id'] ?? 0);
    if ($id <= 0 || !is_string($password) || $password === '') return false;
    $st = $conn->prepare("SELECT password_hash FROM admins WHERE id=? AND active=1");
    if (!$st) return false;
    $st->bind_param('i', $id); $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
    return $row ? password_verify($password, $row['password_hash']) : false;
}

// ---- Room content (staff-editable; guest pages never hardcode by room id) ----
function room_amenities($room) {
    $out = [];
    foreach (preg_split('/\r\n|\r|\n/', (string)($room['amenities'] ?? '')) as $line) {
        $line = trim($line);
        if ($line !== '') $out[] = $line;
    }
    return $out;
}
function room_amenity_icon($line) {
    $s = strtolower((string)$line);
    if (preg_match('/air\s*con|aircon|\bac\b|a\/c/', $s)) return '❄️';
    if (preg_match('/\btv\b|television/', $s)) return '📺';
    if (preg_match('/wi-?fi|internet/', $s)) return '📶';
    if (preg_match('/dispenser|hot\/cold|drinking water/', $s)) return '💧';
    if (preg_match('/dining|table|kitchen/', $s)) return '🍽️';
    if (preg_match('/fridge|refrigerator/', $s)) return '🧊';
    if (preg_match('/scooter|motorbike|motorcycle/', $s)) return '🛵';
    if (preg_match('/parking|garage/', $s)) return '🚗';
    if (preg_match('/shower|bath|toilet|hot water/', $s)) return '🚿';
    if (preg_match('/bed|bunk/', $s)) return '🛏️';
    if (preg_match('/fan/', $s)) return '🌀';
    if (preg_match('/ocean|sea|beach|lawn|garden/', $s)) return '🌊';
    return '✔';
}
function room_gallery($conn, $roomId) {
    if (!$conn || !($conn instanceof mysqli)) return [];
    $st = $conn->prepare("SELECT path FROM room_images WHERE room_id=? ORDER BY sort_order,id");
    if (!$st) return [];
    $id = (int)$roomId;
    $st->bind_param('i', $id); $st->execute();
    $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();
    return array_column($rows, 'path');
}
// Gallery when present, otherwise just the cover photo.
function room_photos($conn, $room) {
    $g = room_gallery($conn, $room['id'] ?? 0);
    if (!$g && !empty($room['image_urls'])) $g = [$room['image_urls']];
    return $g;
}
// Front-door photo is the card/cover image; falls back to the legacy cover.
function room_cover($room) {
    $p = trim((string)($room['profile_image'] ?? ''));
    if ($p !== '') return $p;
    return trim((string)($room['image_urls'] ?? ''));
}
function room_bed_label($room) {
    $bed = trim((string)($room['bed_type'] ?? ''));
    return $bed !== '' ? $bed : 'Ask us';
}
// Room-tour sections. "room" is the catch-all interior/bedroom group.
function room_area_options() {
    return [
        'room'     => 'Bedroom / interior',
        'outside'  => 'Outside view',
        'dining'   => 'Dining area',
        'bathroom' => 'Bathroom',
        'kitchen'  => 'Kitchen',
    ];
}
function room_area_label($area) {
    $o = room_area_options();
    return $o[$area] ?? $o['room'];
}
// Rows include the optional area; legacy rows fall back to their filename.
function room_gallery_rows($conn, $roomId) {
    if (!$conn || !($conn instanceof mysqli)) return [];
    $st = $conn->prepare("SELECT id,path,area FROM room_images WHERE room_id=? ORDER BY sort_order,id");
    if (!$st) return [];
    $id = (int)$roomId;
    $st->bind_param('i', $id); $st->execute();
    $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();
    return $rows;
}
function room_photo_area($row) {
    $a = strtolower(trim((string)($row['area'] ?? '')));
    if ($a !== '' && $a !== 'room' && array_key_exists($a, room_area_options())) return $a;
    $p = strtolower((string)($row['path'] ?? ''));
    if (strpos($p, 'dining') !== false) return 'dining';
    if (strpos($p, 'bath') !== false || preg_match('/\bcr\b|comfort/', $p)) return 'bathroom';
    if (strpos($p, 'kitchen') !== false) return 'kitchen';
    if (strpos($p, 'front') !== false || strpos($p, 'outside') !== false || strpos($p, 'exterior') !== false) return 'outside';
    return 'room';
}
function room_area_photos($conn, $room, $area) {
    $out = [];
    foreach (room_gallery_rows($conn, $room['id'] ?? 0) as $row) {
        if (room_photo_area($row) === $area) $out[] = $row['path'];
    }
    return $out;
}
// Display name from the profile parts: "Juan A. Dela Cruz".
function admin_full_name($first, $mi, $last) {
    $first = trim((string)$first);
    $last  = trim((string)$last);
    $mi    = rtrim(trim((string)$mi), '.');
    $out = $first;
    if ($mi !== '')   $out .= ($out !== '' ? ' ' : '') . $mi . '.';
    if ($last !== '') $out .= ($out !== '' ? ' ' : '') . $last;
    return trim($out);
}
// Accept 09XXXXXXXXX / +63 9XX XXX XXXX; return "+63 9XX XXX XXXX" or null.
function ph_phone($raw) {
    $d = preg_replace('/\D+/', '', (string)$raw);
    if (strlen($d) === 12 && strpos($d, '639') === 0) $d = substr($d, 2);
    elseif (strlen($d) === 11 && strpos($d, '09') === 0) $d = substr($d, 1);
    if (strlen($d) !== 10 || $d[0] !== '9') return null;
    return '+63 ' . substr($d, 0, 3) . ' ' . substr($d, 3, 3) . ' ' . substr($d, 6, 4);
}
// Admin-wide date/time style: "Jan 1, 2026 | 12:00 pm" and "Jan 1, 2026".
function fmt_dt($ts, $sep = ' | ') {
    if ($ts === null || $ts === '') return '—';
    $t = is_numeric($ts) ? (int)$ts : strtotime((string)$ts);
    return $t ? date('M j, Y', $t) . $sep . date('g:i a', $t) : '—';
}
function fmt_d($ts) {
    if ($ts === null || $ts === '') return '—';
    $t = is_numeric($ts) ? (int)$ts : strtotime((string)$ts);
    return $t ? date('M j, Y', $t) : '—';
}
function role_label($r) {
    $r = (string)$r;
    return $r === 'owner' ? 'Owner' : ($r === 'admin' ? 'Admin' : 'Staff');
}
// Returns an error sentence, or '' when the password meets the policy.
function password_problem($p) {
    $p = (string)$p;
    if (strlen($p) < 8) return 'Password must be at least 8 characters.';
    if (!preg_match('/[A-Z]/', $p) || !preg_match('/[a-z]/', $p) || !preg_match('/\d/', $p) || !preg_match('/[^A-Za-z0-9]/', $p))
        return 'Password needs uppercase and lowercase letters, a number and a special character (e.g. #, !, @).';
    return '';
}
// Floating admin notifications (uses showToast from admin.js; no layout shift).
function toast_script($msgs, $cat = 'error') {
    if (!is_array($msgs)) $msgs = [$msgs];
    $js = '';
    foreach ($msgs as $m) {
        $m = trim((string)$m);
        if ($m === '') continue;
        $js .= 'showToast(' . json_encode($m, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ','
             . json_encode($cat) . ');';
    }
    return $js === '' ? '' : '<script>document.addEventListener("DOMContentLoaded",function(){' . $js . '});</script>';
}
// Plain-text receipt sent after a guest booking. Local XAMPP has no mail
// server, so it returns false there and the on-screen receipt remains the copy.
function booking_receipt_mail($conn, $bookingId) {
    $id = (int)$bookingId;
    $st = $conn->prepare("SELECT b.*, r.room_name FROM bookings b JOIN rooms r ON r.id=b.room_id WHERE b.id=?");
    if (!$st) return false;
    $st->bind_param('i', $id); $st->execute();
    $b = $st->get_result()->fetch_assoc(); $st->close();
    if (!$b) return false;
    $to = trim((string)($b['email'] ?? ''));
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) return false;

    // Never route SMTP off this demo machine; the live host is the sender.
    $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    $host = preg_replace('/:\d+$/', '', $host);
    $host = preg_replace('/[^a-z0-9.\-]/', '', $host);
    if ($host === '' || in_array($host, ['localhost', '127.0.0.1', '::1'], true)) return false;

    $site = preg_replace('/[\r\n]+/', ' ', site_info('name'));
    $addr = site_info('address');
    $phone = site_info('phone');
    $reply = site_info('email');
    $from = 'no-reply@' . $host;
    $name = preg_replace('/[\r\n]+/', ' ', (string)$b['guest_name']);
    $nn = nights_between($b['check_in'], $b['check_out']);
    $paid = (float)$b['amount_paid'];
    $bal = max(0, (float)$b['total_amount'] - $paid);
    $subject = 'Booking confirmed #' . $id . ' — ' . $site;
    $body = implode("\r\n", [
        'Hello ' . $name . ',',
        '',
        'Your booking is confirmed. Your dates are now reserved for ' . policy_hold_hours() . ' hours while we verify your reservation fee.',
        '',
        'Reference: #' . $id,
        'Room: ' . $b['room_name'],
        'Check-in: ' . date('M j, Y', strtotime($b['check_in'])) . ' (from ' . policy_check_in() . ')',
        'Check-out: ' . date('M j, Y', strtotime($b['check_out'])) . ' (by ' . policy_check_out() . ')',
        'Nights: ' . $nn,
        'Guests: ' . (int)$b['num_guests'],
        '',
        'Total: ' . peso($b['total_amount']),
        'Reservation fee: ' . peso($b['reservation_fee']) . ' (non-refundable once paid)',
        'Payment method: ' . $b['payment_method'],
        'Payment option: ' . $b['payment_type'],
        'Paid so far: ' . peso($paid),
        'Balance on arrival: ' . peso($bal),
        'Payment status: ' . $b['payment_status'],
        '',
        'Keep this email as your receipt. Present it on arrival.',
        '',
        $site,
        $addr,
        $phone,
    ]);
    $headers = "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n";
    $headers .= 'From: ' . $site . ' <' . $from . ">\r\n";
    if (filter_var($reply, FILTER_VALIDATE_EMAIL)) $headers .= 'Reply-To: ' . $reply . "\r\n";
    return @mail($to, $subject, $body, $headers);
}
// ---------------------------------------------------------------------------
// Admin alert emails (v0.23.5). Sent to every active, approved account that
// has a real email address. The local demo host cannot deliver mail, so these
// return 0 there; the same news is shown in the in-app briefing popup.
// ---------------------------------------------------------------------------
function site_base_url() {
    $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    $host = preg_replace('/:\d+$/', '', $host);
    $host = preg_replace('/[^a-z0-9.\-]/', '', $host);
    if ($host === '' || in_array($host, ['localhost', '127.0.0.1', '::1'], true)) return '';
    return 'https://' . $host;
}
function alert_recipients($conn) {
    $out = [];
    if (!($conn instanceof mysqli) || $conn->connect_error) return $out;
    $rs = $conn->query("SELECT email FROM admins WHERE active=1 AND pending=0 AND email IS NOT NULL AND email<>''");
    if ($rs) while ($r = $rs->fetch_assoc()) {
        $e = trim((string)$r['email']);
        if (filter_var($e, FILTER_VALIDATE_EMAIL) && !in_array($e, $out, true)) $out[] = $e;
    }
    return $out;
}
function alert_mail($conn, $subject, $body) {
    if (!setting_bool('alert_email', true)) return 0;
    $base = site_base_url();
    if ($base === '') return 0;
    $to = alert_recipients($conn);
    if (!$to) return 0;
    $site = preg_replace('/[\r\n]+/', ' ', site_info('name'));
    $reply = site_info('email');
    $headers = "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n";
    $headers .= 'From: ' . $site . ' <no-reply@' . substr($base, 8) . ">\r\n";
    if (filter_var($reply, FILTER_VALIDATE_EMAIL)) $headers .= 'Reply-To: ' . $reply . "\r\n";
    $subject = preg_replace('/[\r\n]+/', ' ', $site . ' · ' . $subject);
    $sent = 0;
    foreach ($to as $addr) if (@mail($addr, $subject, $body, $headers)) $sent++;
    return $sent;
}
function booking_ref($id) { return 'BKNG-' . str_pad((string)(int)$id, 3, '0', STR_PAD_LEFT); }
function alert_new_booking($conn, $bookingId, $source = 'guest') {
    if (!setting_bool('alert_booking', true)) return 0;
    $st = $conn->prepare("SELECT b.*, r.room_name FROM bookings b JOIN rooms r ON r.id=b.room_id WHERE b.id=?");
    if (!$st) return 0;
    $st->bind_param('i', $bookingId); $st->execute();
    $b = $st->get_result()->fetch_assoc(); $st->close();
    if (!$b) return 0;
    $walk = $source === 'walk-in';
    $kind = $walk ? 'Walk-in booking' : 'New booking';
    $nn = nights_between($b['check_in'], $b['check_out']);
    $pay = $walk
        ? 'Payment: ' . $b['payment_method'] . ' · ' . $b['payment_status']
        : 'Payment proof: ' . ($b['proof_image'] ? 'attached — verify it in the booking desk' : 'not uploaded yet');
    $link = site_base_url();
    $subject = $kind . ' ' . booking_ref($b['id']) . ' — ' . $b['guest_name'];
    $body = implode("\r\n", [
        $kind . ' was created' . ($walk ? ' at the front desk.' : ' on the website.'),
        '',
        'Reference: ' . booking_ref($b['id']),
        'Guest: ' . $b['guest_name'],
        'Phone: ' . ($b['phone'] ?: '—'),
        'Email: ' . ($b['email'] ?: '—'),
        'Room: ' . $b['room_name'],
        'Check-in: ' . date('M j, Y', strtotime($b['check_in'])) . ' (from ' . policy_check_in() . ')',
        'Check-out: ' . date('M j, Y', strtotime($b['check_out'])) . ' (by ' . policy_check_out() . ')',
        'Nights: ' . $nn . ' · Guests: ' . (int)$b['num_guests'],
        '',
        'Total: ' . peso($b['total_amount']) . ' · Reservation fee: ' . peso($b['reservation_fee']),
        $pay,
        '',
        $link !== '' ? 'Open the booking desk: ' . $link . '/admin/bookings.php' : '',
        '',
        site_info('name'),
    ]);
    return alert_mail($conn, $subject, $body);
}
function alert_signin($conn, array $a) {
    if (!setting_bool('alert_signin', true)) return 0;
    $who = admin_full_name($a['first_name'] ?? '', $a['mi'] ?? '', $a['last_name'] ?? '');
    if ($who === '') $who = trim((string)($a['name'] ?? '')) ?: (string)($a['username'] ?? 'Admin');
    $ua = substr(preg_replace('/[\r\n]+/', ' ', (string)($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 120);
    $body = implode("\r\n", [
        $who . ' (' . role_label($a['role'] ?? 'staff') . ') signed in to the admin.',
        '',
        'Time: ' . date('M j, Y g:i a'),
        'IP: ' . ($_SERVER['REMOTE_ADDR'] ?? '—'),
        'Device: ' . ($ua ?: '—'),
        '',
        'If this was not you, change the password and deactivate the account.',
        '',
        site_info('name'),
    ]);
    return alert_mail($conn, 'Admin sign-in: ' . $who, $body);
}
function alert_checkin_reminders($conn) {
    if (!setting_bool('alert_checkin', true)) return 0;
    $rs = $conn->query("SELECT b.*, r.room_name FROM bookings b JOIN rooms r ON r.id=b.room_id
        WHERE b.check_in=CURDATE() AND b.booking_status IN ('Confirmed','CheckedIn')
          AND (b.checkin_reminded_on IS NULL OR b.checkin_reminded_on<>CURDATE())
        ORDER BY b.check_in");
    if (!$rs) return 0;
    $sent = 0;
    while ($b = $rs->fetch_assoc()) {
        $subject = 'Check-in today: ' . booking_ref($b['id']) . ' — ' . $b['guest_name'];
        $body = implode("\r\n", [
            $b['guest_name'] . ' arrives today at ' . $b['room_name'] . '.',
            '',
            'Reference: ' . booking_ref($b['id']),
            'Check-in from: ' . policy_check_in(),
            'Guests: ' . (int)$b['num_guests'],
            'Phone: ' . ($b['phone'] ?: '—'),
            'Payment: ' . $b['payment_status'] . ' · ' . $b['booking_status'],
            '',
            'Settle the balance on arrival, then check the guest in from the booking desk.',
            '',
            site_info('name'),
        ]);
        if (alert_mail($conn, $subject, $body) > 0) {
            $up = $conn->prepare("UPDATE bookings SET checkin_reminded_on=CURDATE() WHERE id=?");
            $up->bind_param('i', $b['id']); $up->execute(); $up->close();
            $sent++;
        }
    }
    return $sent;
}
