<?php require_once 'auth.php'; require_admin(); require_once '../config/db.php'; require_once '../config/helpers.php'; require_once '../config/image.php'; require_once 'layout.php';
$msg='';
if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['new_user'])){
  $u=trim($_POST['username']??''); $p=(string)($_POST['password']??''); $r=($_POST['role']??'')==='admin'?'admin':'staff';
  $first=trim($_POST['first_name']??''); $mi=trim($_POST['mi']??''); $last=trim($_POST['last_name']??'');
  $email=trim($_POST['email']??''); $phone=ph_phone($_POST['phone']??'');
  if(strlen($u)<3)$msg='Username min 3 chars.';
  elseif(!preg_match('/^[A-Za-z0-9._-]{3,80}$/',$u))$msg='Username may only use letters, numbers, dot, dash or underscore.';
  elseif(($pwProblem=password_problem($p))!=='')$msg=$pwProblem;
  elseif($first===''||mb_strlen($first)>80)$msg='First name is required (80 characters max).';
  elseif(mb_strlen($mi)>10)$msg='M.I. must be 10 characters or fewer.';
  elseif($last===''||mb_strlen($last)>80)$msg='Last name is required (80 characters max).';
  elseif(!filter_var($email,FILTER_VALIDATE_EMAIL)||mb_strlen($email)>120)$msg='Enter a valid email address.';
  elseif($phone===null)$msg='Enter a Philippine mobile number (e.g. 0917 123 4567).';
  elseif(empty($_FILES['photo']['name']))$msg='A profile photo is required.';
  else{
    $chk=$conn->prepare("SELECT id FROM admins WHERE username=? OR email=? LIMIT 1");
    $chk->bind_param('ss',$u,$email); $chk->execute();
    if($chk->get_result()->fetch_assoc())$msg='That username or email is already used by another account.';
    $chk->close();
  }
  if($msg===''){
    $upErr=''; $photo=image_store($_FILES['photo'],'assets/images/profiles','avatar',$upErr,600,85);
    if($upErr)$msg=$upErr; elseif(!$photo)$msg='Could not save the photo. Please try again.';
  }
  if($msg===''){
    $name=admin_full_name($first,$mi,$last); $h=password_hash($p,PASSWORD_DEFAULT);
    $st=$conn->prepare("INSERT INTO admins (username,password_hash,role,active,pending,first_name,mi,last_name,email,name,phone,photo) VALUES (?,?,?,0,1,?,?,?,?,?,?,?)");
    $st->bind_param('ssssssssss',$u,$h,$r,$first,$mi,$last,$email,$name,$phone,$photo);
    if($st->execute()){ flash('Account created for '.$name.' — approve it before they sign in.'); header('Location: users.php'); exit; }
    if($photo)image_delete($photo);
    $msg='Could not create the account. Please try again.';
  }
}
$euOpen=0; $euErr='';
if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['edit_user'])){
  $eid=(int)$_POST['edit_user'];
  $st=$conn->prepare("SELECT * FROM admins WHERE id=?"); $st->bind_param('i',$eid); $st->execute();
  $t=$st->get_result()->fetch_assoc(); $st->close();
  if(!$t)$msg='Account not found.';
  elseif($eid===(int)($_SESSION['admin_id']??-1))$msg='Use Settings → My profile to change your own account.';
  elseif($t['role']==='owner' && !is_owner())$msg='Only the owner can change the owner account.';
  else{
    $u=trim($_POST['username']??''); $first=trim($_POST['first_name']??''); $mi=trim($_POST['mi']??''); $last=trim($_POST['last_name']??'');
    $email=trim($_POST['email']??''); $phone=ph_phone($_POST['phone']??'');
    $role=$t['role']==='owner'?'owner':(($_POST['role']??'')==='admin'?'admin':'staff');
    $curPw=(string)($_POST['current_password']??''); $newPw=(string)($_POST['new_password']??''); $conPw=(string)($_POST['confirm_password']??'');
    $wantsPw=$newPw!==''||$conPw!=='';
    if(strlen($u)<3)$msg='Username min 3 chars.';
    elseif(!preg_match('/^[A-Za-z0-9._-]{3,80}$/',$u))$msg='Username may only use letters, numbers, dot, dash or underscore.';
    elseif($first===''||mb_strlen($first)>80)$msg='First name is required (80 characters max).';
    elseif(mb_strlen($mi)>10)$msg='M.I. must be 10 characters or fewer.';
    elseif($last===''||mb_strlen($last)>80)$msg='Last name is required (80 characters max).';
    elseif(!filter_var($email,FILTER_VALIDATE_EMAIL)||mb_strlen($email)>120)$msg='Enter a valid email address.';
    elseif($phone===null)$msg='Enter a Philippine mobile number (e.g. 0917 123 4567).';
    elseif($wantsPw && !admin_password_ok($conn,$curPw))$msg='Your own password is incorrect — the password was not changed.';
    elseif($wantsPw && $newPw!==$conPw)$msg='The new passwords do not match.';
    elseif($wantsPw && ($pwProblem=password_problem($newPw))!=='')$msg=$pwProblem;
    else{
      $chk=$conn->prepare("SELECT id FROM admins WHERE (username=? OR email=?) AND id<>? LIMIT 1");
      $chk->bind_param('ssi',$u,$email,$eid); $chk->execute();
      if($chk->get_result()->fetch_assoc())$msg='That username or email is already used by another account.';
      $chk->close();
    }
    if($msg===''){
      $upErr=''; $newPhoto='';
      if(!empty($_FILES['photo']['name'])){
        $newPhoto=image_store($_FILES['photo'],'assets/images/profiles','avatar',$upErr,600,85);
        if($upErr)$msg=$upErr; elseif(!$newPhoto)$msg='Could not save the photo. Please try again.';
      }
      if($msg===''){
        $name=admin_full_name($first,$mi,$last);
        $hash=$wantsPw?password_hash($newPw,PASSWORD_DEFAULT):$t['password_hash'];
        $photoPath=$newPhoto!==''?$newPhoto:(!empty($_POST['remove_photo'])?null:$t['photo']);
        $st=$conn->prepare("UPDATE admins SET username=?,email=?,first_name=?,mi=?,last_name=?,name=?,phone=?,role=?,photo=?,password_hash=? WHERE id=?");
        $st->bind_param('ssssssssssi',$u,$email,$first,$mi,$last,$name,$phone,$role,$photoPath,$hash,$eid);
        if($st->execute()){
          $old=trim((string)($t['photo']??''));
          if($old!=='' && $old!==(string)$photoPath)image_delete($old);
          flash('Account updated for '.$name.'.'.($wantsPw?' Password changed.':'')); header('Location: users.php'); exit;
        }
        $st->close();
        if($newPhoto!=='')image_delete($newPhoto);
        $msg='Could not update the account. Please try again.';
      } elseif($newPhoto!=='')image_delete($newPhoto);
    }
  }
  if($msg!==''){$euOpen=$eid; $euErr=$msg;}
}
// Keep the create form open with the typed values after a failed submit;
// the password and photo cannot be echoed back, so the guest re-enters those.
$nuOpen = ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['new_user']) && $msg!=='');
$nuVal = fn(string $k): string => $nuOpen ? esc((string)($_POST[$k] ?? '')) : '';
$nuRole = $nuOpen ? (($_POST['role'] ?? '') === 'admin' ? 'admin' : 'staff') : 'staff';
if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['action'])){
  $aid=(int)($_POST['id']??0); $action=$_POST['action'];
  if($aid===(int)($_SESSION['admin_id']??-1)){ flash('You cannot change your own account here.','error'); header('Location: users.php'); exit; }
  $activeOwners=fn()=> (int)$conn->query("SELECT COUNT(*) c FROM admins WHERE role='owner' AND active=1 AND pending=0")->fetch_assoc()['c'];
  $acct=function(int $id) use($conn){ $st=$conn->prepare("SELECT * FROM admins WHERE id=?"); $st->bind_param('i',$id); $st->execute(); $a=$st->get_result()->fetch_assoc(); $st->close(); return $a; };
  $ownerRow=function($t){ return $t && $t['role']==='owner' && !is_owner(); };
  if($action==='toggle'){
    $t=$acct($aid);
    if(!$t){ flash('Account not found.','error'); header('Location: users.php'); exit; }
    if($ownerRow($t)){ flash('Only the owner can change the owner account.','error'); header('Location: users.php'); exit; }
    if((int)$t['pending']===1){ flash('Approve or reject pending accounts instead.','error'); header('Location: users.php'); exit; }
    if((int)$t['active']===1 && $t['role']==='owner' && $activeOwners()<=1){ flash('The last active owner cannot be deactivated.','error'); header('Location: users.php'); exit; }
    $conn->query("UPDATE admins SET active=1-active,pending=0 WHERE id=$aid");
    flash((int)$t['active']===1?'Account deactivated.':'Account activated.'); header('Location: users.php'); exit;
  }
  if($action==='approve'){
    $t=$acct($aid);
    if(!$t){ flash('Account not found.','error'); header('Location: users.php'); exit; }
    if((int)($t['pending']??0)!==1){ flash('Only pending accounts can be approved.','error'); header('Location: users.php'); exit; }
    $conn->query("UPDATE admins SET active=1,pending=0 WHERE id=$aid");
    flash('Account approved — '.($t['name'] ?: $t['username']).' can sign in now.'); header('Location: users.php'); exit;
  }
  if($action==='reject'){
    if(!admin_password_ok($conn,(string)($_POST['admin_password']??''))){
      flash('Wrong password — nothing was rejected.','error'); header('Location: users.php'); exit;
    }
    $t=$acct($aid);
    if(!$t) flash('Account not found.','error');
    elseif((int)($t['pending']??0)!==1) flash('Only pending accounts can be rejected.','error');
    else {
      $photoPath=trim((string)($t['photo']??''));
      $conn->query("DELETE FROM admins WHERE id=$aid");
      if($photoPath)image_delete($photoPath);
      flash('Account rejected and removed.');
    }
    header('Location: users.php'); exit;
  }
  if($action==='delete'){
    if(!admin_password_ok($conn,(string)($_POST['admin_password']??''))){
      flash('Wrong password — nothing was deleted.','error'); header('Location: users.php'); exit;
    }
    $c=$activeOwners();
    $t=$acct($aid);
    if(!$t) flash('Account not found.','error');
    elseif($ownerRow($t)) flash('Only the owner can change the owner account.','error');
    elseif($t['role']==='owner'&&(int)$t['active']===1&&$c<=1) flash('The last active owner cannot be deleted.','error');
    else {
      $photoPath=trim((string)($t['photo']??''));
      $conn->query("DELETE FROM admins WHERE id=$aid");
      if($photoPath)image_delete($photoPath);
      flash('Account deleted.');
    }
    header('Location: users.php'); exit;
  }
}
$q=trim($_GET['q']??''); $fs=trim($_GET['fstart']??''); $fe=trim($_GET['fend']??'');
$fa=$_GET['factive']??'all'; $fr=$_GET['frole']??'all';
if(!in_array($fa,['all','1','0','pending']))$fa='all'; if(!in_array($fr,['all','owner','staff']))$fr='all';
$where=['1']; $types=''; $params=[];
if($q!==''){$where[]="(username LIKE ? OR email LIKE ? OR name LIKE ?)";$types.='sss';$params[]="%$q%";$params[]="%$q%";$params[]="%$q%";}
if($fs!==''&&preg_match('/^\d{4}-\d{2}-\d{2}$/',$fs)){$where[]="DATE(created_at)>=?";$types.='s';$params[]=$fs;}
if($fe!==''&&preg_match('/^\d{4}-\d{2}-\d{2}$/',$fe)){$where[]="DATE(created_at)<=?";$types.='s';$params[]=$fe;}
if($fa==='pending'){$where[]="pending=1";}
elseif($fa==='1'){$where[]="active=1";}
elseif($fa==='0'){$where[]="active=0 AND pending=0";}
if($fr!=='all'){$where[]="role=?";$types.='s';$params[]=$fr;}
$st=$conn->prepare("SELECT id,username,name,first_name,mi,last_name,email,phone,photo,role,active,pending,created_at,last_login_at FROM admins WHERE ".implode(' AND ',$where)." ORDER BY id");
if($types)$st->bind_param($types,...$params);
$st->execute(); $users=$st->get_result()->fetch_all(MYSQLI_ASSOC);
// User KPIs (global accounts — ignore search/filter; every card links to its exact slice)
$uTot=(int)$conn->query("SELECT COUNT(*) c FROM admins")->fetch_assoc()['c'];
$uAct=(int)$conn->query("SELECT COUNT(*) c FROM admins WHERE active=1")->fetch_assoc()['c'];
$uOwn=(int)$conn->query("SELECT COUNT(*) c FROM admins WHERE role='owner'")->fetch_assoc()['c'];
$uAdm=(int)$conn->query("SELECT COUNT(*) c FROM admins WHERE role='admin'")->fetch_assoc()['c'];
$uStaff=(int)$conn->query("SELECT COUNT(*) c FROM admins WHERE role='staff'")->fetch_assoc()['c'];
$uPend=(int)$conn->query("SELECT COUNT(*) c FROM admins WHERE pending=1")->fetch_assoc()['c'];
$uDeact=(int)$conn->query("SELECT COUNT(*) c FROM admins WHERE active=0 AND pending=0")->fetch_assoc()['c'];
admin_shell_open('Users','users',false,false,'paper');
admin_strip('Users','Owner, admin and staff accounts', '');
?>
<div class="row g-3 mb-3">
  <div class="col-6 col-xl-3"><div class="kpi-card glass has-link">
    <div class="kpi-main"><span class="kpi-badge"><svg class="kpi-icon"><use href="#i-users"/></svg></span>
      <div class="kpi-text"><div class="kpi-title">Total Accounts</div><div class="kpi-value"><?php echo $uTot; ?></div></div></div>
    <div class="kpi-foot"><?php echo $uOwn; ?> owner · <?php echo $uAdm; ?> admin · <?php echo $uStaff; ?> staff<span class="kpi-go">View all →</span></div>
    <a class="stretched-link" href="users.php" aria-label="View all accounts"></a>
  </div></div>
  <div class="col-6 col-xl-3"><div class="kpi-card glass has-link">
    <div class="kpi-main"><span class="kpi-badge tone-green"><svg class="kpi-icon"><use href="#i-check"/></svg></span>
      <div class="kpi-text"><div class="kpi-title">Active Accounts</div><div class="kpi-value"><?php echo $uAct; ?></div></div></div>
    <div class="kpi-foot"><?php echo $uPend; ?> pending · <?php echo $uDeact; ?> deactivated<span class="kpi-go">View →</span></div>
    <a class="stretched-link" href="users.php?factive=1" aria-label="View active accounts"></a>
  </div></div>
  <div class="col-6 col-xl-3"><div class="kpi-card glass has-link">
    <div class="kpi-main"><span class="kpi-badge tone-wood"><svg class="kpi-icon"><use href="#k-key"/></svg></span>
      <div class="kpi-text"><div class="kpi-title">Owners</div><div class="kpi-value"><?php echo $uOwn; ?></div></div></div>
    <div class="kpi-foot">last active owner kept<span class="kpi-go">View →</span></div>
    <a class="stretched-link" href="users.php?frole=owner" aria-label="View owner accounts"></a>
  </div></div>
  <div class="col-6 col-xl-3"><div class="kpi-card glass has-link">
    <div class="kpi-main"><span class="kpi-badge tone-cyan"><svg class="kpi-icon"><use href="#i-users"/></svg></span>
      <div class="kpi-text"><div class="kpi-title">Staff</div><div class="kpi-value"><?php echo $uStaff; ?></div></div></div>
    <div class="kpi-foot"><?php echo $uStaff>0?'login-enabled team':'no staff yet — create one'; ?><span class="kpi-go">View →</span></div>
    <a class="stretched-link" href="users.php?frole=staff" aria-label="View staff accounts"></a>
  </div></div>
