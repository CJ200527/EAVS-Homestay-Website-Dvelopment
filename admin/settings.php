<?php
require_once 'auth.php';
require_once '../config/db.php';
require_once '../config/helpers.php';
require_once '../config/image.php';
require_once 'layout.php';

$owner = is_owner();
$mid = (int)($_SESSION['admin_id'] ?? 0);
$st = $conn->prepare("SELECT * FROM admins WHERE id=?");
$st->bind_param('i', $mid); $st->execute();
$me = $st->get_result()->fetch_assoc(); $st->close();
if (!$me) { header('Location: login.php'); exit; }

$tabs = [
  'profile' => ['My profile', 'Photo, name, password', 'a-user'],
  'homestay' => ['Homestay', 'Public name and contact', 'a-home'],
  'booking' => ['Booking rules', 'Times, fee and hold', 'a-cal'],
  'alerts' => ['Alerts & access', 'Bell and sign-in safety', 'a-shield'],
  'preferences' => ['Preferences', 'Motion, sound and start page', 'a-sliders'],
  'system' => ['System health', 'Versions and storage', 'a-server'],
];
$ownerOnly = ['homestay', 'booking', 'alerts'];
$tab = (string)($_GET['tab'] ?? 'profile');
if (!isset($tabs[$tab]) || (in_array($tab, $ownerOnly, true) && !$owner)) $tab = 'profile';

$errs = [];
$okMsg = '';

