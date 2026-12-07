<?php require_once 'auth.php'; require_once '../config/db.php'; require_once '../config/helpers.php'; require_once '../config/money.php'; require_once '../config/booking-save.php'; require_once 'layout.php'; require_once '../includes/booking-receipt.php';
$actor = $_SESSION['admin'] ?? 'admin';
money_expire_stale_holds($conn);
$msg='';
$_SESSION['booking_csrf'] ??= bin2hex(random_bytes(32));
$bookingCsrf = $_SESSION['booking_csrf'];
if ($_SERVER['REQUEST_METHOD']==='POST' && (isset($_POST['edit_id']) || isset($_POST['record_payment']) || isset($_POST['cancel_booking']))
    && (!is_string($_POST['booking_csrf'] ?? null) || !hash_equals($bookingCsrf, $_POST['booking_csrf']))) {
  http_response_code(403);
  exit('This form expired. Reload the booking page and try again.');
}

// Status actions (no money moves here; Declined now goes through the refund modal).
// POST only, behind the one-step confirm — a GET link could be replayed by a refresh.
if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['booking_action'],$_POST['id'])){
  $id=(int)$_POST['id']; $a=$_POST['booking_action'];
  $allowed=['Completed','CheckedIn','CheckedOut'];
  $labels=['Completed'=>'Marked Completed.','CheckedIn'=>'Guest checked in.','CheckedOut'=>'Guest checked out.'];
  if(in_array($a,$allowed,true)){
    if($a==='CheckedIn'){
      $b=$conn->query("SELECT b.*,r.room_name FROM bookings b JOIN rooms r ON r.id=b.room_id WHERE b.id=$id")->fetch_assoc();
      if($b && !is_room_available($conn,$b['room_id'],$b['check_in'],$b['check_out'],$id)) $msg='Cannot check in: dates now overlap another confirmed booking.';
      else {
        $conn->query("UPDATE bookings SET booking_status='CheckedIn' WHERE id=$id");
        money_event($conn,$id,'status',0,null,null,null,'Guest checked in.',$actor);
        $sent=$b ? booking_checkin_mail($b) : false;
        flash($labels[$a].($sent?' Check-in email sent.':' Check-in email could not be sent.'));
        header('Location: bookings.php'); exit;
      }
    } else {
      $conn->query("UPDATE bookings SET booking_status='".$conn->real_escape_string($a)."' WHERE id=$id");
      money_event($conn,$id,'status',0,null,null,null,$labels[$a],$actor);
      $note='';
      if($a==='CheckedOut'){
        $b=$conn->query("SELECT b.*,r.room_name FROM bookings b JOIN rooms r ON r.id=b.room_id WHERE b.id=$id")->fetch_assoc();
        if($b) $note=booking_checkout_mail($b)?' Check-out email sent.':' Check-out email could not be sent.';
      }
      flash(($labels[$a] ?? 'Updated.').$note); header('Location: bookings.php'); exit;
    }
  }
}

// Staff verifies a payment (the only way amount_paid ever goes up).
if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['record_payment'])){
  $id=(int)$_POST['record_payment'];
  $amount=money_payment_amount($_POST['amount']??'');
  $method=$_POST['method']??'';
  $ref=is_string($_POST['reference']??null)?trim($_POST['reference']):'';
  $note=is_string($_POST['note']??null)?trim($_POST['note']):'';
  $b=$conn->query("SELECT * FROM bookings WHERE id=$id")->fetch_assoc();
  $proof=null;
  $paymentAction=$_POST['payment_action']??'';
  if(!$b) $msg='Booking not found.';
  elseif(($problem=money_payment_action_problem($b,$paymentAction))!=='') $msg=$problem;
  elseif(!in_array($method,['GCash','Bank'],true)) $msg='Choose GCash or Bank transfer.';
  elseif($amount===null || $amount<=0) $msg='Enter a valid amount greater than zero, for example 3,000.00.';
  elseif(!preg_match('/^.{0,2000}$/us',$note)) $msg='Keep the payment note within 2,000 characters.';
  elseif(strlen($ref)>100) $msg='Keep the reference number within 100 characters.';
  elseif(!isset($_POST['expected_paid']) || !is_numeric($_POST['expected_paid']) || (float)$_POST['expected_paid'] < 0) $msg='Refresh the booking list before recording a payment.';
  elseif($paymentAction==='verify' && !empty($_FILES['proof']['name'])) $msg='The original booking proof cannot be replaced.';
  elseif($paymentAction==='verify' && abs($amount-min((float)$b['reservation_fee'],(float)$b['total_amount']))>0.004) $msg='Verify only the stored reservation fee. Refresh the booking list.';
  else{
    if($paymentAction==='record' && !empty($_FILES['proof']['name'])){
      $pErr='';
      $proof=money_store_proof($_FILES['proof'],$pErr,'staff');
      if($pErr) $msg=$pErr;
    }
    if(!$msg && $paymentAction==='record' && !$proof) $msg='Attach the proof for this new payment.';
    if(!$msg){
      $res=money_record_payment($conn,$id,$amount,$method,$ref,$proof,$note,$actor,null,(float)$_POST['expected_paid'],$paymentAction);
      if($res['ok']){
        $receiptBooking=$res['booking'];
        $receiptBooking['room_name']=$conn->query('SELECT room_name FROM rooms WHERE id='.(int)$receiptBooking['room_id'])->fetch_assoc()['room_name'];
        $sent=$paymentAction==='record'
          ? booking_payment_mail($receiptBooking,$res['applied'],$method)
          : booking_receipt_mail($receiptBooking,$res['applied'],$method);
        $mailLabel=$paymentAction==='record'?'payment confirmation email':'payment receipt email';
        flash($res['msg'].($sent?' The '.$mailLabel.' was submitted for delivery.':' The '.$mailLabel.' could not be sent; use See details and Save as PNG to share a copy.'));
        header('Location: bookings.php'); exit;
      }
      $msg=$res['msg'];
    }
    if($msg && $proof) image_delete($proof);
  }
}

// Refund evidence belongs to the refund event, not the original booking proof.
if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['cancel_booking'])){
  $id=(int)$_POST['cancel_booking'];
  $reason=$_POST['cancel_reason']??'';
  $method=$_POST['refund_method']??'';
  $note=is_string($_POST['cancel_note']??null)?trim($_POST['cancel_note']):'';
  $expectedPaid=money_payment_amount($_POST['expected_paid']??'');
  $proof=null;
  $b=$conn->query("SELECT * FROM bookings WHERE id=$id")->fetch_assoc();
  if(!$b) $msg='Booking not found.';
  elseif(!in_array($reason,['guest','homestay'],true)) $msg='Choose who cancelled the booking.';
  elseif($expectedPaid===null || abs($expectedPaid-(float)$b['amount_paid'])>0.004) $msg='Payment history changed. Refresh and review the refund before trying again.';
  elseif(!preg_match('/^.{1,200}$/us',$note)) $msg='Enter a reason within 200 characters.';
  else{
    $preview=$reason==='homestay'?(float)$b['amount_paid']:refundable_on_cancel($b['total_amount'],$b['amount_paid'],$b['reservation_fee']);
    if($preview>0 && !is_owner()) $msg='Only the owner can issue a refund.';
    elseif($preview>0 && !in_array($method,['GCash','Bank'],true)) $msg='Choose GCash or Bank transfer.';
    elseif($preview>0 && (!is_string($_POST['admin_password']??null) || !admin_password_ok($conn,$_POST['admin_password']))) $msg='Wrong password — the booking was not cancelled.';
    else{
      if($preview>0){
        $pErr='';
        $proof=money_store_proof($_FILES['refund_proof']??[],$pErr,'refund');
        if(!$proof) $msg=$pErr ?: 'Attach proof of the refund transfer.';
      }
      if(!$msg){
        $res=money_cancel_booking($conn,$id,$reason,$method,$proof,$note,$actor,$expectedPaid);
        if($res['ok']){
          $cancelBooking=$b;
          $cancelBooking['room_name']=$conn->query('SELECT room_name FROM rooms WHERE id='.(int)$b['room_id'])->fetch_assoc()['room_name'];
          $sent=booking_cancel_mail($cancelBooking,$reason,(float)$res['refund'],$method,$note);
          flash($res['msg'].($sent?' Cancellation email sent.':' Cancellation email could not be sent.'));
          header('Location: bookings.php'); exit;
        }
        $msg=$res['msg'];
      }
      if($msg && $proof) image_delete($proof);
    }
  }
}