</div>
<?php echo toast_script($msg); ?>
<?php if($nuOpen): ?><script>document.addEventListener('DOMContentLoaded',function(){var m=document.getElementById('newUser');if(m&&window.bootstrap)bootstrap.Modal.getOrCreateInstance(m).show();});</script><?php endif; ?>
<?php if($euOpen): ?><script>document.addEventListener('DOMContentLoaded',function(){var m=document.getElementById('ue<?php echo $euOpen; ?>');if(m&&window.bootstrap)bootstrap.Modal.getOrCreateInstance(m).show();});</script><?php endif; ?>
<div class="ad-card glass tool-card"><div class="toolbelt">
<form method="get" data-toast-form class="tool-left">
<input name="q" class="form-control" placeholder="Search name, username or email" value="<?php echo esc($q); ?>">
<?php foreach(['fstart'=>$fs,'fend'=>$fe,'factive'=>$fa,'frole'=>$fr] as $k=>$v): ?><input type="hidden" name="<?php echo $k; ?>" value="<?php echo esc($v); ?>"><?php endforeach; ?>
<button class="icon-btn" title="Search"><svg class="nav-ic"><use href="#i-search"/></svg></button>
<a href="users.php" title="Refresh" class="icon-btn"><svg class="nav-ic"><use href="#i-refresh"/></svg></a>
</form>
<div class="tool-right">
<div class="filter-wrap">
<button type="button" class="icon-btn filter-btn" aria-expanded="false" title="Filter"><svg class="nav-ic"><use href="#i-filter"/></svg></button>
<div class="filter-panel"><form method="get" class="row g-2">
<input type="hidden" name="q" value="<?php echo esc($q); ?>">
<div class="col-6"><label class="form-label">Start date</label><input type="date" name="fstart" class="form-control" value="<?php echo esc($fs); ?>"></div>
<div class="col-6"><label class="form-label">End date</label><input type="date" name="fend" class="form-control" value="<?php echo esc($fe); ?>"></div>
<div class="col-6"><label class="form-label">Status</label><select name="factive" class="form-select">
<option value="all">All</option><option value="1" <?php echo $fa==='1'?'selected':''; ?>>Active</option><option value="pending" <?php echo $fa==='pending'?'selected':''; ?>>Pending</option><option value="0" <?php echo $fa==='0'?'selected':''; ?>>Inactive</option></select></div>
<div class="col-6"><label class="form-label">Role</label><select name="frole" class="form-select">
<option value="all">All</option><option value="owner" <?php echo $fr==='owner'?'selected':''; ?>>owner</option><option value="staff" <?php echo $fr==='staff'?'selected':''; ?>>staff</option></select></div>
<div class="col-6"><button class="btn btn-ocean w-100">Apply</button></div>
<div class="col-6"><a href="users.php" class="btn btn-secondary w-100">Reset</a></div>
</form></div>
</div>
<button class="btn btn-ocean" data-bs-toggle="modal" data-bs-target="#newUser"><svg class="nav-ic"><use href="#i-plus"/></svg> New account</button>
</div>
</div></div>
<!-- Create account modal -->
<div class="modal fade" id="newUser" tabindex="-1"><div class="modal-dialog modal-dialog-centered eavm modal-dialog-scrollable"><div class="modal-content">
<div class="modal-header eavm-head">
  <span class="eavm-head__ic" aria-hidden="true"><svg class="nav-ic"><use href="#a-user"/></svg></span>
  <div class="eavm-head__text">
    <span class="eavm-eyebrow">Users</span>
    <h5 class="modal-title serif">Create account</h5>
    <p class="eavm-sub">Staff can run the booking desk; owners can also change settings and money rules.</p>
  </div>
  <button class="btn-close" data-bs-dismiss="modal" type="button" aria-label="Close"></button>
