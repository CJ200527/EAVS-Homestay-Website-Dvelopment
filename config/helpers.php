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
const APP_VERSION = '0.24.21';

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
// Trusted icon catalog only: stored content never supplies SVG markup.
function room_amenity_catalog() {
    static $catalog = null;
    if ($catalog !== null) return $catalog;
    $shapes = [
        'aircon' => '<path d="M12 2v20M3.3 7l17.4 10M3.3 17 20.7 7M9 4l3 3 3-3M9 20l3-3 3 3M3 10l4-1-1-4M18 19l-1-4 4-1M3 14l4 1-1 4M18 5l-1 4 4 1"/>',
        'tv' => '<rect x="3" y="4" width="18" height="13" rx="2"/><path d="M8 21h8M12 17v4"/>',
        'wifi' => '<path d="M2 8a16 16 0 0 1 20 0M5 12a11 11 0 0 1 14 0M8.5 16a5.5 5.5 0 0 1 7 0"/><circle cx="12" cy="20" r="1"/>',
        'water' => '<path d="M12 2S5 10 5 15a7 7 0 0 0 14 0c0-5-7-13-7-13Z M9 15a3 3 0 0 0 3 3"/>',
        'dining' => '<circle cx="12" cy="12" r="5"/><path class="dining-fork" d="M2 3v6a2 2 0 0 0 4 0V3M4 3v18"/><path class="dining-knife" d="M22 21V3c-3 2-3 7 0 9"/>',
        'fridge' => '<rect x="5" y="2" width="14" height="19" rx="2"/><path d="M5 9h14M8 5v1M8 12v3M8 21v1M16 21v1"/>',
        'scooter' => '<circle cx="5" cy="17" r="3"/><circle cx="19" cy="17" r="3"/><path d="M8 17h5a3 3 0 0 0 3-3V5h-3M16 5l3 12M3 14v-2h8v5M5 9h5"/>',
        'parking' => '<path d="m5 7 2-4h10l2 4 2 3v8H3v-8l2-3Z M5 7h14M3 14h18M5 18v3M19 18v3M6 11h2M16 11h2"/>',
        'shower' => '<path d="M4 21V5a3 3 0 0 1 6 0v2M6 10a4 4 0 0 1 8 0H6Z M8 14v1M12 14v1M8 18v1M12 18v1M16 14v1M16 18v1"/>',
        'bed' => '<path d="M3 18V7a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v11M3 18h18M3 18v3M21 18v3M3 12h18M7 9h3M14 9h3"/>',
        'fan' => '<circle cx="12" cy="12" r="2"/><path d="M10 10C5 5 10 1 13 3c2 1 1 4 0 7M14 10c5-5 9 0 7 3-1 2-4 1-7 0M14 14c5 5 0 9-3 7-2-1-1-4 0-7M10 14c-5 5-9 0-7-3 1-2 4-1 7 0"/>',
        'outdoors' => '<path d="M2 6c2-2 4-2 6 0s4 2 6 0 4-2 8 0M2 12c2-2 4-2 6 0s4 2 6 0 4-2 8 0M2 18c2-2 4-2 6 0s4 2 6 0 4-2 8 0"/>',
        'check' => '<path d="m5 12 4 4L19 6"/>',
    ];
    $labels = [
        'aircon'=>'Air conditioning', 'tv'=>'Flat-screen TV', 'wifi'=>'Free Wi-Fi',
        'water'=>'Hot/cold water dispenser', 'dining'=>'Private dining setup',
        'fridge'=>'Mini-fridge', 'scooter'=>'Free scooter', 'parking'=>'Parking',
        'shower'=>'Hot shower', 'bed'=>'Bunk beds', 'fan'=>'Electric fan',
        'outdoors'=>'Oceanfront lawn', 'check'=>'Extra perk',
    ];
    $catalog = [];
    foreach ($labels as $key => $label) {
        $catalog[$key] = ['label'=>$label, 'svg'=>'<svg class="amenity-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $shapes[$key] . '</svg>'];
    }
    return $catalog;
}
function room_amenity_key($label) {
    $patterns = [
        'aircon'=>'/air\s*con|aircon|\bac\b|a\/c/i', 'tv'=>'/\btv\b|television/i',
        'wifi'=>'/wi-?fi|internet/i', 'water'=>'/dispenser|hot\/cold|drinking water/i',
        'dining'=>'/dining|table|kitchen/i', 'fridge'=>'/fridge|refrigerator/i',
        'scooter'=>'/scooter|motorbike|motorcycle/i', 'parking'=>'/parking|garage/i',
        'shower'=>'/shower|bath|toilet|hot water/i', 'bed'=>'/bed|bunk/i',
        'fan'=>'/fan/i', 'outdoors'=>'/ocean|sea|beach|lawn|garden/i',
    ];
    foreach ($patterns as $key => $pattern) if (preg_match($pattern, (string)$label)) return $key;
    return 'check';
}
function room_amenity_icon($line, $iconKey = null) {
    $catalog = room_amenity_catalog();
    $key = is_string($iconKey) && isset($catalog[$iconKey]) ? $iconKey : room_amenity_key($line);
    return $catalog[$key]['svg'];
}
function room_amenity_entries($room) {
    $raw = (string)($room['amenities'] ?? '');
    $decoded = json_decode($raw, true);
    $out = [];
    if (is_array($decoded) && array_is_list($decoded)) {
        $catalog = room_amenity_catalog();
        foreach ($decoded as $entry) {
            if (!is_array($entry) || !is_string($entry['label'] ?? null) || trim($entry['label']) === '') continue;
            $key = $entry['icon'] ?? null;
            $out[] = ['label'=>$entry['label'], 'icon'=>is_string($key) && isset($catalog[$key]) ? $key : room_amenity_key($entry['label'])];
        }
        return $out;
    }
    foreach (preg_split('/\r\n|\r|\n/', $raw) as $line) {
        if (trim($line) !== '') $out[] = ['label'=>$line, 'icon'=>room_amenity_key($line)];
    }
    return $out;
}
function room_amenities($room) {
    return array_column(room_amenity_entries($room), 'label');
}
// POST amenity_label[] / amenity_icon[], aligned in visible row order.
// Preserve wording exactly; whitespace-only slots are omitted. TEXT is 65,535 bytes.
function room_amenities_encode($labels, $icons) {
    if (!is_array($labels) || !is_array($icons) || array_keys($labels) !== array_keys($icons)) {
        throw new InvalidArgumentException('Amenity labels and icons must be matching arrays.');
    }
    $catalog = room_amenity_catalog();
    $entries = [];
    foreach ($labels as $index => $label) {
        $icon = $icons[$index];
        if (!is_string($label) || !is_string($icon) || !isset($catalog[$icon])) {
            throw new InvalidArgumentException('Each amenity needs text and a valid catalog icon.');
        }
        if (trim($label) !== '') $entries[] = ['label'=>$label, 'icon'=>$icon];
    }
    try { $json = json_encode($entries, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR); }
    catch (JsonException $e) { throw new InvalidArgumentException('Amenities must contain valid UTF-8 text.', 0, $e); }
    if (strlen($json) > 65535) throw new InvalidArgumentException('Amenities exceed the storage limit.');
    return $json;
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
    if (array_key_exists($a, room_area_options())) return $a;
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
// Main photos are outside, not gallery slots. Deduplicate globally, cover first.
function room_media_groups($conn, $room) {
    $groups = array_fill_keys(['outside','room','dining','bathroom','kitchen'], []);
    $seen = [];
    $append = function ($path, $area) use (&$groups, &$seen) {
        $path = trim((string)$path);
        if ($path === '' || isset($seen[$path])) return;
        $seen[$path] = true;
        $groups[$area][] = ['path'=>$path, 'area'=>$area];
    };
    $append(room_cover($room), 'outside');
    $append($room['image_urls'] ?? '', 'outside');
    // Always query this room, never collect paths from another unit or directory.
    foreach (room_gallery_rows($conn, $room['id'] ?? 0) as $row) {
        $append($row['path'], room_photo_area($row));
    }
    return $groups;
}
// Pure validation. $saved MUST be gallery rows selected for the locked target room
// (not main photos). $moves is [photoId => area], $addCounts is [area => int].
// Call under the room save transaction before writes/uploads; no implicit pruning.
function room_gallery_validate($saved, $removedIds, $moves, $addCounts) {
    foreach ([$saved,$removedIds,$moves,$addCounts] as $input) {
        if (!is_array($input)) throw new InvalidArgumentException('Gallery inputs must be arrays.');
    }
    $counts = array_fill_keys(['outside','room','dining','bathroom','kitchen'], 0);
    $idValue = function ($id) {
        if ((!is_int($id) && !is_string($id)) || !preg_match('/^[1-9][0-9]*$/D', (string)$id)
            || filter_var($id, FILTER_VALIDATE_INT) === false) {
            throw new InvalidArgumentException('Invalid gallery photo ID.');
        }
        return (int)$id;
    };
    $owned = [];
    foreach ($saved as $row) {
        if (!is_array($row)) throw new InvalidArgumentException('Invalid saved gallery row.');
        $id = $idValue($row['id'] ?? null);
        if (isset($owned[$id])) throw new InvalidArgumentException('Duplicate saved gallery photo.');
        $owned[$id] = room_photo_area($row);
    }
    $removed = [];
    foreach ($removedIds as $rawId) {
        $id = $idValue($rawId);
        if (!isset($owned[$id])) throw new InvalidArgumentException('Cannot remove a photo outside this room.');
        if (isset($removed[$id])) throw new InvalidArgumentException('Duplicate removal ID.');
        $removed[$id] = true;
    }
    $changed = (bool)$removed;
    foreach ($moves as $rawId => $area) {
        $id = $idValue($rawId);
        if (!isset($owned[$id])) throw new InvalidArgumentException('Cannot move a photo outside this room.');
        if (!is_string($area) || !array_key_exists($area, $counts)) throw new InvalidArgumentException('Invalid gallery area.');
        // Full forms send area selects even for checked removal tiles.
        if (!isset($removed[$id]) && $owned[$id] !== $area) { $owned[$id] = $area; $changed = true; }
    }
    foreach ($owned as $id => $area) if (!isset($removed[$id])) $counts[$area]++;
    foreach ($addCounts as $area => $count) {
        if (!array_key_exists($area, $counts) || !is_int($count) || $count < 0 || $count > 4) {
            throw new InvalidArgumentException('Invalid gallery upload count or area.');
        }
        if ($count > 0) $changed = true;
        $counts[$area] += $count;
    }
    if ($changed) foreach ($counts as $area => $count) {
        if ($count > 4) throw new InvalidArgumentException(room_area_label($area) . ' exceeds four photos. Explicitly remove or move the excess photos.');
    }
    return $counts;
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
function booking_payment_summary($b) {
    $pending = empty($b['payment_verified_at']) && $b['booking_status'] !== 'Declined';
    $total = (float)$b['total_amount'];
    $fee = min($total, (float)$b['reservation_fee']);
    return [
        'pending' => $pending,
        'fee' => $fee,
        'balance' => max(0.0, round($total - (float)$b['amount_paid'], 2)),
        'expected_balance' => max(0.0, round($total - $fee, 2)),
        'title' => $b['booking_status'] === 'Declined' ? 'Booking summary' : ($pending ? 'Booking acknowledgement' : 'Payment receipt'),
        'note' => $b['booking_status'] === 'Declined' ? 'This booking is cancelled; its dates are no longer reserved.' : ($pending
            ? 'The expected balance applies once the reservation fee is verified. Please do not pay it twice.'
            : 'Verified payments are already deducted. Pay only the remaining balance.'),
    ];
}
function booking_receipt_message($b, $paymentAmount = null, $paymentMethod = null) {
    $s = booking_payment_summary($b);
    $site = preg_replace('/[\r\n]+/', ' ', site_info('name'));
    $lines = [
        'Hello ' . preg_replace('/[\r\n]+/', ' ', (string)$b['guest_name']) . ',',
        '',
        $s['pending'] ? 'Your booking is confirmed. Your reservation fee is awaiting staff verification.' : 'Your payment has been received and verified by staff.',
    ];
    if ($s['pending'] && !empty($b['hold_expires_at'])) $lines[] = 'Dates held until: ' . fmt_dt($b['hold_expires_at']) . '.';
    $lines = array_merge($lines, [
        '',
        'Reference: ' . booking_ref($b['id']),
        'Room: ' . $b['room_name'],
        'Check-in: ' . fmt_d($b['check_in']) . ' (from ' . policy_check_in() . ')',
        'Check-out: ' . fmt_d($b['check_out']) . ' (by ' . policy_check_out() . ')',
        'Nights: ' . nights_between($b['check_in'], $b['check_out']),
        'Guests: ' . (int)$b['num_guests'],
        '',
        'Total for stay: ' . peso($b['total_amount']),
        'Reservation fee: ' . peso($s['fee']) . ($s['pending'] ? ' — awaiting verification' : ''),
        'The reservation fee is included in the total, not an extra charge (non-refundable once paid).',
    ]);
    if ($s['pending']) {
        $lines[] = 'Payment method: ' . $b['payment_method'];
        $lines[] = 'Expected balance on arrival: ' . peso($s['expected_balance']) . ' once the reservation fee is verified.';
        $lines[] = 'This acknowledgement is not proof of payment. We will email a payment receipt after verification.';
    } else {
        if ($paymentAmount !== null) $lines[] = 'Payment received: ' . peso($paymentAmount) . ' via ' . $paymentMethod;
        $lines[] = 'Total payments verified: ' . peso($b['amount_paid']);
        $lines[] = 'Remaining balance: ' . peso($s['balance']);
        $lines[] = 'Payment status: ' . $b['payment_status'];
    }
    $lines = array_merge($lines, ['', $s['note'], 'Keep this email and present it on arrival.', '', $site, site_info('address'), site_info('phone')]);
    return ['subject' => $s['title'] . ' ' . booking_ref($b['id']) . ' — ' . $site, 'body' => implode("\r\n", $lines)];
}
// Use the committed action snapshot so later payments cannot change this email's stage or amounts.
function booking_receipt_mail($b, $paymentAmount = null, $paymentMethod = null) {
    if ($b['booking_status'] === 'Declined') return false;
    $message = booking_receipt_message($b, $paymentAmount, $paymentMethod);
    return guest_mail_to($b['email'] ?? '', $message['subject'], $message['body']);
}
// Shared plain-text guest mailer. Local hosts and CLI requests never submit guest mail.
// Alwaysdata rewrites the SMTP envelope sender to <account>@alwaysdata.net and its
// outbound antispam blocks shared-server mail whose header From does not match that
// envelope, so the header From must be the aligned account address.
function mail_from_address($host) {
    if (preg_match('/^([a-z0-9][a-z0-9\-]*)\.alwaysdata\.net$/', $host, $m)) return $m[1] . '@alwaysdata.net';
    return 'no-reply@' . $host;
}
// The same antispam charges 2.0 for a freemail Reply-To that differs from a
// non-freemail From, so those replies fall back to the aligned From address.
function mail_freemail($addr) {
    $dom = strtolower((string)substr(strrchr(trim((string)$addr), '@') ?: '', 1));
    if ($dom === '') return true;
    if (in_array($dom, ['gmail.com','googlemail.com','yahoo.com','ymail.com','rocketmail.com','hotmail.com','outlook.com','live.com','msn.com','aol.com','icloud.com','me.com','mac.com','mail.com','gmx.com','gmx.net','proton.me','protonmail.com','zoho.com'], true)) return true;
    return (bool)preg_match('/^yahoo\.[a-z.]+$/', $dom);
}
// Placeholder / disposable addresses that must never receive admin alerts: they
// bounce and drag down the sender reputation (e.g. the live account that had
// email@gmail.com). Conservative list so real staff inboxes are never skipped.
function mail_is_placeholder($addr) {
    $e = strtolower(trim((string)$addr));
    if (!filter_var($e, FILTER_VALIDATE_EMAIL)) return true;
    $parts = explode('@', $e, 2);
    $local = $parts[0]; $domain = $parts[1];
    $base = preg_replace('/[.+_-].*$/', '', $local);
    $words = ['email','mail','test','testing','user','username','name','yourname','your','example','sample','demo','placeholder','none','noemail','no-reply','noreply','foo','bar','asdf','qwerty','temp','temporary','spam','junk'];
    if (in_array($local, $words, true) || in_array($base, $words, true)) return true;
    if (preg_match('/^(test|demo|example|sample|user|email|yourname|placeholder|temp)\d*$/', $local)) return true;
    $domains = ['example.com','example.org','example.net','example.edu','test.com','test.org','test.net','invalid','invalid.com','localhost','email.com','mailinator.com','tempmail.com','guerrillamail.com','yopmail.com','10minutemail.com','trashmail.com','sharklasers.com','maildrop.cc'];
    if (in_array($domain, $domains, true)) return true;
    return (bool)preg_match('/\.(invalid|test|example|localhost)$/', $domain);
}
// RFC 2047 entry for non-ASCII subjects; raw UTF-8 in a header scores as spam.
function mail_subject_header($subject) {
    $subject = preg_replace('/[\r\n]+/', ' ', (string)$subject);
    if (!preg_match('/[^\x20-\x7e]/', $subject)) return $subject;
    return function_exists('mb_encode_mimeheader') ? mb_encode_mimeheader($subject, 'UTF-8', 'B', "\r\n", 0) : preg_replace('/[^\x20-\x7e]/', '?', $subject);
}
function guest_mail_to($to, $subject, $body) {
    $to = trim((string)$to);
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) return false;
    $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    if ($host === '::1' || strpos($host, '[::1]') === 0) return false;
    $host = preg_replace('/:\d+$/', '', $host);
    if ($host === '' || in_array($host, ['localhost', '127.0.0.1'], true) || !preg_match('/^[a-z0-9][a-z0-9.\-]*$/', $host)) return false;

    $site = trim(preg_replace('/[\r\n"]+/', ' ', site_info('name')));
    $reply = site_info('email');
    $headers = "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n";
    $headers .= 'From: "' . $site . '" <' . mail_from_address($host) . ">\r\n";
    if (filter_var($reply, FILTER_VALIDATE_EMAIL) && !mail_freemail($reply)) $headers .= 'Reply-To: ' . $reply . "\r\n";
    return @mail($to, mail_subject_header($subject), (string)$body, $headers);
}
// v0.24.17 guest notifications: each recorded payment, both cancellation types,
// check-in and check-out. All reuse the same plain-text, localhost-silent sender.
function booking_mail_stay_lines($b) {
    return [
        'Room: ' . ($b['room_name'] ?? '—'),
        'Check-in: ' . fmt_d($b['check_in']) . ' (from ' . policy_check_in() . ')',
        'Check-out: ' . fmt_d($b['check_out']) . ' (by ' . policy_check_out() . ')',
        'Guests: ' . (int)$b['num_guests'],
    ];
}
function booking_mail_signature() {
    return ['', site_info('name'), site_info('address'), site_info('phone')];
}
function booking_payment_message($b, $amount, $method) {
    $site = preg_replace('/[\r\n]+/', ' ', site_info('name'));
    $paid = round((float)$b['amount_paid'], 2);
    $balance = max(0, round((float)$b['total_amount'] - $paid, 2));
    $full = $balance <= 0.004;
    $lines = [
        'Hello ' . preg_replace('/[\r\n]+/', ' ', (string)$b['guest_name']) . ',',
        '',
        $full ? 'Thank you — your stay is now fully paid.' : 'We received another payment for your booking.',
        '',
        'Reference: ' . booking_ref($b['id']),
        'Amount received: ' . peso($amount) . ' via ' . $method,
        'Total payments verified: ' . peso($paid),
        'Total for stay: ' . peso($b['total_amount']),
        '',
    ];
    $lines = array_merge($lines, booking_mail_stay_lines($b), [
        '',
        $full
            ? 'Remaining balance: ₱0.00 — fully paid. Nothing else is due for this stay.'
            : 'Remaining balance: ' . peso($balance) . '. You may settle it any time before arrival or at the front desk; another email follows after each payment until the stay is fully paid.',
    ]);
    return [
        'subject' => ($full ? 'Fully paid' : 'Payment received') . ' ' . booking_ref($b['id']) . ' — ' . $site,
        'body' => implode("\r\n", array_merge($lines, booking_mail_signature())),
    ];
}
function booking_payment_mail($b, $amount, $method) {
    if (($b['booking_status'] ?? '') === 'Declined') return false;
    $m = booking_payment_message($b, $amount, $method);
    return guest_mail_to($b['email'] ?? '', $m['subject'], $m['body']);
}
function booking_cancel_message($b, $reason, $refund, $method = '', $note = '') {
    $site = preg_replace('/[\r\n]+/', ' ', site_info('name'));
    $homestay = $reason === 'homestay';
    $refund = round((float)$refund, 2);
    $lines = [
        'Hello ' . preg_replace('/[\r\n]+/', ' ', (string)$b['guest_name']) . ',',
        '',
        $homestay
            ? 'We are sorry — the homestay has cancelled your booking.'
            : 'Your booking has been cancelled at your request.',
        '',
        'Reference: ' . booking_ref($b['id']),
    ];
    $lines = array_merge($lines, booking_mail_stay_lines($b), [
        '',
        'Total for stay: ' . peso($b['total_amount']),
        'Payments received: ' . peso($b['amount_paid']),
    ]);
    if ($refund > 0) {
        $lines[] = 'Refund: ' . peso($refund) . ' via ' . ($method !== '' ? $method : 'GCash or bank transfer') . '.';
        $lines[] = 'This booking is now waiting for the refund. Please allow time for the transfer to reflect in your account, and contact us if it has not arrived.';
    } else {
        $lines[] = $homestay
            ? 'No refund is due because no payment was recorded.'
            : 'No refund is due: the reservation fee is non-refundable.';
    }
    $note = trim((string)$note);
    if ($note !== '') $lines[] = 'Reason: ' . preg_replace('/[\r\n]+/', ' ', $note);
    $lines[] = '';
    $lines[] = 'The reserved dates have been released. You are welcome to book again.';
    return [
        'subject' => ($homestay ? 'Booking cancelled by the homestay' : 'Booking cancelled at guest request')
            . ' ' . booking_ref($b['id']) . ' — ' . $site,
        'body' => implode("\r\n", array_merge($lines, booking_mail_signature())),
    ];
}
function booking_cancel_mail($b, $reason, $refund, $method = '', $note = '') {
    $m = booking_cancel_message($b, $reason, $refund, $method, $note);
    return guest_mail_to($b['email'] ?? '', $m['subject'], $m['body']);
}
function booking_checkin_message($b) {
    $site = preg_replace('/[\r\n]+/', ' ', site_info('name'));
    $paid = round((float)$b['amount_paid'], 2);
    $balance = max(0, round((float)$b['total_amount'] - $paid, 2));
    $lines = [
        'Hello ' . preg_replace('/[\r\n]+/', ' ', (string)$b['guest_name']) . ',',
        '',
        'Welcome to ' . $site . '! You are checked in.',
        '',
        'Reference: ' . booking_ref($b['id']),
    ];
    $lines = array_merge($lines, booking_mail_stay_lines($b), [
        '',
        'Payments verified: ' . peso($paid) . ' of ' . peso($b['total_amount']) . '.',
        $balance > 0.004
            ? 'Remaining balance: ' . peso($balance) . '. Please settle it at the front desk before check-out.'
            : 'Remaining balance: ₱0.00 — fully paid.',
        '',
        'Wi-Fi details are provided at the front desk. Keep this email for your records.',
    ]);
    return [
        'subject' => 'Checked in ' . booking_ref($b['id']) . ' — ' . $site,
        'body' => implode("\r\n", array_merge($lines, booking_mail_signature())),
    ];
}
function booking_checkin_mail($b, $to = null) {
    $m = booking_checkin_message($b);
    return guest_mail_to($to ?? ($b['email'] ?? ''), $m['subject'], $m['body']);
}
function booking_checkout_message($b) {
    $site = preg_replace('/[\r\n]+/', ' ', site_info('name'));
    $paid = round((float)$b['amount_paid'], 2);
    $balance = max(0, round((float)$b['total_amount'] - $paid, 2));
    $lines = [
        'Hello ' . preg_replace('/[\r\n]+/', ' ', (string)$b['guest_name']) . ',',
        '',
        'Thank you for staying with us — you have checked out.',
        '',
        'Reference: ' . booking_ref($b['id']),
    ];
    $lines = array_merge($lines, booking_mail_stay_lines($b), [
        '',
        'Total for stay: ' . peso($b['total_amount']),
        'Payments verified: ' . peso($paid) . '.',
        $balance > 0.004
            ? 'Remaining balance: ' . peso($balance) . '. Please settle it at the front desk.'
            : 'Remaining balance: ₱0.00 — settled in full.',
        '',
        'We hope to welcome you again soon.',
    ]);
    return [
        'subject' => 'Checked out ' . booking_ref($b['id']) . ' — ' . $site,
        'body' => implode("\r\n", array_merge($lines, booking_mail_signature())),
    ];
}
function booking_checkout_mail($b, $to = null) {
    $m = booking_checkout_message($b);
    return guest_mail_to($to ?? ($b['email'] ?? ''), $m['subject'], $m['body']);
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
        if (filter_var($e, FILTER_VALIDATE_EMAIL) && !mail_is_placeholder($e) && !in_array($e, $out, true)) $out[] = $e;
    }
    return $out;
}
function alert_mail($conn, $subject, $body) {
    if (!setting_bool('alert_email', true)) return 0;
    $base = site_base_url();
    if ($base === '') return 0;
    $to = alert_recipients($conn);
    if (!$to) return 0;
    $site = preg_replace('/[\r\n"]+/', ' ', site_info('name'));
    $reply = site_info('email');
    $headers = "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n";
    $headers .= 'From: "' . trim($site) . '" <' . mail_from_address(preg_replace('/:\d+$/', '', substr($base, 8))) . ">\r\n";
    if (filter_var($reply, FILTER_VALIDATE_EMAIL) && !mail_freemail($reply)) $headers .= 'Reply-To: ' . $reply . "\r\n";
    $sent = 0;
    $mailSubject = mail_subject_header($site . ' - ' . $subject);
    foreach ($to as $addr) if (@mail($addr, $mailSubject, $body, $headers)) $sent++;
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

// ---------------------------------------------------------------------------
// Check-in time notifications (v0.24.20): guest + admin alerts 10 minutes
// before the check-in time and again when check-in opens. State is stored on
// the booking (checkin_notify_pre_at / checkin_notify_due_at) so a recurring
// scheduled task never sends the same alert twice.
// ---------------------------------------------------------------------------
function checkin_notify_schedule($booking) {
    $d = trim((string)($booking['check_in'] ?? ''));
    if ($d === '' || !valid_ymd($d)) return null;
    $at = strtotime($d . ' ' . policy_check_in());
    if (!$at) return null;
    return ['at' => $at, 'pre_at' => $at - 600];
}
function checkin_notify_columns_ready($conn) {
    if (!($conn instanceof mysqli) || $conn->connect_error) return false;
    try {
        $a = $conn->query("SHOW COLUMNS FROM bookings LIKE 'checkin_notify_pre_at'");
        $b = $conn->query("SHOW COLUMNS FROM bookings LIKE 'checkin_notify_due_at'");
        return $a && $a->num_rows > 0 && $b && $b->num_rows > 0;
    } catch (Throwable $e) { return false; }
}
function booking_checkin_reminder_message($booking, $phase = 'pre') {
    $site = preg_replace('/[\r\n]+/', ' ', site_info('name'));
    $name = preg_replace('/[\r\n]+/', ' ', (string)($booking['guest_name'] ?? ''));
    $room = preg_replace('/[\r\n]+/', ' ', (string)($booking['room_name'] ?? 'your room'));
    $time = policy_check_in();
    $paid = round((float)($booking['amount_paid'] ?? 0), 2);
    $total = round((float)($booking['total_amount'] ?? 0), 2);
    $balance = max(0, round($total - $paid, 2));
    $ref = booking_ref($booking['id'] ?? 0);
    if ($phase === 'due') {
        $subject = "It's check-in time — " . $ref . ' — ' . $site;
        $lead = [
            'Hello ' . $name . ',',
            '',
            'Check-in is open now! Your stay at ' . $room . ' is ready from ' . $time . ' today.',
        ];
    } else {
        $subject = 'Check-in in 10 minutes — ' . $ref . ' — ' . $site;
        $lead = [
            'Hello ' . $name . ',',
            '',
            'Your check-in at ' . $room . ' starts at ' . $time . ' today — that is in about 10 minutes.',
        ];
    }
    $lines = array_merge($lead, [
        '',
        'Reference: ' . $ref,
        'Room: ' . $room,
        'Check-in from: ' . $time . ' · Check-out by: ' . policy_check_out(),
        'Guests: ' . (int)($booking['num_guests'] ?? 1),
        $balance > 0.004
            ? 'Balance to settle on arrival: ' . peso($balance) . '.'
            : 'Balance: ₱0.00 — fully paid.',
        '',
        $phase === 'due'
            ? 'Please present your booking reference at the front desk. We are ready for you.'
            : 'Please have your booking reference and remaining balance ready when you arrive.',
    ]);
    return ['subject' => $subject, 'body' => implode("\r\n", array_merge($lines, booking_mail_signature()))];
}
// Runs from the scheduled endpoint (checkin-cron.php) and is safe to call often:
// only a Confirmed booking whose check-in is today is considered, and each phase
// is stamped only after the mail transport accepted at least one message.
function checkin_notifications_run($conn, $now = null) {
    $out = ['pre' => 0, 'due' => 0, 'admin' => 0, 'ready' => true];
    if (!($conn instanceof mysqli) || $conn->connect_error) return $out;
    if (!checkin_notify_columns_ready($conn)) { $out['ready'] = false; return $out; }
    $now = $now === null ? time() : (int)$now;
    $today = date('Y-m-d', $now);
    $guestOn = setting_bool('alert_guest_checkin', true);
    $adminOn = setting_bool('alert_checkin', true);
    $rs = $conn->query("SELECT b.*, r.room_name FROM bookings b JOIN rooms r ON r.id=b.room_id
        WHERE b.check_in='" . $conn->real_escape_string($today) . "'
          AND b.booking_status='Confirmed'
          AND (b.checkin_notify_pre_at IS NULL OR b.checkin_notify_due_at IS NULL)
        ORDER BY b.id");
    $link = site_base_url();
    while ($rs && ($b = $rs->fetch_assoc())) {
        $sch = checkin_notify_schedule($b);
        if (!$sch) continue;
        $ref = booking_ref($b['id']);
        $markPre = function () use ($conn, $b) {
            $up = $conn->prepare("UPDATE bookings SET checkin_notify_pre_at=NOW() WHERE id=? AND checkin_notify_pre_at IS NULL");
            $up->bind_param('i', $b['id']); $up->execute(); $up->close();
        };
        $markDue = function ($skipPre) use ($conn, $b) {
            $sql = $skipPre
                ? "UPDATE bookings SET checkin_notify_pre_at=COALESCE(checkin_notify_pre_at,NOW()), checkin_notify_due_at=NOW() WHERE id=? AND checkin_notify_due_at IS NULL"
                : "UPDATE bookings SET checkin_notify_due_at=NOW() WHERE id=? AND checkin_notify_due_at IS NULL";
            $up = $conn->prepare($sql);
            $up->bind_param('i', $b['id']); $up->execute(); $up->close();
        };
        // T-10: only while we are actually inside the 10-minute window. A task
        // that runs late skips straight to the check-in-time alert below.
        if ($now >= $sch['pre_at'] && $now < $sch['at'] && empty($b['checkin_notify_pre_at'])) {
            $m = booking_checkin_reminder_message($b, 'pre');
            $guestOk = $guestOn && guest_mail_to($b['email'] ?? '', $m['subject'], $m['body']);
            $adminOk = 0;
            if ($adminOn) {
                $body = implode("\r\n", [
                    $b['guest_name'] . ' checks in at ' . $b['room_name'] . ' in about 10 minutes (' . policy_check_in() . ').',
                    '',
                    'Reference: ' . $ref,
                    'Guests: ' . (int)$b['num_guests'],
                    'Phone: ' . ($b['phone'] ?: '—'),
                    'Payment: ' . $b['payment_status'] . ' · ' . $b['booking_status'],
                    '',
                    'The guest was also notified' . ($guestOk ? '.' : ' (guest email not sent or disabled).'),
                    $link !== '' ? 'Open the booking desk: ' . $link . '/admin/bookings.php' : '',
                    '',
                    site_info('name'),
                ]);
                $adminOk = alert_mail($conn, 'Check-in in 10 minutes: ' . $ref . ' — ' . $b['guest_name'], $body);
            }
            if ($guestOk || $adminOk > 0) { $markPre(); $out['pre']++; $out['admin'] += $adminOk; }
        }
        // T: when check-in opens.
        if ($now >= $sch['at'] && empty($b['checkin_notify_due_at'])) {
            $m = booking_checkin_reminder_message($b, 'due');
            $guestOk = $guestOn && guest_mail_to($b['email'] ?? '', $m['subject'], $m['body']);
            $adminOk = 0;
            if ($adminOn) {
                $body = implode("\r\n", [
                    $b['guest_name'] . ' can check in now at ' . $b['room_name'] . ' (check-in opens ' . policy_check_in() . ').',
                    '',
                    'Reference: ' . $ref,
                    'Guests: ' . (int)$b['num_guests'],
                    'Phone: ' . ($b['phone'] ?: '—'),
                    'Payment: ' . $b['payment_status'] . ' · ' . $b['booking_status'],
                    '',
                    'The guest was also notified' . ($guestOk ? '.' : ' (guest email not sent or disabled).'),
                    $link !== '' ? 'Open the booking desk: ' . $link . '/admin/bookings.php' : '',
                    '',
                    site_info('name'),
                ]);
                $adminOk = alert_mail($conn, 'Check-in time now: ' . $ref . ' — ' . $b['guest_name'], $body);
            }
            if ($guestOk || $adminOk > 0) { $markDue(true); $out['due']++; $out['admin'] += $adminOk; }
        }
    }
    return $out;
}
// Clean, JSON-ready item describing one booking's check-in notifications. Used by
// the admin/guest in-app bubbles, the scheduled endpoint's feed and any future
// companion app (timestamps are unix seconds; ISO strings are also included).
function checkin_notify_item($booking) {
    $sch = checkin_notify_schedule($booking);
    if (!$sch) return null;
    $id = (int)($booking['id'] ?? 0);
    $ref = booking_ref($id);
    $guest = (string)($booking['guest_name'] ?? '');
    $room = (string)($booking['room_name'] ?? 'your room');
    $time = policy_check_in();
    $preSent = !empty($booking['checkin_notify_pre_at'] ?? null);
    $dueSent = !empty($booking['checkin_notify_due_at'] ?? null);
    $tz = date_default_timezone_get();
    return [
        'key' => 'bk' . $id,
        'booking_id' => $id,
        'ref' => $ref,
        'guest' => $guest,
        'room' => $room,
        'guests' => (int)($booking['num_guests'] ?? 1),
        'check_in' => (string)($booking['check_in'] ?? ''),
        'check_in_time' => $time,
        'check_out' => (string)($booking['check_out'] ?? ''),
        'pre_at' => $sch['pre_at'],
        'due_at' => $sch['at'],
        'pre_at_iso' => date('c', $sch['pre_at']),
        'due_at_iso' => date('c', $sch['at']),
        'timezone' => $tz,
        'pre_sent' => $preSent,
        'due_sent' => $dueSent,
        'title_pre' => 'Check-in in 10 minutes',
        'body_pre' => $guest . ' · ' . $room . ' — check-in starts at ' . $time . '.',
        'title_due' => 'Check-in time now',
        'body_due' => $guest . ' · ' . $room . ' is ready to check in now.',
    ];
}
// Confirmed bookings checking in today (or one booking when $onlyId > 0).
function checkin_notifications_feed($conn, $now = null, $onlyId = 0) {
    $out = [];
    if (!($conn instanceof mysqli) || $conn->connect_error) return $out;
    $now = $now === null ? time() : (int)$now;
    $today = date('Y-m-d', $now);
    $onlyId = (int)$onlyId;
    $sql = "SELECT b.id,b.guest_name,b.email,b.phone,b.num_guests,b.check_in,b.check_out,
                   b.booking_status,b.payment_status,b.amount_paid,b.total_amount,
                   b.checkin_notify_pre_at,b.checkin_notify_due_at,r.room_name
            FROM bookings b JOIN rooms r ON r.id=b.room_id
            WHERE b.booking_status='Confirmed'";
    if ($onlyId > 0) {
        $sql .= " AND b.id=" . $onlyId;
    } else {
        $sql .= " AND b.check_in='" . $conn->real_escape_string($today) . "'";
    }
    $sql .= " ORDER BY b.id";
    try { $rs = $conn->query($sql); } catch (Throwable $e) { return $out; }
    while ($rs && ($b = $rs->fetch_assoc())) {
        $item = checkin_notify_item($b);
        if ($item) $out[] = $item;
    }
    return $out;
}
// One run of the scheduled endpoint's work. $dryRun skips all writes/mail.
function checkin_cron_run($conn, $dryRun = false) {
    $out = [
        'expired' => 0,
        'reminders' => 0,
        'notifications' => ['pre' => 0, 'due' => 0, 'admin' => 0, 'ready' => true],
        'feed' => [],
    ];
    if (!($conn instanceof mysqli) || $conn->connect_error) return $out;
    if ($dryRun) {
        $out['notifications']['ready'] = checkin_notify_columns_ready($conn);
        $out['feed'] = checkin_notifications_feed($conn);
        return $out;
    }
    if (function_exists('money_expire_stale_holds')) $out['expired'] = money_expire_stale_holds($conn);
    $out['reminders'] = alert_checkin_reminders($conn);
    $out['notifications'] = checkin_notifications_run($conn);
    $out['feed'] = checkin_notifications_feed($conn);
    return $out;
}
