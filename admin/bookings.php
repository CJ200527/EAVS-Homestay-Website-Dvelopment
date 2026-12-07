<?php require_once 'auth.php'; require_once '../config/db.php'; require_once '../config/helpers.php'; require_once '../config/money.php'; require_once 'layout.php';
$actor = $_SESSION['admin'] ?? 'admin';
money_expire_stale_holds($conn);
$msg='';

// Status actions (no money moves here; Declined now goes through the refund modal).
// POST only, behind the one-step confirm — a GET link could be replayed by a refresh.
if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['booking_action'],$_POST['id'])){
  $id=(int)$_POST['id']; $a=$_POST['booking_action'];
  $allowed=['Completed','CheckedIn','CheckedOut'];
  $labels=['Completed'=>'Marked Completed.','CheckedIn'=>'Guest checked in.','CheckedOut'=>'Guest checked out.'];
  if(in_array($a,$allowed,true)){
    if($a==='CheckedIn'){
      $b=$conn->query("SELECT * FROM bookings WHERE id=$id")->fetch_assoc();
      if($b && !is_room_available($conn,$b['room_id'],$b['check_in'],$b['check_out'],$id)) $msg='Cannot check in: dates now overlap another confirmed booking.';
      else {
        $conn->query("UPDATE bookings SET booking_status='CheckedIn' WHERE id=$id");
        money_event($conn,$id,'status',0,null,null,null,'Guest checked in.',$actor);
        flash($labels[$a]); header('Location: bookings.php'); exit;
      }
    } else {
      $conn->query("UPDATE bookings SET booking_status='".$conn->real_escape_string($a)."' WHERE id=$id");
      money_event($conn,$id,'status',0,null,null,null,$labels[$a],$actor);
      flash($labels[$a] ?? 'Updated.'); header('Location: bookings.php'); exit;
    }
  }
}

// Staff verifies a payment (the only way amount_paid ever goes up).
if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['record_payment'])){
  $id=(int)$_POST['record_payment'];
  $amount=(float)($_POST['amount']??0);
  $method=in_array($_POST['method']??'Cash',['Cash','GCash','Maya','Bank'],true)?$_POST['method']:'Cash';
  $ref=trim($_POST['reference']??'');
  $note=trim($_POST['note']??'');
  $b=$conn->query("SELECT * FROM bookings WHERE id=$id")->fetch_assoc();
  $proof=null;
  if(!$b) $msg='Booking not found.';
  else{
    if(!empty($_FILES['proof']['name'])){
      $pErr='';
      $proof=money_store_proof($_FILES['proof'],$pErr,'staff');
      if($pErr) $msg=$pErr;
    }
    if(!$msg && !$proof && empty($b['proof_image']) && in_array($method,['GCash','Maya','Bank'],true)){
      $msg='Attach the GCash/Maya/Bank proof before verifying this payment.';
    }
    if(!$msg && (!isset($_POST['expected_paid']) || !is_numeric($_POST['expected_paid']) || (float)$_POST['expected_paid'] < 0)) $msg='Refresh the booking list before recording a payment.';
    if(!$msg){
      $res=money_record_payment($conn,$id,$amount,$method,$ref,$proof,$note,$actor,null,(float)$_POST['expected_paid']);
      if($res['ok']){
        $receiptBooking=$res['booking'];
        $receiptBooking['room_name']=$conn->query('SELECT room_name FROM rooms WHERE id='.(int)$receiptBooking['room_id'])->fetch_assoc()['room_name'];
        $sent=booking_receipt_mail($receiptBooking,$res['applied'],$method);
        flash($res['msg'].($sent ? ' Payment receipt submitted for email delivery.' : ' The payment receipt email could not be sent; use Open receipt to share a copy.'));
        header('Location: bookings.php'); exit;
      }
      $msg=$res['msg'];
    }
  }
}