/* ---------------- POST: my profile details + photo ---------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['save'] ?? '') === 'profile') {
  $first = trim((string)($_POST['first_name'] ?? ''));
  $mi = trim((string)($_POST['mi'] ?? ''));
  $last = trim((string)($_POST['last_name'] ?? ''));
  $email = trim((string)($_POST['email'] ?? ''));
  $username = trim((string)($_POST['username'] ?? ''));
  $phone = ph_phone($_POST['phone'] ?? '');
  if ($first === '') $errs[] = 'First name is required.';
  elseif (mb_strlen($first) > 80) $errs[] = 'First name is too long (80 characters max).';
  if (mb_strlen($mi) > 10) $errs[] = 'M.I. must be 10 characters or fewer.';
  if ($last === '') $errs[] = 'Last name is required.';
  elseif (mb_strlen($last) > 80) $errs[] = 'Last name is too long (80 characters max).';
  if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errs[] = 'Enter a valid email address.';
  elseif (mb_strlen($email) > 120) $errs[] = 'Email is too long (120 characters max).';
  if (!preg_match('/^[A-Za-z0-9._-]{3,80}$/', $username)) $errs[] = 'Username must be 3–80 letters, numbers, dot, dash or underscore.';
  if ($phone === null) $errs[] = 'Enter a Philippine mobile number (e.g. 0917 123 4567).';
  if (!$errs) {
    $chk = $conn->prepare("SELECT id FROM admins WHERE username=? AND id<>?");
    $chk->bind_param('si', $username, $mid); $chk->execute();
    if ($chk->get_result()->fetch_assoc()) $errs[] = 'That username is already taken.';
    $chk->close();
    $chk = $conn->prepare("SELECT id FROM admins WHERE email=? AND id<>?");
    $chk->bind_param('si', $email, $mid); $chk->execute();
    if ($chk->get_result()->fetch_assoc()) $errs[] = 'That email is already used by another account.';
    $chk->close();
  }
  $photo = $me['photo'] ?: null;
  if (!$errs && !empty($_FILES['photo']['name'])) {
    $upErr = '';
    $newPhoto = image_store($_FILES['photo'], 'assets/images/profiles', 'avatar', $upErr, 600, 85);
    if ($upErr) $errs[] = $upErr;
    elseif ($newPhoto) { if ($photo) image_delete($photo); $photo = $newPhoto; }
  }
  if (!$errs && !empty($_POST['remove_photo']) && empty($_FILES['photo']['name'])) {
    if ($photo) image_delete($photo);
    $photo = null;
  }
  if (!$errs) {
    $name = admin_full_name($first, $mi, $last);
    $up = $conn->prepare("UPDATE admins SET name=?,username=?,phone=?,photo=?,first_name=?,mi=?,last_name=?,email=? WHERE id=?");
    $up->bind_param('ssssssssi', $name, $username, $phone, $photo, $first, $mi, $last, $email, $mid);
    if ($up->execute()) {
      $_SESSION['admin'] = $username;
      flash('Profile updated.');
      header('Location: settings.php?tab=profile'); exit;
    }
    $errs[] = 'Could not save your profile. Please try again.';
  }
}

/* ---------------- POST: password ---------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['save'] ?? '') === 'password') {
  $cur = (string)($_POST['current_password'] ?? '');
  $new = (string)($_POST['new_password'] ?? '');
  $conf = (string)($_POST['confirm_password'] ?? '');
  if (!admin_password_ok($conn, $cur)) $errs[] = 'Your current password is incorrect.';
  elseif (($pwProblem = password_problem($new)) !== '') $errs[] = $pwProblem;
  elseif ($new !== $conf) $errs[] = 'The new passwords do not match.';
  if (!$errs) {
    $h = password_hash($new, PASSWORD_DEFAULT);
    $up = $conn->prepare("UPDATE admins SET password_hash=? WHERE id=?");
    $up->bind_param('si', $h, $mid);
    $up->execute();
    flash('Password changed. Use it next time you sign in.');
    header('Location: settings.php?tab=profile'); exit;
  }
}

/* ---------------- POST: homestay details ---------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['save'] ?? '') === 'homestay') {
  if (!$owner) { flash('Only the owner can change homestay details.', 'error'); header('Location: settings.php?tab=profile'); exit; }
  $hName = trim((string)($_POST['h_name'] ?? ''));
  $hTag = trim((string)($_POST['h_tagline'] ?? ''));
  $hAddr = trim((string)($_POST['h_address'] ?? ''));
  $hPhone = trim((string)($_POST['h_phone'] ?? ''));
  $hEmail = trim((string)($_POST['h_email'] ?? ''));
  $hFb = trim((string)($_POST['h_facebook'] ?? ''));
  if ($hName === '') $errs[] = 'Homestay name is required.';
  if (mb_strlen($hName) > 80) $errs[] = 'Homestay name is too long.';
  if (mb_strlen($hTag) > 240) $errs[] = 'Tagline is too long (240 characters max).';
  if (mb_strlen($hAddr) > 160) $errs[] = 'Address is too long (160 characters max).';
  if ($hEmail !== '' && !filter_var($hEmail, FILTER_VALIDATE_EMAIL)) $errs[] = 'That email address does not look right.';
  if ($hFb !== '' && !preg_match('~^https?://~i', $hFb)) $errs[] = 'Facebook link must start with http:// or https://';
  if (!$errs) {
    setting_save($conn, [
      'homestay_name' => $hName, 'homestay_tagline' => $hTag, 'homestay_address' => $hAddr,
      'homestay_phone' => $hPhone, 'homestay_email' => $hEmail, 'homestay_facebook' => $hFb,
    ]);
    flash('Homestay details saved. The website footer and contact card now show them.');
    header('Location: settings.php?tab=homestay'); exit;
  }
}

/* ---------------- POST: booking rules ---------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['save'] ?? '') === 'booking') {
  if (!$owner) { flash('Only the owner can change booking rules.', 'error'); header('Location: settings.php?tab=profile'); exit; }
  $bIn = trim((string)($_POST['check_in_time'] ?? ''));
  $bOut = trim((string)($_POST['check_out_time'] ?? ''));
  $bFee = (float)($_POST['reservation_fee'] ?? 0);
  $bHold = (int)($_POST['hold_hours'] ?? 0);
  if ($bIn === '' || mb_strlen($bIn) > 20) $errs[] = 'Enter a check-in time (for example 2:00 PM).';
  if ($bOut === '' || mb_strlen($bOut) > 20) $errs[] = 'Enter a check-out time (for example 11:00 AM).';
  if ($bFee < 0 || $bFee > 50000) $errs[] = 'Reservation fee must be between ₱0 and ₱50,000.';
  if ($bHold < 1 || $bHold > 168) $errs[] = 'Hold time must be between 1 and 168 hours.';
  if (!$errs) {
    setting_save($conn, [
      'check_in_time' => $bIn, 'check_out_time' => $bOut,
      'reservation_fee' => (string)round($bFee, 2), 'hold_hours' => (string)$bHold,
    ]);
    flash('Booking rules saved. They apply to new bookings immediately.');
    header('Location: settings.php?tab=booking'); exit;
  }
}

/* ---------------- POST: alerts & access ---------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['save'] ?? '') === 'alerts') {
  if (!$owner) { flash('Only the owner can change alert settings.', 'error'); header('Location: settings.php?tab=profile'); exit; }
  $aMax = (int)($_POST['login_max_attempts'] ?? 5);
  $aLock = (int)($_POST['login_lock_seconds'] ?? 30);
  $aIdle = (int)($_POST['session_idle_minutes'] ?? 0);
  if ($aMax < 3 || $aMax > 10) $errs[] = 'Failed sign-ins allowed must be between 3 and 10.';
  if ($aLock < 10 || $aLock > 600) $errs[] = 'Lockout time must be between 10 and 600 seconds.';
  if ($aIdle < 0 || $aIdle > 240) $errs[] = 'Idle timeout must be between 0 and 240 minutes.';
  if (!$errs) {
    setting_save($conn, [
      'notif_payment' => !empty($_POST['notif_payment']) ? '1' : '0',
      'notif_arrivals' => !empty($_POST['notif_arrivals']) ? '1' : '0',
      'notif_departures' => !empty($_POST['notif_departures']) ? '1' : '0',
      'alert_email' => !empty($_POST['alert_email']) ? '1' : '0',
      'alert_booking' => !empty($_POST['alert_booking']) ? '1' : '0',
      'alert_checkin' => !empty($_POST['alert_checkin']) ? '1' : '0',
      'alert_guest_checkin' => !empty($_POST['alert_guest_checkin']) ? '1' : '0',
      'alert_signin' => !empty($_POST['alert_signin']) ? '1' : '0',
      'login_max_attempts' => (string)$aMax,
      'login_lock_seconds' => (string)$aLock,
      'session_idle_minutes' => (string)$aIdle,
    ]);
    flash('Alert and access settings saved.');
    header('Location: settings.php?tab=alerts'); exit;
  }
}

/* ---------------- POST: scheduled task token (owner only) ---------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['save'] ?? '') === 'cron_token') {
  if (!$owner) { flash('Only the owner can manage the scheduled task.', 'error'); header('Location: settings.php?tab=profile'); exit; }
  $had = trim((string)setting('cron_token', '')) !== '';
  setting_save($conn, ['cron_token' => bin2hex(random_bytes(24))]);
  flash(($had ? 'Scheduled task token regenerated' : 'Scheduled task token generated') . '. Copy the new endpoint URL into Alwaysdata.');
  header('Location: settings.php?tab=system'); exit;
}

/* ---------------- POST: preferences ---------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['save'] ?? '') === 'preferences') {
  $rm = !empty($_POST['reduce_motion']) ? 1 : 0;
  $ch = !empty($_POST['chime']) ? 1 : 0;
  $sp = ($_POST['start_page'] ?? 'dashboard') === 'bookings' ? 'bookings' : 'dashboard';
  $up = $conn->prepare("UPDATE admins SET reduce_motion=?,start_page=?,chime=? WHERE id=?");
  $up->bind_param('isii', $rm, $sp, $ch, $mid);
  $up->execute();
  flash('Preferences saved.');
  header('Location: settings.php?tab=preferences'); exit;
}

/* ---------------- helpers for rendering ---------------- */
function set_bytes($n) {
  $n = (float)$n;
  if ($n >= 1073741824) return number_format($n / 1073741824, 1) . ' GB';
  if ($n >= 1048576) return number_format($n / 1048576, 1) . ' MB';
  if ($n >= 1024) return number_format($n / 1024, 0) . ' KB';
  return (int)$n . ' B';
}
function set_dir_size($dir) {
  if (!is_dir($dir)) return 0;
  $sum = 0;
  try {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) { if ($f->isFile()) $sum += (int)$f->getSize(); }
  } catch (Throwable $e) { return 0; }
  return $sum;
}

