<?php require 'config/session.php'; require 'config/db.php'; require 'config/helpers.php'; require 'config/money.php';
$id=(int)($_GET['id']??0);
// A receipt is private: only the booking browser (or a signed-in admin) may read it.
$allowed = isset($_SESSION['admin']) || isset($_SESSION['booking_receipts'][$id]);
$st=$conn->prepare("SELECT b.*, r.room_name, r.image_urls, r.profile_image FROM bookings b JOIN rooms r ON r.id=b.room_id WHERE b.id=?");
$st->bind_param('i',$id);$st->execute();$row=$st->get_result()->fetch_assoc();$st->close();
$b=$allowed ? $row : null;
// Mail is submitted by the successful POST, never by opening or refreshing a receipt.
$mailState = $b ? ($_SESSION['booking_mail_sent'][$id] ?? '') : '';
unset($_SESSION['booking_mail_sent'][$id]);
require 'includes/header.php';
if(!$b){
  echo "<div class='container section'><div class='alert alert-danger'>This receipt is not available in this browser. For your privacy, receipts open only for the device that made the booking — message us with your booking reference if you need a copy.</div><a href='index.php' class='btn btn-outline-ink btn-pill'>Back to Home</a> <a href='booking.php' class='btn btn-warning btn-pill ms-2'>Book a stay</a></div>";
  require 'includes/footer.php'; exit;
}
$nn=nights_between($b['check_in'],$b['check_out']);
$verified = money_is_verified($b);
// Desk receipts (walk-in) get admin labels; guest bookings stay guest-first even
// when the same browser also has an admin session — the booking's own origin decides.
$deskBooking = false;
$evSt = $conn->prepare("SELECT actor FROM booking_events WHERE booking_id=? AND kind='created' ORDER BY id LIMIT 1");
$evSt->bind_param('i', $id); $evSt->execute();
$evRow = $evSt->get_result()->fetch_assoc(); $evSt->close();
$deskBooking = $evRow && trim((string)($evRow['actor'] ?? '')) === 'staff';
$isAdmin = isset($_SESSION['admin']) && $deskBooking;
$backHref = $isAdmin ? 'admin/bookings.php' : 'index.php';
$backLabel = $isAdmin ? 'Back to bookings' : 'Back to Home';
$paymentSummary = booking_payment_summary($b);
$pending = $paymentSummary['pending'];
$payLabel = $pending ? 'Awaiting verification' : $b['payment_status'];
$balanceLabel = $pending ? 'Expected balance on arrival' : 'Remaining balance';
$receiptBalance = $pending ? $paymentSummary['expected_balance'] : $paymentSummary['balance'];
$statusLabel = $b['booking_status'].' · '.$payLabel;
?>
<div class="container section text-center">
<p class="text-muted">Reference #<?php echo $b['id']; ?> • Details below — receipt popup included.</p>
<div class="card mx-auto" style="max-width:560px"><div class="card-body">
<p><b><?php echo esc($b['guest_name']); ?></b> • <?php echo esc($b['room_name']); ?><br>
<?php echo esc($b['check_in']); ?> → <?php echo esc($b['check_out']); ?> (<?php echo $nn; ?> night<?php echo $nn===1?'':'s'; ?>) • <?php echo peso($b['total_amount']); ?></p>
<?php if(!empty($b['email'])): ?><p class="text-muted small">Email: <b><?php echo esc($b['email']); ?></b><?php echo $mailState==='sent' ? ' — a copy was submitted for email delivery.' : ($mailState==='failed' ? ' — we could not send it automatically; please keep this page as your copy.' : ''); ?></p><?php endif; ?>
<p><?php echo status_badge($payLabel); ?> <?php echo status_badge($b['booking_status']); ?></p>
<button class="btn btn-ocean btn-pill" data-bs-toggle="modal" data-bs-target="#receiptModal">Show receipt</button>
<a href="<?php echo $backHref; ?>" class="btn btn-outline-ink btn-pill ms-2"><?php echo $backLabel; ?></a>
<?php if(!$isAdmin): ?><a href="booking.php" class="btn btn-warning btn-pill ms-2">Book another stay</a><?php endif; ?>
</div></div>
</div>
<!-- Receipt modal -->
<div class="modal fade" id="receiptModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false"><div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content rcpt" id="receiptCard">
<header class="rcpt-head">
  <div class="rcpt-brand">
    <img src="assets/images/logo.jpg" alt="EAV's Homestay logo" class="rcpt-logo">
    <div><h5 class="serif"><?php echo esc(site_info('name')); ?></h5><small><?php echo esc(site_info('address')); ?></small></div>
  </div>
  <div class="rcpt-id">
    <span class="rcpt-eyebrow"><?php echo esc($paymentSummary['title']); ?></span>
    <span class="rcpt-ref"><?php echo booking_ref($b['id']); ?></span>
  </div>
