<?php require 'config/session.php'; require 'config/db.php'; require 'config/helpers.php'; require 'config/money.php';
$id=(int)($_GET['id']??0);
// A receipt is private: only the booking browser (or a signed-in admin) may read it.
$allowed = isset($_SESSION['admin']) || isset($_SESSION['booking_receipts'][$id]);
$st=$conn->prepare("SELECT b.*, r.room_name, r.image_urls, r.profile_image FROM bookings b JOIN rooms r ON r.id=b.room_id WHERE b.id=?");
$st->bind_param('i',$id);$st->execute();$row=$st->get_result()->fetch_assoc();$st->close();
$b=$allowed ? $row : null;
require 'includes/header.php';
if(!$b){
  echo "<div class='container section'><div class='alert alert-danger'>This receipt is not available in this browser. For your privacy, receipts open only for the device that made the booking — message us with your booking reference if you need a copy.</div><a href='index.php' class='btn btn-outline-ink btn-pill'>Back to Home</a> <a href='booking.php' class='btn btn-warning btn-pill ms-2'>Book a stay</a></div>";
  require 'includes/footer.php'; exit;
}
$nn=nights_between($b['check_in'],$b['check_out']);
$verified = money_is_verified($b);
$payLabel = $verified ? $b['payment_status'] : 'Awaiting verification';
$statusLabel = $b['booking_status'].' · '.$payLabel;
?>
<div class="container section text-center">
<p class="text-muted">Reference #<?php echo $b['id']; ?> • Details below — receipt popup included.</p>
<div class="card mx-auto" style="max-width:560px"><div class="card-body">
<p><b><?php echo esc($b['guest_name']); ?></b> • <?php echo esc($b['room_name']); ?><br>
<?php echo esc($b['check_in']); ?> → <?php echo esc($b['check_out']); ?> (<?php echo $nn; ?> night<?php echo $nn===1?'':'s'; ?>) • <?php echo peso($b['total_amount']); ?></p>
<p><?php echo status_badge($b['payment_status']); ?> <?php echo status_badge($b['booking_status']); ?></p>
<button class="btn btn-ocean btn-pill" data-bs-toggle="modal" data-bs-target="#receiptModal">Show receipt</button>
<a href="index.php" class="btn btn-outline-ink btn-pill ms-2">Back to Home</a>
<a href="booking.php" class="btn btn-warning btn-pill ms-2">Book another stay</a>
</div></div>
</div>
<!-- Receipt modal -->
<div class="modal fade" id="receiptModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false"><div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content" id="receiptCard">
<div class="modal-header" style="border-bottom:2px solid var(--wood)">
<img src="assets/images/logo.jpg" alt="EAV's Homestay logo" class="brand-logo" style="width:48px;height:48px">
<div class="ms-2"><h5 class="serif mb-0"><?php echo esc(site_info('name')); ?></h5><small class="text-muted"><?php echo esc(site_info('address')); ?></small></div>
</div>
<div class="modal-body"><div class="row g-3">
<div class="col-md-6">
<h4 class="serif">Dates Reserved</h4>
<p class="text-muted">Reference #<?php echo $b['id']; ?> — <b>Confirmed</b>. Your dates are held for <?php echo policy_hold_hours(); ?> hours while we verify your payment.<br>We will contact you at <?php echo esc($b['phone']); ?>.</p>
<table class="spec-table">
<tr><td><b>Guest:</b></td><td><?php echo esc($b['guest_name']); ?> (<?php echo (int)$b['num_guests']; ?>)</td></tr>
<tr><td><b>Room:</b></td><td><?php echo esc($b['room_name']); ?></td></tr>
<tr><td><b>Dates:</b></td><td><?php echo esc($b['check_in']); ?> → <?php echo esc($b['check_out']); ?> (<?php echo $nn; ?>)</td></tr>
<tr><td><b>Total:</b></td><td><?php echo peso($b['total_amount']); ?> • <?php echo esc($b['payment_type']); ?> via <?php echo esc($b['payment_method']); ?></td></tr>
<tr><td><b>Reservation fee:</b></td><td><?php echo peso($b['reservation_fee']); ?> (non-refundable once paid)</td></tr>
<tr><td><b>Payment:</b></td><td><b><?php echo $verified?'Verified':'Awaiting staff verification'; ?></b></td></tr>
<tr><td><b>Paid so far:</b></td><td><?php echo peso($b['amount_paid']); ?> · Balance: <?php echo peso($b['total_amount']-$b['amount_paid']); ?></td></tr>
<?php if(!$verified && !empty($b['hold_expires_at'])): ?><tr><td><b>Hold until:</b></td><td><?php echo date('M j, Y g:i A', strtotime($b['hold_expires_at'])); ?></td></tr><?php endif; ?>
<tr><td><b>Check-in:</b></td><td>From <?php echo esc(policy_check_in()); ?> · Check-out by <?php echo esc(policy_check_out()); ?></td></tr>
<tr><td><b>Status:</b></td><td><?php echo status_badge($payLabel); ?> <?php echo status_badge($b['booking_status']); ?></td></tr>
</table>
</div>
<div class="col-md-6"><img id="receiptImg" src="<?php echo esc(room_cover($b)); ?>" alt="room" style="width:100%;aspect-ratio:4/3;object-fit:contain;background:var(--gray);border-radius:.6rem;border:1px solid #e9e2d5"></div>
</div></div>
<div class="modal-footer">
<button id="saveReceipt" class="btn btn-pill btn-receipt-save">Save</button>
<a href="index.php" class="btn btn-pill btn-receipt-confirm">Confirm</a>
<button class="btn btn-pill btn-receipt-close" data-bs-dismiss="modal">Close</button>
</div>
</div></div></div>
<script>
// Auto-open receipt on arrival; Save renders an offline canvas PNG proof.
document.addEventListener('DOMContentLoaded',()=>{new bootstrap.Modal(document.getElementById('receiptModal')).show();});
const BK=<?php echo json_encode([
  'id'=>(string)$b['id'], 'guest'=>$b['guest_name'], 'room'=>$b['room_name'], 'phone'=>$b['phone'],
  'ci'=>$b['check_in'], 'co'=>$b['check_out'], 'nights'=>$nn,
  'total'=>peso($b['total_amount']), 'fee'=>peso($b['reservation_fee']),
  'paid'=>peso($b['amount_paid']), 'bal'=>peso($b['total_amount']-$b['amount_paid']),
  'hours'=>policy_check_in().' / '.policy_check_out(),
  'site'=>site_info('name'), 'addr'=>site_info('address'),
  'pay'=>$b['payment_type'].' via '.$b['payment_method'],
  'status'=>$statusLabel,
  'img'=>room_cover($b), 'logo'=>'assets/images/logo.jpg'
], JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;
function loadImg(src){return new Promise(res=>{const i=new Image();i.onload=()=>res(i);i.onerror=()=>res(null);i.src=src;});}
document.getElementById('saveReceipt').addEventListener('click',async ev=>{
  const btn=ev.currentTarget; btn.disabled=true; btn.textContent='Preparing…';
  const cv=document.createElement('canvas'); cv.width=900; cv.height=1100;
  const x=cv.getContext('2d');
  x.fillStyle='#ffffff'; x.fillRect(0,0,900,1100);
  x.fillStyle='#0A4A7A'; x.fillRect(0,0,900,150);
  const logo=await loadImg(BK.logo);
  if(logo)x.drawImage(logo,40,30,90,90);
  x.fillStyle='#ffffff'; x.font='bold 44px Georgia,serif'; x.fillText(BK.site,150,75);
  x.font='22px Arial'; x.fillText(BK.addr,150,108);
  x.fillStyle='#1a2a3a'; x.font='bold 36px Georgia,serif'; x.fillText('Booking Receipt  #'+BK.id,40,215);
  x.font='24px Arial';
  const rows=[['Guest',BK.guest],['Phone',BK.phone],['Room',BK.room],['Check-in',BK.ci+' (from '+BK.hours.split(' / ')[0]+')'],['Check-out',BK.co+' ('+BK.nights+' night(s))'],['Total',BK.total],['Reservation fee',BK.fee+' (non-refundable)'],['Paid so far',BK.paid],['Balance',BK.bal],['Payment',BK.pay],['Status',BK.status]];
  let y=270; rows.forEach(r=>{x.fillStyle='#6b7a8d';x.fillText(r[0],40,y);x.fillStyle='#1a2a3a';x.fillText(String(r[1]).slice(0,52),230,y);y+=48;});
  const photo=await loadImg(BK.img);
  if(photo){const r=photo.width/photo.height;let w=820,h=820/r;if(h>380){h=380;w=380*r;}x.drawImage(photo,(900-w)/2,y+10,w,h);y+=h;}
  x.fillStyle='#6b7a8d'; x.font='20px Arial'; x.fillText('Present this receipt on arrival. Dates are reserved; staff verify payment.',40,1060);
  const a=document.createElement('a'); a.download='booking-'+BK.id+'.png'; a.href=cv.toDataURL('image/png'); a.click();
  btn.disabled=false; btn.textContent='Save';
});
</script>
<?php require 'includes/footer.php'; ?>