</div>
<form method="post" enctype="multipart/form-data"><div class="modal-body eavm-body">
<input type="hidden" name="new_user" value="1">
<?php if($nuOpen): ?><div class="nu-err" role="alert"><?php echo esc($msg); ?><span class="nu-err__sub">Your password and photo are not kept — please enter them again.</span></div><?php endif; ?>
<section class="eavm-sec">
  <div class="eavm-sec__head"><h6 class="eavm-sec__title">Person</h6><p class="eavm-sec__hint">How this person appears across the admin.</p></div>
  <div class="eavm-grid">
    <div class="eavm-field span-4"><label class="form-label" for="nu_first">First name</label><input id="nu_first" name="first_name" class="form-control" maxlength="80" required data-name-case value="<?php echo $nuVal('first_name'); ?>"></div>
    <div class="eavm-field span-2"><label class="form-label" for="nu_mi">M.I.</label><input id="nu_mi" name="mi" class="form-control" maxlength="10" placeholder="A." data-mi-case value="<?php echo $nuVal('mi'); ?>"></div>
    <div class="eavm-field span-6"><label class="form-label" for="nu_last">Last name</label><input id="nu_last" name="last_name" class="form-control" maxlength="80" required data-name-case value="<?php echo $nuVal('last_name'); ?>"></div>
    <div class="eavm-field span-6"><label class="form-label" for="nu_email">Email</label><input id="nu_email" type="email" name="email" class="form-control" maxlength="120" required autocomplete="off" value="<?php echo $nuVal('email'); ?>"></div>
    <div class="eavm-field span-6"><label class="form-label" for="nu_phone">Phone</label><input id="nu_phone" name="phone" class="form-control" maxlength="30" required inputmode="tel" placeholder="0917 123 4567" data-ph-case value="<?php echo $nuVal('phone'); ?>"><small class="eavm-hint">Philippine mobile number.</small></div>
  </div>