// Current values (POST wins when a save failed, so nothing typed is lost)
$isPost = fn($s) => $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['save'] ?? '') === $s;
$pFirst = $isPost('profile') ? trim((string)($_POST['first_name'] ?? '')) : (string)($me['first_name'] ?? '');
$pMi = $isPost('profile') ? trim((string)($_POST['mi'] ?? '')) : (string)($me['mi'] ?? '');
$pLast = $isPost('profile') ? trim((string)($_POST['last_name'] ?? '')) : (string)($me['last_name'] ?? '');
$pEmail = $isPost('profile') ? trim((string)($_POST['email'] ?? '')) : (string)($me['email'] ?? '');
$pName = $isPost('profile') ? admin_full_name($pFirst, $pMi, $pLast) : ($me['name'] ?: $me['username']);
$pUser = $isPost('profile') ? trim((string)($_POST['username'] ?? '')) : $me['username'];
$pPhone = $isPost('profile') ? trim((string)($_POST['phone'] ?? '')) : (string)($me['phone'] ?? '');
$photoPath = $me['photo'] ?: '';

$hName = $isPost('homestay') ? trim((string)($_POST['h_name'] ?? '')) : site_info('name');
$hTag = $isPost('homestay') ? trim((string)($_POST['h_tagline'] ?? '')) : site_info('tagline');
$hAddr = $isPost('homestay') ? trim((string)($_POST['h_address'] ?? '')) : site_info('address');
$hPhone = $isPost('homestay') ? trim((string)($_POST['h_phone'] ?? '')) : site_info('phone');
$hEmail = $isPost('homestay') ? trim((string)($_POST['h_email'] ?? '')) : site_info('email');
$hFb = $isPost('homestay') ? trim((string)($_POST['h_facebook'] ?? '')) : site_info('facebook');

$bIn = $isPost('booking') ? trim((string)($_POST['check_in_time'] ?? '')) : policy_check_in();
$bOut = $isPost('booking') ? trim((string)($_POST['check_out_time'] ?? '')) : policy_check_out();
$bFee = $isPost('booking') ? (float)($_POST['reservation_fee'] ?? 0) : policy_fee();
$bHold = $isPost('booking') ? (int)($_POST['hold_hours'] ?? 0) : policy_hold_hours();

$aMax = $isPost('alerts') ? (int)($_POST['login_max_attempts'] ?? 5) : max(3, min(10, setting_int('login_max_attempts', 5)));
$aLock = $isPost('alerts') ? (int)($_POST['login_lock_seconds'] ?? 30) : max(10, min(600, setting_int('login_lock_seconds', 30)));
$aIdle = $isPost('alerts') ? (int)($_POST['session_idle_minutes'] ?? 10) : max(0, min(240, setting_int('session_idle_minutes', 10)));
$nPay = $isPost('alerts') ? !empty($_POST['notif_payment']) : setting_bool('notif_payment', true);
$nArr = $isPost('alerts') ? !empty($_POST['notif_arrivals']) : setting_bool('notif_arrivals', true);
$nDep = $isPost('alerts') ? !empty($_POST['notif_departures']) : setting_bool('notif_departures', true);
$aMail = $isPost('alerts') ? !empty($_POST['alert_email']) : setting_bool('alert_email', true);
$aBook = $isPost('alerts') ? !empty($_POST['alert_booking']) : setting_bool('alert_booking', true);
$aChk = $isPost('alerts') ? !empty($_POST['alert_checkin']) : setting_bool('alert_checkin', true);
$aGuestChk = $isPost('alerts') ? !empty($_POST['alert_guest_checkin']) : setting_bool('alert_guest_checkin', true);
$aSgn = $isPost('alerts') ? !empty($_POST['alert_signin']) : setting_bool('alert_signin', true);

$meRm = (int)($me['reduce_motion'] ?? 0) === 1;
$meCh = (int)($me['chime'] ?? 1) === 1;
$meSp = ($me['start_page'] ?? 'dashboard') === 'bookings' ? 'bookings' : 'dashboard';

$recent = $conn->query("SELECT username,name,role,active,last_login_at FROM admins ORDER BY (last_login_at IS NULL), last_login_at DESC, username LIMIT 6")->fetch_all(MYSQLI_ASSOC);