// Walk-in booking: created, then the payment is verified in the same request.
if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['new_booking'])){
  $room_id=(int)$_POST['room_id']; $name=trim($_POST['guest_name']??''); $phone=trim($_POST['phone']??'');
  $email=trim($_POST['email']??'');
  $g=(int)($_POST['num_guests']??2); $ci=$_POST['check_in']??''; $co=$_POST['check_out']??'';
  $ptype='Advance'; // guest rule: advance only, the balance is settled on arrival
  $pm=in_array($_POST['payment_method']??'GCash',['GCash','Bank'],true)?$_POST['payment_method']:'GCash';
  $rm=$conn->query("SELECT * FROM rooms WHERE id=$room_id")->fetch_assoc();
  $proof=null; $pErr='';
  if(!empty($_FILES['walkin_proof']['name'])) $proof=money_store_proof($_FILES['walkin_proof'],$pErr,'walkin');
  $phoneNorm=ph_phone($phone);
  if(strlen($name)<2)$msg='Enter guest name.';
  elseif(!filter_var($email,FILTER_VALIDATE_EMAIL))$msg='Enter a valid email address for the receipt.';
  elseif($phoneNorm===null)$msg='Enter a valid PH mobile number (11 digits, e.g. 0917 123 4567).';
  elseif(!valid_ymd($ci)||!valid_ymd($co))$msg='Enter valid check-in and check-out dates.';
  elseif($ci>=$co)$msg='Check-out must be after check-in.';
  elseif(!$rm||($rm['status']??'active')!=='active')$msg='Room is not active.';
  elseif($g<1||$g>(int)($rm['capacity']??10))$msg='Guests must be between 1 and '.(int)($rm['capacity']??10).'.';
  elseif(!$proof)$msg=$pErr ?: 'Attach a photo of the payment as evidence.';
  else {
    $phone=$phoneNorm;
    $total=nights_between($ci,$co)*(float)$rm['price_per_night'];
    $fee=policy_fee();
    $payNow=min($fee,$total);
    $conn->begin_transaction();
    $lock=$conn->prepare('SELECT id FROM rooms WHERE id=? FOR UPDATE'); $lock->bind_param('i',$room_id);
    $lock->execute(); $lock->get_result()->fetch_assoc();
    if(!is_room_available($conn,$room_id,$ci,$co)){
      $conn->rollback(); $msg='Those dates are already booked for that room.';
    } else {
      $st=$conn->prepare("INSERT INTO bookings (room_id,guest_name,phone,email,num_guests,check_in,check_out,total_amount,reservation_fee,amount_paid,payment_type,payment_method,payment_status,proof_image,booking_status,hold_expires_at) VALUES (?,?,?,?,?,?,?,?,?,0,?,?,'Unpaid',?,'Confirmed',NULL)");
      $st->bind_param('isssissddsss',$room_id,$name,$phone,$email,$g,$ci,$co,$total,$fee,$ptype,$pm,$proof);
      $st->execute(); $bid=$st->insert_id;
      money_event($conn,$bid,'created',0,$pm,null,$proof,'Walk-in booking created at the front desk.','staff');
      $conn->commit();
      alert_new_booking($conn, $bid, 'walk-in');
      $res=money_record_payment($conn,$bid,$payNow,$pm,null,$proof,'Walk-in payment received and verified.',$actor);
      if($res['ok']){
        $receiptBooking=$res['booking']; $receiptBooking['room_name']=$rm['room_name'];
        $_SESSION['booking_mail_sent'][$bid] = booking_receipt_mail($receiptBooking,$res['applied'],$pm) ? 'sent' : 'failed';
        header('Location: ../booking-success.php?id='.$bid); exit;
      }
      flash('Walk-in booking created, but the payment could not be recorded: '.$res['msg'],'error');
      header('Location: bookings.php'); exit;
    }
  }
}

if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['edit_id'])){
  $mode=is_string($_POST['booking_change']??null)?$_POST['booking_change']:'';
  $res=booking_save_changes($conn,(int)$_POST['edit_id'],$mode,$_POST,$actor);
  if($res['ok']){ flash($res['msg']); header('Location: bookings.php'); exit; }
  $msg=$res['msg'];
}

// Search + filter (prepared, no warnings)
$q=trim($_GET['q']??''); $f=$_GET['filter']??'all'; $rm=(int)($_GET['room']??0);
$allowed_f=['all','verify','Confirmed','Declined','Completed','CheckedIn','CheckedOut'];
if(!in_array($f,$allowed_f,true)) $f='all';
$where=["1"]; $types=''; $params=[];
if($f==='verify'){$where[]="b.booking_status='Confirmed' AND b.payment_verified_at IS NULL";}
elseif($f!=='all'){$where[]="b.booking_status=?";$types.='s';$params[]=$f;}
if($rm>0){$where[]="b.room_id=?";$types.='i';$params[]=$rm;}
if($q!==''){$where[]="(b.guest_name LIKE ? OR b.phone LIKE ?)";$types.='ss';$like="%$q%";$params[]=$like;$params[]=$like;}
$sql="SELECT b.*,r.room_name,r.image_urls,r.profile_image,r.capacity,r.price_per_night FROM bookings b JOIN rooms r ON r.id=b.room_id WHERE ".implode(' AND ',$where)." ORDER BY b.created_at DESC, b.id DESC";
$st=$conn->prepare($sql); if($types){$st->bind_param($types,...$params);} $st->execute();
$rows=$st->get_result()->fetch_all(MYSQLI_ASSOC);
$rooms=$conn->query("SELECT id,room_name FROM rooms ORDER BY id")->fetch_all(MYSQLI_ASSOC);
$activeRooms=$conn->query("SELECT id,room_name,capacity,price_per_night FROM rooms WHERE status='active' ORDER BY id")->fetch_all(MYSQLI_ASSOC);
// A failed walk-in POST re-opens the modal with the typed values (success redirects).
$nbOpen=($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['new_booking']) && $msg!=='');
$nbVal=function($k,$d='') use ($nbOpen){ return $nbOpen ? esc((string)($_POST[$k]??$d)) : esc($d); };
admin_shell_open('Booking','book',false,false,'paper');
echo '<link rel="stylesheet" href="../assets/css/receipt.css?v=20261207n"><script defer src="../assets/js/receipt.js?v=20261207n"></script><script defer src="../assets/js/booking-desk.js?v=20261208b"></script>';
admin_strip('Booking','Manage reservations', '');