</section>
<section class="eavm-sec">
  <div class="eavm-sec__head"><h6 class="eavm-sec__title">Photo</h6><p class="eavm-sec__hint">Used in the sidebar, Users list and sign-in greeting.</p></div>
  <div class="eavm-grid">
    <div class="eavm-field eavm-field--file span-12"><label class="form-label" for="nu_photo">Profile photo</label><input id="nu_photo" type="file" name="photo" class="form-control" accept="image/jpeg,image/png,image/webp" required><small class="eavm-hint" id="nu_photo_hint">JPG, PNG or WebP up to 50 MB. It is shrunk automatically.</small></div>
  </div>
</section>
<section class="eavm-sec">
  <div class="eavm-sec__head"><h6 class="eavm-sec__title">Sign-in details</h6><p class="eavm-sec__hint">Share these with the person once — there is no signup page.</p></div>
  <div class="eavm-grid">
    <div class="eavm-field span-6"><label class="form-label" for="nu_user">Username</label><input id="nu_user" name="username" class="form-control" required autocomplete="off" value="<?php echo $nuVal('username'); ?>"></div>
    <div class="eavm-field span-6"><label class="form-label" for="nu_pass">Password</label><div class="input-group"><input id="nu_pass" type="password" name="password" class="form-control" required autocomplete="new-password" data-pw-meter="nuPwMeter"><button class="btn btn-outline-secondary" type="button" data-toggle-pass="nu_pass" aria-label="Show password"><svg class="nav-ic"><use href="#a-eye"/></svg></button></div><div class="pw-meter" id="nuPwMeter" hidden><span class="pw-bar"><i></i></span><span class="pw-txt"></span></div><small class="eavm-hint">Min 8 characters with uppercase, lowercase, a number and a special character. Numbers-only or letters-only passwords are rejected.</small></div>
    <div class="eavm-field span-6"><label class="form-label" for="nu_role">Role</label><select id="nu_role" name="role" class="form-select"><option value="staff" <?php echo $nuRole==='staff'?'selected':''; ?>>Staff</option><option value="admin" <?php echo $nuRole==='admin'?'selected':''; ?>>Admin</option></select><small class="eavm-hint">Admin can also manage users and rooms; staff run day-to-day bookings. The owner's own account is not created here.</small></div>
  </div>