admin_shell_open('Settings', 'settings', false, false, 'paper');
admin_strip('Settings', 'Your account, the homestay and how bookings behave', '');
?>
<?php echo toast_script($errs, 'error'); ?>
<div class="set-layout">
  <aside class="set-nav" aria-label="Settings sections">
    <?php foreach ($tabs as $k => $t):
      if (in_array($k, $ownerOnly, true) && !$owner) continue; ?>
    <a class="set-tab <?php echo $tab === $k ? 'on' : ''; ?>" href="settings.php?tab=<?php echo $k; ?>"<?php echo $tab === $k ? ' aria-current="page"' : ''; ?>>
      <svg class="set-tab-ic"><use href="#<?php echo $t[2]; ?>"/></svg>
      <span><b><?php echo esc($t[0]); ?></b><small><?php echo esc($t[1]); ?></small></span>
    </a>
    <?php endforeach; ?>
    <div class="set-nav-foot"><b>Signed in as</b><span><?php echo esc($me['name'] ?: $me['username']); ?></span><small><?php echo esc(role_label($me['role'])); ?> · <?php echo esc(fmt_d($me['created_at'])); ?></small></div>
  </aside>

  <div class="set-panels">
<?php if ($tab === 'profile'): ?>
    <section class="ad-card glass set-card">
      <div class="set-head"><span class="set-ic"><svg><use href="#a-user"/></svg></span>
        <div><h3 class="serif">My profile</h3><p>Your photo, the name everyone sees, and how you sign in.</p></div>
      </div>
      <form method="post" enctype="multipart/form-data" class="set-form">
        <input type="hidden" name="save" value="profile">
        <div class="set-avatar-row">
          <label class="set-avatar-pick" for="photoInput" title="Choose a photo">
          <span class="set-avatar">
            <?php if ($photoPath): ?><img id="avatarPrev" src="../<?php echo esc($photoPath); ?>" alt="Your photo"><?php else: ?><span id="avatarInitial"><?php echo esc(strtoupper(substr($pName !== '' ? $pName : $me['username'], 0, 1))); ?></span><img id="avatarPrev" src="" alt="" hidden><?php endif; ?>
            <span class="set-avatar-badge"><svg><use href="#a-camera"/></svg></span>
          </span>
          <span class="set-avatar-copy">
            <span class="btn btn-outline-ink btn-pill btn-sm">Choose a photo</span>
            <span class="set-help">JPG, PNG or WebP up to 50 MB. It is shrunk automatically. Click the photo or the button to browse.</span>
          </span>
          </label>
          <input id="photoInput" type="file" name="photo" accept="image/jpeg,image/png,image/webp" class="set-file" data-current-image="<?php echo $photoPath ? '../'.esc($photoPath) : ''; ?>" data-remove-current="remove_photo">
        </div>
        <?php if ($photoPath): ?><label class="form-check set-check set-check-remove"><input class="form-check-input" type="checkbox" name="remove_photo" value="1"> Remove my current photo</label><?php endif; ?>
        <div class="set-grid">
          <div><label class="form-label" for="pFirst">First name</label><input id="pFirst" name="first_name" class="form-control" maxlength="80" value="<?php echo esc($pFirst); ?>" required></div>
          <div><label class="form-label" for="pMi">M.I.</label><input id="pMi" name="mi" class="form-control" maxlength="10" value="<?php echo esc($pMi); ?>" placeholder="A."></div>
          <div><label class="form-label" for="pLast">Last name</label><input id="pLast" name="last_name" class="form-control" maxlength="80" value="<?php echo esc($pLast); ?>" required></div>
          <div><label class="form-label" for="pEmail">Email</label><input id="pEmail" type="email" name="email" class="form-control" maxlength="120" value="<?php echo esc($pEmail); ?>" required></div>
          <div><label class="form-label" for="pUser">Username (used to sign in)</label><input id="pUser" name="username" class="form-control" maxlength="80" value="<?php echo esc($pUser); ?>" required></div>
          <div><label class="form-label" for="pPhone">Phone</label><input id="pPhone" name="phone" class="form-control" maxlength="30" value="<?php echo esc($pPhone); ?>" placeholder="0917 123 4567" inputmode="tel" required><small class="set-help">Philippine mobile number.</small></div>
          <div><label class="form-label">Role</label><input class="form-control" value="<?php echo esc(role_label($me['role'])); ?>" disabled></div>
        </div>
        <p class="set-meta">Member since <?php echo esc(fmt_d($me['created_at'])); ?> · Last sign-in <?php echo $me['last_login_at'] ? esc(fmt_dt($me['last_login_at'])) : 'not recorded yet'; ?></p>
        <div class="set-actions"><button class="btn btn-ocean btn-pill btn-arrow"><span>Save profile</span></button></div>
      </form>
    </section>

    <section class="ad-card glass set-card">
      <div class="set-head"><span class="set-ic tone-wood"><svg><use href="#a-shield"/></svg></span>
        <div><h3 class="serif">Password</h3><p>Change the password for this account. You will use it on the next sign-in.</p></div>
      </div>
      <form method="post" class="set-form" autocomplete="off">
        <input type="hidden" name="save" value="password">
        <div class="set-grid set-grid-3">
          <div><label class="form-label" for="curPw">Current password</label><div class="input-group"><input id="curPw" type="password" name="current_password" class="form-control" autocomplete="current-password" required><button class="btn btn-outline-secondary" type="button" data-toggle-pass="curPw" aria-label="Show password"><svg class="nav-ic"><use href="#a-eye"/></svg></button></div></div>
          <div><label class="form-label" for="newPw">New password</label><div class="input-group"><input id="newPw" type="password" name="new_password" class="form-control" autocomplete="new-password" required data-pw-meter="setPwMeter"><button class="btn btn-outline-secondary" type="button" data-toggle-pass="newPw" aria-label="Show password"><svg class="nav-ic"><use href="#a-eye"/></svg></button></div><div class="pw-meter" id="setPwMeter" hidden><span class="pw-bar"><i></i></span><span class="pw-txt"></span></div></div>
          <div><label class="form-label" for="conPw">Repeat new password</label><div class="input-group"><input id="conPw" type="password" name="confirm_password" class="form-control" autocomplete="new-password" required><button class="btn btn-outline-secondary" type="button" data-toggle-pass="conPw" aria-label="Show password"><svg class="nav-ic"><use href="#a-eye"/></svg></button></div></div>
        </div>
        <p class="set-help">Min 8 characters with uppercase, lowercase, a number and a special character. Numbers-only or letters-only passwords are rejected.</p>
        <div class="set-actions"><button class="btn btn-ocean btn-pill btn-arrow"><span>Change password</span></button></div>
      </form>
    </section>