// KPIs (global pipeline — ignore search/filter)
$kToday=date('Y-m-d');
$kArriving=(int)$conn->query("SELECT COUNT(*) c FROM bookings WHERE booking_status='Confirmed' AND check_in='$kToday'")->fetch_assoc()['c'];
$kConfirmed=(int)$conn->query("SELECT COUNT(*) c FROM bookings WHERE booking_status='Confirmed'")->fetch_assoc()['c'];
$kIn=(int)$conn->query("SELECT COUNT(*) c FROM bookings WHERE booking_status IN ('Confirmed','CheckedIn') AND check_in='$kToday'")->fetch_assoc()['c'];
$kOut=(int)$conn->query("SELECT COUNT(*) c FROM bookings WHERE booking_status IN ('Confirmed','CheckedIn') AND check_out='$kToday'")->fetch_assoc()['c'];
$kMove=$kIn+$kOut;
$kUnpaid=$conn->query("SELECT COUNT(*) c, COALESCE(SUM(total_amount-amount_paid),0) s FROM bookings WHERE payment_status<>'Fully Paid' AND booking_status<>'Declined'")->fetch_assoc();
$kUnpaidN=(int)$kUnpaid['c']; $kUnpaidS=(float)$kUnpaid['s'];
$kVerify=(int)$conn->query("SELECT COUNT(*) c FROM bookings WHERE booking_status='Confirmed' AND payment_verified_at IS NULL")->fetch_assoc()['c'];
$kPaidN=(int)$conn->query("SELECT COUNT(*) c FROM bookings WHERE payment_status='Fully Paid'")->fetch_assoc()['c'];
$kTot=(int)$conn->query("SELECT COUNT(*) c FROM bookings")->fetch_assoc()['c'];
$kBySt=$conn->query("SELECT booking_status s,COUNT(*) c FROM bookings GROUP BY booking_status")->fetch_all(MYSQLI_ASSOC);
$kStParts=[]; foreach($kBySt as $r)$kStParts[]=(int)$r['c'].' '.$r['s'];
$kMap=[]; foreach($kBySt as $r)$kMap[$r['s']]=(int)$r['c'];
$chipUrl=function($v) use ($q,$rm){
  return 'bookings.php?filter='.$v.($q!==''?'&q='.urlencode($q):'').($rm>0?'&room='.$rm:'');
};
?>
<div class="row g-3 mb-3">
  <div class="col-6 col-xl-3"><div class="kpi-card glass has-link">
    <div class="kpi-main"><span class="kpi-badge tone-cyan"><svg class="kpi-icon"><use href="#k-inbox"/></svg></span>
      <div class="kpi-text"><div class="kpi-title">Arriving Today</div><div class="kpi-value" data-count="<?php echo $kArriving; ?>"><?php echo $kArriving; ?></div></div></div>
    <div class="kpi-foot"><?php echo $kConfirmed; ?> confirmed &amp; upcoming<span class="kpi-go">View →</span></div>
    <a class="stretched-link" href="bookings.php?filter=Confirmed" aria-label="View confirmed bookings"></a>
  </div></div>
  <div class="col-6 col-xl-3"><div class="kpi-card glass">
    <div class="kpi-main"><span class="kpi-badge tone-green"><svg class="kpi-icon"><use href="#i-bell"/></svg></span>
      <div class="kpi-text"><div class="kpi-title">Today's Movements</div><div class="kpi-value" data-count="<?php echo $kMove; ?>"><?php echo $kMove; ?></div></div></div>
    <div class="kpi-foot"><?php echo $kIn; ?> arrivals · <?php echo $kOut; ?> departures</div>
  </div></div>
  <div class="col-6 col-xl-3"><div class="kpi-card glass has-link">
    <div class="kpi-main"><span class="kpi-badge tone-wood"><svg class="kpi-icon"><use href="#k-peso"/></svg></span>
      <div class="kpi-text"><div class="kpi-title">Money to Collect</div><div class="kpi-value kpi-value-money"><?php echo peso($kUnpaidS); ?></div></div></div>
    <div class="kpi-foot"><?php echo $kUnpaidN; ?> booking<?php echo $kUnpaidN===1?'':'s'; ?> · <?php echo $kVerify; ?> awaiting verification · <?php echo $kPaidN; ?> fully paid<?php if($kVerify): ?><span class="kpi-go">Verify →</span><?php endif; ?></div>
    <?php if($kVerify): ?><a class="stretched-link" href="bookings.php?filter=verify" aria-label="Verify payments"></a><?php endif; ?>
  </div></div>
  <div class="col-6 col-xl-3"><div class="kpi-card glass has-link">
    <div class="kpi-main"><span class="kpi-badge"><svg class="kpi-icon"><use href="#i-book"/></svg></span>
      <div class="kpi-text"><div class="kpi-title">Total Bookings</div><div class="kpi-value" data-count="<?php echo $kTot; ?>"><?php echo $kTot; ?></div></div></div>
    <div class="kpi-foot"><?php echo esc(implode(' · ',$kStParts)); ?><span class="kpi-go">View all →</span></div>
    <a class="stretched-link" href="bookings.php" aria-label="View all bookings"></a>
  </div></div>
</div>
<?php echo toast_script($msg, 'error'); ?>
<?php if($nbOpen): ?><script>document.addEventListener('DOMContentLoaded',function(){var m=document.getElementById('newBook');if(m&&window.bootstrap)bootstrap.Modal.getOrCreateInstance(m).show();});</script><?php endif; ?>
<div class="ad-card glass tool-card book-toolbar">
<div class="status-chips" aria-label="Filter by status">
<?php $chips=['all'=>'All','verify'=>'To verify','Confirmed'=>'Confirmed','CheckedIn'=>'Checked in','CheckedOut'=>'Checked out','Completed'=>'Completed','Declined'=>'Declined'];
foreach($chips as $v=>$lbl): $cnt=$v==='all'?$kTot:($v==='verify'?$kVerify:($kMap[$v]??0)); ?>
<a class="status-chip<?php echo $f===$v?' on':''; ?>" href="<?php echo esc($chipUrl($v)); ?>"><?php echo $lbl; ?><b><?php echo $cnt; ?></b></a>
<?php endforeach; ?>
</div>
<div class="toolbelt">
  <form method="get" data-toast-form class="tool-left">
    <input name="q" class="form-control" placeholder="Search guest / phone" value="<?php echo esc($q); ?>">
    <input type="hidden" name="filter" value="<?php echo esc($f); ?>"><input type="hidden" name="room" value="<?php echo $rm; ?>">
    <button class="icon-btn" title="Search"><svg class="nav-ic"><use href="#i-search"/></svg></button>
    <a href="bookings.php" title="Refresh" class="icon-btn"><svg class="nav-ic"><use href="#i-refresh"/></svg></a>
  </form>
  <div class="tool-right">
  <div class="filter-wrap">
    <button type="button" class="icon-btn filter-btn" aria-expanded="false" title="Filter"><svg class="nav-ic"><use href="#i-filter"/></svg></button>
    <div class="filter-panel"><form method="get" class="row g-2">
      <input type="hidden" name="q" value="<?php echo esc($q); ?>">
      <div class="col-12"><label class="form-label">Status</label><select name="filter" class="form-select">
        <?php foreach(['all'=>'All','verify'=>'Awaiting verification','Confirmed'=>'Confirmed','CheckedIn'=>'Checked in','CheckedOut'=>'Checked out','Completed'=>'Completed','Declined'=>'Declined'] as $v=>$lbl): ?>
        <option value="<?php echo $v; ?>" <?php echo $f===$v?'selected':''; ?>><?php echo $lbl; ?></option>
        <?php endforeach; ?>
      </select></div>
      <div class="col-12"><label class="form-label">Room</label><select name="room" class="form-select"><option value="0">All rooms</option>
        <?php foreach($rooms as $r): ?><option value="<?php echo $r['id']; ?>" <?php echo $rm==$r['id']?'selected':''; ?>><?php echo esc($r['room_name']); ?></option><?php endforeach; ?>
      </select></div>
      <div class="col-6"><button class="btn btn-ocean w-100">Apply</button></div>
      <div class="col-6"><a href="bookings.php" class="btn btn-secondary w-100">Reset</a></div>
    </form></div>
  </div>
  <button class="btn btn-eav-cta" data-bs-toggle="modal" data-bs-target="#newBook"><svg class="nav-ic"><use href="#i-plus"/></svg> New booking</button>
  </div>
</div></div>

<!-- Walk-in booking: money is received at the desk, so it is verified immediately. -->
<div class="modal fade" id="newBook" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable eavm"><div class="modal-content">
<div class="modal-header eavm-head">
  <span class="eavm-head__ic" aria-hidden="true"><svg class="nav-ic"><use href="#i-book"/></svg></span>
  <div class="eavm-head__text">
    <span class="eavm-eyebrow">Booking desk</span>
    <h5 class="modal-title serif">New walk-in booking</h5>
    <p class="eavm-sub">For a guest already at the homestay — the payment is received and verified at the desk.</p>
  </div>
  <button class="btn-close" data-bs-dismiss="modal" type="button" aria-label="Close"></button>
