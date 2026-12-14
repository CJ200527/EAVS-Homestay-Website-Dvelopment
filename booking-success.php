<?php require 'config/session.php'; require 'config/db.php'; require 'config/helpers.php'; require 'config/money.php';
require_once __DIR__.'/includes/booking-receipt.php';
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
  echo "<div class='container section'><div class='alert alert-danger'>This receipt is not available in this browser. For your privacy, receipts open only for the device that made the booking — message us with your booking reference if you need a copy.</div><div class='cta-row'><a href='index.php' class='btn btn-outline-ink btn-pill'>Back to Home</a> <a href='booking.php' class='btn btn-warning btn-pill'>Book a stay</a></div></div>";
  require 'includes/footer.php'; exit;
}
$nn=nights_between($b['check_in'],$b['check_out']);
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
$payLabel = $paymentSummary['pending'] ? 'Awaiting verification' : $b['payment_status'];
?>
<link rel="stylesheet" href="assets/css/receipt.css?v=20261207n">
<div class="container section text-center">
<p class="text-muted">Reference #<?php echo $b['id']; ?> • Details below — receipt popup included.</p>
<div class="card mx-auto" style="max-width:560px"><div class="card-body">
<p><b><?php echo esc($b['guest_name']); ?></b> • <?php echo esc($b['room_name']); ?><br>
<?php echo esc($b['check_in']); ?> → <?php echo esc($b['check_out']); ?> (<?php echo $nn; ?> night<?php echo $nn===1?'':'s'; ?>) • <?php echo peso($b['total_amount']); ?></p>
<?php if(!empty($b['email'])): ?><p class="text-muted small">Email: <b><?php echo esc($b['email']); ?></b><?php echo $mailState==='sent' ? ' — a copy was submitted for email delivery.' : ($mailState==='failed' ? ' — we could not send it automatically; please keep this page as your copy.' : ''); ?></p><?php endif; ?>
<p><?php echo status_badge($payLabel); ?> <?php echo status_badge($b['booking_status']); ?></p>
<div class="cta-row justify-content-center">
<button class="btn btn-ocean btn-pill" data-bs-toggle="modal" data-bs-target="#receiptModal">Show receipt</button>
<a href="<?php echo $backHref; ?>" class="btn btn-outline-ink btn-pill"><?php echo $backLabel; ?></a>
<?php if(!$isAdmin): ?><a href="booking.php" class="btn btn-warning btn-pill">Book another stay</a><?php endif; ?>
</div>
</div></div>
</div>
<!-- Receipt modal -->
<div class="modal fade" id="receiptModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false"><div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content rcpt" id="receiptCard" data-booking-receipt>
<?php booking_receipt_render($b); ?>
<div class="modal-footer rcpt-actions">
  <button type="button" id="chimeRetry" class="btn btn-pill btn-outline-secondary btn-sm me-auto" hidden>Tap to play your confirmation sound</button>
  <button type="button" id="saveReceipt" class="btn btn-pill btn-receipt-save" data-save-receipt>Save as PNG</button>
  <a href="<?php echo $backHref; ?>" class="btn btn-pill btn-receipt-confirm"><?php echo $isAdmin ? 'Done' : 'Confirm'; ?></a>
  <button class="btn btn-pill btn-receipt-close" data-bs-dismiss="modal">Close</button>
</div>
</div></div></div>
<script src="assets/js/receipt.js?v=20261207n"></script>
<?php
// In-app check-in alerts for this guest booking (v0.24.20): only same-day check-ins.
$ckGuestFeed = [];
if (($b['booking_status'] ?? '') === 'Confirmed' && function_exists('checkin_notify_item')) {
  $ckItem = checkin_notify_item($b);
  if ($ckItem) {
    $ckDue = (int)($ckItem['due_at'] ?? 0);
    if (date('Y-m-d', $ckDue) === date('Y-m-d') && $ckDue > time() - 6 * 3600) $ckGuestFeed[] = $ckItem;
  }
}
?>
<script>window.EAV_CHECKIN = <?php echo json_encode(['role' => 'guest', 'chime' => true, 'items' => $ckGuestFeed], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;</script>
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
</script>
<?php require 'includes/footer.php'; ?>