<?php elseif ($tab === 'homestay'): ?>
    <section class="ad-card glass set-card">
      <div class="set-head"><span class="set-ic tone-green"><svg><use href="#a-home"/></svg></span>
        <div><h3 class="serif">Homestay details</h3><p>The name and contact details guests see in the footer, the contact card and their booking pages.</p></div>
      </div>
      <form method="post" class="set-form">
        <input type="hidden" name="save" value="homestay">
        <div class="set-grid">
          <div><label class="form-label" for="hName">Homestay name</label><input id="hName" name="h_name" class="form-control" maxlength="80" value="<?php echo esc($hName); ?>" required></div>
          <div><label class="form-label" for="hPhone">Contact phone</label><input id="hPhone" name="h_phone" class="form-control" maxlength="30" value="<?php echo esc($hPhone); ?>"></div>
          <div class="set-span-2"><label class="form-label" for="hTag">Short description</label><input id="hTag" name="h_tagline" class="form-control" maxlength="240" value="<?php echo esc($hTag); ?>"></div>
          <div class="set-span-2"><label class="form-label" for="hAddr">Address</label><input id="hAddr" name="h_address" class="form-control" maxlength="160" value="<?php echo esc($hAddr); ?>"></div>
          <div><label class="form-label" for="hEmail">Email</label><input id="hEmail" type="email" name="h_email" class="form-control" maxlength="120" value="<?php echo esc($hEmail); ?>"></div>
          <div><label class="form-label" for="hFb">Facebook page <small class="text-muted">(optional)</small></label><input id="hFb" name="h_facebook" class="form-control" maxlength="200" placeholder="https://facebook.com/..." value="<?php echo esc($hFb); ?>"></div>
        </div>
        <div class="set-preview">
          <span class="set-preview-label">Website preview</span>
          <div class="set-preview-card">
            <b class="serif"><?php echo esc($hName !== '' ? $hName : "EAV's Homestay"); ?></b>
            <p><?php echo esc($hTag); ?></p>
            <div><span>📍</span><?php echo esc($hAddr); ?></div>
            <div><span>📞</span><?php echo esc($hPhone); ?></div>
            <?php if ($hEmail !== ''): ?><div><span>✉️</span><?php echo esc($hEmail); ?></div><?php endif; ?>
            <?php if ($hFb !== ''): ?><div><span>🔗</span><?php echo esc($hFb); ?></div><?php endif; ?>
          </div>
        </div>
        <div class="set-actions"><button class="btn btn-ocean btn-pill btn-arrow"><span>Save homestay details</span></button></div>
      </form>
    </section>

<?php elseif ($tab === 'booking'): ?>
    <section class="ad-card glass set-card">
      <div class="set-head"><span class="set-ic"><svg><use href="#a-cal"/></svg></span>
        <div><h3 class="serif">Booking rules</h3><p>These appear on the booking form, the terms and the receipt — and drive how new bookings behave.</p></div>
      </div>
      <form method="post" class="set-form">
        <input type="hidden" name="save" value="booking">
        <div class="set-grid">
          <div><label class="form-label" for="bIn">Check-in from</label><input id="bIn" name="check_in_time" class="form-control" maxlength="20" value="<?php echo esc($bIn); ?>" required></div>
          <div><label class="form-label" for="bOut">Check-out by</label><input id="bOut" name="check_out_time" class="form-control" maxlength="20" value="<?php echo esc($bOut); ?>" required></div>
          <div><label class="form-label" for="bFee">Reservation fee (₱)</label><input id="bFee" type="number" name="reservation_fee" class="form-control" min="0" max="50000" step="50" value="<?php echo esc((string)(float)$bFee); ?>" required></div>
          <div><label class="form-label" for="bHold">Hold dates for (hours)</label><input id="bHold" type="number" name="hold_hours" class="form-control" min="1" max="168" value="<?php echo (int)$bHold; ?>" required></div>
        </div>
        <div class="set-note">Nightly rates are set per room on the <a href="rooms.php">Rooms</a> page. A booking holds its dates for <b><?php echo (int)$bHold; ?> hours</b> while the payment is verified; after that the dates are released automatically.</div>
        <p class="set-help">Changes apply to <b>new</b> bookings immediately. Existing bookings keep the fee recorded when they were made.</p>
        <div class="set-actions"><button class="btn btn-ocean btn-pill btn-arrow"><span>Save booking rules</span></button></div>
      </form>
    </section>

