<?php
require_once 'auth.php'; require_once '../config/db.php'; require_once '../config/helpers.php'; require_once '../config/money.php'; require_once 'layout.php'; require_once 'report_common.php';
money_expire_stale_holds($conn);
[$from, $to] = report_range();
$status = $_GET['status'] ?? 'all';
$allowed = ['all', 'verify', 'Confirmed', 'CheckedIn', 'CheckedOut', 'Completed', 'Declined'];
if (!in_array($status, $allowed, true)) $status = 'all';
$room = (int)($_GET['room'] ?? 0);
$q = trim($_GET['q'] ?? '');
$paid = ($_GET['paid'] ?? '') === '1';
$bal  = ($_GET['bal'] ?? '') === '1';

$where = ["b.check_in BETWEEN ? AND ?"]; $types = 'ss'; $params = [$from, $to];
if ($status === 'verify') { $where[] = "b.booking_status='Confirmed' AND b.payment_verified_at IS NULL"; }
elseif ($status !== 'all') { $where[] = "b.booking_status=?"; $types .= 's'; $params[] = $status; }
if ($room > 0) { $where[] = "b.room_id=?"; $types .= 'i'; $params[] = $room; }
if ($q !== '') { $where[] = "(b.guest_name LIKE ? OR b.phone LIKE ?)"; $types .= 'ss'; $like = "%$q%"; $params[] = $like; $params[] = $like; }
if ($paid) $where[] = "b.amount_paid > 0";
if ($bal)  $where[] = "b.total_amount > b.amount_paid";
$sql = "SELECT b.*, r.room_name FROM bookings b JOIN rooms r ON r.id=b.room_id WHERE " . implode(' AND ', $where) . " ORDER BY b.check_in DESC, b.id DESC";
$st = $conn->prepare($sql); $st->bind_param($types, ...$params); $st->execute();
$rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
$rooms = $conn->query("SELECT id,room_name FROM rooms ORDER BY id")->fetch_all(MYSQLI_ASSOC);

$sumTotal = 0; $sumPaid = 0;
foreach ($rows as $r) { $sumTotal += (float)$r['total_amount']; $sumPaid += (float)$r['amount_paid']; }
$sumBal = max(0, $sumTotal - $sumPaid);
$rangeLbl = date('M j, Y', strtotime($from)) . ' – ' . date('M j, Y', strtotime($to));

$export = $_GET['export'] ?? '';
if ($export === 'csv') {
    $out = [];
    foreach ($rows as $r) {
        $out[] = [
            $bno($r['id']), $r['guest_name'], $r['phone'], $r['room_name'],
            fmt_d($r['check_in']), fmt_d($r['check_out']), nights_between($r['check_in'], $r['check_out']), $r['num_guests'],
            number_format((float)$r['total_amount'], 2, '.', ''),
            number_format((float)$r['amount_paid'], 2, '.', ''),
            number_format(money_balance($r), 2, '.', ''),
            $r['payment_status'], money_is_verified($r) ? 'Verified' : 'Awaiting verification',
            $r['booking_status'], fmt_dt($r['created_at']),
        ];
    }
    csv_download('booking-register_' . $from . '_' . $to . '.csv',
        ['Booking Number', 'Guest', 'Phone', 'Room', 'Check-in', 'Check-out', 'Nights', 'Guests', 'Total', 'Paid', 'Balance', 'Payment status', 'Verification', 'Booking status', 'Created'],
        $out);
}
if ($export === 'pdf') {
    require '../config/pdf.php';
    $pdf = new SimplePdf(true, __DIR__ . '/../assets/images/logo.jpg');
    $pdf->header('Booking Register', ['Stay dates: ' . $rangeLbl, 'Generated: ' . date('M j, Y g:i A'), 'Records: ' . count($rows)]);
    $pdf->summary([
        ['Bookings', count($rows)],
        ['Total value', money_plain($sumTotal)],
        ['Collected', money_plain($sumPaid)],
        ['Balance', money_plain($sumBal)],
    ]);
    $prows = [];
    foreach ($rows as $r) {
        $prows[] = [
            $bno($r['id']), $r['guest_name'], $r['phone'], $r['room_name'],
            fmt_d($r['check_in']) . ' to ' . fmt_d($r['check_out']),
            nights_between($r['check_in'], $r['check_out']),
            money_plain($r['total_amount']), money_plain($r['amount_paid']), money_plain(money_balance($r)),
            $r['payment_status'] . (money_is_verified($r) ? '' : ' *'),
            $r['booking_status'],
        ];
    }
    $pdf->table(
        ['Booking No.', 'Guest', 'Phone', 'Room', 'Stay', 'N', 'Total', 'Paid', 'Balance', 'Payment', 'Booking'],
        [64, 130, 74, 88, 106, 24, 56, 56, 56, 54, 54],
        $prows,
        ['right' => [5, 6, 7, 8], 'title' => 'Booking Register', 'repeat_title' => 'Booking Register']
    );
    $pdf->text($pdf->margin, $pdf->cursor, 7.5, '* payment not verified yet. All figures are recorded ledger amounts.', false, '#6b7a8d');
    report_pdf_start('booking-register_' . $from . '_' . $to . '.pdf');
    echo $pdf->output(); exit;
}

$qs = function ($over = []) use ($from, $to, $status, $room, $q, $paid, $bal) {
    $p = array_merge(['from' => $from, 'to' => $to, 'status' => $status, 'room' => $room, 'q' => $q,
        'paid' => $paid ? '1' : '', 'bal' => $bal ? '1' : ''], $over);
    return http_build_query($p);
};
$bno = function ($id) { return 'BKNG-' . str_pad((string)$id, 3, '0', STR_PAD_LEFT); };
admin_shell_open('Booking Register', 'reports', false, false, 'paper');
admin_strip('Booking Register', $rangeLbl . ' • ' . count($rows) . ' record(s)',
    '<a class="btn btn-outline-secondary btn-sm" href="reports.php">← Back to reports</a>');