</div>
<form method="post" enctype="multipart/form-data"><div class="modal-body eavm-body">
<input type="hidden" name="new_booking" value="1">
<?php if($nbOpen): ?><div class="nu-err" role="alert"><?php echo esc($msg); ?><span class="nu-err__sub">Nothing was saved — check the details and pick the payment proof again.</span></div><?php endif; ?>
<section class="eavm-sec">
  <div class="eavm-sec__head"><h6 class="eavm-sec__title">Stay</h6><p class="eavm-sec__hint">Room and dates are reserved as soon as you save.</p></div>
  <div class="eavm-grid">
    <div class="eavm-field span-6"><label class="form-label" for="nb_room">Room</label><select id="nb_room" name="room_id" class="form-select"><?php foreach($activeRooms as $r): ?><option value="<?php echo $r['id']; ?>" <?php echo ($nbOpen && (int)($_POST['room_id']??0)===(int)$r['id'])?'selected':''; ?>><?php echo esc($r['room_name']); ?></option><?php endforeach; ?></select></div>
    <div class="eavm-field span-6"><label class="form-label" for="nb_guests">Guests</label><input id="nb_guests" type="number" name="num_guests" class="form-control" min="1" max="10" value="<?php echo $nbVal('num_guests','2'); ?>" required></div>
    <div class="eavm-field span-6"><label class="form-label" for="nb_ci">Check-in</label><input id="nb_ci" type="date" name="check_in" class="form-control" required value="<?php echo $nbVal('check_in',date('Y-m-d')); ?>"></div>
    <div class="eavm-field span-6"><label class="form-label" for="nb_co">Check-out</label><input id="nb_co" type="date" name="check_out" class="form-control" required value="<?php echo $nbVal('check_out',date('Y-m-d',strtotime('+1 day'))); ?>"></div>
    <div class="eavm-field span-6"><label class="form-label" for="nb_guest">Guest name</label><input id="nb_guest" name="guest_name" class="form-control" required value="<?php echo $nbVal('guest_name'); ?>"></div>
    <div class="eavm-field span-6"><label class="form-label" for="nb_phone">Contact number</label><input id="nb_phone" name="phone" class="form-control" required inputmode="numeric" maxlength="17" data-ph-phone value="<?php echo $nbVal('phone'); ?>" placeholder="0917 123 4567"></div>
    <div class="eavm-field span-12"><label class="form-label" for="nb_email">Email</label><input id="nb_email" type="email" name="email" class="form-control" required value="<?php echo $nbVal('email'); ?>" placeholder="guest@email.com"><small class="eavm-hint">Used only to email the receipt.</small></div>
  </div>
</section>
<section class="eavm-sec">
  <div class="eavm-sec__head"><h6 class="eavm-sec__title">Payment</h6><p class="eavm-sec__hint">Reservation fee only — GCash or bank transfer, proof required.</p></div>
  <div class="eavm-grid">
    <div class="eavm-field span-6"><label class="form-label" for="nb_ptype">Amount due now</label><input id="nb_ptype" class="form-control" value="Reservation fee — <?php echo peso(policy_fee()); ?> (non-refundable)" readonly><small class="eavm-hint">Same rule as the guest page: the fee locks the dates; the balance is settled on arrival.</small></div>
    <div class="eavm-field span-6"><label class="form-label" for="nb_pmethod">Method</label><select id="nb_pmethod" name="payment_method" class="form-select"><?php foreach(['GCash'=>'GCash','Bank'=>'Bank transfer'] as $mv=>$ml): ?><option value="<?php echo $mv; ?>" <?php echo ($nbOpen && ($_POST['payment_method']??'')===$mv)?'selected':''; ?>><?php echo $ml; ?></option><?php endforeach; ?></select></div>
    <div class="eavm-field span-12 eavm-field--file"><label class="form-label" for="nb_proof">Payment proof</label><input id="nb_proof" type="file" name="walkin_proof" accept="image/*" class="form-control" required><small class="eavm-hint">jpg / png / webp, up to 50MB. Kept with the booking for the money history.</small></div>
  </div>
</section>
</div><div class="modal-footer eavm-foot">
  <p class="eavm-foot__note">Saving marks the payment <b>verified</b> and blocks the dates.</p>
  <div class="eavm-actions"><button class="btn btn-secondary" data-bs-dismiss="modal" type="button">Cancel</button><button class="btn btn-ocean">Create &amp; verify payment</button></div>
</div></form>
</div></div></div>

<div class="ad-card glass book-table bookings-grid"><div class="table-responsive"><table class="table table-sm align-middle book-table">
<thead><tr><th class="c-client">Client Number</th><th class="c-guest">Guest</th><th>Room</th><th>Dates / Duration</th><th>Pay</th><th>Total</th><th>Proof</th><th>Status</th><th>Actions</th></tr></thead>
<tbody>
<?php if(!$rows): ?><tr><td colspan="9" class="empty-cell"><div class="empty-state"><svg class="empty-ic"><use href="#i-book"/></svg><b>No bookings match</b><span>Try a different status, room, or search term.</span><a href="bookings.php">Clear filters</a></div></td></tr><?php endif; ?>
<?php foreach($rows as $b): $nn=nights_between($b['check_in'],$b['check_out']);
  $balance=money_balance($b); $verified=money_is_verified($b); $holdTxt=money_hold_text($b);
  $paymentSummary=booking_payment_summary($b); $pending=$paymentSummary['pending'];
  $clientNo='Client-'.str_pad((string)$b['id'],3,'0',STR_PAD_LEFT);
  $ptLabel=$b['payment_status']==='Fully Paid' ? 'Paid'
    : ($b['payment_status']==='Part Paid' ? 'Partial'
    : ($b['payment_type']==='Advance' ? 'Reservation fee' : 'Full payment'));
  $payCls=$b['payment_status']==='Fully Paid'?'ok':($b['payment_status']==='Part Paid'?'part':'unpaid'); ?>
<tr>
<td class="c-client"><b class="client-no"><?php echo $clientNo; ?></b></td>
<td class="c-guest">
  <div class="guest-cell"><span class="guest-av"><?php echo esc(strtoupper(substr($b['guest_name'],0,1))); ?></span><div>
    <b><?php echo esc($b['guest_name']); ?></b>
    <div class="pay-mini <?php echo $payCls; ?>"><?php echo esc($pending ? 'Awaiting verification' : $b['payment_status']); ?> | <?php echo esc($b['payment_method']); ?></div>
    <small class="text-muted"><?php echo esc(ph_phone($b['phone']) ?: $b['phone']); ?></small>
  </div></div>
</td>
<td><?php echo esc($b['room_name']); ?></td>
<td><span class="daterange"><?php echo fmt_d($b['check_in']); ?> - <?php echo fmt_d($b['check_out']); ?></span><br><span class="nights-chip"><?php echo $nn; ?> | Night<?php echo $nn===1?'':'s'; ?></span></td>
<td><?php echo esc($ptLabel); ?></td>
<td><b><?php echo peso($b['total_amount']); ?></b><br><small class="text-muted">Verified paid <?php echo peso($b['amount_paid']); ?></small><?php if($balance>0): ?><br><small class="text-muted"><?php echo $pending ? 'Unverified balance ' : 'Balance '; ?><?php echo peso($balance); ?></small><?php endif; ?></td>
<td><?php if($b['proof_image']): ?><a href="../<?php echo esc($b['proof_image']); ?>" target="_blank" rel="noopener" data-img-pop data-img-caption="Proof of payment · <?php echo esc($b['guest_name']); ?>" class="proof-thumb"><img src="../<?php echo esc($b['proof_image']); ?>" alt="proof" loading="lazy" decoding="async"></a><?php else: ?><small class="text-muted">No proof yet</small><?php endif; ?></td>
<td><?php echo status_badge($b['booking_status']); ?>
  <?php if(!$verified && $b['booking_status']==='Confirmed'): ?><br><?php echo status_badge('Awaiting verification'); ?>
    <?php if($holdTxt): ?><br><small class="text-muted"><?php echo esc($holdTxt); ?></small><?php endif; ?>
  <?php endif; ?>
  <?php if($b['cancel_reason']): ?><br><small class="text-muted"><?php echo esc(ucfirst($b['cancel_reason'])); ?> cancel</small><?php endif; ?>