<?php elseif ($tab === 'alerts'): ?>
    <section class="ad-card glass set-card">
      <div class="set-head"><span class="set-ic tone-wood"><svg><use href="#a-shield"/></svg></span>
        <div><h3 class="serif">What the bell shows</h3><p>Choose which activity appears in the notification bell on every admin page.</p></div>
      </div>
      <form method="post" class="set-form">
        <input type="hidden" name="save" value="alerts">
        <div class="set-switches">
          <label class="set-switch-row">
            <span><b>Payments to verify</b><small>Confirmed bookings whose payment a staff member has not verified yet.</small></span>
            <span class="form-check form-switch"><input class="form-check-input" type="checkbox" name="notif_payment" value="1" <?php echo $nPay ? 'checked' : ''; ?>></span>
          </label>
          <label class="set-switch-row">
            <span><b>Arrivals today</b><small>Guests checking in today.</small></span>
            <span class="form-check form-switch"><input class="form-check-input" type="checkbox" name="notif_arrivals" value="1" <?php echo $nArr ? 'checked' : ''; ?>></span>
          </label>
          <label class="set-switch-row">
            <span><b>Departures today</b><small>Guests checking out today.</small></span>
            <span class="form-check form-switch"><input class="form-check-input" type="checkbox" name="notif_departures" value="1" <?php echo $nDep ? 'checked' : ''; ?>></span>
          </label>
        </div>
        <h4 class="set-sub serif">Email alerts</h4>
        <p class="set-help mb-2">Plain-text emails go to every active account that has an email address. Your hosting must allow outgoing mail; on a local XAMPP install nothing is sent.</p>
        <div class="set-switches">
          <label class="set-switch-row">
            <span><b>Send email alerts</b><small>Master switch for all alert emails below.</small></span>
            <span class="form-check form-switch"><input class="form-check-input" type="checkbox" name="alert_email" value="1" <?php echo $aMail ? 'checked' : ''; ?>></span>
          </label>
          <label class="set-switch-row">
            <span><b>New bookings</b><small>When a guest books online or staff create a walk-in booking.</small></span>
            <span class="form-check form-switch"><input class="form-check-input" type="checkbox" name="alert_booking" value="1" <?php echo $aBook ? 'checked' : ''; ?>></span>
          </label>
          <label class="set-switch-row">
            <span><b>Arrival-day reminders</b><small>One email on each day a guest is checking in, plus the 10-minutes-before and check-in-time alerts sent by the scheduled task.</small></span>
            <span class="form-check form-switch"><input class="form-check-input" type="checkbox" name="alert_checkin" value="1" <?php echo $aChk ? 'checked' : ''; ?>></span>
          </label>
          <label class="set-switch-row">
            <span><b>Guest check-in time alerts</b><small>Email each guest 10 minutes before their check-in time and again when check-in opens (requires the scheduled task under System health).</small></span>
            <span class="form-check form-switch"><input class="form-check-input" type="checkbox" name="alert_guest_checkin" value="1" <?php echo $aGuestChk ? 'checked' : ''; ?>></span>
          </label>
          <label class="set-switch-row">
            <span><b>Admin sign-in alerts</b><small>When someone signs in to the admin.</small></span>
            <span class="form-check form-switch"><input class="form-check-input" type="checkbox" name="alert_signin" value="1" <?php echo $aSgn ? 'checked' : ''; ?>></span>
          </label>
        </div>
        <h4 class="set-sub serif">Sign-in safety</h4>
        <div class="set-grid set-grid-3">
          <div><label class="form-label" for="aMax">Failed sign-ins allowed</label><input id="aMax" type="number" name="login_max_attempts" class="form-control" min="3" max="10" value="<?php echo (int)$aMax; ?>"><p class="set-help">Then the login waits.</p></div>
          <div><label class="form-label" for="aLock">Wait after lockout (seconds)</label><input id="aLock" type="number" name="login_lock_seconds" class="form-control" min="10" max="600" value="<?php echo (int)$aLock; ?>"><p class="set-help">30 seconds by default.</p></div>
          <div><label class="form-label" for="aIdle">Sign out when idle (minutes)</label><input id="aIdle" type="number" name="session_idle_minutes" class="form-control" min="0" max="240" value="<?php echo (int)$aIdle; ?>"><p class="set-help">10 minutes by default. 0 = never sign out automatically.</p></div>
        </div>
        <div class="set-note">An idle timeout only starts counting after a page loads; it never interrupts a form you are still typing until you reload or navigate.</div>
        <div class="set-actions"><button class="btn btn-ocean btn-pill btn-arrow"><span>Save alert settings</span></button></div>
      </form>
    </section>
    <section class="ad-card glass set-card">
      <div class="set-head"><span class="set-ic"><svg><use href="#i-users"/></svg></span>
        <div><h3 class="serif">Recent sign-ins</h3><p>When each account last opened the admin.</p></div>
      </div>
      <div class="table-responsive"><table class="table table-sm align-middle set-table">
        <thead><tr><th>Account</th><th>Role</th><th>Status</th><th>Last sign-in</th></tr></thead>
        <tbody>
        <?php foreach ($recent as $r): ?>
          <tr>
            <td><b><?php echo esc($r['name'] ?: $r['username']); ?></b><?php if ($r['name']): ?><small class="text-muted d-block">@<?php echo esc($r['username']); ?></small><?php endif; ?></td>
            <td><span class="badge <?php echo $r['role'] === 'owner' ? 'bg-primary' : ($r['role'] === 'admin' ? 'bg-info text-dark' : 'bg-secondary'); ?>"><?php echo esc(role_label($r['role'])); ?></span></td>
            <td><?php echo $r['active'] ? 'Active' : 'Deactivated'; ?></td>
            <td><small><?php echo $r['last_login_at'] ? esc(fmt_dt($r['last_login_at'])) : '—'; ?></small></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    </section>

