<?php
require_once 'auth.php'; require_once '../config/db.php'; require_once '../config/helpers.php'; require_once '../config/money.php'; require_once 'layout.php'; require_once 'report_common.php';
money_expire_stale_holds($conn);
[$from, $to] = report_range();
$basis = ($_GET['basis'] ?? 'payment') === 'stay' ? 'stay' : 'payment';

$join = $basis === 'stay' ? ' JOIN bookings b ON b.id=e.booking_id' : '';
$dateExpr = $basis === 'stay' ? 'b.check_in' : 'e.created_at';
$monthExpr = $basis === 'stay' ? "DATE_FORMAT(b.check_in,'%Y-%m')" : "DATE_FORMAT(e.created_at,'%Y-%m')";

$sql = "SELECT $monthExpr m,
        SUM(CASE WHEN e.kind='payment' THEN e.amount ELSE 0 END) paid,
        SUM(CASE WHEN e.kind='refund' THEN -e.amount ELSE 0 END) refunds
        FROM booking_events e $join
        WHERE e.kind IN ('payment','refund') AND DATE($dateExpr) BETWEEN ? AND ?
        GROUP BY m ORDER BY m";
$st = $conn->prepare($sql); $st->bind_param('ss', $from, $to); $st->execute();
$monthly = $st->get_result()->fetch_all(MYSQLI_ASSOC);

$sql2 = "SELECT COALESCE(e.method,'—') method,
        SUM(CASE WHEN e.kind='payment' THEN e.amount ELSE 0 END) paid,
        SUM(CASE WHEN e.kind='refund' THEN -e.amount ELSE 0 END) refunds
        FROM booking_events e $join
        WHERE e.kind IN ('payment','refund') AND DATE($dateExpr) BETWEEN ? AND ?
        GROUP BY e.method ORDER BY paid DESC";
$st2 = $conn->prepare($sql2); $st2->bind_param('ss', $from, $to); $st2->execute();
$byMethod = $st2->get_result()->fetch_all(MYSQLI_ASSOC);

$gross = 0; $refunds = 0;
foreach ($monthly as $m) { $gross += (float)$m['paid']; $refunds += (float)$m['refunds']; }
$net = $gross - $refunds;
$outstanding = (float)$conn->query("SELECT COALESCE(SUM(total_amount-amount_paid),0) s FROM bookings WHERE booking_status<>'Declined' AND payment_status<>'Fully Paid'")->fetch_assoc()['s'];
$rangeLbl = date('M j, Y', strtotime($from)) . ' – ' . date('M j, Y', strtotime($to));
$basisLbl = $basis === 'stay' ? 'Stay date' : 'Payment date';

$export = $_GET['export'] ?? '';
if ($export === 'csv') {
    $out = [['Monthly summary — ' . $basisLbl]];
    $out[] = ['Month', 'Payments', 'Refunds', 'Net'];
    foreach ($monthly as $m) {
        $out[] = [report_month_label($m['m']), number_format((float)$m['paid'], 2, '.', ''), number_format((float)$m['refunds'], 2, '.', ''), number_format((float)$m['paid'] - (float)$m['refunds'], 2, '.', '')];
    }
    $out[] = ['TOTAL', number_format($gross, 2, '.', ''), number_format($refunds, 2, '.', ''), number_format($net, 2, '.', '')];
    $out[] = [];
    $out[] = ['By payment method'];
    $out[] = ['Method', 'Payments', 'Refunds', 'Net'];
    foreach ($byMethod as $m) {
        $out[] = [$m['method'], number_format((float)$m['paid'], 2, '.', ''), number_format((float)$m['refunds'], 2, '.', ''), number_format((float)$m['paid'] - (float)$m['refunds'], 2, '.', '')];
    }
    csv_download('revenue_' . $basis . '_' . $from . '_' . $to . '.csv', $out[1], array_slice($out, 2));
}
if ($export === 'pdf') {
    require '../config/pdf.php';
    $pdf = new SimplePdf(false, __DIR__ . '/../assets/images/logo.jpg');
    $pdf->header('Revenue Report', ['Range: ' . $rangeLbl, 'Date basis: ' . $basisLbl, 'Generated: ' . date('M j, Y g:i A')]);
    $pdf->summary([
        ['Gross payments', money_plain($gross)],
        ['Refunds', money_plain($refunds)],
        ['Net collected', money_plain($net)],
        ['Outstanding now', money_plain($outstanding)],
    ]);
    $prows = [];
    foreach ($monthly as $m) {
        $prows[] = [report_month_label($m['m']), money_plain($m['paid']), money_plain($m['refunds']), money_plain((float)$m['paid'] - (float)$m['refunds'])];
    }
    $pdf->table(['Month', 'Payments', 'Refunds', 'Net'], [190, 110, 110, 113], $prows, ['right' => [1, 2, 3], 'repeat_title' => 'Revenue Report']);
    $pdf->text($pdf->margin, $pdf->cursor + 4, 9, 'By payment method', true, '#0A4A7A');
    $pdf->cursor += 12;
    $mrows = [];
    foreach ($byMethod as $m) $mrows[] = [$m['method'], money_plain($m['paid']), money_plain($m['refunds']), money_plain((float)$m['paid'] - (float)$m['refunds'])];
    $pdf->table(['Method', 'Payments', 'Refunds', 'Net'], [190, 110, 110, 113], $mrows, ['right' => [1, 2, 3], 'repeat_title' => 'Revenue Report']);
    $pdf->text($pdf->margin, $pdf->cursor, 7.5, $basis === 'stay' ? 'Stay-date basis attributes each payment to the month of the stay, not the day cash moved.' : 'Payment-date basis is true cash flow: the day each payment or refund was recorded.', false, '#6b7a8d');
    report_pdf_start('revenue_' . $basis . '_' . $from . '_' . $to . '.pdf');
    echo $pdf->output(); exit;
}

