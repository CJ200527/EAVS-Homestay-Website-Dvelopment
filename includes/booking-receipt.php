<?php
function booking_receipt_render(array $b, string $assetPrefix = ''): void {
    $nn = nights_between($b['check_in'], $b['check_out']);
    $paymentSummary = booking_payment_summary($b);
    $pending = $paymentSummary['pending'];
    $payLabel = $pending ? 'Awaiting verification' : $b['payment_status'];
    $balanceLabel = $pending ? 'Expected balance on arrival' : 'Remaining balance';
    $receiptBalance = $pending ? $paymentSummary['expected_balance'] : $paymentSummary['balance'];
    $statusLabel = $b['booking_status'].' · '.$payLabel;
    $phone = ph_phone($b['phone']) ?: $b['phone'];
    $cover = $assetPrefix.room_cover($b);
    $logo = $assetPrefix.'assets/images/logo.jpg';
    $footTitle = $pending ? 'Booking confirmed; payment awaiting verification.' : ($b['booking_status']==='Declined' ? 'Booking cancelled.' : 'Present this receipt on arrival.');
    $export = [
        'id'=>(string)$b['id'], 'ref'=>booking_ref($b['id']),
        'guest'=>$b['guest_name'], 'room'=>$b['room_name'],
        'phone'=>$phone, 'email'=>$b['email'] ?? '',
        'ci'=>fmt_d($b['check_in']), 'co'=>fmt_d($b['check_out']), 'nights'=>(string)$nn,
        'guests'=>(string)(int)$b['num_guests'],
        'ciT'=>policy_check_in(), 'coT'=>policy_check_out(),
        'total'=>peso($b['total_amount']), 'fee'=>peso($paymentSummary['fee']),
        'paid'=>peso($b['amount_paid']), 'bal'=>peso($receiptBalance),
        'title'=>$paymentSummary['title'], 'pending'=>$pending,
        'balLabel'=>$pending ? 'Expected balance' : 'Remaining balance',
        'note'=>$paymentSummary['note'], 'footTitle'=>$footTitle,
        'site'=>site_info('name'), 'addr'=>site_info('address'),
        'pay'=>($b['payment_type']==='Advance'?'Reservation fee':$b['payment_type']).' via '.$b['payment_method'],
        'status'=>$statusLabel, 'img'=>$cover, 'logo'=>$logo
    ];
    ?>
<header class="rcpt-head">
  <div class="rcpt-brand">
    <img src="<?php echo esc($logo); ?>" alt="EAV's Homestay logo" class="rcpt-logo">
    <div><h5 class="serif"><?php echo esc(site_info('name')); ?></h5><small><?php echo esc(site_info('address')); ?></small></div>
  </div>
  <div class="rcpt-id">
    <span class="rcpt-eyebrow"><?php echo esc($paymentSummary['title']); ?></span>
    <span class="rcpt-ref"><?php echo esc(booking_ref($b['id'])); ?></span>
  </div>
</header>
<div class="rcpt-body">
  <div class="rcpt-main">
    <dl class="rcpt-rows">
      <div class="rcpt-row"><dt>Guest</dt><dd><?php echo esc($b['guest_name']); ?> · <?php echo (int)$b['num_guests']; ?> guest<?php echo (int)$b['num_guests']===1?'':'s'; ?></dd></div>
      <div class="rcpt-row"><dt>Phone</dt><dd><?php echo esc($phone); ?></dd></div>
      <?php if(!empty($b['email'])): ?><div class="rcpt-row"><dt>Email</dt><dd><?php echo esc($b['email']); ?></dd></div><?php endif; ?>
      <div class="rcpt-row"><dt>Room</dt><dd><?php echo esc($b['room_name']); ?></dd></div>
      <div class="rcpt-row"><dt>Check-in</dt><dd><?php echo fmt_d($b['check_in']); ?> · from <?php echo esc(policy_check_in()); ?></dd></div>
      <div class="rcpt-row"><dt>Check-out</dt><dd><?php echo fmt_d($b['check_out']); ?> · <?php echo $nn; ?> night<?php echo $nn===1?'':'s'; ?></dd></div>
      <div class="rcpt-row"><dt>Payment</dt><dd><?php echo $b['payment_type']==='Advance'?'Reservation fee':esc($b['payment_type']); ?> via <?php echo esc($b['payment_method']); ?></dd></div>
      <?php if($pending && !empty($b['hold_expires_at'])): ?><div class="rcpt-row"><dt>Dates held until</dt><dd><?php echo date('M j, Y g:i A', strtotime($b['hold_expires_at'])); ?></dd></div><?php endif; ?>
    </dl>
  </div>
  <aside class="rcpt-side">
    <img class="rcpt-photo" src="<?php echo esc($cover); ?>" alt="<?php echo esc($b['room_name']); ?>">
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
  <p><b><?php echo esc($footTitle); ?></b> <?php echo esc($paymentSummary['note']); ?> We will contact you at <?php echo esc($phone); ?>.</p>
  <span class="rcpt-foot__meta">Check-in <?php echo esc(policy_check_in()); ?> · Check-out <?php echo esc(policy_check_out()); ?> · <?php echo esc(site_info('name')); ?></span>
</footer>
<script type="application/json" data-receipt-data><?php echo json_encode($export, JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE); ?></script>
<?php
}