</section>
</div><div class="modal-footer eavm-foot">
  <p class="eavm-foot__note">A photo and a Philippine mobile number are required. New accounts start as Pending until you approve them.</p>
  <div class="eavm-actions"><button class="btn btn-secondary" data-bs-dismiss="modal" type="button">Cancel</button><button class="btn btn-ocean">Create account</button></div>
</div></form>
</div></div></div>
<div class="ad-card glass book-table"><div class="table-responsive"><table class="table table-sm align-middle book-table users-grid">
<thead><tr><th>User ID</th><th>User</th><th>Full name</th><th>Email</th><th>Role</th><th>Status</th><th>Created</th><th>Actions</th></tr></thead>
<tbody>
<?php if(!$users): ?><tr><td colspan="8" class="text-muted">No users match.</td></tr><?php endif; ?>
<?php foreach($users as $x):
  $uname = trim((string)($x['name'] ?? '')) ?: $x['username'];
  $isPend = (int)($x['pending'] ?? 0) === 1;
  $isAct = (int)$x['active'] === 1;
  $uid = 'USR-' . str_pad((string)$x['id'], 3, '0', STR_PAD_LEFT);
  $canEdit = (int)$x['id'] !== (int)($_SESSION['admin_id'] ?? -1) && !($x['role']==='owner' && !is_owner());