$qs = function ($over = []) use ($from, $to, $basis) {
    return http_build_query(array_merge(['from' => $from, 'to' => $to, 'basis' => $basis], $over));
};
admin_shell_open('Revenue Report', 'reports', false, false, 'paper');
admin_strip('Revenue Report', $rangeLbl . ' • ' . $basisLbl,
    '<a class="btn btn-outline-secondary btn-sm" href="reports.php">← Back to reports</a>');
?>
<div class="report-page">
<div class="ad-card glass tool-card mb-3"><div class="report-toolbar">
  <form method="get" class="report-toolbar grow">
    <div class="fld"><label>From</label><input type="date" name="from" class="form-control form-control-sm" value="<?php echo esc($from); ?>"></div>
    <div class="fld"><label>To</label><input type="date" name="to" class="form-control form-control-sm" value="<?php echo esc($to); ?>"></div>
    <input type="hidden" name="basis" value="<?php echo $basis; ?>">
    <div class="fld"><label>Date basis</label><div class="report-pill">
      <a class="<?php echo $basis === 'payment' ? 'on' : ''; ?>" href="?<?php echo $qs(['basis' => 'payment']); ?>">Payment date</a>
      <a class="<?php echo $basis === 'stay' ? 'on' : ''; ?>" href="?<?php echo $qs(['basis' => 'stay']); ?>">Stay date</a>
    </div></div>
    <div class="fld"><label>&nbsp;</label><button class="btn btn-ocean btn-sm">Apply</button></div>
  </form>
  <div class="report-actions">
    <a class="btn btn-outline-secondary btn-sm" href="?<?php echo $qs(['export' => 'csv']); ?>">CSV</a>
    <a class="btn btn-outline-secondary btn-sm" href="?<?php echo $qs(['export' => 'pdf']); ?>">PDF</a>
    <a class="btn btn-secondary btn-sm" href="report-revenue.php">Reset</a>
  </div>
</div></div>

<div class="report-summary">
  <div class="rs-box"><div class="k">Gross payments</div><div class="v"><?php echo peso($gross); ?></div><div class="s">verified money in</div></div>
  <div class="rs-box"><div class="k">Refunds</div><div class="v"><?php echo peso($refunds); ?></div><div class="s">money returned</div></div>
  <div class="rs-box"><div class="k">Net collected</div><div class="v"><?php echo peso($net); ?></div><div class="s">gross − refunds</div></div>
  <div class="rs-box"><div class="k">Outstanding now</div><div class="v"><?php echo peso($outstanding); ?></div><div class="s">not yet collected</div></div>
</div>

<div class="row g-3">
  <div class="col-lg-7"><div class="ad-card glass p-3">
    <h5 class="serif">Monthly breakdown</h5>
    <div class="table-responsive"><table class="table table-sm report-table align-middle">
      <thead><tr><th>Month</th><th class="num">Payments</th><th class="num">Refunds</th><th class="num">Net</th></tr></thead>
      <tbody>
      <?php if (!$monthly): ?><tr><td colspan="4" class="report-empty">No money recorded in this range.</td></tr><?php endif; ?>
      <?php foreach ($monthly as $m): ?>
        <tr><td><b><?php echo report_month_label($m['m']); ?></b></td><td class="num text-success"><?php echo peso($m['paid']); ?></td><td class="num text-danger"><?php echo peso($m['refunds']); ?></td><td class="num"><b><?php echo peso((float)$m['paid'] - (float)$m['refunds']); ?></b></td></tr>
      <?php endforeach; ?>
      </tbody>
      <tfoot><tr><td>Total</td><td class="num"><?php echo peso($gross); ?></td><td class="num"><?php echo peso($refunds); ?></td><td class="num"><?php echo peso($net); ?></td></tr></tfoot>
    </table></div>
  </div></div>
  <div class="col-lg-5"><div class="ad-card glass p-3">
    <h5 class="serif">By payment method</h5>
    <div class="table-responsive"><table class="table table-sm report-table align-middle">
      <thead><tr><th>Method</th><th class="num">In</th><th class="num">Refunded</th><th class="num">Net</th></tr></thead>
      <tbody>
      <?php if (!$byMethod): ?><tr><td colspan="4" class="report-empty">No payments in this range.</td></tr><?php endif; ?>
      <?php foreach ($byMethod as $m): ?>
        <tr><td><b><?php echo esc($m['method']); ?></b></td><td class="num"><?php echo peso($m['paid']); ?></td><td class="num"><?php echo peso($m['refunds']); ?></td><td class="num"><?php echo peso((float)$m['paid'] - (float)$m['refunds']); ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <p class="small text-muted mb-0"><?php echo $basis === 'stay' ? 'Stay-date basis: money is grouped by the month of the stay.' : 'Payment-date basis: true cash flow — the day each payment was recorded.'; ?></p>
  </div></div>
</div>
</div>
<?php admin_shell_close(); ?>
