<?php
require_once 'auth.php'; require_once '../config/db.php'; require_once '../config/helpers.php'; require_once '../config/money.php'; require_once 'layout.php';
money_expire_stale_holds($conn);

$m0 = date('Y-m-01'); $m1 = date('Y-m-t'); $mLabel = date('F Y');
$bookedThisMonth = (int)$conn->query("SELECT COUNT(*) c FROM bookings WHERE DATE_FORMAT(created_at,'%Y-%m')=DATE_FORMAT(NOW(),'%Y-%m')")->fetch_assoc()['c'];
$collected = (float)$conn->query("SELECT COALESCE(SUM(amount),0) s FROM booking_events WHERE kind IN ('payment','refund') AND DATE_FORMAT(created_at,'%Y-%m')=DATE_FORMAT(NOW(),'%Y-%m')")->fetch_assoc()['s'];
$outRow = $conn->query("SELECT COALESCE(SUM(total_amount-amount_paid),0) s FROM bookings WHERE booking_status<>'Declined' AND payment_status<>'Fully Paid'")->fetch_assoc();
$outstanding = (float)$outRow['s'];
$verifyN = (int)$conn->query("SELECT COUNT(*) c FROM bookings WHERE booking_status='Confirmed' AND payment_verified_at IS NULL")->fetch_assoc()['c'];

// Occupancy for the current month, active rooms only.
$rooms = $conn->query("SELECT id,room_name FROM rooms WHERE status='active' ORDER BY id")->fetch_all(MYSQLI_ASSOC);
$days = (int)((strtotime($m1) - strtotime($m0)) / 86400) + 1;
$stays = $conn->query("SELECT room_id,check_in,check_out FROM bookings WHERE booking_status IN ('Confirmed','CheckedIn','CheckedOut','Completed') AND check_in<='$m1' AND check_out>'$m0'")->fetch_all(MYSQLI_ASSOC);
$bookedNights = 0;
foreach ($stays as $s) {
    $a = max(strtotime($s['check_in']), strtotime($m0));
    $b = min(strtotime($s['check_out']), strtotime($m1 . ' +1 day'));
    if ($b > $a) $bookedNights += (int)(($b - $a) / 86400);
}
$availNights = count($rooms) * $days;
$occPct = $availNights > 0 ? round(100 * $bookedNights / $availNights) : 0;

$rangeQ = 'from=' . urlencode($m0) . '&to=' . urlencode(date('Y-m-d'));
admin_shell_open('Reports', 'reports', false, false, 'paper');
admin_strip('Reports', $mLabel . ' • live figures from the money ledger', '');
?>
<div class="report-page">
<div class="row g-3 mb-3 report-kpis">
  <div class="col-6 col-xl-3"><div class="kpi-card glass has-link">
    <div class="kpi-main"><span class="kpi-badge tone-cyan"><svg class="kpi-icon"><use href="#i-book"/></svg></span>
      <div class="kpi-text"><div class="kpi-title">Bookings This Month</div><div class="kpi-value"><?php echo $bookedThisMonth; ?></div></div></div>
    <div class="kpi-foot">created in <?php echo date('M'); ?><span class="kpi-go">Register →</span></div>
    <a class="stretched-link" href="report-bookings.php?<?php echo $rangeQ; ?>" aria-label="Open booking register"></a>
  </div></div>
  <div class="col-6 col-xl-3"><div class="kpi-card glass has-link">
    <div class="kpi-main"><span class="kpi-badge tone-wood"><svg class="kpi-icon"><use href="#k-peso"/></svg></span>
      <div class="kpi-text"><div class="kpi-title">Collected This Month</div><div class="kpi-value kpi-value-money"><?php echo peso($collected); ?></div></div></div>
    <div class="kpi-foot">payments minus refunds<span class="kpi-go">Revenue →</span></div>
    <a class="stretched-link" href="report-revenue.php?<?php echo $rangeQ; ?>" aria-label="Open revenue report"></a>
  </div></div>
  <div class="col-6 col-xl-3"><div class="kpi-card glass has-link">
    <div class="kpi-main"><span class="kpi-badge tone-green"><svg class="kpi-icon"><use href="#k-inbox"/></svg></span>
      <div class="kpi-text"><div class="kpi-title">Outstanding</div><div class="kpi-value kpi-value-money"><?php echo peso($outstanding); ?></div></div></div>
    <div class="kpi-foot">balance on active bookings · <?php echo $verifyN; ?> to verify<span class="kpi-go">Verify →</span></div>
    <a class="stretched-link" href="bookings.php?filter=verify" aria-label="Verify payments"></a>
  </div></div>
  <div class="col-6 col-xl-3"><div class="kpi-card glass has-link">
    <div class="kpi-main"><span class="kpi-badge"><svg class="kpi-icon"><use href="#k-bed"/></svg></span>
      <div class="kpi-text"><div class="kpi-title">Occupancy · <?php echo date('M'); ?></div><div class="kpi-value"><?php echo $occPct; ?>%</div></div></div>
    <div class="kpi-foot"><?php echo $bookedNights; ?>/<?php echo $availNights; ?> nights · active rooms<span class="kpi-go">Occupancy →</span></div>
    <a class="stretched-link" href="report-occupancy.php?<?php echo $rangeQ; ?>" aria-label="Open occupancy report"></a>
  </div></div>
</div>

<h5 class="serif mb-2">Choose a report</h5>
<div class="report-grid">
  <a class="report-card" href="report-bookings.php?<?php echo $rangeQ; ?>">
    <span class="report-card-icon"><svg class="act-icon"><use href="#i-book"/></svg></span>
    <h5 class="serif">Booking Register</h5>
    <p>Every reservation in a date range — guest, room, stay dates, total, paid, balance and status. Download as CSV or PDF.</p>
    <span class="report-card-go">Open report →</span>
  </a>
  <a class="report-card" href="report-revenue.php?<?php echo $rangeQ; ?>">
    <span class="report-card-icon"><svg class="act-icon"><use href="#k-peso"/></svg></span>
    <h5 class="serif">Revenue</h5>
    <p>Money actually collected, refunds, and net income. Switch between payment date (cash flow) and stay date.</p>
    <span class="report-card-go">Open report →</span>
  </a>
  <a class="report-card" href="report-occupancy.php?<?php echo $rangeQ; ?>">
    <span class="report-card-icon"><svg class="act-icon"><use href="#k-bed"/></svg></span>
    <h5 class="serif">Occupancy</h5>
    <p>Booked room-nights versus available nights for active rooms. See which room carries the month.</p>
    <span class="report-card-go">Open report →</span>
  </a>
</div>
<p class="text-muted small mt-3 mb-0">Figures come from the booking ledger. A payment counts only after staff verify it; refunds subtract automatically. PDF files print amounts as “PHP” because the built-in PDF font has no peso glyph.</p>
</div>
<?php admin_shell_close(); ?>