</td>
<td>
<div class="act-row nowrap">
<button class="btn-act a-view" data-tip="See details and payment history" data-bs-toggle="modal" data-bs-target="#v<?php echo $b['id']; ?>"><svg class="act-icon"><use href="#a-view"/></svg></button>
<button class="btn-act a-edit" data-tip="Edit or extend booking" aria-label="Edit or extend booking" data-bs-toggle="modal" data-bs-target="#change<?php echo $b['id']; ?>"><svg class="act-icon"><use href="#a-edit"/></svg></button>
<?php if($b['booking_status']!=='Declined' && $balance>0): ?>
<button class="btn-act a-ok" data-tip="Record or verify payment" data-bs-toggle="modal" data-bs-target="#pay<?php echo $b['id']; ?>"><svg class="act-icon"><use href="#a-check"/></svg></button>
<?php endif; ?>
<?php if($b['booking_status']==='Confirmed'): ?>
<form method="post" class="act-form" data-guard="1" data-guard-title="Check in guest" data-guard-msg="Check in <?php echo esc($b['guest_name']); ?> (<?php echo $clientNo; ?>)?">
<input type="hidden" name="booking_action" value="CheckedIn"><input type="hidden" name="id" value="<?php echo $b['id']; ?>">
<button type="submit" class="btn-act a-in" data-tip="Check in — guest has arrived"><svg class="act-icon"><use href="#a-in"/></svg></button>
</form>
<?php endif; ?>
<?php if($b['booking_status']==='CheckedIn'): ?>
<form method="post" class="act-form" data-guard="1" data-guard-title="Check out guest" data-guard-msg="Check out <?php echo esc($b['guest_name']); ?> (<?php echo $clientNo; ?>)? The room becomes available again.">
<input type="hidden" name="booking_action" value="CheckedOut"><input type="hidden" name="id" value="<?php echo $b['id']; ?>">
<button type="submit" class="btn-act a-out2" data-tip="Check out — guest is leaving"><svg class="act-icon"><use href="#a-out2"/></svg></button>
</form>
<form method="post" class="act-form" data-guard="1" data-guard-title="Complete booking" data-guard-msg="Mark <?php echo $clientNo; ?> as Completed? Use this after the stay is fully settled.">
<input type="hidden" name="booking_action" value="Completed"><input type="hidden" name="id" value="<?php echo $b['id']; ?>">
<button type="submit" class="btn-act a-flag" data-tip="Mark stay completed"><svg class="act-icon"><use href="#a-flag"/></svg></button>
</form>
<?php endif; ?>
<?php if(in_array($b['booking_status'],['Confirmed','CheckedIn'],true)): ?>
<button type="button" class="btn-act a-refund" data-tip="Cancel booking and refund" aria-label="Cancel booking and refund" data-bs-toggle="modal" data-bs-target="#cx<?php echo $b['id']; ?>"><svg class="act-icon" aria-hidden="true"><use href="#a-cancel-booking"/></svg></button>
<?php endif; ?>
</div>

<?php if($b['booking_status']!=='Declined' && $balance>0): ?>
<?php $verifyProblem=money_payment_action_problem($b,'verify'); $recordProblem=money_payment_action_problem($b,'record'); $canVerify=$verifyProblem===''; $canRecord=$recordProblem===''; ?>
<div class="modal fade" id="pay<?php echo $b['id']; ?>" tabindex="-1" aria-label="Choose a payment action"><div class="modal-dialog modal-dialog-centered eavm eavm-sm"><div class="modal-content">
<div class="modal-header eavm-head"><div><span class="eavm-eyebrow"><?php echo $clientNo; ?></span><h5 class="modal-title serif">Manage payment</h5><p class="eavm-sub"><?php echo esc($b['guest_name']); ?></p></div><button class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
<div class="modal-body d-grid gap-3">
<button type="button" class="booking-choice" <?php if($canVerify): ?>data-bs-toggle="modal" data-bs-target="#verify<?php echo $b['id']; ?>"<?php else: ?>disabled<?php endif; ?>><svg class="nav-ic" aria-hidden="true"><use href="#a-check"/></svg><span><b>Verify a payment</b><small><?php echo $canVerify?'Review the original proof and verify the reservation fee once.':esc($verifyProblem); ?></small></span></button>
<button type="button" class="booking-choice" <?php if($canRecord): ?>data-bs-toggle="modal" data-bs-target="#record<?php echo $b['id']; ?>"<?php else: ?>disabled<?php endif; ?>><svg class="nav-ic" aria-hidden="true"><use href="#a-receipt"/></svg><span><b>Record a payment</b><small><?php echo $canRecord?'Enter a new payment any time after the reservation fee is verified.':esc($recordProblem); ?></small></span></button>
</div><div class="modal-footer eavm-foot"><button class="btn btn-secondary" type="button" data-bs-dismiss="modal">Close</button></div>
</div></div></div>
<?php foreach(array_merge($canVerify?['verify']:[],$canRecord?['record']:[]) as $payMode):
  $payId=$payMode.$b['id']; $payTitle=$payMode==='verify'?'Verify payment':'Record payment';
  $payReopen=$msg!=='' && (int)($_POST['record_payment']??0)===(int)$b['id'] && ($_POST['payment_action']??'')===$payMode;
  $payValue=function($key,$default='') use($payReopen){$v=$payReopen?($_POST[$key]??$default):$default;return esc(is_scalar($v)?(string)$v:'');};
