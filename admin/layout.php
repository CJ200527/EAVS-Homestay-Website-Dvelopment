<?php
// Shared admin shell: categorized sidebar (logout bottom), header (bell + user), toasts, cascade.
// $theme: '' (default) = current skin; 'ocean' = Deep Ocean Glass pilot (photo + gradient + frosted panels).
function admin_shell_open($title, $active, $glass=false, $navi=false, $theme='') {
  $u = $_SESSION['admin'] ?? 'admin';
  $role = $_SESSION['admin_role'] ?? 'staff';
  $owner = ($role === 'owner');
  // Signed-in profile: display name, photo, motion preference (Settings > My profile).
  $db = $GLOBALS['conn'] ?? ($conn ?? null);
  $me = null; $reduce_motion = false;
  if ($db instanceof mysqli && !$db->connect_error) {
    $mid = (int)($_SESSION['admin_id'] ?? 0);
    if ($mid > 0) {
      $meSt = $db->prepare("SELECT name,photo,reduce_motion,chime FROM admins WHERE id=?");
      $meSt->bind_param('i', $mid); $meSt->execute();
      $me = $meSt->get_result()->fetch_assoc(); $meSt->close();
    }
    if ($me) $reduce_motion = !empty($me['reduce_motion']);
  }
  $display = trim((string)($me['name'] ?? ''));
  if ($display === '') $display = $u;
  $photo = trim((string)($me['photo'] ?? ''));
  $initial = strtoupper(substr($display !== '' ? $display : $u, 0, 1));
  // Notification activity (guarded: layout used only after db include)
  $notif_n = 0; $notif_items = [];
  if ($db instanceof mysqli && !$db->connect_error) {
    $today = date('Y-m-d');
    if (setting_bool('notif_payment', true)) {
      $p = $db->query("SELECT id,guest_name,room_id,check_in,check_out,payment_verified_at FROM bookings WHERE booking_status='Confirmed' ORDER BY created_at DESC LIMIT 5");
      if ($p) while ($r = $p->fetch_assoc()) { $need = empty($r['payment_verified_at']); $notif_items[] = ['t'=>($need ? 'Payment to verify' : 'Confirmed booking').' #'.$r['id'].' — '.$r['guest_name'],'s'=>$r['check_in'].' → '.$r['check_out']]; }
    }
    if (setting_bool('notif_arrivals', true)) {
      $in = $db->query("SELECT id,guest_name,check_in FROM bookings WHERE booking_status IN ('Confirmed','CheckedIn') AND check_in='$today' LIMIT 5");
      if ($in) while ($r = $in->fetch_assoc()) {
        $sch = function_exists('checkin_notify_schedule') ? checkin_notify_schedule($r) : null;
        $when = $sch ? date('g:i A', $sch['at']) : '';
        $notif_items[] = ['t'=>'Check-in today — '.$r['guest_name'],'s'=>'Arrival'.($when ? ' · check-in '.$when : '')];
      }
    }
    if (setting_bool('notif_departures', true)) {
      $out = $db->query("SELECT guest_name FROM bookings WHERE booking_status IN ('CheckedIn','Confirmed') AND check_out='$today' LIMIT 5");
      if ($out) while ($r = $out->fetch_assoc()) { $notif_items[] = ['t'=>'Check-out today — '.$r['guest_name'],'s'=>'Departure']; }
    }
    $notif_n = count($notif_items);
  }
  // Check-in time notifications (v0.24.20): clean JSON feed for the app-style bubbles.
  $GLOBALS['eavCheckinFeed'] = ($db instanceof mysqli && !$db->connect_error && function_exists('checkin_notifications_feed'))
    ? checkin_notifications_feed($db) : [];
  // Login briefing (v0.23.5): what changed since the previous sign-in, once per login.
  $GLOBALS['eavChimeOn'] = $me ? ((int)($me['chime'] ?? 1) !== 0) : true;
  $GLOBALS['eavBrief'] = null; $GLOBALS['eavBriefChime'] = false;
  if ($db instanceof mysqli && !$db->connect_error && !empty($_SESSION['just_logged_in'])) {
    unset($_SESSION['just_logged_in']);
    $GLOBALS['eavBriefChime'] = true;
    $prevRaw = trim((string)($_SESSION['prev_login'] ?? ''));
    $prevTs = $prevRaw !== '' ? strtotime($prevRaw) : false;
    $sinceSql = $prevTs ? date('Y-m-d H:i:s', $prevTs) : date('Y-m-d H:i:s', strtotime('-1 day'));
    $sinceEsc = $db->real_escape_string($sinceSql);
    $cnt = function ($sql) use ($db) { $r = $db->query($sql); $row = $r ? $r->fetch_row() : [0]; return (int)($row[0] ?? 0); };
    $rows = [];
    $nNew = $cnt("SELECT COUNT(*) FROM bookings WHERE created_at > '$sinceEsc'");
    if ($nNew > 0) $rows[] = ['n' => $nNew, 'l' => 'New bookings', 's' => 'Created since your last visit', 'h' => 'bookings.php'];
    $nPay = $cnt("SELECT COUNT(*) FROM bookings WHERE booking_status='Confirmed' AND payment_verified_at IS NULL");
    if ($nPay > 0) $rows[] = ['n' => $nPay, 'l' => 'Payments to verify', 's' => 'Money waiting for your check', 'h' => 'bookings.php?filter=verify'];
    $nArr = $cnt("SELECT COUNT(*) FROM bookings WHERE booking_status IN ('Confirmed','CheckedIn') AND check_in=CURDATE()");
    if ($nArr > 0) $rows[] = ['n' => $nArr, 'l' => 'Arrivals today', 's' => 'Guests checking in today', 'h' => 'bookings.php?filter=Confirmed'];
    if ($owner) {
      $nUsr = $cnt("SELECT COUNT(*) FROM admins WHERE active=0 AND pending=1");
      if ($nUsr > 0) $rows[] = ['n' => $nUsr, 'l' => 'Accounts to approve', 's' => 'Waiting for owner approval', 'h' => 'users.php?factive=pending'];
    }
    $nRoom = $cnt("SELECT COUNT(*) FROM rooms WHERE status='pending'");
    if ($nRoom > 0) $rows[] = ['n' => $nRoom, 'l' => 'Rooms to activate', 's' => 'New units not yet live', 'h' => 'rooms.php?fstatus=pending'];
    $GLOBALS['eavBrief'] = [
      'name' => $display,
      'since' => $prevTs ? fmt_dt($sinceSql) : '',
      'rows' => $rows,
    ];
  }
?>
<!DOCTYPE html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,user-scalable=no">
<title><?php echo htmlspecialchars($title); ?> - EAV's Admin</title>
<link rel="icon" href="../assets/images/logo.jpg">
<link href="../assets/vendor/bootstrap.min.css?v=20251017" rel="stylesheet">
<link href="../assets/css/admin.css?v=20261214a" rel="stylesheet">
<link href="../assets/css/uploads.css?v=20261208c" rel="stylesheet">
<link href="../assets/css/reports.css?v=20261121" rel="stylesheet">
</head><body<?php $bc=trim(($navi?'navi':($glass?'glass-dash':'')).($theme?' theme-'.$theme:'').($reduce_motion?' reduce-motion':'')); echo $bc?' class="'.$bc.'"':''; ?>>
<?php if($glass && !$navi): ?><div class="glass-bg"></div><?php endif; ?>
<?php if($navi): ?><div class="<?php echo $theme?'theme-bg':'navi-bg'; ?>"></div><?php endif; ?>
<svg xmlns="http://www.w3.org/2000/svg" style="display:none">
<symbol id="i-dash" viewBox="0 0 24 24"><path fill="currentColor" d="M3 13h8V3H3v10zm0 8h8v-6H3v6zm10 0h8V11h-8v10zm0-18v6h8V3h-8z"/></symbol>
<symbol id="i-book" viewBox="0 0 24 24"><path fill="currentColor" d="M19 4h-1V2h-2v2H8V2H6v2H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2zm0 16H5V10h14v10zM9 14H7v-2h2v2zm4 0h-2v-2h2v2zm4 0h-2v-2h2v2z"/></symbol>
<symbol id="i-report" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3v18h18"/><path d="M7 15v3M12 9v9M17 5v13"/></symbol>
<symbol id="i-bed" viewBox="0 0 24 24"><path fill="currentColor" d="M7 13a2 2 0 0 0-2 2v4h2v-2h14v2h2v-6c0-1.1-.9-2-2-2H7zm0-6a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v4H5V7z"/></symbol>
<symbol id="i-users" viewBox="0 0 24 24"><path fill="currentColor" d="M16 11a3 3 0 1 0-3-3 3 3 0 0 0 3 3zm-8 0a3 3 0 1 0-3-3 3 3 0 0 0 3 3zm0 2c-2.33 0-7 1.17-7 3.5V19h14v-2.5c0-2.33-4.67-3.5-7-3.5zm8 0c-.29 0-.62.02-.97.05A4.22 4.22 0 0 1 17 16.5V19h6v-2.5c0-2.33-4.67-3.5-7-3.5z"/></symbol>
<symbol id="i-out" viewBox="0 0 24 24"><path fill="currentColor" d="M17 7l-1.41 1.41L18.17 11H8v2h10.17l-2.58 2.58L17 17l5-5zM4 5h8V3H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h8v-2H4V5z"/></symbol>
<symbol id="i-site" viewBox="0 0 24 24"><path fill="currentColor" d="M12 4a8 8 0 1 0 8 8 8 8 0 0 0-8-8zm7 6h-3a15.6 15.6 0 0 0-1-4 6 6 0 0 1 4 4zM12 6a14.5 14.5 0 0 1 1.9 4h-3.8A14.5 14.5 0 0 1 12 6zM4.3 14H5a7 7 0 0 1 0-4H4.3a6 6 0 0 0 0 4zM5 16H4.3a6 6 0 0 0 4 3.3A15.6 15.6 0 0 1 7 16zm3 0a15.6 15.6 0 0 0 1 4 6 6 0 0 1-4-4zm9.7 0h.3a6 6 0 0 0 0-4h-.3a15.6 15.6 0 0 1 1 4 6 6 0 0 1-4 3.3A15.6 15.6 0 0 0 17 16zm0 0"/></symbol>
<symbol id="i-bell" viewBox="0 0 24 24"><path fill="currentColor" d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9M13.7 21a2 2 0 0 1-3.4 0"/></symbol>
<symbol id="i-filter" viewBox="0 0 24 24"><path fill="currentColor" d="M10 18h4v-2h-4v2zM3 6v2h18V6H3zm3 7h12v-2H6v2z"/></symbol>
<symbol id="i-refresh" viewBox="0 0 24 24"><path fill="currentColor" d="M17.65 6.35A8 8 0 1 0 19.73 14h-2.08a6 6 0 1 1-1.41-6.24L13 11h7V4l-2.35 2.35z"/></symbol>
<symbol id="i-check" viewBox="0 0 24 24"><path fill="currentColor" d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/></symbol>
<symbol id="i-x" viewBox="0 0 24 24"><path fill="currentColor" d="M19 6.41L17.59 5 12 10.59 6.41 5 5 6.41 10.59 12 5 17.59 6.41 19 12 13.41 17.59 19 19 17.59 13.41 12z"/></symbol>
<symbol id="i-plus" viewBox="0 0 24 24"><path fill="currentColor" d="M19 13h-6v6h-2v-6H5v-2h6V5h2v6h6v2z"/></symbol>
<symbol id="i-search" viewBox="0 0 24 24"><path fill="currentColor" d="M15.5 14h-.79l-.28-.27a6.5 6.5 0 1 0-.7.7l.27.28v.79l5 4.99L20.49 19l-4.99-5zm-6 0A4.5 4.5 0 1 1 14 9.5 4.5 4.5 0 0 1 9.5 14z"/></symbol>
<symbol id="a-view" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></symbol>
<symbol id="a-receipt" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2h12a1 1 0 0 1 1 1v19l-3.5-2-3.5 2-3.5-2L5 22V3a1 1 0 0 1 1-1z"/><path d="M9 7h6M9 11h6M9 15h4"/></symbol>
<symbol id="a-edit" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></symbol>
<symbol id="a-up" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 10v12"/><path d="M15 5.88 14 10h5.83a2 2 0 0 1 1.92 2.56l-2.33 8A2 2 0 0 1 17.5 22h-9.65a2 2 0 0 1-2-2v-8a2 2 0 0 1 2-2h2.76a2 2 0 0 0 1.79-1.11L12 2a3.13 3.13 0 0 1 3 3.88z"/></symbol>
<symbol id="a-down" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 14V2"/><path d="M9 18.22 10 14H4.17a2 2 0 0 1-1.92-2.56l2.33-8A2 2 0 0 1 6.5 2h9.65a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2h-2.76a2 2 0 0 0-1.79 1.11L12 22a3.13 3.13 0 0 1-3-3.78z"/></symbol>
<symbol id="a-trash" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></symbol>
<symbol id="a-check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></symbol>
<symbol id="a-power" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M18.36 6.64a9 9 0 1 1-12.73 0"/><path d="M12 2v10"/></symbol>
<symbol id="a-in" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><path d="M10 17l5-5-5-5"/><path d="M15 12H3"/></symbol>
<symbol id="a-out2" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/></symbol>
<symbol id="a-flag" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"/><path d="M4 22v-7"/></symbol>
<symbol id="a-cancel-booking" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4M17 3v4M3 10h18M9 13l6 5M15 13l-6 5"/></symbol>
<symbol id="a-undo" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7v6h6"/><path d="M21 17a9 9 0 0 0-15-6.7L3 13"/></symbol>
<symbol id="a-external" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><path d="M15 3h6v6"/><path d="M10 14 21 3"/></symbol>
<symbol id="a-hide" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/><path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/><path d="M14.12 14.12a3 3 0 1 1-4.24-4.24"/><path d="M1 1l22 22"/></symbol>
<symbol id="a-eye" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></symbol>
<symbol id="a-lock" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></symbol>
<symbol id="k-inbox" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5.45 5.11L2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/></symbol>
<symbol id="k-key" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="8" cy="15" r="4"/><path d="M10.85 12.15L19 4"/><path d="M15 5l3 3"/></symbol>
<symbol id="k-peso" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 4h9a4 4 0 0 1 0 8H6z"/><path d="M6 4v16"/><path d="M6 12h8"/><path d="M15 9v11"/></symbol>
<symbol id="k-bed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 18v-8a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v8"/><path d="M3 18h18"/><path d="M3 18v2M21 18v2"/><path d="M7 8V6a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v4"/></symbol>
<symbol id="a-gear" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></symbol>
<symbol id="a-user" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21a8 8 0 0 0-16 0"/><circle cx="12" cy="7" r="4"/></symbol>
<symbol id="a-home" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M9.5 21v-6h5v6"/></symbol>
<symbol id="a-cal" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4.5" width="18" height="17" rx="2"/><path d="M16 2.5v4M8 2.5v4M3 9.5h18"/></symbol>
<symbol id="a-shield" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></symbol>
<symbol id="a-sliders" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 21v-7M4 10V3M12 21v-9M12 8V3M20 21v-5M20 12V3"/><path d="M1 14h6M9 8h6M17 16h6"/></symbol>
<symbol id="a-server" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="3" width="20" height="7" rx="2"/><rect x="2" y="14" width="20" height="7" rx="2"/><path d="M6 6.5h.01M6 17.5h.01"/></symbol>
<symbol id="a-camera" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></symbol>
<symbol id="i-menu" viewBox="0 0 24 24"><path fill="currentColor" d="M3 6h18v2H3zM3 11h18v2H3zM3 16h18v2H3z"/></symbol>
</svg>
<aside class="ad-side" id="adSide">
  <a class="ad-brand serif" href="dashboard.php"><img src="../assets/images/logo.jpg" alt="EAV's logo" class="brand-logo"> EAV's</a>
  <nav class="ad-nav">
    <span class="ad-sec">Main</span>
    <a href="dashboard.php" class="side-link <?php echo $active==='dash'?'on':''; ?>"><svg class="nav-ic"><use href="#i-dash"/></svg> Dashboard</a>
    <a href="bookings.php" class="side-link <?php echo $active==='book'?'on':''; ?>"><svg class="nav-ic"><use href="#i-book"/></svg> Booking</a>
    <span class="ad-sec">Manage</span>
    <a href="rooms.php" class="side-link <?php echo $active==='rooms'?'on':''; ?>"><svg class="nav-ic"><use href="#i-bed"/></svg> Rooms</a>
    <a href="reports.php" class="side-link <?php echo $active==='reports'?'on':''; ?>"><svg class="nav-ic"><use href="#i-report"/></svg> Reports</a>
    <?php if($owner): ?><a href="users.php" class="side-link <?php echo $active==='users'?'on':''; ?>"><svg class="nav-ic"><use href="#i-users"/></svg> Users</a><?php endif; ?>
  </nav>
  <nav class="ad-bottom">
    <a href="settings.php" class="side-link <?php echo $active==='settings'?'on':''; ?>"><svg class="nav-ic"><use href="#a-gear"/></svg> Settings</a>
    <a href="../index.php" class="side-link"><svg class="nav-ic"><use href="#i-site"/></svg> View Site</a>
    <a href="logout.php" class="side-link out"><svg class="nav-ic"><use href="#i-out"/></svg> Logout</a>
  </nav>
</aside>
<div class="ad-nav-backdrop" id="adNavBackdrop"></div>
<div class="ad-main">
<?php
// Single unified header: glass strip with title + actions + bell + user (replaces old ad-head bar).
function admin_strip($title, $subtitle, $actions='') {
  global $strip_u, $strip_role, $strip_initial, $strip_notif_n, $strip_notif_items, $strip_display, $strip_photo;
?>
<div class="head-strip glass">
  <button type="button" class="ad-burger" id="adBurger" aria-label="Open menu" aria-controls="adSide" aria-expanded="false"><svg class="nav-ic"><use href="#i-menu"/></svg></button>
  <div class="strip-title"><span class="strip-eyebrow">EAV's Homestay</span><h2 class="serif mb-0"><?php echo htmlspecialchars($title); ?></h2><small class="text-muted"><?php echo htmlspecialchars($subtitle); ?></small></div>
  <div class="ad-tools">
    <?php echo $actions; ?>
    <div class="notif-wrap">
      <button type="button" class="notif-bell" aria-label="Notifications" aria-expanded="false">
        <svg class="nav-ic"><use href="#i-bell"/></svg>
        <?php if($strip_notif_n>0): ?><span class="notif-dot"><?php echo $strip_notif_n>9?'9+':$strip_notif_n; ?></span><?php endif; ?>
      </button>
      <div class="notif-panel">
        <b>Activity</b>
        <?php if(!$strip_notif_items): ?><p class="text-muted small mb-0">All clear — no pending or today's movements.</p><?php endif; ?>
        <?php foreach(array_slice($strip_notif_items,0,8) as $n): ?>
        <a href="bookings.php" class="notif-item"><span><?php echo htmlspecialchars($n['t']); ?></span><small><?php echo htmlspecialchars($n['s']); ?></small></a>
        <?php endforeach; ?>
      </div>
    </div>
    <a class="ad-user" href="settings.php?tab=profile" aria-label="Open my profile" title="My profile">
      <?php if($strip_photo): ?><img class="avatar avatar-img" src="../<?php echo esc($strip_photo); ?>" alt=""><?php else: ?><span class="avatar"><?php echo htmlspecialchars($strip_initial); ?></span><?php endif; ?>
      <span>Welcome, <b><?php echo htmlspecialchars($strip_display); ?></b><br><small class="badge bg-info"><?php echo htmlspecialchars($strip_role==='owner'?'Owner':($strip_role==='admin'?'Admin':'Staff')); ?></small></span>
    </a>
  </div>
</div>
<?php }
$GLOBALS['strip_u']=$u; $GLOBALS['strip_role']=$role; $GLOBALS['strip_initial']=$initial;
$GLOBALS['strip_display']=$display; $GLOBALS['strip_photo']=$photo;
$GLOBALS['strip_notif_n']=$notif_n; $GLOBALS['strip_notif_items']=$notif_items;
?>
<div class="ad-body dashboard-container">
<div class="toast-container" id="toast-container"><?php echo flash_html(); ?></div>
<?php }
function admin_shell_close() { ?>
</div></div>
<script src="../assets/vendor/bootstrap.bundle.min.js?v=20251017"></script>
<script src="../assets/js/admin.js?v=20261214a"></script>
<script src="../assets/js/uploads.js?v=20261208c"></script>
<script src="../assets/js/chime.js?v=20261214a"></script>
<?php $ckFeed = $GLOBALS['eavCheckinFeed'] ?? []; ?>
<script>window.EAV_CHECKIN = <?php echo json_encode(['role' => 'admin', 'chime' => !empty($GLOBALS['eavChimeOn']), 'items' => $ckFeed], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;</script>
<script src="../assets/js/checkin-notify.js?v=20261214a"></script>
<!-- Two-step guard: form[data-guard="1|2"] -> confirm -> (own password) -> submit. JS in admin.js. -->
<div class="modal fade" id="guard1" tabindex="-1" aria-labelledby="guard1Title" aria-describedby="guard1Msg" aria-hidden="true"><div class="modal-dialog modal-dialog-centered modal-dialog-scrollable eavm eavm-sm confirmation-dialog"><div class="modal-content">
<div class="modal-header eavm-head"><span class="eavm-head__ic" aria-hidden="true"><svg class="nav-ic"><use href="#a-check"/></svg></span><div class="eavm-head__text"><span class="eavm-eyebrow">Review action</span><h5 class="modal-title serif" id="guard1Title">Please confirm</h5></div><button class="btn-close" data-bs-dismiss="modal" type="button" aria-label="Close confirmation"></button></div>
<div class="modal-body eavm-body"><p id="guard1Msg" class="mb-3"></p><button class="booking-choice confirmation-card" id="guardContinue" type="button" aria-labelledby="guardContinueLabel" aria-describedby="guardContinueHint"><svg class="nav-ic" aria-hidden="true"><use id="guardActionIcon" href="#a-check"/></svg><span><span class="fw-bold d-block" id="guardContinueLabel">Continue</span><small id="guardContinueHint">Proceed with this action.</small></span></button></div>
<div class="modal-footer eavm-foot"><button class="btn btn-secondary ms-auto" data-bs-dismiss="modal" type="button">Cancel</button></div>
</div></div></div>
<div class="modal fade" id="guard2" tabindex="-1" aria-labelledby="guard2Title" aria-describedby="guard2Context" aria-hidden="true"><div class="modal-dialog modal-dialog-centered modal-dialog-scrollable eavm eavm-sm confirmation-dialog"><div class="modal-content">
<form id="guardPassForm" autocomplete="off">
<div class="modal-header eavm-head"><span class="eavm-head__ic" aria-hidden="true"><svg class="nav-ic"><use href="#a-lock"/></svg></span><div class="eavm-head__text"><span class="eavm-eyebrow">Security check</span><h5 class="modal-title serif" id="guard2Title">Confirm with your password</h5></div><button class="btn-close" data-bs-dismiss="modal" type="button" aria-label="Close password confirmation"></button></div>
<div class="modal-body eavm-body">
<p class="eavm-note confirmation-context mb-3" id="guard2Context">You are about to: <b id="guard2Target"></b></p>
<p class="text-muted small" id="guardPassHint">Enter the password of the account you are signed in with. Nothing changes if it is wrong.</p>
<div class="eavm-field"><label class="form-label" for="guardPass">Your admin password</label><div class="input-group"><input type="password" class="form-control" id="guardPass" placeholder="Your admin password" autocomplete="current-password" aria-describedby="guardPassHint"><button class="btn btn-outline-secondary" type="button" data-toggle-pass="guardPass" aria-label="Show password"><svg class="nav-ic" aria-hidden="true"><use href="#a-eye"/></svg></button></div></div>
<button class="booking-choice confirmation-card mt-3" type="submit"><svg class="nav-ic" aria-hidden="true"><use href="#a-lock"/></svg><span><b>Confirm action</b><small>Verify your password and apply the action above.</small></span></button></div>
<div class="modal-footer eavm-foot"><button class="btn btn-secondary ms-auto" data-bs-dismiss="modal" type="button">Cancel</button></div>
</form>
</div></div></div>
<?php $brief = $GLOBALS['eavBrief'] ?? null; if ($brief): ?>
<!-- Login briefing (v0.23.5): what changed since the previous sign-in, shown once per login. -->
<div class="modal fade" id="loginBrief" tabindex="-1" aria-labelledby="loginBriefTitle" aria-hidden="true">
<div class="modal-dialog modal-dialog-centered"><div class="modal-content brief-card">
<div class="modal-header brief-head">
  <div class="brief-crest"><svg class="nav-ic"><use href="#i-bell"/></svg></div>
  <div class="brief-titles">
    <span class="brief-eyebrow">Welcome back</span>
    <h5 class="modal-title serif" id="loginBriefTitle"><?php echo htmlspecialchars($brief['name']); ?></h5>
    <?php if($brief['since']!==''): ?><small class="text-muted">Since your last visit <?php echo htmlspecialchars($brief['since']); ?></small>
    <?php else: ?><small class="text-muted">Here is what is waiting for you today</small><?php endif; ?>
  </div>
  <button class="btn-close" data-bs-dismiss="modal" type="button" aria-label="Close"></button>
</div>
<div class="modal-body brief-body">
<?php if(!$brief['rows']): ?>
  <p class="brief-clear">All clear &mdash; nothing new needs your attention right now.</p>
<?php else: ?>
  <div class="brief-list">
  <?php foreach($brief['rows'] as $b): ?>
    <a class="brief-row" href="<?php echo esc($b['h']); ?>"><span class="brief-n"><?php echo (int)$b['n']; ?></span><span class="brief-l"><?php echo htmlspecialchars($b['l']); ?><small><?php echo htmlspecialchars($b['s']); ?></small></span><span class="brief-go" aria-hidden="true">&rsaquo;</span></a>
  <?php endforeach; ?>
  </div>
<?php endif; ?>
</div>
<div class="modal-footer brief-foot">
  <button class="btn btn-sm brief-sound" id="briefSound" type="button" hidden>Tap to play the welcome sound</button>
  <button class="btn btn-ocean" data-bs-dismiss="modal" type="button" style="background:#0A4A7A;color:#fff">Let's go</button>
</div>
</div></div></div>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var el = document.getElementById('loginBrief');
  if (!el || !window.bootstrap) return;
  new bootstrap.Modal(el).show();
  var retry = document.getElementById('briefSound');
  var played = false;
  function play() {
    if (played || !window.EAVChime) { if (!window.EAVChime && retry) retry.hidden = false; return; }
    played = true;
    if (retry) retry.hidden = true;
    // chime.js calls back when the browser keeps audio blocked; allow the tap again.
    window.EAVChime(function () { played = false; if (retry) retry.hidden = false; });
  }
  // Phones block autoplay until the screen is touched: try now, and the first tap anywhere retries.
  <?php if(!empty($GLOBALS['eavBriefChime']) && !empty($GLOBALS['eavChimeOn'])): ?>
  document.addEventListener('pointerdown', play);
  if (retry) retry.addEventListener('click', play);
  play();
  <?php endif; ?>
});
</script>
<?php endif; ?>
<!-- In-page photo viewer: links with data-img-pop open here instead of a new tab. Mobile/tablet friendly. -->
<div class="imgpop" id="eavImgPop" role="dialog" aria-modal="true" aria-label="Photo viewer" aria-hidden="true">
  <button type="button" class="imgpop-x" data-imgpop-close aria-label="Close photo viewer">&times;</button>
  <figure class="imgpop-fig"><img id="eavImgPopImg" alt=""><figcaption id="eavImgPopCap"></figcaption></figure>
</div>
</body></html>
<?php }