<?php elseif ($tab === 'preferences'): ?>
    <section class="ad-card glass set-card">
      <div class="set-head"><span class="set-ic"><svg><use href="#a-sliders"/></svg></span>
        <div><h3 class="serif">Preferences</h3><p>Personal settings for this account only.</p></div>
      </div>
      <form method="post" class="set-form">
        <input type="hidden" name="save" value="preferences">
        <label class="set-switch-row set-switch-solo">
          <span><b>Reduce motion</b><small>Turn off card entrances and counting numbers across the admin. Useful on slower laptops.</small></span>
          <span class="form-check form-switch"><input class="form-check-input" type="checkbox" name="reduce_motion" value="1" <?php echo $meRm ? 'checked' : ''; ?>></span>
        </label>
        <label class="set-switch-row set-switch-solo">
          <span><b>Confirmation sound</b><small>Play a short chime after you sign in. Browsers that block sound offer a tap-to-play button instead.</small></span>
          <span class="form-check form-switch"><input class="form-check-input" type="checkbox" name="chime" value="1" <?php echo $meCh ? 'checked' : ''; ?>></span>
        </label>
        <h4 class="set-sub serif">After signing in, open</h4>
        <div class="set-choice">
          <label class="set-choice-card"><input type="radio" name="start_page" value="dashboard" <?php echo $meSp === 'dashboard' ? 'checked' : ''; ?>><span><b>Dashboard</b><small>Today at a glance, revenue and occupancy.</small></span></label>
          <label class="set-choice-card"><input type="radio" name="start_page" value="bookings" <?php echo $meSp === 'bookings' ? 'checked' : ''; ?>><span><b>Booking desk</b><small>Go straight to the booking list.</small></span></label>
        </div>
        <div class="set-actions"><button class="btn btn-ocean btn-pill btn-arrow"><span>Save preferences</span></button></div>
      </form>
    </section>

<?php else: /* system */ ?>
    <?php
      $phpV = PHP_VERSION;
      $dbV = $conn->query("SELECT VERSION() v")->fetch_assoc()['v'];
      $dbSize = (float)$conn->query("SELECT COALESCE(SUM(data_length+index_length),0) s FROM information_schema.TABLES WHERE table_schema=DATABASE()")->fetch_assoc()['s'];
      $upSize = set_dir_size(__DIR__ . '/../assets/images/rooms') + set_dir_size(__DIR__ . '/../uploads/proofs') + set_dir_size(__DIR__ . '/../assets/images/profiles');
      $nRooms = (int)$conn->query("SELECT COUNT(*) c FROM rooms")->fetch_assoc()['c'];
      $nBook = (int)$conn->query("SELECT COUNT(*) c FROM bookings")->fetch_assoc()['c'];
      $nAcct = (int)$conn->query("SELECT COUNT(*) c FROM admins")->fetch_assoc()['c'];
      $nEv = (int)$conn->query("SELECT COUNT(*) c FROM booking_events")->fetch_assoc()['c'];
      $gd = function_exists('imagecreatetruecolor');
      $free = @disk_free_space(__DIR__ . '/..');
      $total = @disk_total_space(__DIR__ . '/..');
      $writable = is_writable(__DIR__ . '/../assets/images') && is_writable(__DIR__ . '/../uploads');
      $cronReady = checkin_notify_columns_ready($conn);
      $cronToken = trim((string)setting('cron_token', ''));
      $cronBase = rtrim(site_base_url(), '/');
      $cronUrl = ($cronBase !== '' ? $cronBase : 'https://your-site') . '/checkin-cron.php?token=' . ($cronToken !== '' ? $cronToken : 'YOUR_TOKEN');
      $cronLastRaw = trim((string)setting('checkin_cron_last_run', ''));
      $cronLastTs = $cronLastRaw !== '' ? strtotime($cronLastRaw) : false;
      $cronPreN = 0; $cronDueN = 0;
      if ($cronReady) {
        $cr = $conn->query("SELECT COALESCE(SUM(checkin_notify_pre_at IS NOT NULL),0) p, COALESCE(SUM(checkin_notify_due_at IS NOT NULL),0) d FROM bookings WHERE check_in=CURDATE()");
        if ($cr) { $crow = $cr->fetch_assoc(); $cronPreN = (int)$crow['p']; $cronDueN = (int)$crow['d']; }
      }
    ?>
    <section class="ad-card glass set-card">
      <div class="set-head"><span class="set-ic tone-green"><svg><use href="#a-server"/></svg></span>
        <div><h3 class="serif">System health</h3><p>A quick check that the site can store photos, reach its database and has room to grow.</p></div>
      </div>
      <div class="set-health">
        <div class="set-health-item <?php echo $gd ? 'good' : 'bad'; ?>"><span class="set-dot"></span><div><b>Photo processing</b><small><?php echo $gd ? 'Working — uploads are shrunk automatically.' : 'GD is missing; photos stay full size.'; ?></small></div></div>
        <div class="set-health-item <?php echo $writable ? 'good' : 'bad'; ?>"><span class="set-dot"></span><div><b>Upload folders</b><small><?php echo $writable ? 'Writable — photos and proofs can be saved.' : 'Not writable — check folder permissions.'; ?></small></div></div>
        <div class="set-health-item good"><span class="set-dot"></span><div><b>Database</b><small>Connected to <?php echo esc($dbV); ?>.</small></div></div>
        <div class="set-health-item <?php echo ($free !== false && $free > 200 * 1048576) ? 'good' : 'bad'; ?>"><span class="set-dot"></span><div><b>Storage</b><small><?php echo $free !== false ? set_bytes($free) . ' free' : 'Unknown'; ?><?php echo $total ? ' of ' . set_bytes($total) : ''; ?>.</small></div></div>
      </div>
      <div class="set-mini-grid">
        <div class="set-mini"><small>Version</small><b><?php echo esc(APP_VERSION); ?></b></div>
        <div class="set-mini"><small>Rooms</small><b><?php echo $nRooms; ?></b></div>
        <div class="set-mini"><small>Bookings</small><b><?php echo $nBook; ?></b></div>
        <div class="set-mini"><small>Accounts</small><b><?php echo $nAcct; ?></b></div>
        <div class="set-mini"><small>Ledger entries</small><b><?php echo $nEv; ?></b></div>
        <div class="set-mini"><small>Photos &amp; proofs</small><b><?php echo set_bytes($upSize); ?></b></div>
      </div>
      <details class="set-tech">
        <summary>Technical details</summary>
        <div class="set-tech-grid">
          <div><span>PHP</span><b><?php echo esc($phpV); ?></b></div>
          <div><span>Database engine</span><b><?php echo esc($dbV); ?></b></div>
          <div><span>Database size</span><b><?php echo set_bytes($dbSize); ?></b></div>
          <div><span>Upload limit (per file)</span><b><?php echo esc(ini_get('upload_max_filesize')); ?></b></div>
          <div><span>Request limit</span><b><?php echo esc(ini_get('post_max_size')); ?></b></div>
          <div><span>Image library</span><b><?php echo $gd ? 'GD available' : 'GD missing'; ?></b></div>
          <div><span>Server software</span><b><?php echo esc($_SERVER['SERVER_SOFTWARE'] ?? '—'); ?></b></div>
          <div><span>Upload folder size</span><b><?php echo set_bytes($upSize); ?></b></div>
        </div>
      </details>
    </section>
    <?php if ($owner): ?>
    <section class="ad-card glass set-card">
      <div class="set-head"><span class="set-ic tone-wood"><svg><use href="#a-cal"/></svg></span>
        <div><h3 class="serif">Scheduled task — check-in notifications</h3><p>Runs the 10-minutes-before and check-in-time alerts, arrival-day reminders and expired-hold cleanup. Owners only.</p></div>
      </div>
      <?php if (!$cronReady): ?>
        <div class="set-note">The database is missing the notification columns. Import <b>database.sql</b> (or re-run the local updater) so the scheduled task can record what it sent.</div>
      <?php endif; ?>
      <div class="set-grid">
        <div><label class="form-label">Today's check-in alerts sent</label><input class="form-control" value="<?php echo $cronPreN; ?> before check-in · <?php echo $cronDueN; ?> at check-in time" readonly></div>
        <div><label class="form-label">Last run</label><input class="form-control" value="<?php echo $cronLastTs ? esc(date('M j, Y g:i a', $cronLastTs)) : 'Not run yet'; ?>" readonly></div>
      </div>
      <label class="form-label mt-3" for="cronUrl">Endpoint URL</label>
      <div class="input-group"><input id="cronUrl" class="form-control" value="<?php echo esc($cronUrl); ?>" readonly onfocus="this.select()"><a class="btn btn-outline-secondary" href="<?php echo esc($cronToken !== '' ? $cronUrl . '&dry=1' : '#'); ?>" target="_blank" rel="noopener">Test</a></div>
      <p class="set-help">Add this command to Alwaysdata → Advanced → Scheduled tasks (every 5 minutes), or call the URL from any external cron / companion app with the token in the <code>token</code> query parameter or <code>X-EAV-Token</code> header:</p>
      <pre class="set-cron-cmd"><code>*/5 * * * * curl -fsS "<?php echo esc($cronUrl); ?>" &gt;/dev/null 2&gt;&amp;1</code></pre>
      <p class="set-help">The endpoint is safe to call often: each alert is recorded on the booking once sent, so duplicates never fire. The test link adds <code>&amp;dry=1</code> and changes nothing.</p>
      <form method="post" class="set-actions">
        <input type="hidden" name="save" value="cron_token">
        <button class="btn btn-ocean btn-pill btn-arrow"><span><?php echo $cronToken !== '' ? 'Regenerate token' : 'Generate token'; ?></span></button>
      </form>
    </section>
    <?php endif; ?>