// Cancel + refund (every refund is logged with reference + note).
if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['cancel_booking'])){
  $id=(int)$_POST['cancel_booking'];
  $reason=in_array($_POST['cancel_reason']??'guest',['guest','homestay'],true)?$_POST['cancel_reason']:'guest';
  $method=in_array($_POST['refund_method']??'Cash',['Cash','GCash','Maya','Bank'],true)?$_POST['refund_method']:'Cash';
  $ref=trim($_POST['refund_reference']??'');
  $note=trim($_POST['cancel_note']??'');
  $b=$conn->query("SELECT * FROM bookings WHERE id=$id")->fetch_assoc();
  if(!$b) $msg='Booking not found.';
  else{
    $preview = $reason==='homestay' ? (float)$b['amount_paid'] : refundable_on_cancel($b['total_amount'],$b['amount_paid']);
    if($preview>0 && !admin_password_ok($conn,(string)($_POST['admin_password']??''))) $msg='Wrong password — the booking was not cancelled.';
    elseif($preview>0 && $note==='') $msg='Add a short note explaining the refund.';
    elseif($preview>0 && in_array($method,['GCash','Maya','Bank'],true) && $ref==='') $msg='Enter the refund reference number for digital refunds.';
    else{
      $res=money_cancel_booking($conn,$id,$reason,$method,$ref,$note,$actor);
      if($res['ok']){ flash($res['msg']); header('Location: bookings.php'); exit; }
      $msg=$res['msg'];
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

// Edit dates/guests only. Money changes go through Record payment.
if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['edit_id'])){
  $id=(int)$_POST['edit_id']; $ci=$_POST['check_in']??''; $co=$_POST['check_out']??''; $g=(int)($_POST['num_guests']??1);
  $pt=in_array($_POST['payment_type']??'Advance',['Advance','Full'],true)?$_POST['payment_type']:'Advance';
  $b=$conn->query("SELECT * FROM bookings WHERE id=$id")->fetch_assoc();
  if(!$b) $msg='Booking not found.';
  elseif(!valid_ymd($ci)||!valid_ymd($co)) $msg='Enter valid check-in and check-out dates.';
  elseif($ci>=$co) $msg='Check-out must be after check-in.';
  elseif($b['booking_status']!=='Declined' && !is_room_available($conn,$b['room_id'],$ci,$co,$id)) $msg='New dates overlap another confirmed booking.';
  else {
    $nights=nights_between($ci,$co);
    $room=$conn->query("SELECT price_per_night FROM rooms WHERE id=".(int)$b['room_id'])->fetch_assoc();
    $total=$nights*(float)$room['price_per_night'];
    $newStatus=money_status($b['amount_paid'],$total);
    $st=$conn->prepare("UPDATE bookings SET check_in=?,check_out=?,num_guests=?,payment_type=?,total_amount=?,payment_status=? WHERE id=?");
    $st->bind_param('ssisdsi',$ci,$co,$g,$pt,$total,$newStatus,$id);
    $st->execute();
    money_event($conn,$id,'status',0,null,null,null,'Booking edited: '.$ci.' → '.$co.', '.$g.' guest(s), total '.peso($total).'.',$actor);
    flash('Booking updated.'); header('Location: bookings.php'); exit;
  }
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
$sql="SELECT b.*,r.room_name FROM bookings b JOIN rooms r ON r.id=b.room_id WHERE ".implode(' AND ',$where)." ORDER BY b.created_at DESC, b.id DESC";
$st=$conn->prepare($sql); if($types){$st->bind_param($types,...$params);} $st->execute();
$rows=$st->get_result()->fetch_all(MYSQLI_ASSOC);
$rooms=$conn->query("SELECT id,room_name FROM rooms ORDER BY id")->fetch_all(MYSQLI_ASSOC);
$activeRooms=$conn->query("SELECT id,room_name FROM rooms WHERE status='active' ORDER BY id")->fetch_all(MYSQLI_ASSOC);
// A failed walk-in POST re-opens the modal with the typed values (success redirects).
$nbOpen=($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['new_booking']) && $msg!=='');
$nbVal=function($k,$d='') use ($nbOpen){ return $nbOpen ? esc((string)($_POST[$k]??$d)) : esc($d); };
admin_shell_open('Booking','book',false,false,'paper');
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
    <div class="eavm-field span-3"><label class="form-label" for="nb_ci">Check-in</label><input id="nb_ci" type="date" name="check_in" class="form-control" required value="<?php echo $nbVal('check_in',date('Y-m-d')); ?>"></div>
    <div class="eavm-field span-3"><label class="form-label" for="nb_co">Check-out</label><input id="nb_co" type="date" name="check_out" class="form-control" required value="<?php echo $nbVal('check_out',date('Y-m-d',strtotime('+1 day'))); ?>"></div>
    <div class="eavm-field span-4"><label class="form-label" for="nb_guest">Guest name</label><input id="nb_guest" name="guest_name" class="form-control" required value="<?php echo $nbVal('guest_name'); ?>"></div>
    <div class="eavm-field span-8"><label class="form-label" for="nb_email">Email</label><input id="nb_email" type="email" name="email" class="form-control" required value="<?php echo $nbVal('email'); ?>" placeholder="guest@email.com"><small class="eavm-hint">Used only to email the receipt.</small></div>
    <div class="eavm-field span-8"><label class="form-label" for="nb_phone">Phone</label><input id="nb_phone" name="phone" class="form-control" required inputmode="numeric" maxlength="17" data-ph-phone value="<?php echo $nbVal('phone'); ?>" placeholder="0917 123 4567"></div>
    <div class="eavm-field span-4"><label class="form-label" for="nb_guests">Guests</label><input id="nb_guests" type="number" name="num_guests" class="form-control" min="1" max="10" value="<?php echo $nbVal('num_guests','2'); ?>" required></div>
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
  $ptLabel=$b['payment_type']==='Advance' ? 'Reservation fee' : 'Full payment';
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
<a class="btn-act a-receipt" href="../booking-success.php?id=<?php echo $b['id']; ?>" target="_blank" rel="noopener" data-tip="Open the booking receipt"><svg class="act-icon"><use href="#a-receipt"/></svg></a>
<?php if($b['booking_status']!=='Declined'): ?>
<button class="btn-act a-edit" data-tip="Edit dates and guests" data-bs-toggle="modal" data-bs-target="#e<?php echo $b['id']; ?>"><svg class="act-icon"><use href="#a-edit"/></svg></button>
<?php endif; ?>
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
<?php if($b['booking_status']!=='Declined' && $b['booking_status']!=='Completed'): ?>
<button type="button" class="btn-act a-refund" data-tip="Cancel booking and refund" data-bs-toggle="modal" data-bs-target="#cx<?php echo $b['id']; ?>"><svg class="act-icon"><use href="#a-undo"/></svg></button>
<?php endif; ?>
</div>

<?php if($b['booking_status']!=='Declined' && $balance>0): ?>
<!-- Record / verify payment -->
<div class="modal fade" id="pay<?php echo $b['id']; ?>" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title serif"><?php echo $verified?'Record payment':'Verify payment'; ?> — #<?php echo $b['id']; ?></h5><button class="btn-close" data-bs-dismiss="modal"></button></div>
<form method="post" enctype="multipart/form-data" data-guard="1" data-guard-title="Record verified payment" data-guard-msg="Record only the amount actually received. A payment receipt will be emailed to the guest."><div class="modal-body">
<input type="hidden" name="record_payment" value="<?php echo $b['id']; ?>">
<input type="hidden" name="expected_paid" value="<?php echo esc($b['amount_paid']); ?>">
<p class="small text-muted"><?php echo esc($b['guest_name']); ?> · recorded balance <b><?php echo peso($balance); ?></b> of <?php echo peso($b['total_amount']); ?>.
<?php if($pending): ?><br>Reservation fee <b><?php echo peso($paymentSummary['fee']); ?></b> is awaiting verification and is included in the total, not an extra charge. Expected balance on arrival: <b><?php echo peso($paymentSummary['expected_balance']); ?></b> once the reservation fee is verified.<?php endif; ?>
<?php if(!$verified && !empty($b['hold_expires_at'])): ?><br>Dates are held until <b><?php echo fmt_dt($b['hold_expires_at']); ?></b>.<?php endif; ?></p>
<div class="row g-2">
<div class="col-md-6"><label class="form-label">Amount received</label><input type="number" name="amount" step="0.01" min="1" max="<?php echo $balance; ?>" value="<?php echo $pending ? min($paymentSummary['fee'],$balance) : $balance; ?>" class="form-control" required></div>
<div class="col-md-6"><label class="form-label">Method</label><select name="method" class="form-select"><?php foreach(['Cash','GCash','Maya','Bank'] as $m): ?><option <?php echo $b['payment_method']===$m?'selected':''; ?>><?php echo $m; ?></option><?php endforeach; ?></select></div>
<div class="col-md-6"><label class="form-label">Reference no. <small class="text-muted">(optional for cash)</small></label><input name="reference" class="form-control" maxlength="100"></div>
<div class="col-md-6"><label class="form-label">Proof <small class="text-muted">(digital requires one)</small></label><input type="file" name="proof" accept="image/*" class="form-control"></div>
<div class="col-12"><label class="form-label">Note</label><input name="note" class="form-control" maxlength="200" placeholder="e.g. Reservation fee received"></div>
</div>
<div class="alert alert-info small mt-2 mb-0">A payment is only counted after staff record it here. This writes a permanent entry to the booking history.</div>
</div><div class="modal-footer"><button class="btn btn-secondary" data-bs-dismiss="modal" type="button">Cancel</button><button class="btn btn-ocean">Record payment</button></div></form>
</div></div></div>
<?php endif; ?>

<?php if($b['booking_status']!=='Declined'): ?>
<!-- Cancel & refund -->
<div class="modal fade" id="cx<?php echo $b['id']; ?>" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title serif">Cancel #<?php echo $b['id']; ?></h5><button class="btn-close" data-bs-dismiss="modal"></button></div>
<form method="post"><div class="modal-body">
<input type="hidden" name="cancel_booking" value="<?php echo $b['id']; ?>">
<div class="alert alert-warning small mb-3">Paid so far <b><?php echo peso($b['amount_paid']); ?></b>. A guest cancellation keeps the ₱<?php echo number_format((float)$b['reservation_fee'],0); ?> reservation fee; a homestay cancellation refunds everything paid.</div>
<label class="form-label">Who cancelled?</label>
<div class="form-check"><input class="form-check-input" type="radio" name="cancel_reason" value="guest" id="crg<?php echo $b['id']; ?>" checked><label class="form-check-label" for="crg<?php echo $b['id']; ?>">Guest requested cancellation — refund <b><?php echo peso(refundable_on_cancel($b['total_amount'],$b['amount_paid'],$b['reservation_fee'])); ?></b> (fee retained)</label></div>
<div class="form-check mb-2"><input class="form-check-input" type="radio" name="cancel_reason" value="homestay" id="crh<?php echo $b['id']; ?>"><label class="form-check-label" for="crh<?php echo $b['id']; ?>">Homestay cancelled — refund <b><?php echo peso($b['amount_paid']); ?></b> (full)</label></div>
<?php if(!is_owner()): ?><div class="alert alert-secondary small">Only the owner can issue a refund. If this cancellation needs money returned, ask the owner to sign in.</div><?php endif; ?>
<div class="row g-2">
<div class="col-md-6"><label class="form-label">Refund method</label><select name="refund_method" class="form-select"><?php foreach(['Cash','GCash','Maya','Bank'] as $m): ?><option <?php echo $b['payment_method']===$m?'selected':''; ?>><?php echo $m; ?></option><?php endforeach; ?></select></div>
<div class="col-md-6"><label class="form-label">Refund reference</label><input name="refund_reference" class="form-control" maxlength="100" placeholder="Required for GCash/Maya/Bank"></div>
<div class="col-12"><label class="form-label">Note <span class="text-danger">*</span></label><input name="cancel_note" class="form-control" maxlength="200" required placeholder="Why is it being cancelled / refunded?"></div>
<?php if((float)$b['amount_paid']>0): ?>
<div class="col-12"><label class="form-label">Admin password <small class="text-muted">(required when a refund is issued)</small></label><div class="input-group"><input type="password" name="admin_password" class="form-control" autocomplete="current-password" placeholder="Password of the signed-in account" id="cancelAdminPw"><button class="btn btn-outline-secondary" type="button" data-toggle-pass="cancelAdminPw" aria-label="Show password"><svg class="nav-ic"><use href="#a-eye"/></svg></button></div></div>
<?php endif; ?>
</div>
<div class="small text-muted mt-2">The refund and the cancellation are both written into the booking history. The dates are released immediately.</div>
</div><div class="modal-footer"><button class="btn btn-secondary" data-bs-dismiss="modal" type="button">Keep booking</button><button class="btn btn-danger">Cancel booking</button></div></form>
</div></div></div>
<?php endif; ?>

<!-- View + history -->
<div class="modal fade" id="v<?php echo $b['id']; ?>" tabindex="-1"><div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title serif">Booking #<?php echo $b['id']; ?></h5><button class="btn-close" data-bs-dismiss="modal"></button></div>
<div class="modal-body"><p><b><?php echo esc($b['guest_name']); ?></b> (<?php echo (int)$b['num_guests']; ?>) — <?php echo esc(ph_phone($b['phone']) ?: $b['phone']); ?><?php if(!empty($b['email'])): ?> · <a href="mailto:<?php echo esc($b['email']); ?>"><?php echo esc($b['email']); ?></a><?php endif; ?></p>
<p><?php echo esc($b['room_name']); ?>: <?php echo esc($b['check_in']); ?> → <?php echo esc($b['check_out']); ?> (<?php echo $nn; ?> nights)</p>
<p>Total <?php echo peso($b['total_amount']); ?> · reservation fee <?php echo peso($paymentSummary['fee']); ?> (included, non-refundable once paid) · verified paid <?php echo peso($b['amount_paid']); ?> · recorded balance <?php echo peso($balance); ?></p>
<?php if($pending): ?><p class="small text-muted">Reservation fee awaiting verification. Expected balance on arrival: <b><?php echo peso($paymentSummary['expected_balance']); ?></b> once the reservation fee is verified. This estimate is not recorded as money received.</p><?php endif; ?>
<p>Refundable if the guest cancels now: <b><?php echo peso(refundable_on_cancel($b['total_amount'],$b['amount_paid'],$b['reservation_fee'])); ?></b> (fee is never refunded)</p>
<p><?php echo esc($ptLabel); ?> via <?php echo esc($b['payment_method']); ?> • <?php echo status_badge($b['payment_status']); ?> • <?php echo status_badge($b['booking_status']); ?><?php echo $pending?' '.status_badge('Awaiting verification'):''; ?></p>
<?php if($b['proof_image']): ?><img src="../<?php echo esc($b['proof_image']); ?>" class="w-100 mb-3" style="border-radius:8px" loading="lazy" decoding="async"><?php endif; ?>
<h6 class="serif mt-3">History</h6>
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
</div>
<div class="modal-footer"><a class="btn btn-ocean btn-sm btn-pill" href="../booking-success.php?id=<?php echo $b['id']; ?>" target="_blank" rel="noopener">Open receipt</a><button class="btn btn-secondary btn-sm" data-bs-dismiss="modal" type="button">Close</button></div>
</div></div></div>

<?php if($b['booking_status']!=='Declined'): ?>
<!-- Edit: dates & guests only -->
<div class="modal fade" id="e<?php echo $b['id']; ?>" tabindex="-1"><div class="modal-dialog modal-dialog-centered eavm eavm-sm"><div class="modal-content">
<div class="modal-header eavm-head">
  <span class="eavm-head__ic" aria-hidden="true"><svg class="nav-ic"><use href="#a-edit"/></svg></span>
  <div class="eavm-head__text">
    <span class="eavm-eyebrow">Booking #<?php echo $b['id']; ?></span>
    <h5 class="modal-title serif">Edit booking</h5>
    <p class="eavm-sub"><?php echo esc($b['guest_name']); ?> — dates and guests only; money is handled separately.</p>
  </div>
  <button class="btn-close" data-bs-dismiss="modal" type="button" aria-label="Close"></button>
</div>
<form method="post"><div class="modal-body eavm-body">
<input type="hidden" name="edit_id" value="<?php echo $b['id']; ?>">
<section class="eavm-sec">
  <div class="eavm-sec__head"><h6 class="eavm-sec__title">Stay</h6><p class="eavm-sec__hint">Moving dates re-checks availability for this room.</p></div>
  <div class="eavm-grid">
    <div class="eavm-field span-6"><label class="form-label" for="eb_ci<?php echo $b['id']; ?>">Check-in</label><input id="eb_ci<?php echo $b['id']; ?>" type="date" name="check_in" class="form-control" value="<?php echo esc($b['check_in']); ?>" required></div>
    <div class="eavm-field span-6"><label class="form-label" for="eb_co<?php echo $b['id']; ?>">Check-out</label><input id="eb_co<?php echo $b['id']; ?>" type="date" name="check_out" class="form-control" value="<?php echo esc($b['check_out']); ?>" required></div>
    <div class="eavm-field span-6"><label class="form-label" for="eb_guests<?php echo $b['id']; ?>">Guests</label><input id="eb_guests<?php echo $b['id']; ?>" type="number" name="num_guests" class="form-control" min="1" max="10" value="<?php echo (int)$b['num_guests']; ?>" required></div>
    <div class="eavm-field span-6"><label class="form-label" for="eb_pt<?php echo $b['id']; ?>">Payment intent</label><select id="eb_pt<?php echo $b['id']; ?>" name="payment_type" class="form-select"><?php foreach(['Advance','Full'] as $o): ?><option <?php echo $b['payment_type']===$o?'selected':''; ?>><?php echo $o; ?></option><?php endforeach; ?></select></div>
    <div class="eavm-field span-12"><p class="eavm-note">Money is not edited here. Use <b>Record payment</b> or <b>Cancel &amp; refund</b> so every peso stays in the history.</p></div>
  </div>
</section>
</div><div class="modal-footer eavm-foot">
  <p class="eavm-foot__note">Availability is re-checked before saving.</p>
  <div class="eavm-actions"><button class="btn btn-secondary" data-bs-dismiss="modal" type="button">Cancel</button><button class="btn btn-ocean">Save</button></div>
</div></form>
</div></div></div>
<?php endif; ?>
</td></tr>
<?php endforeach; ?>
</table></div></div>
<?php admin_shell_close(); ?>
