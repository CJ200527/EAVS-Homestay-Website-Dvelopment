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
const APP_VERSION = '0.21.0';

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
function room_booked_dates($conn, $room_id) {
    $dates = [];
    $st = $conn->prepare("SELECT check_in, check_out FROM bookings WHERE room_id=? AND booking_status IN (" . blocking_status_sql() . ")");
    $st->bind_param('i', $room_id);
    $st->execute();
    $res = $st->get_result();
    while ($row = $res->fetch_assoc()) { $dates[] = $row; }
    return $dates;
}
// ---- Concurrency: serialise check-then-insert for a single room ------------
// A plain SELECT-then-INSERT lets two simultaneous requests both pass the
// overlap check before either row exists (double booking). Locking the room row
// with FOR UPDATE inside a transaction makes the second request wait, then see
// the first one's row and correctly reject.
function reserve_booking($conn, $room_id, $check_in, $check_out, $exclude_id = 0) {
    $conn->begin_transaction();
    // Lock the room row for the duration of the transaction.
    $lock = $conn->prepare('SELECT id FROM rooms WHERE id=? FOR UPDATE');
    $lock->bind_param('i', $room_id);
    $lock->execute();
    $lock->get_result()->fetch_assoc();
    $ok = is_room_available($conn, $room_id, $check_in, $check_out, $exclude_id);
    if (!$ok) { $conn->rollback(); return false; }
    return $ok; // caller must commit after inserting, or rollback()
}
function commit_or_rollback($conn, $ok) {
    if ($ok) { $conn->commit(); } else { $conn->rollback(); }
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