<?php endif; ?>
  </div>
</div>
<script>
(function(){
  function score(p){
    if(p==='')return null;
    var cat=(/[A-Z]/.test(p)?1:0)+(/[a-z]/.test(p)?1:0)+(/\d/.test(p)?1:0)+(/[^A-Za-z0-9]/.test(p)?1:0);
    if(p.length<8||cat<=1)return ['poor','Poor — needs 8+ characters with letters of both cases, a number and a symbol',25];
    if(cat===2)return ['fair','Fair',50];
    if(cat===3)return ['good','Good',75];
    return ['strong','Strong',100];
  }
  document.querySelectorAll('[data-pw-meter]').forEach(function(inp){
    var box=document.getElementById(inp.getAttribute('data-pw-meter'));
    if(!box)return;
    var bar=box.querySelector('.pw-bar i'),txt=box.querySelector('.pw-txt');
    inp.addEventListener('input',function(){
      var r=score(inp.value);
      box.hidden=!r;
      box.className='pw-meter'+(r?' is-'+r[0]:'');
      if(r){bar.style.width=r[2]+'%';txt.textContent=r[1];}
    });
  });
  function titleCase(v){return v.replace(/\b\w/g,function(c){return c.toUpperCase();});}
  function miFmt(v){v=v.trim().toUpperCase().replace(/\.+$/,'');return v?v+'.':'';}
  function phFmt(v){
    var d=v.replace(/\D+/g,'');
    if(d.length===12&&d.indexOf('639')===0)d=d.slice(2);
    else if(d.length===11&&d.indexOf('09')===0)d=d.slice(1);
    if(d.length!==10||d.charAt(0)!=='9')return v;
    return '+63 '+d.slice(0,3)+' '+d.slice(3,6)+' '+d.slice(6);
  }
  [['pFirst',titleCase],['pLast',titleCase],['pMi',miFmt],['pPhone',phFmt]].forEach(function(p){
    var el=document.getElementById(p[0]);
    if(el)el.addEventListener('blur',function(){var v=p[1](el.value);if(v!==el.value)el.value=v;});
  });
})();
</script>
<?php admin_shell_close(); ?>