?>
<div class="modal fade" id="<?php echo $payId; ?>" tabindex="-1" <?php echo $payReopen?'data-auto-open':''; ?> aria-label="<?php echo $payTitle; ?>"><div class="modal-dialog modal-dialog-centered modal-dialog-scrollable eavm"><div class="modal-content">
<div class="modal-header eavm-head"><span class="eavm-head__ic" aria-hidden="true"><svg class="nav-ic"><use href="#<?php echo $payMode==='verify'?'a-check':'a-receipt'; ?>"/></svg></span><div class="eavm-head__text"><span class="eavm-eyebrow"><?php echo $clientNo; ?></span><h5 class="modal-title serif"><?php echo $payTitle; ?></h5><p class="eavm-sub"><?php echo esc($b['guest_name']); ?></p></div><button class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
<form method="post" enctype="multipart/form-data" class="payment-form" data-payment-form data-guard="1" data-guard-title="<?php echo $payTitle; ?>" data-guard-msg="Confirm that this money was actually received. After saving, the amount, method, proof and note cannot be edited. This adds a permanent payment history entry and emails the guest a copy. The original booking proof stays unchanged."><div class="modal-body">
<input type="hidden" name="record_payment" value="<?php echo $b['id']; ?>">
<input type="hidden" name="payment_action" value="<?php echo $payMode; ?>">
<input type="hidden" name="booking_csrf" value="<?php echo esc($bookingCsrf); ?>">
<input type="hidden" name="expected_paid" value="<?php echo $payValue('expected_paid',$b['amount_paid']); ?>">
<?php if($payMode==='verify'): ?>
<section class="payment-field payment-proof"><h6 class="eavm-sec__title">Attached payment proof</h6>
<?php if($b['proof_image']): ?><a href="../<?php echo esc($b['proof_image']); ?>" data-saved-proof data-img-pop data-img-caption="Attached payment proof" aria-label="Enlarge attached payment proof"><img src="../<?php echo esc($b['proof_image']); ?>" alt="Attached payment proof" loading="lazy"></a><p class="eavm-hint">Tap to enlarge. Compare the amount and reference with the transfer and payment history; never credit the same payment twice.</p>
<?php endif; ?>
<p class="eavm-note">Original booking proof — view only. It cannot be replaced.</p>
</section>
<?php endif; ?>
<div class="payment-field"><label class="form-label" for="<?php echo $payId; ?>method">Payment method</label><select id="<?php echo $payId; ?>method" name="method" class="form-select" required><?php foreach(['GCash'=>'GCash','Bank'=>'Bank transfer'] as $m=>$label): ?><option value="<?php echo $m; ?>" <?php echo $payValue('method',$b['payment_method'])===$m?'selected':''; ?>><?php echo $label; ?></option><?php endforeach; ?></select><small class="eavm-hint">Same choices as guest booking. The booking's method is selected when supported; confirm the method actually used.</small></div>
<div class="payment-field"><label class="form-label" for="<?php echo $payId; ?>amount">Amount received <span class="visually-hidden">in Philippine pesos</span></label><div class="payment-amount"><span class="payment-currency" aria-hidden="true">₱</span><input id="<?php echo $payId; ?>amount" type="text" inputmode="decimal" name="amount" data-payment-amount data-max="<?php echo $balance; ?>" value="<?php echo $payMode==='verify'?number_format($paymentSummary['fee'],2,'.',','):$payValue('amount',number_format($balance,2,'.',',')); ?>" class="form-control" autocomplete="off" required <?php echo $payMode==='verify'?'readonly':''; ?>></div>
<div class="payment-summary">Remaining balance <b><?php echo peso($balance); ?></b> of <?php echo peso($b['total_amount']); ?>.
<?php if($pending): ?><br>Reservation fee <b><?php echo peso($paymentSummary['fee']); ?></b> is awaiting verification and is included in the total, not an extra charge. Expected balance on arrival: <b><?php echo peso($paymentSummary['expected_balance']); ?></b> once verified.<?php endif; ?>
<?php if(!$verified && !empty($b['hold_expires_at'])): ?><br>Dates held until <b><?php echo fmt_dt($b['hold_expires_at']); ?></b>.<?php endif; ?></div></div>
<?php if($payMode==='record'): ?><div class="payment-field payment-upload"><label class="form-label" for="<?php echo $payId; ?>proof">Proof of this payment</label><input id="<?php echo $payId; ?>proof" type="file" name="proof" accept=".jpg,.jpeg,.png,.webp" class="form-control" required><small class="eavm-hint">Attach the new GCash or Bank transfer receipt, not the earlier booking proof.</small></div><?php endif; ?>
<div class="payment-field"><label class="form-label" for="<?php echo $payId; ?>ref">Reference number <small class="text-muted">(if available)</small></label><input id="<?php echo $payId; ?>ref" name="reference" class="form-control" maxlength="100" value="<?php echo $payValue('reference'); ?>"></div>
<div class="payment-field"><label class="form-label" for="<?php echo $payId; ?>note">Note</label><textarea id="<?php echo $payId; ?>note" name="note" class="form-control" rows="4" maxlength="2000" placeholder="Describe the payment, what you checked, or anything the next staff member needs to know."><?php echo $payValue('note'); ?></textarea><small class="eavm-hint">Optional · up to 2,000 characters. Saved in payment history.</small></div>
<?php if($payReopen): ?><p class="eavm-note">Your text is kept. If you selected a new proof, please attach it again.</p><?php endif; ?>
<p class="eavm-note mb-0">After saving, the amount, method, proof and note cannot be edited. Review everything before confirming.<?php if($payMode==='verify'): ?> This verifies only the original reservation fee, once.<?php endif; ?></p>
</div><div class="modal-footer eavm-foot"><button class="btn btn-secondary" data-bs-toggle="modal" data-bs-target="#pay<?php echo $b['id']; ?>" type="button">Back</button><button class="btn btn-ocean"><?php echo $payTitle; ?></button></div></form>
</div></div></div>
<?php endforeach; ?>
<?php endif; ?>

<?php if(in_array($b['booking_status'],['Confirmed','CheckedIn'],true)):
  $cxReopen=$msg!=='' && (int)($_POST['cancel_booking']??0)===(int)$b['id'];
  $cxValue=function($key,$default='') use($cxReopen){$v=$cxReopen?($_POST[$key]??$default):$default;return esc(is_scalar($v)?(string)$v:'');};
  $cxReason=$cxValue('cancel_reason','guest')==='homestay'?'homestay':'guest';
  $cxRefund=$cxReason==='homestay'?(float)$b['amount_paid']:refundable_on_cancel($b['total_amount'],$b['amount_paid'],$b['reservation_fee']);
?>
<div class="modal fade" id="cx<?php echo $b['id']; ?>" tabindex="-1" <?php echo $cxReopen?'data-auto-open':''; ?> aria-label="Cancel booking and refund"><div class="modal-dialog modal-dialog-centered modal-dialog-scrollable eavm"><div class="modal-content">
<div class="modal-header eavm-head"><span class="eavm-head__ic" aria-hidden="true"><svg class="nav-ic"><use href="#a-cancel-booking"/></svg></span><div class="eavm-head__text"><span class="eavm-eyebrow"><?php echo $clientNo; ?></span><h5 class="modal-title serif">Cancel booking &amp; refund</h5><p class="eavm-sub"><?php echo esc($b['guest_name']); ?></p></div><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button></div>
<form method="post" enctype="multipart/form-data" data-refund-form data-paid="<?php echo $b['amount_paid']; ?>" data-fee="<?php echo $b['reservation_fee']; ?>" data-guard="1" data-guard-title="Cancel booking and refund" data-guard-msg="Cancel this booking and release its dates? The refund proof and reason will be saved permanently in payment history. Review the selected refund before confirming."><div class="modal-body eavm-body">
<input type="hidden" name="cancel_booking" value="<?php echo $b['id']; ?>">
<input type="hidden" name="booking_csrf" value="<?php echo esc($bookingCsrf); ?>">
<input type="hidden" name="expected_paid" value="<?php echo $cxValue('expected_paid',$b['amount_paid']); ?>">
<div class="alert alert-warning small mb-3">Paid so far <b><?php echo peso($b['amount_paid']); ?></b>. A guest cancellation keeps the ₱<?php echo number_format((float)$b['reservation_fee'],0); ?> reservation fee; a homestay cancellation refunds everything paid.</div>
<fieldset class="cancel-options mb-3"><legend class="form-label fs-6">Who cancelled?</legend>
<label class="booking-choice" for="crg<?php echo $b['id']; ?>"><input type="radio" name="cancel_reason" value="guest" id="crg<?php echo $b['id']; ?>" <?php echo $cxReason==='guest'?'checked':''; ?>><span><b>Guest requested cancellation</b><small>Refund <?php echo peso(refundable_on_cancel($b['total_amount'],$b['amount_paid'],$b['reservation_fee'])); ?> · original reservation fee retained.</small></span></label>
<label class="booking-choice" for="crh<?php echo $b['id']; ?>"><input type="radio" name="cancel_reason" value="homestay" id="crh<?php echo $b['id']; ?>" <?php echo $cxReason==='homestay'?'checked':''; ?>><span><b>Homestay cancelled</b><small>Refund <?php echo peso($b['amount_paid']); ?> · return everything paid.</small></span></label>
</fieldset>
<?php if(!is_owner()): ?><div class="alert alert-secondary small">Only the owner can issue a refund. If this cancellation needs money returned, ask the owner to sign in.</div><?php endif; ?>
<div class="row g-2">
<div class="col-12"><label class="form-label" for="refundMethod<?php echo $b['id']; ?>">Refund method</label><select id="refundMethod<?php echo $b['id']; ?>" name="refund_method" class="form-select"><?php foreach(['GCash'=>'GCash','Bank'=>'Bank transfer'] as $m=>$label): ?><option value="<?php echo $m; ?>" <?php echo $cxValue('refund_method',$b['payment_method'])===$m?'selected':''; ?>><?php echo $label; ?></option><?php endforeach; ?></select></div>
<div class="col-12"><label class="form-label" for="cancelNote<?php echo $b['id']; ?>">Reason for cancellation / refund</label><textarea id="cancelNote<?php echo $b['id']; ?>" name="cancel_note" class="form-control" rows="3" maxlength="200" required placeholder="Explain why this booking is being cancelled or refunded."><?php echo $cxValue('cancel_note'); ?></textarea></div>
<div class="col-12 payment-upload"><label class="form-label" for="refundProof<?php echo $b['id']; ?>">Proof of refund payment</label><input id="refundProof<?php echo $b['id']; ?>" type="file" name="refund_proof" data-refund-proof accept=".jpg,.jpeg,.png,.webp" class="form-control" <?php echo $cxRefund>0?'required':''; ?>><small class="eavm-hint" data-refund-hint><?php echo $cxRefund>0?'Attach the GCash or Bank transfer receipt for '.peso($cxRefund).'.':'No money is being refunded. No transfer proof is needed.'; ?></small></div>
<?php if((float)$b['amount_paid']>0): ?>
<div class="col-12"><label class="form-label" for="cancelAdminPw<?php echo $b['id']; ?>">Admin password <small class="text-muted">(required when a refund is issued)</small></label><div class="input-group"><input type="password" name="admin_password" class="form-control" autocomplete="current-password" placeholder="Password of the signed-in account" id="cancelAdminPw<?php echo $b['id']; ?>"><button class="btn btn-outline-secondary" type="button" data-toggle-pass="cancelAdminPw<?php echo $b['id']; ?>" aria-label="Show password"><svg class="nav-ic"><use href="#a-eye"/></svg></button></div></div>
<?php endif; ?>
</div>
<?php if($cxReopen): ?><p class="eavm-note mt-3">Your reason and method are kept. Reattach the refund proof and re-enter your password before trying again.</p><?php endif; ?>
<div class="small text-muted mt-2">After confirmation, the dates are released and the refund evidence is saved permanently in history. The original booking proof is never replaced.</div>
<button class="booking-choice confirmation-card confirmation-card--danger mt-3" type="submit"><svg class="nav-ic" aria-hidden="true"><use href="#a-cancel-booking"/></svg><span><b>Review cancellation</b><small>Continue to the final confirmation. Nothing changes yet.</small></span></button>
</div><div class="modal-footer eavm-foot"><button class="btn btn-secondary" data-bs-dismiss="modal" type="button">Keep booking</button></div></form>
</div></div></div>
<?php endif; ?>