?><tr>
<td><span class="usr-id"><?php echo $uid; ?></span></td>
<td><span class="guest-cell"><span class="guest-av"><?php if(!empty($x['photo'])): ?><img src="../<?php echo esc($x['photo']); ?>" alt=""><?php else: ?><?php echo esc(strtoupper(substr($uname,0,1))); ?><?php endif; ?></span><span><b>@<?php echo esc($x['username']); ?></b></span></span></td>
<td><?php echo $uname!==''?esc($uname):'<span class="text-muted">—</span>'; ?></td>
<td><?php echo !empty($x['email'])?esc($x['email']):'<span class="text-muted">—</span>'; ?></td>
<td><span class="badge <?php echo $x['role']==='owner'?'bg-primary':($x['role']==='admin'?'bg-info text-dark':'bg-secondary'); ?>"><?php echo esc(role_label($x['role'])); ?></span></td>
<td><?php echo $isPend?'<span class="badge st-pending">Pending</span>':($isAct?'<span class="nights-chip">Active</span>':'<span class="badge bg-secondary">Inactive</span>'); ?></td>
<td><small class="text-muted"><?php echo esc(fmt_dt($x['created_at'])); ?></small></td>
<td><div class="act-row nowrap">
<button class="btn-act a-view" title="See details" aria-label="See details for <?php echo esc($x['username']); ?>" data-bs-toggle="modal" data-bs-target="#uv<?php echo $x['id']; ?>"><svg class="act-icon"><use href="#a-view"/></svg></button>
<?php if($canEdit): ?>
<button class="btn-act a-edit" title="Edit user and password" aria-label="Edit <?php echo esc($x['username']); ?>" data-bs-toggle="modal" data-bs-target="#ue<?php echo $x['id']; ?>"><svg class="act-icon"><use href="#a-edit"/></svg></button>
<?php endif; ?>
<?php if($x['role']==='owner' && !is_owner()): ?>
<?php elseif($isPend): ?>
<form method="post" class="act-form" data-guard="1" data-guard-title="Approve account" data-guard-msg="Approve <?php echo esc($x['username']); ?>? They will be able to sign in immediately.">
<input type="hidden" name="action" value="approve"><input type="hidden" name="id" value="<?php echo $x['id']; ?>">
<button type="submit" class="btn-act a-ok" title="Approve account"><svg class="act-icon"><use href="#a-check"/></svg></button>
</form>
<form method="post" class="act-form" data-guard="2" data-guard-title="Reject account" data-guard-msg="Reject <?php echo esc($x['username']); ?>? The pending account and its photo are removed permanently." data-guard-target="Account: <?php echo esc($x['username']); ?> (<?php echo esc(role_label($x['role'])); ?>)">
<input type="hidden" name="action" value="reject"><input type="hidden" name="id" value="<?php echo $x['id']; ?>">
<button type="submit" class="btn-act a-bad" title="Reject account"><svg class="act-icon"><use href="#a-down"/></svg></button>
</form>
<?php else: ?>
<form method="post" class="act-form" data-guard="1" data-guard-title="<?php echo $isAct?'Deactivate account':'Activate account'; ?>" data-guard-msg="<?php echo $isAct?'Deactivate':'Activate'; ?> <?php echo esc($x['username']); ?>?<?php echo $isAct?' Their login will stop working immediately.':''; ?>">
<input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?php echo $x['id']; ?>">
<button type="submit" class="btn-act <?php echo $isAct?'a-warn':'a-ok'; ?>" title="<?php echo $isAct?'Deactivate account':'Activate account'; ?>"><svg class="act-icon"><use href="#a-power"/></svg></button>
</form>
<form method="post" class="act-form" data-guard="2" data-guard-title="Delete account" data-guard-msg="Delete <?php echo esc($x['username']); ?> permanently? The last active owner is protected." data-guard-target="Account: <?php echo esc($x['username']); ?> (<?php echo esc(role_label($x['role'])); ?>)">
<input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?php echo $x['id']; ?>">
<button type="submit" class="btn-act a-bad" title="Delete account"><svg class="act-icon"><use href="#a-trash"/></svg></button>
</form>
<?php endif; ?>
</div></td>
</tr><?php endforeach; ?>
</tbody>
</table></div></div>
<?php foreach($users as $x):
  $uname = trim((string)($x['name'] ?? '')) ?: $x['username'];
  $isPend = (int)($x['pending'] ?? 0) === 1;
  $isAct = (int)$x['active'] === 1;
  $uid = 'USR-' . str_pad((string)$x['id'], 3, '0', STR_PAD_LEFT);
  $photo = trim((string)($x['photo'] ?? ''));
  $editing = $euOpen === (int)$x['id'];
  $canEdit = (int)$x['id'] !== (int)($_SESSION['admin_id'] ?? -1) && !($x['role']==='owner' && !is_owner());
  $selfAccount = (int)$x['id'] === (int)($_SESSION['admin_id'] ?? -1);
  $ev = function(string $k, string $fallback = '') use ($editing): string {
    return esc($editing ? (string)($_POST[$k] ?? $fallback) : $fallback);
  };
  $statusTxt = $isPend ? 'Pending' : ($isAct ? 'Active' : 'Inactive');
  $statusBadge = $isPend ? '<span class="badge st-pending">Pending</span>' : ($isAct ? '<span class="nights-chip">Active</span>' : '<span class="badge bg-secondary">Inactive</span>');
?>
<div class="modal fade" id="uv<?php echo $x['id']; ?>" tabindex="-1" aria-label="Account details for <?php echo esc($x['username']); ?>"><div class="modal-dialog modal-dialog-centered eavm eavm-sm"><div class="modal-content">
<div class="modal-header eavm-head"><span class="eavm-head__ic" aria-hidden="true"><svg class="nav-ic"><use href="#a-user"/></svg></span><div class="eavm-head__text"><span class="eavm-eyebrow"><?php echo $uid; ?></span><h5 class="modal-title serif">Account details</h5><p class="eavm-sub">@<?php echo esc($x['username']); ?></p></div><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button></div>
<div class="modal-body eavm-body">
<div class="d-flex align-items-center gap-3">
  <span class="set-avatar"><?php if($photo): ?><img src="../<?php echo esc($photo); ?>" alt=""><?php else: ?><?php echo esc(strtoupper(substr($uname,0,1))); ?><?php endif; ?></span>
  <div><h6 class="serif mb-0"><?php echo esc($uname); ?></h6><div class="small text-muted">@<?php echo esc($x['username']); ?></div><div class="mt-1 d-flex flex-wrap gap-2"><span class="badge <?php echo $x['role']==='owner'?'bg-primary':($x['role']==='admin'?'bg-info text-dark':'bg-secondary'); ?>"><?php echo esc(role_label($x['role'])); ?></span><?php echo $statusBadge; ?></div></div>