</header>
<div class="rcpt-body">
  <div class="rcpt-main">
    <dl class="rcpt-rows">
      <div class="rcpt-row"><dt>Guest</dt><dd><?php echo esc($b['guest_name']); ?> · <?php echo (int)$b['num_guests']; ?> guest<?php echo (int)$b['num_guests']===1?'':'s'; ?></dd></div>
      <div class="rcpt-row"><dt>Phone</dt><dd><?php echo esc(ph_phone($b['phone']) ?: $b['phone']); ?></dd></div>
      <?php if(!empty($b['email'])): ?><div class="rcpt-row"><dt>Email</dt><dd><?php echo esc($b['email']); ?></dd></div><?php endif; ?>
      <div class="rcpt-row"><dt>Room</dt><dd><?php echo esc($b['room_name']); ?></dd></div>
      <div class="rcpt-row"><dt>Check-in</dt><dd><?php echo fmt_d($b['check_in']); ?> · from <?php echo esc(policy_check_in()); ?></dd></div>
      <div class="rcpt-row"><dt>Check-out</dt><dd><?php echo fmt_d($b['check_out']); ?> · <?php echo $nn; ?> night<?php echo $nn===1?'':'s'; ?></dd></div>
      <div class="rcpt-row"><dt>Payment</dt><dd><?php echo $b['payment_type']==='Advance'?'Reservation fee':esc($b['payment_type']); ?> via <?php echo esc($b['payment_method']); ?></dd></div>
      <?php if($pending && !empty($b['hold_expires_at'])): ?><div class="rcpt-row"><dt>Dates held until</dt><dd><?php echo date('M j, Y g:i A', strtotime($b['hold_expires_at'])); ?></dd></div><?php endif; ?>
    </dl>
  </div>
  <aside class="rcpt-side">
    <img id="receiptImg" class="rcpt-photo" src="<?php echo esc(room_cover($b)); ?>" alt="<?php echo esc($b['room_name']); ?>">
    <div class="rcpt-amount">
      <span class="rcpt-eyebrow">Total for stay</span>
      <strong class="serif"><?php echo peso($b['total_amount']); ?></strong>
      <div class="rcpt-amount__lines">
        <span>Reservation fee <b><?php echo peso($paymentSummary['fee']); ?></b></span>
        <span>Verified paid <b><?php echo peso($b['amount_paid']); ?></b></span>
        <span><?php echo esc($balanceLabel); ?> <b><?php echo peso($receiptBalance); ?></b></span>
      </div>
      <p class="small text-muted mt-2 mb-0">Fee included in total, not an extra charge.<?php if($pending): ?> Expected balance applies once the reservation fee is verified.<?php endif; ?></p>
      <div class="rcpt-status"><?php echo status_badge($payLabel); ?> <?php echo status_badge($b['booking_status']); ?></div>
    </div>
  </aside>
</div>
<div class="rcpt-perf" aria-hidden="true"></div>
<footer class="rcpt-foot">
  <p><b><?php echo $pending ? 'Booking confirmed; payment awaiting verification.' : ($b['booking_status']==='Declined' ? 'Booking cancelled.' : 'Present this receipt on arrival.'); ?></b> <?php echo esc($paymentSummary['note']); ?> We will contact you at <?php echo esc(ph_phone($b['phone']) ?: $b['phone']); ?>.</p>
  <span class="rcpt-foot__meta">Check-in <?php echo esc(policy_check_in()); ?> · Check-out <?php echo esc(policy_check_out()); ?> · <?php echo esc(site_info('name')); ?></span>
</footer>
<div class="modal-footer rcpt-actions">
  <button type="button" id="chimeRetry" class="btn btn-pill btn-outline-secondary btn-sm me-auto" hidden>Tap to play your confirmation sound</button>
  <button id="saveReceipt" class="btn btn-pill btn-receipt-save">Save PNG</button>
  <a href="<?php echo $backHref; ?>" class="btn btn-pill btn-receipt-confirm"><?php echo $isAdmin ? 'Done' : 'Confirm'; ?></a>
  <button class="btn btn-pill btn-receipt-close" data-bs-dismiss="modal">Close</button>