<!-- View + history -->
<div class="modal fade" id="v<?php echo $b['id']; ?>" tabindex="-1" aria-label="Booking <?php echo esc(booking_ref($b['id'])); ?> receipt"><div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable"><div class="modal-content rcpt" data-booking-receipt>
<div class="modal-body p-0">
<?php booking_receipt_render($b, '../'); ?>
<section class="rcpt-history" aria-label="Booking history">
<?php if($b['proof_image']): ?><p><a href="../<?php echo esc($b['proof_image']); ?>" data-img-pop data-img-caption="Proof of payment">View payment proof</a></p><?php endif; ?>
<h6 class="serif">History</h6>
<div class="b-history">
<?php $evs=money_events($conn,$b['id']); foreach($evs as $e):
  $amt=(float)$e['amount']; $isPay=$e['kind']==='payment'; $isRef=$e['kind']==='refund'; ?>
  <div class="b-ev">
    <span class="b-ev-dot <?php echo $isPay?'ok':($isRef?'bad':''); ?>"></span>
    <div class="b-ev-body">
      <b><?php echo ucfirst($e['kind']); ?><?php if($amt!=0): ?> <span class="<?php echo $isPay?'text-success':'text-danger'; ?>"><?php echo $isPay?'+':'−'; ?><?php echo peso(abs($amt)); ?></span><?php endif; ?></b>
      <?php if($e['method']||$e['reference']): ?><small class="text-muted"> · <?php echo esc(trim(($e['method']??'').' '.($e['reference']?'ref '.$e['reference']:''))); ?></small><?php endif; ?>
      <?php if($e['note']): ?><div class="small"><?php echo esc($e['note']); ?></div><?php endif; ?>
      <small class="text-muted"><?php echo fmt_dt($e['created_at']); ?> · <?php echo esc($e['actor'] ?: 'system'); ?></small>
      <?php if($e['proof_image']): ?> · <a href="../<?php echo esc($e['proof_image']); ?>" target="_blank" rel="noopener" data-img-pop data-img-caption="Proof of payment" class="small">proof</a><?php endif; ?>
    </div>
  </div>
<?php endforeach; ?>
</div>
</section>
</div>
<div class="modal-footer rcpt-actions"><button class="btn btn-pill btn-receipt-save" type="button" data-save-receipt>Save as PNG</button><button class="btn btn-pill btn-receipt-close" data-bs-dismiss="modal" type="button">Close</button></div>
</div></div></div>

<?php
$contactOnly=in_array($b['booking_status'],['CheckedIn','CheckedOut','Completed'],true);
$canExtend=in_array($b['booking_status'],['Confirmed','CheckedIn'],true);
?>
<div class="modal fade" id="change<?php echo $b['id']; ?>" tabindex="-1" aria-label="Edit or extend booking"><div class="modal-dialog modal-dialog-centered eavm eavm-sm"><div class="modal-content">
<div class="modal-header eavm-head"><div><span class="eavm-eyebrow"><?php echo $clientNo; ?></span><h5 class="modal-title serif">Edit or extend?</h5><p class="eavm-sub"><?php echo esc($b['guest_name']); ?></p></div><button class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
<div class="modal-body d-grid gap-3">
<button type="button" class="booking-choice" data-bs-toggle="modal" data-bs-target="#e<?php echo $b['id']; ?>"><svg class="nav-ic" aria-hidden="true"><use href="#a-edit"/></svg><span><b>Edit booking</b><small><?php echo $contactOnly?'Update guest name, contact number, email and guest count only.':'Update the room, dates and guest details. Review changes before saving.'; ?></small></span></button>
<button type="button" class="booking-choice" <?php if($canExtend): ?>data-bs-toggle="modal" data-bs-target="#extend<?php echo $b['id']; ?>"<?php else: ?>disabled<?php endif; ?>><svg class="nav-ic" aria-hidden="true"><use href="#a-cal"/></svg><span><b>Extend stay</b><small><?php echo $canExtend?'Later check-out only. ₱3,000 per extra night, no new reservation fee.':'Unavailable for cancelled or finished stays. Editing does not reopen the stay.'; ?></small></span></button>
</div><div class="modal-footer eavm-foot"><button class="btn btn-secondary" type="button" data-bs-dismiss="modal">Close</button></div>
</div></div></div>
<?php foreach($canExtend?['edit','extend']:['edit'] as $changeMode):
  $ext=$changeMode==='extend'; $formId=($ext?'extend':'e').$b['id']; $prefix=$ext?'xb_':'eb_';
  $stayLocked=$ext||$contactOnly;
  $reopen=$msg!=='' && (int)($_POST['edit_id']??0)===(int)$b['id'] && ($_POST['booking_change']??'')===$changeMode;
  $changeVal=function($key) use($b,$reopen){ $value=$reopen?($_POST[$key]??$b[$key]??''):($b[$key]??''); return esc(is_scalar($value)?(string)$value:''); };
  $editRooms=$activeRooms;
  if(!in_array((int)$b['room_id'],array_map('intval',array_column($editRooms,'id')),true)) $editRooms[]=['id'=>$b['room_id'],'room_name'=>$b['room_name'],'capacity'=>$b['capacity'],'price_per_night'=>$b['price_per_night']];