</div>
<div class="row g-3 mt-1">
  <div class="col-12 col-sm-6"><div class="eavm-hint mb-0">Email</div><b><?php echo $x['email']!==''?esc($x['email']):'<span class="text-muted">—</span>'; ?></b></div>
  <div class="col-12 col-sm-6"><div class="eavm-hint mb-0">Phone</div><b><?php echo $x['phone']!==''?esc($x['phone']):'<span class="text-muted">—</span>'; ?></b></div>
  <div class="col-12 col-sm-6"><div class="eavm-hint mb-0">Created</div><b><?php echo esc(fmt_dt($x['created_at'])); ?></b></div>
  <div class="col-12 col-sm-6"><div class="eavm-hint mb-0">Last sign-in</div><b><?php echo $x['last_login_at']?esc(fmt_dt($x['last_login_at'])):'<span class="text-muted">Never</span>'; ?></b></div>
</div>
<?php if($isPend): ?><p class="eavm-note mt-3 mb-0">This account is waiting for owner approval and cannot sign in yet.</p><?php endif; ?>
</div>
<div class="modal-footer eavm-foot"><p class="eavm-foot__note"><?php echo $canEdit?'Use the edit action to change details or reset the password.':($selfAccount?'Change your own details in Settings → My profile.':'Only the owner can change the owner account.'); ?></p><div class="eavm-actions"><button class="btn btn-secondary" type="button" data-bs-dismiss="modal">Close</button></div></div>
</div></div></div>

<?php if($canEdit): ?>
<div class="modal fade" id="ue<?php echo $x['id']; ?>" tabindex="-1" aria-label="Edit <?php echo esc($x['username']); ?>"><div class="modal-dialog modal-dialog-centered modal-dialog-scrollable eavm"><div class="modal-content">
<div class="modal-header eavm-head"><span class="eavm-head__ic" aria-hidden="true"><svg class="nav-ic"><use href="#a-edit"/></svg></span><div class="eavm-head__text"><span class="eavm-eyebrow"><?php echo $uid; ?></span><h5 class="modal-title serif">Edit user</h5><p class="eavm-sub">Same details as Settings → My profile.</p></div><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button></div>
<form method="post" enctype="multipart/form-data" autocomplete="off"><div class="modal-body eavm-body">
<input type="hidden" name="edit_user" value="<?php echo $x['id']; ?>">
<?php if($editing): ?><div class="nu-err" role="alert"><?php echo esc($euErr); ?><span class="nu-err__sub">Your own password and any new photo are not kept — please enter them again.</span></div><?php endif; ?>
<section class="eavm-sec">
  <div class="eavm-sec__head"><h6 class="eavm-sec__title">Photo</h6><p class="eavm-sec__hint">Shown in the sidebar, Users list and sign-in greeting.</p></div>
  <div class="set-avatar-row">
    <label class="set-avatar-pick" for="euPhoto<?php echo $x['id']; ?>" title="Choose a photo">
      <span class="set-avatar">
        <?php if($photo): ?><img id="euPrev<?php echo $x['id']; ?>" data-avatar-prev src="../<?php echo esc($photo); ?>" alt=""><?php else: ?><span data-avatar-initial><?php echo esc(strtoupper(substr($uname,0,1))); ?></span><img id="euPrev<?php echo $x['id']; ?>" data-avatar-prev src="" alt="" hidden><?php endif; ?>
        <span class="set-avatar-badge"><svg><use href="#a-camera"/></svg></span>
      </span>
      <span class="set-avatar-copy"><span class="btn btn-outline-ink btn-pill btn-sm">Choose a photo</span><span class="set-help">JPG, PNG or WebP up to 50 MB. Leave empty to keep the current photo.</span></span>
    </label>
    <input id="euPhoto<?php echo $x['id']; ?>" type="file" name="photo" accept="image/jpeg,image/png,image/webp" class="set-file" data-profile-photo data-current-image="<?php echo $photo?'../'.esc($photo):''; ?>" data-remove-current="remove_photo">
  </div>
  <?php if($photo): ?><label class="form-check set-check set-check-remove"><input class="form-check-input" type="checkbox" name="remove_photo" value="1" <?php echo $editing&&!empty($_POST['remove_photo'])?'checked':''; ?>> Remove the current photo</label><?php endif; ?>