</div>
</div></div></div>
<script>
// Auto-open receipt on arrival and play the confirmation chime (chime.js, no audio files).
// Phones block autoplay until the screen is touched: the first tap plays it, and a
// tap-to-play button appears in the footer if the browser never allows it.
document.addEventListener('DOMContentLoaded',()=>{
  const modalEl=document.getElementById('receiptModal');
  const retry=document.getElementById('chimeRetry');
  let played=false;
  function play(){
    if(played||!window.EAVChime){ if(!window.EAVChime&&retry)retry.hidden=false; return; }
    played=true; if(retry)retry.hidden=true;
    // chime.js calls back when audio stays blocked, so the tap can try again.
    window.EAVChime(()=>{ played=false; if(retry)retry.hidden=false; });
  }
  modalEl.addEventListener('shown.bs.modal',()=>{
    document.addEventListener('pointerdown',play);
    if(retry)retry.addEventListener('click',play);
    play();
  });
  new bootstrap.Modal(modalEl).show();
});
const BK=<?php echo json_encode([
  'id'=>(string)$b['id'], 'ref'=>booking_ref($b['id']),
  'guest'=>$b['guest_name'], 'room'=>$b['room_name'],
  'phone'=>ph_phone($b['phone']) ?: $b['phone'], 'email'=>$b['email'] ?? '',
  'ci'=>fmt_d($b['check_in']), 'co'=>fmt_d($b['check_out']), 'nights'=>(string)$nn,
  'guests'=>(string)(int)$b['num_guests'],
  'ciT'=>policy_check_in(), 'coT'=>policy_check_out(),
  'total'=>peso($b['total_amount']), 'fee'=>peso($paymentSummary['fee']),
  'paid'=>peso($b['amount_paid']), 'bal'=>peso($receiptBalance),
  'title'=>$paymentSummary['title'], 'pending'=>$pending,
  'balLabel'=>$pending ? 'Expected balance' : 'Remaining balance',
  'note'=>$paymentSummary['note'],
  'footTitle'=>$pending ? 'Booking confirmed; payment awaiting verification.' : ($b['booking_status']==='Declined' ? 'Booking cancelled.' : 'Present this receipt on arrival.'),
  'site'=>site_info('name'), 'addr'=>site_info('address'),
  'pay'=>($b['payment_type']==='Advance'?'Reservation fee':$b['payment_type']).' via '.$b['payment_method'],
  'status'=>$statusLabel,
  'img'=>room_cover($b), 'logo'=>'assets/images/logo.jpg'
], JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;
function loadImg(src){return new Promise(res=>{const i=new Image();i.onload=()=>res(i);i.onerror=()=>res(null);i.src=src;});}
document.getElementById('saveReceipt').addEventListener('click',async ev=>{
  const btn=ev.currentTarget; btn.disabled=true; btn.textContent='Preparing…';
  const W=900,H=980,M=44;
  const cv=document.createElement('canvas'); cv.width=W; cv.height=H;
  const x=cv.getContext('2d');
  const C={oc:'#0A4A7A',oc2:'#0E6BA8',cream:'#FFF8EC',wood:'#C8A97E',ink:'#1a2a3a',mute:'#5d6b7a',sand:'#f4f1ea',line:'#e4dbc9'};
  const rr=(x0,y0,w,h,r)=>{x.beginPath();x.moveTo(x0+r,y0);x.arcTo(x0+w,y0,x0+w,y0+h,r);x.arcTo(x0+w,y0+h,x0,y0+h,r);x.arcTo(x0,y0+h,x0,y0,r);x.arcTo(x0,y0,x0+w,y0,r);x.closePath();};
  const spaced=(t,px,py,sp,fill,font)=>{x.font=font;x.fillStyle=fill;let cx=px;for(const ch of t){x.fillText(ch,cx,py);cx+=x.measureText(ch).width+sp;}};
  x.fillStyle=C.cream; x.fillRect(0,0,W,H);
  // Letterhead
  const hg=x.createLinearGradient(0,0,W,168); hg.addColorStop(0,C.oc); hg.addColorStop(1,C.oc2);
  x.fillStyle=hg; x.fillRect(0,0,W,168);
  const logo=await loadImg(BK.logo);
  if(logo){ x.save(); rr(M,32,100,100,16); x.clip(); x.drawImage(logo,M,32,100,100); x.restore(); }
  x.fillStyle='#fff'; x.font='bold 38px Georgia,serif'; x.fillText(BK.site,168,84);
  x.fillStyle='rgba(255,255,255,.8)'; x.font='18px Arial'; x.fillText(BK.addr,168,116);
  spaced('BOOKING DETAILS',642,58,2.5,'rgba(255,255,255,.72)','bold 13px Arial');
  x.strokeStyle='rgba(255,255,255,.55)'; x.lineWidth=1.5; rr(642,76,214,38,19); x.stroke();
  x.fillStyle='#fff'; x.font='bold 17px Arial'; x.textAlign='center'; x.fillText(BK.ref,749,101); x.textAlign='start';
  // Title
  x.fillStyle=C.ink; x.font='bold 34px Georgia,serif'; x.fillText(BK.title,M,228);
  x.fillStyle=C.wood; x.fillRect(M,246,812,3);
  // Detail rows (left column)
  const rows=[['Guest',BK.guest],['Phone',BK.phone],['Email',BK.email||'—'],['Room',BK.room],
    ['Check-in',BK.ci+' · from '+BK.ciT],['Check-out',BK.co+' · '+BK.nights+' night(s)'],
    ['Guests',BK.guests+' guest(s)'],['Payment',BK.pay],['Reservation fee',BK.fee],
    ['Verified paid',BK.paid],[BK.balLabel,BK.bal],['Status',BK.status]];
  let y=288;
  rows.forEach(r=>{
    spaced(String(r[0]).toUpperCase(),M,y,1.2,C.mute,'bold 11px Arial');
    x.fillStyle=C.ink; x.font='19px Arial';
    x.fillText(String(r[1]).slice(0,36),196,y);
    x.strokeStyle=C.line; x.lineWidth=1; x.beginPath(); x.moveTo(M,y+12); x.lineTo(556,y+12); x.stroke();
    y+=43;
  });
  // Room photo (right column, 4:3 matte)
  const photo=await loadImg(BK.img);
  rr(612,288,244,183,14); x.fillStyle=C.sand; x.fill();
  if(photo){
    x.save(); rr(612,288,244,183,14); x.clip();
    const s=Math.min(244/photo.width,183/photo.height);
    const dw=photo.width*s, dh=photo.height*s;
    x.drawImage(photo,612+(244-dw)/2,288+(183-dh)/2,dw,dh);
    x.restore();
  }
  // Amount card
  rr(612,491,244,150,14); x.fillStyle='#fff'; x.fill();
  x.save(); rr(612,491,244,150,14); x.clip(); x.fillStyle=C.wood; x.fillRect(612,491,244,5); x.restore();
  spaced('TOTAL FOR STAY',630,522,1.6,C.mute,'bold 11px Arial');
  x.fillStyle=C.oc; x.font='bold 32px Georgia,serif'; x.fillText(BK.total,630,560);
  const line=(l,v,yy)=>{ x.textAlign='start'; x.font='15px Arial'; x.fillStyle=C.mute; x.fillText(l,630,yy);
    x.textAlign='right'; x.font='bold 15px Arial'; x.fillStyle=C.ink; x.fillText(v,838,yy); x.textAlign='start'; };
  line('Reservation fee',BK.fee,588);
  line('Verified paid',BK.paid,609);
  line(BK.balLabel,BK.bal,630);
  x.fillStyle=C.mute; x.font='13px Arial'; x.fillText('Fee included in total.',612,724);
  if(BK.pending){ x.fillText('Expected balance applies once',612,746); x.fillText('the reservation fee is verified.',612,764); }
  // Status chip
  rr(612,660,244,34,17); x.fillStyle=C.sand; x.fill();
  x.fillStyle=C.ink; x.font='bold 12.5px Arial'; x.textAlign='center';
  x.fillText(String(BK.status).slice(0,42),734,682); x.textAlign='start';
  // Perforated ticket edge + footer
  x.strokeStyle='#d9c9a8'; x.lineWidth=2; x.setLineDash([2,7]);
  x.beginPath(); x.moveTo(M,850); x.lineTo(856,850); x.stroke(); x.setLineDash([]);
  x.fillStyle='#fff';
  x.beginPath(); x.arc(M,850,10,0,Math.PI*2); x.fill();
  x.beginPath(); x.arc(856,850,10,0,Math.PI*2); x.fill();
  x.fillStyle=C.ink; x.font='bold 20px Georgia,serif'; x.fillText(BK.footTitle,M,890,812);
  x.fillStyle=C.mute; x.font='16px Arial'; x.fillText(BK.note,M,916,812);
  spaced(('CHECK-IN '+BK.ciT+'   ·   CHECK-OUT '+BK.coT).toUpperCase(),M,946,1.4,'#8a7a63','bold 11.5px Arial');
  const a=document.createElement('a'); a.download='booking-'+BK.id+'.png'; a.href=cv.toDataURL('image/png'); a.click();
  btn.disabled=false; btn.textContent='Save PNG';
});
</script>
<?php require 'includes/footer.php'; ?>