?>
<div class="modal fade" id="<?php echo $formId; ?>" tabindex="-1" <?php echo $reopen?'data-auto-open':''; ?> aria-label="<?php echo $ext?'Extend stay':'Edit booking'; ?>"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable eavm"><div class="modal-content">
<div class="modal-header eavm-head">
  <span class="eavm-head__ic" aria-hidden="true"><svg class="nav-ic"><use href="#<?php echo $ext?'a-cal':'a-edit'; ?>"/></svg></span>
  <div class="eavm-head__text"><span class="eavm-eyebrow"><?php echo $clientNo; ?></span><h5 class="modal-title serif"><?php echo $ext?'Extend stay':'Edit booking'; ?></h5><p class="eavm-sub"><?php echo $ext?'Only check-out can be changed. All other details stay the same.':($contactOnly?'The stay has started or ended. Only guest details can be edited.':'Change booking details, then review the warning before saving.'); ?></p></div>
  <button class="btn-close" data-bs-dismiss="modal" type="button" aria-label="Close"></button>
</div>
<form method="post" data-booking-editor="<?php echo $changeMode; ?>" data-current-room="<?php echo (int)$b['room_id']; ?>" data-current-in="<?php echo esc($b['check_in']); ?>" data-current-out="<?php echo esc($b['check_out']); ?>" data-total="<?php echo (float)$b['total_amount']; ?>" data-paid="<?php echo (float)$b['amount_paid']; ?>" data-guard="1" data-guard-title="<?php echo $ext?'Confirm extension':'Save booking changes?'; ?>" data-guard-msg="<?php echo $ext?'Extending adds ₱3,000 per extra night to the total and remaining balance. No new reservation fee is charged.':'Please review every change. Changing the room or dates recalculates the stay total. Saved changes are recorded in the history; payments and the original reservation fee stay unchanged.'; ?>"><div class="modal-body eavm-body">
<input type="hidden" name="edit_id" value="<?php echo $b['id']; ?>">
<input type="hidden" name="booking_change" value="<?php echo $changeMode; ?>">
<input type="hidden" name="booking_csrf" value="<?php echo esc($bookingCsrf); ?>">
<input type="hidden" name="expected_booking" value="<?php echo $reopen && is_string($_POST['expected_booking']??null)?esc($_POST['expected_booking']):booking_change_token($b); ?>">
<p class="edit-field-key">Highlighted fields can be edited. Gray fields are locked.</p>
<section class="eavm-sec">
  <div class="eavm-sec__head"><h6 class="eavm-sec__title">Stay and guest details</h6><p class="eavm-sec__hint"><?php echo $ext?'Current check-out: '.fmt_d($b['check_out']).'. Choose a later date.':($b['booking_status']==='Declined'?'This is a cancelled record. Saving corrections will not reserve dates.':'Availability and guest capacity are checked again before saving.'); ?></p></div>
  <div class="eavm-grid">
    <div class="eavm-field span-6"><label class="form-label" for="<?php echo $prefix.'room'.$b['id']; ?>">Room</label><select id="<?php echo $prefix.'room'.$b['id']; ?>" name="room_id" class="form-select" <?php echo $stayLocked?'disabled':'required'; ?>><?php foreach($editRooms as $er): ?><option value="<?php echo (int)$er['id']; ?>" data-capacity="<?php echo (int)$er['capacity']; ?>" data-rate="<?php echo (float)$er['price_per_night']; ?>" <?php echo (int)$er['id']===(int)($stayLocked?$b['room_id']:$changeVal('room_id'))?'selected':''; ?>><?php echo esc($er['room_name']); ?></option><?php endforeach; ?></select></div>
    <div class="eavm-field span-6"><label class="form-label" for="<?php echo $prefix.'guests'.$b['id']; ?>">Guests</label><input id="<?php echo $prefix.'guests'.$b['id']; ?>" type="number" name="num_guests" class="form-control" min="1" max="<?php echo (int)$b['capacity']; ?>" value="<?php echo $ext?(int)$b['num_guests']:$changeVal('num_guests'); ?>" <?php echo $ext?'readonly':'required'; ?>></div>
    <div class="eavm-field span-6"><label class="form-label" for="<?php echo $prefix.'ci'.$b['id']; ?>">Check-in</label><input id="<?php echo $prefix.'ci'.$b['id']; ?>" type="date" name="check_in" class="form-control" value="<?php echo $stayLocked?esc($b['check_in']):$changeVal('check_in'); ?>" <?php echo $stayLocked?'readonly':'required'; ?>></div>
    <div class="eavm-field span-6"><label class="form-label" for="<?php echo $prefix.'co'.$b['id']; ?>">Check-out</label><input id="<?php echo $prefix.'co'.$b['id']; ?>" type="date" name="check_out" class="form-control" value="<?php echo !$ext && $contactOnly?esc($b['check_out']):$changeVal('check_out'); ?>" <?php echo !$ext && $contactOnly?'readonly':'required'; ?> <?php if($ext): ?>min="<?php echo date('Y-m-d',strtotime($b['check_out'].' +1 day')); ?>"<?php endif; ?>></div>
    <div class="eavm-field span-6"><label class="form-label" for="<?php echo $prefix.'guest'.$b['id']; ?>">Guest name</label><input id="<?php echo $prefix.'guest'.$b['id']; ?>" name="guest_name" class="form-control" maxlength="120" minlength="2" value="<?php echo $ext?esc($b['guest_name']):$changeVal('guest_name'); ?>" <?php echo $ext?'readonly':'required'; ?>></div>
    <div class="eavm-field span-6"><label class="form-label" for="<?php echo $prefix.'phone'.$b['id']; ?>">Contact number</label><input id="<?php echo $prefix.'phone'.$b['id']; ?>" name="phone" type="tel" data-ph-phone class="form-control" maxlength="20" value="<?php echo $ext?esc($b['phone']):$changeVal('phone'); ?>" <?php echo $ext?'readonly':'required'; ?>></div>
    <div class="eavm-field span-12"><label class="form-label" for="<?php echo $prefix.'email'.$b['id']; ?>">Email</label><input id="<?php echo $prefix.'email'.$b['id']; ?>" name="email" type="email" class="form-control" maxlength="190" value="<?php echo $ext?esc($b['email']??''):$changeVal('email'); ?>" <?php echo $ext?'readonly':'required'; ?>></div>
    <div class="eavm-field span-6"><label class="form-label" for="<?php echo $prefix.'method'.$b['id']; ?>">Booking payment method</label><select id="<?php echo $prefix.'method'.$b['id']; ?>" name="payment_method" class="form-select" <?php echo $stayLocked?'disabled':''; ?>><?php foreach(array_unique(['GCash','Bank',$b['payment_method']]) as $pm): ?><option value="<?php echo esc($pm); ?>" <?php echo $pm===($stayLocked?$b['payment_method']:html_entity_decode($changeVal('payment_method'),ENT_QUOTES,'UTF-8'))?'selected':''; ?>><?php echo esc($pm==='Bank'?'Bank transfer':$pm); ?></option><?php endforeach; ?></select></div>
    <div class="eavm-field span-12"><p class="eavm-note mb-0">Original reservation fee: <b><?php echo peso($b['reservation_fee']); ?></b> — unchanged. Verified paid: <b><?php echo peso($b['amount_paid']); ?></b>. Payments and proof are managed through Verify / Record payment, not this form.</p></div>
    <div class="eavm-field span-12"><p class="eavm-note mb-0" <?php echo $ext?'data-extension-preview':'data-edit-preview'; ?> aria-live="polite"><?php echo $ext?'Choose a later check-out to preview the extra nights and balance.':'Current total: '.peso($b['total_amount']).'. Remaining balance: '.peso($balance).'.'; ?></p></div>
  </div>
</section>
</div><div class="modal-footer eavm-foot"><p class="eavm-foot__note">Review the confirmation before saving.</p><div class="eavm-actions"><button class="btn btn-secondary" data-bs-toggle="modal" data-bs-target="#change<?php echo $b['id']; ?>" type="button">Back</button><button class="btn btn-ocean"><?php echo $ext?'Save extension':'Save changes'; ?></button></div></div></form>
</div></div></div>
<?php endforeach; ?>
</td></tr>
<?php endforeach; ?>
</table></div></div>
<?php admin_shell_close(); ?>