</section>
<section class="eavm-sec">
  <div class="eavm-sec__head"><h6 class="eavm-sec__title">Person</h6><p class="eavm-sec__hint">How this person appears across the admin.</p></div>
  <div class="eavm-grid">
    <div class="eavm-field span-4"><label class="form-label" for="euFirst<?php echo $x['id']; ?>">First name</label><input id="euFirst<?php echo $x['id']; ?>" name="first_name" class="form-control" maxlength="80" required data-name-case value="<?php echo $ev('first_name',$x['first_name']??''); ?>"></div>
    <div class="eavm-field span-2"><label class="form-label" for="euMi<?php echo $x['id']; ?>">M.I.</label><input id="euMi<?php echo $x['id']; ?>" name="mi" class="form-control" maxlength="10" placeholder="A." data-mi-case value="<?php echo $ev('mi',$x['mi']??''); ?>"></div>
    <div class="eavm-field span-6"><label class="form-label" for="euLast<?php echo $x['id']; ?>">Last name</label><input id="euLast<?php echo $x['id']; ?>" name="last_name" class="form-control" maxlength="80" required data-name-case value="<?php echo $ev('last_name',$x['last_name']??''); ?>"></div>
    <div class="eavm-field span-6"><label class="form-label" for="euEmail<?php echo $x['id']; ?>">Email</label><input id="euEmail<?php echo $x['id']; ?>" type="email" name="email" class="form-control" maxlength="120" required value="<?php echo $ev('email',$x['email']??''); ?>"></div>
    <div class="eavm-field span-6"><label class="form-label" for="euUser<?php echo $x['id']; ?>">Username (used to sign in)</label><input id="euUser<?php echo $x['id']; ?>" name="username" class="form-control" maxlength="80" required value="<?php echo $ev('username',$x['username']); ?>"></div>
    <div class="eavm-field span-6"><label class="form-label" for="euPhone<?php echo $x['id']; ?>">Phone</label><input id="euPhone<?php echo $x['id']; ?>" name="phone" class="form-control" maxlength="30" required inputmode="tel" placeholder="0917 123 4567" data-ph-case value="<?php echo $ev('phone',$x['phone']??''); ?>"><small class="eavm-hint">Philippine mobile number.</small></div>
    <div class="eavm-field span-6"><label class="form-label" for="euRole<?php echo $x['id']; ?>">Role</label>
      <?php if($x['role']==='owner'): ?><input id="euRole<?php echo $x['id']; ?>" class="form-control" value="Owner" disabled><small class="eavm-hint">The owner role cannot be changed here.</small>
      <?php else: ?><select id="euRole<?php echo $x['id']; ?>" name="role" class="form-select"><option value="staff" <?php echo $ev('role',$x['role'])==='staff'?'selected':''; ?>>Staff</option><option value="admin" <?php echo $ev('role',$x['role'])==='admin'?'selected':''; ?>>Admin</option></select><small class="eavm-hint">Admin can also manage users and rooms; staff run day-to-day bookings.</small><?php endif; ?>
    </div>
  </div>
</section>
<section class="eavm-sec">
  <div class="eavm-sec__head"><h6 class="eavm-sec__title">Reset password <span class="text-muted">(optional)</span></h6><p class="eavm-sec__hint">Leave all three empty to keep the current password.</p></div>
  <div class="eavm-grid">
    <div class="eavm-field span-4"><label class="form-label" for="eu_cur<?php echo $x['id']; ?>">Your password</label><div class="input-group"><input id="eu_cur<?php echo $x['id']; ?>" type="password" name="current_password" class="form-control" autocomplete="current-password"><button class="btn btn-outline-secondary" type="button" data-toggle-pass="eu_cur<?php echo $x['id']; ?>" aria-label="Show password"><svg class="nav-ic"><use href="#a-eye"/></svg></button></div><small class="eavm-hint">Confirms it is you — not this user's password.</small></div>
    <div class="eavm-field span-4"><label class="form-label" for="eu_new<?php echo $x['id']; ?>">New password</label><div class="input-group"><input id="eu_new<?php echo $x['id']; ?>" type="password" name="new_password" class="form-control" autocomplete="new-password" data-pw-meter="euPw<?php echo $x['id']; ?>"><button class="btn btn-outline-secondary" type="button" data-toggle-pass="eu_new<?php echo $x['id']; ?>" aria-label="Show password"><svg class="nav-ic"><use href="#a-eye"/></svg></button></div><div class="pw-meter" id="euPw<?php echo $x['id']; ?>" hidden><span class="pw-bar"><i></i></span><span class="pw-txt"></span></div></div>
    <div class="eavm-field span-4"><label class="form-label" for="eu_con<?php echo $x['id']; ?>">Repeat new password</label><div class="input-group"><input id="eu_con<?php echo $x['id']; ?>" type="password" name="confirm_password" class="form-control" autocomplete="new-password"><button class="btn btn-outline-secondary" type="button" data-toggle-pass="eu_con<?php echo $x['id']; ?>" aria-label="Show password"><svg class="nav-ic"><use href="#a-eye"/></svg></button></div></div>
  </div>
  <p class="eavm-hint">Min 8 characters with uppercase, lowercase, a number and a special character. The new password takes effect the next time this person signs in.</p>
</section>
</div><div class="modal-footer eavm-foot">
  <p class="eavm-foot__note">Use Settings → My profile for your own account.</p>
  <div class="eavm-actions"><button class="btn btn-secondary" data-bs-dismiss="modal" type="button">Cancel</button><button class="btn btn-ocean">Save changes</button></div>
</div></form>
</div></div></div>
<?php endif; ?>
<?php endforeach; ?>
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
  [['data-name-case',titleCase],['data-mi-case',miFmt],['data-ph-case',phFmt]].forEach(function(p){
    document.querySelectorAll('['+p[0]+']').forEach(function(el){
      el.addEventListener('blur',function(){var v=p[1](el.value);if(v!==el.value)el.value=v;});
    });
  });
})();
</script>
<?php admin_shell_close(); ?>
