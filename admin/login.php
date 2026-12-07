<?php require_once __DIR__ . '/../config/session.php';
if(isset($_SESSION['admin'])){header('Location: dashboard.php');exit;}
require_once '../config/db.php'; require_once '../config/helpers.php';
$err='';
$now=time();
$maxAttempts=max(3,min(10,setting_int('login_max_attempts',5)));
$lockSeconds=max(10,min(600,setting_int('login_lock_seconds',30)));
$lockUntil=(int)($_SESSION['login_lock_until'] ?? 0);
$lockRemaining=max(0,$lockUntil-$now);
if($lockRemaining>0){
  $err='Too many attempts. Please wait '.$lockRemaining.' seconds and try again.';
}elseif($_SERVER['REQUEST_METHOD']==='POST'){
  $u=$_POST['username']??'';$p=$_POST['password']??'';
  $ip=$_SERVER['REMOTE_ADDR'] ?? '';
  $conn->query("DELETE FROM login_attempts WHERE updated_at < DATE_SUB(NOW(), INTERVAL 1 DAY)");
  // Throttle per username + IP in the database: a fresh cookie jar cannot reset it.
  $thr=$conn->prepare("SELECT locked_until FROM login_attempts WHERE username=? AND ip=?");
  $thr->bind_param('ss',$u,$ip);$thr->execute();
  $trow=$thr->get_result()->fetch_assoc();$thr->close();
  $dbLeft=($trow&&$trow['locked_until'])?max(0,strtotime($trow['locked_until'])-$now):0;
  if($dbLeft>0){
    $lockRemaining=$dbLeft;
    $err='Too many attempts. Please wait '.$dbLeft.' seconds and try again.';
  }else{
  $st=$conn->prepare("SELECT * FROM admins WHERE username=?");$st->bind_param('s',$u);$st->execute();
  $a=$st->get_result()->fetch_assoc();
  if($a&&password_verify($p,$a['password_hash'])&&($a['active']??1)==1&&(int)($a['pending']??0)===0){
    session_regenerate_id(true);
    unset($_SESSION['login_fails'],$_SESSION['login_lock_until']);
    $clear=$conn->prepare("DELETE FROM login_attempts WHERE username=? AND ip=?");
    $clear->bind_param('ss',$u,$ip);$clear->execute();$clear->close();
    $_SESSION['admin']=$a['username'];$_SESSION['admin_role']=$a['role']??'staff';$_SESSION['admin_id']=$a['id'];
    $_SESSION['last_activity']=time();
    $_SESSION['prev_login']=($a['last_login_at']??'') ?: '';
    $_SESSION['just_logged_in']=1;
    $stamp=$conn->prepare("UPDATE admins SET last_login_at=NOW() WHERE id=?");$stamp->bind_param('i',$a['id']);$stamp->execute();
    alert_signin($conn,$a);
    flash('Welcome back, '.($a['name'] ?: $a['username']).'.');
    $dest=(($a['start_page'] ?? 'dashboard')==='bookings')?'bookings.php':'dashboard.php?welcome=1';
    header('Location: '.$dest);exit;
  }
  $known=($a&&password_verify($p,$a['password_hash']));
  if($known&&(int)($a['pending']??0)===1){
    $err='This account is waiting for owner approval.';
  }elseif($known&&($a['active']??1)!=1){
    $err='This account is deactivated. Contact the owner.';
  }else{
    $up=$conn->prepare("INSERT INTO login_attempts (username,ip,fails,locked_until) VALUES (?,?,1,NULL)
                        ON DUPLICATE KEY UPDATE fails=fails+1,
                        locked_until=IF(fails>=?,DATE_ADD(NOW(),INTERVAL ? SECOND),locked_until)");
    $up->bind_param('ssii',$u,$ip,$maxAttempts,$lockSeconds);$up->execute();$up->close();
    $chk=$conn->prepare("SELECT locked_until FROM login_attempts WHERE username=? AND ip=?");
    $chk->bind_param('ss',$u,$ip);$chk->execute();
    $crow=$chk->get_result()->fetch_assoc();$chk->close();
    $left=($crow&&$crow['locked_until'])?max(0,strtotime($crow['locked_until'])-$now):0;
    if($left>0){
      $lockRemaining=$left;
      $err='Too many attempts. Please wait '.$left.' seconds and try again.';
    }else{
      $err='Invalid username or password.';
    }
  }
  }
}
?>
<!DOCTYPE html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,user-scalable=no">
<title>Admin Login - EAV's Homestay</title>
<link rel="icon" href="../assets/images/logo.jpg">
<link href="../assets/vendor/bootstrap.min.css?v=20251008" rel="stylesheet">
<link href="../assets/css/style.css?v=20261207j" rel="stylesheet">
<style>
.login-bg{position:fixed;inset:0;background:url('../assets/images/outside/Eavs Homestay Outside View angle 1.jpg') center/cover;filter:blur(6px) brightness(.75);transform:scale(1.05);}
.login-overlay{position:fixed;inset:0;background:linear-gradient(120deg,rgba(6,38,62,.75),rgba(10,74,122,.45));}
.login-wrap{position:relative;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:2rem;}
/* Floating toast (CPSC-style, never shifts the card) */
.toast-container{position:fixed;top:20px;left:50%;transform:translateX(-50%);z-index:9999;display:flex;flex-direction:column;align-items:center;gap:10px;pointer-events:none;}
.toast-card{pointer-events:auto;display:flex;align-items:center;gap:12px;min-width:300px;max-width:450px;padding:12px 16px;border-radius:10px;font-size:13px;font-weight:500;box-shadow:0 8px 20px rgba(0,0,0,.18);background:#fff;border:1px solid #e0e0e0;animation:toastIn .4s cubic-bezier(.175,.885,.32,1.275),toastOut .4s ease 3.5s forwards;}
.toast-card.toast-success{background:#d4edda;border-color:#c3e6cb;color:#155724;}
.toast-card.toast-error,.toast-card.toast-danger{background:#fdf7f7;border-color:#f5c6cb;color:#721c24;}
.toast-icon{font-size:16px;flex-shrink:0;}
.toast-message{flex:1;text-align:left;}
.toast-close{background:transparent;border:none;color:inherit;font-size:14px;cursor:pointer;opacity:.7;padding:0 4px;line-height:1;}
@keyframes toastIn{from{opacity:0;transform:translateY(-30px) scale(.9);}to{opacity:1;transform:none;}}
@keyframes toastOut{from{opacity:1;}to{opacity:0;transform:translateY(-20px) scale(.9);}}
</style>
</head>
<body>
<div class="login-bg"></div><div class="login-overlay"></div>
<div class="toast-container" id="toast-container">
<?php if($lockRemaining>0): ?><div class="toast-card toast-error toast-lock"><span class="toast-icon">✕</span><span class="toast-message">Too many attempts. Try again in <strong id="lockTimer" data-lock="<?php echo $lockRemaining; ?>"><?php echo gmdate('i:s',$lockRemaining); ?></strong>.</span><button type="button" class="toast-close" onclick="this.parentNode.remove()">✕</button></div>
<?php elseif($err): ?><div class="toast-card toast-error"><span class="toast-icon">✕</span><span class="toast-message"><?php echo htmlspecialchars($err); ?></span><button type="button" class="toast-close" onclick="this.parentNode.remove()">✕</button></div>
<?php endif; ?>
<?php if(isset($_GET['out'])): ?><div class="toast-card toast-success"><span class="toast-icon">✓</span><span class="toast-message">You're signed out. See you soon.</span><button type="button" class="toast-close" onclick="this.parentNode.remove()">✕</button></div><?php endif; ?>
<?php if(isset($_GET['expired'])): ?><div class="toast-card toast-error"><span class="toast-icon">✕</span><span class="toast-message">Your session ended because it was idle. Please sign in again.</span><button type="button" class="toast-close" onclick="this.parentNode.remove()">✕</button></div><?php endif; ?>
<?php if(isset($_GET['revoked'])): ?><div class="toast-card toast-error"><span class="toast-icon">✕</span><span class="toast-message">That account is no longer active. Contact the owner.</span><button type="button" class="toast-close" onclick="this.parentNode.remove()">✕</button></div><?php endif; ?>
</div>
<div class="login-wrap"><div class="login-card">
<img src="../assets/images/logo.jpg" alt="EAV's Homestay logo" class="login-logo">
<p class="eyebrow text-center" style="color:var(--ocean2)">EAV's Homestay • Owner Only</p>
<h2 class="serif text-center">Welcome Back</h2>
<p class="text-muted text-center">Sign in to manage bookings.</p>
<form method="post" autocomplete="off" id="loginForm">
<label class="form-label" for="username">Username</label>
<div class="auth-field">
<svg class="field-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21a8 8 0 0 0-16 0"/><circle cx="12" cy="7" r="4"/></svg>
<input id="username" name="username" class="form-control" placeholder="Username" required autocomplete="off" autocapitalize="none" spellcheck="false" value="">
</div>
<label class="form-label mt-2" for="password">Password</label>
<div class="auth-field">
<svg class="field-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
<input id="password" type="password" name="password" class="form-control" placeholder="••••••••" required autocomplete="new-password">
<button type="button" class="pw-toggle" aria-label="Show password" aria-pressed="false">
<svg class="ic-eye" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6-10-6-10-6Z"/><circle cx="12" cy="12" r="2.6"/></svg>
<svg class="ic-eye-off" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" hidden><path d="m3 3 18 18"/><path d="M10.6 6.2A10.4 10.4 0 0 1 12 6c6.5 0 10 6 10 6a17.4 17.4 0 0 1-3 3.6"/><path d="M6.2 6.7C3.6 8.5 2 12 2 12s3.5 6 10 6c1.4 0 2.6-.3 3.7-.7"/></svg>
</button>
</div>
<div class="auth-hint" id="capsHint" hidden>Caps Lock is on.</div>
<button class="btn btn-ocean btn-pill btn-arrow w-100 mt-3" id="loginBtn"><span>Login</span></button></form>
<a href="../index.php" class="auth-back">← Back to site</a>
</div></div>
<script src="../assets/vendor/bootstrap.bundle.min.js"></script>
<script>
document.querySelectorAll('#toast-container .toast-card:not(.toast-lock)').forEach(function(t){setTimeout(function(){t.style.transition='opacity .4s ease,transform .4s ease';t.style.opacity='0';t.style.transform='translateY(-20px) scale(.9)';setTimeout(function(){if(t.parentNode)t.remove();},400);},4000);});
(function(){
var form=document.getElementById('loginForm'),btn=document.getElementById('loginBtn'),pw=document.getElementById('password');
form.addEventListener('submit',function(){btn.disabled=true;btn.querySelector('span').textContent='Signing you in…';});
document.querySelector('.pw-toggle').addEventListener('click',function(){var show=pw.type==='password';pw.type=show?'text':'password';this.setAttribute('aria-pressed',show?'true':'false');this.setAttribute('aria-label',show?'Hide password':'Show password');this.querySelector('.ic-eye').toggleAttribute('hidden',show);this.querySelector('.ic-eye-off').toggleAttribute('hidden',!show);pw.focus();});
var hint=document.getElementById('capsHint');
pw.addEventListener('keyup',function(e){if(typeof e.getModifierState==='function')hint.hidden=!e.getModifierState('CapsLock');});
pw.addEventListener('blur',function(){hint.hidden=true;});
var t=document.getElementById('lockTimer');
if(t){var left=parseInt(t.getAttribute('data-lock'),10)||0;btn.disabled=true;btn.querySelector('span').textContent='Please wait…';
var tick=function(){left--;if(left<=0){clearInterval(iv);t.closest('.toast-message').textContent='You can try again now.';btn.disabled=false;btn.querySelector('span').textContent='Login';setTimeout(function(){var c=t.closest('.toast-card');if(c)c.querySelector('.toast-close').click();},2500);return;}var m=Math.floor(left/60),s=left%60;t.textContent=m+':'+(s<10?'0':'')+s;};
var iv=setInterval(tick,1000);}
// Lock pinch/double-tap zoom on phones (v0.24.0); Safari ignores user-scalable=no.
var stopZoom=function(e){e.preventDefault();};
document.addEventListener('touchstart',function(e){if(e.touches&&e.touches.length>1)e.preventDefault();},{passive:false});
document.addEventListener('gesturestart',stopZoom,{passive:false});
document.addEventListener('gesturechange',stopZoom,{passive:false});
document.addEventListener('touchmove',function(e){if(e.touches&&e.touches.length>1)e.preventDefault();},{passive:false});
})();
</script>
</body></html>