?>
<div class="report-page">
<div class="ad-card glass tool-card mb-3"><div class="report-toolbar">
  <form method="get" class="report-toolbar grow">
    <div class="fld"><label>From</label><input type="date" name="from" class="form-control form-control-sm" value="<?php echo esc($from); ?>"></div>
    <div class="fld"><label>To</label><input type="date" name="to" class="form-control form-control-sm" value="<?php echo esc($to); ?>"></div>
    <div class="fld"><label>Status</label><select name="status" class="form-select form-select-sm">
      <?php foreach (['all' => 'All', 'verify' => 'Awaiting verification', 'Confirmed' => 'Confirmed', 'CheckedIn' => 'Checked in', 'CheckedOut' => 'Checked out', 'Completed' => 'Completed', 'Declined' => 'Declined'] as $v => $l): ?>
      <option value="<?php echo $v; ?>" <?php echo $status === $v ? 'selected' : ''; ?>><?php echo $l; ?></option>
      <?php endforeach; ?>
    </select></div>
    <div class="fld"><label>Room</label><select name="room" class="form-select form-select-sm"><option value="0">All rooms</option>
      <?php foreach ($rooms as $r): ?><option value="<?php echo $r['id']; ?>" <?php echo $room === (int)$r['id'] ? 'selected' : ''; ?>><?php echo esc($r['room_name']); ?></option><?php endforeach; ?>
    </select></div>
    <div class="fld grow"><label>Guest / phone</label><input name="q" class="form-control form-control-sm" value="<?php echo esc($q); ?>"></div>
    <div class="fld"><label>&nbsp;</label><button class="btn btn-ocean btn-sm">Apply</button></div>
  </form>
  <div class="report-actions">
    <a class="btn btn-outline-secondary btn-sm" href="?<?php echo $qs(['export' => 'csv']); ?>">CSV</a>
    <a class="btn btn-outline-secondary btn-sm" href="?<?php echo $qs(['export' => 'pdf']); ?>">PDF</a>
    <a class="btn btn-secondary btn-sm" href="report-bookings.php">Reset</a>
  </div>
</div></div>
<?php if ($paid || $bal): ?>
<p class="report-filter-note">Showing only <b><?php echo $bal ? 'bookings with a balance' : 'bookings with recorded payments'; ?></b> — <a href="?<?php echo $qs(['paid' => '', 'bal' => '']); ?>">show all bookings</a></p>
<?php endif; ?>

<div class="report-summary">
  <a class="rs-box rs-hit" href="?<?php echo $qs(['status' => 'all', 'room' => 0, 'q' => '', 'paid' => '', 'bal' => '']); ?>" title="Show every booking in this range">
    <div class="k">Bookings</div><div class="v"><?php echo count($rows); ?></div><div class="s">in this range</div></a>
  <a class="rs-box rs-hit" href="?<?php echo $qs(['status' => 'all', 'room' => 0, 'q' => '', 'paid' => '', 'bal' => '']); ?>" title="Show every booking in this range">
    <div class="k">Total value</div><div class="v"><?php echo peso($sumTotal); ?></div><div class="s">stay totals</div></a>
  <a class="rs-box rs-hit" href="?<?php echo $qs(['status' => 'all', 'room' => 0, 'q' => '', 'bal' => '', 'paid' => '1']); ?>" title="Show bookings with recorded payments">
    <div class="k">Collected</div><div class="v"><?php echo peso($sumPaid); ?></div><div class="s">verified payments</div></a>
  <a class="rs-box rs-hit" href="?<?php echo $qs(['status' => 'all', 'room' => 0, 'q' => '', 'paid' => '', 'bal' => '1']); ?>" title="Show bookings that still have a balance">
    <div class="k">Balance</div><div class="v"><?php echo peso($sumBal); ?></div><div class="s">still to collect</div></a>
</div>

<div class="ad-card glass book-table"><div class="table-responsive"><table class="table table-sm report-table align-middle">
<thead><tr><th>Booking Number</th><th>Guest</th><th>Phone</th><th>Room</th><th>Stay dates</th><th>N</th><th class="num">Total</th><th class="num">Paid</th><th class="num">Balance</th><th>Payment</th><th>Booking</th></tr></thead>
<tbody>
<?php if (!$rows): ?><tr><td colspan="11" class="report-empty">No bookings match these filters.</td></tr><?php endif; ?>
<?php foreach ($rows as $r): $n = nights_between($r['check_in'], $r['check_out']); ?>
<tr>
  <td class="text-muted"><?php echo $bno($r['id']); ?></td>
  <td><b><?php echo esc($r['guest_name']); ?></b><br><small class="text-muted"><?php echo (int)$r['num_guests']; ?> guests</small></td>
  <td><?php echo esc($r['phone']); ?></td>
  <td><?php echo esc($r['room_name']); ?></td>
  <td><span class="daterange"><?php echo fmt_d($r['check_in']); ?> →<br><?php echo fmt_d($r['check_out']); ?></span></td>
  <td class="num"><?php echo $n; ?></td>
  <td class="num"><?php echo peso($r['total_amount']); ?></td>
  <td class="num"><?php echo peso($r['amount_paid']); ?></td>
  <td class="num"><?php echo peso(money_balance($r)); ?></td>
  <td><?php echo status_badge($r['payment_status']); ?><?php if (!money_is_verified($r)): ?><br><?php echo status_badge('Awaiting verification'); ?><?php endif; ?></td>
  <td><?php echo status_badge($r['booking_status']); ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table></div></div>
</div>
<?php admin_shell_close(); ?>
