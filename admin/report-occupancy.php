<?php
require_once 'auth.php'; require_once '../config/db.php'; require_once '../config/helpers.php'; require_once '../config/money.php'; require_once 'layout.php'; require_once 'report_common.php';
money_expire_stale_holds($conn);
[$from, $to] = report_range();
$days = (int)((strtotime($to) - strtotime($from)) / 86400) + 1;
if ($days < 1) $days = 1;

$rooms = $conn->query("SELECT id,room_name FROM rooms WHERE status='active' ORDER BY id")->fetch_all(MYSQLI_ASSOC);
$st = $conn->prepare("SELECT room_id,check_in,check_out FROM bookings WHERE booking_status IN ('Confirmed','CheckedIn','CheckedOut','Completed') AND check_in<=? AND check_out>?");
$st->bind_param('ss', $to, $from); $st->execute();
$stays = $st->get_result()->fetch_all(MYSQLI_ASSOC);

$per = []; $totalBooked = 0;
foreach ($rooms as $r) {
    $bn = 0;
    foreach ($stays as $s) {
        if ((int)$s['room_id'] !== (int)$r['id']) continue;
        $a = max(strtotime($s['check_in']), strtotime($from));
        $b = min(strtotime($s['check_out']), strtotime($to . ' +1 day'));
        if ($b > $a) $bn += (int)(($b - $a) / 86400);
    }
    $per[] = ['room' => $r['room_name'], 'booked' => $bn, 'free' => max(0, $days - $bn), 'pct' => $days > 0 ? round(100 * $bn / $days) : 0];
    $totalBooked += $bn;
}
$avail = count($rooms) * $days;
$pct = $avail > 0 ? round(100 * $totalBooked / $avail) : 0;
$rangeLbl = date('M j, Y', strtotime($from)) . ' – ' . date('M j, Y', strtotime($to));

$export = $_GET['export'] ?? '';
if ($export === 'csv') {
    $out = [];
    foreach ($per as $p) $out[] = [$p['room'], $p['booked'], $p['free'], $days, $p['pct'] . '%'];
    $out[] = ['TOTAL', $totalBooked, max(0, $avail - $totalBooked), $avail, $pct . '%'];
    csv_download('occupancy_' . $from . '_' . $to . '.csv', ['Room', 'Booked nights', 'Free nights', 'Available nights', 'Occupancy'], $out);
}
if ($export === 'pdf') {
    require '../config/pdf.php';
    $pdf = new SimplePdf(false, __DIR__ . '/../assets/images/logo.jpg');
    $pdf->header('Occupancy Report', ['Range: ' . $rangeLbl, 'Active rooms: ' . count($rooms), 'Generated: ' . date('M j, Y g:i A')]);
    $pdf->summary([
        ['Booked nights', $totalBooked],
        ['Available nights', $avail],
        ['Occupancy', $pct . '%'],
        ['Days in range', $days],
    ]);
    $prows = [];
    foreach ($per as $p) $prows[] = [$p['room'], $p['booked'], $p['free'], $days, $p['pct'] . '%'];
    $prows[] = ['TOTAL', $totalBooked, max(0, $avail - $totalBooked), $avail, $pct . '%'];
    $pdf->table(['Room', 'Booked', 'Free', 'Available', 'Occupancy'], [200, 80, 80, 80, 83], $prows, ['right' => [1, 2, 3, 4], 'repeat_title' => 'Occupancy Report']);
    $pdf->text($pdf->margin, $pdf->cursor, 7.5, 'Only active rooms count as available. Confirmed, checked-in, checked-out and completed stays occupy nights; cancelled bookings never block.', false, '#6b7a8d');
    report_pdf_start('occupancy_' . $from . '_' . $to . '.pdf');
    echo $pdf->output(); exit;
}

$qs = function ($over = []) use ($from, $to) { return http_build_query(array_merge(['from' => $from, 'to' => $to], $over)); };
admin_shell_open('Occupancy Report', 'reports', false, false, 'paper');
admin_strip('Occupancy Report', $rangeLbl . ' • ' . count($rooms) . ' active room(s)',
    '<a class="btn btn-outline-secondary btn-sm" href="reports.php">← Back to reports</a>');
?>
<div class="report-page">
<div class="ad-card glass tool-card mb-3"><div class="report-toolbar">
  <form method="get" class="report-toolbar grow">
    <div class="fld"><label>From</label><input type="date" name="from" class="form-control form-control-sm" value="<?php echo esc($from); ?>"></div>
    <div class="fld"><label>To</label><input type="date" name="to" class="form-control form-control-sm" value="<?php echo esc($to); ?>"></div>
    <div class="fld"><label>&nbsp;</label><button class="btn btn-ocean btn-sm">Apply</button></div>
  </form>
  <div class="report-actions">
    <a class="btn btn-outline-secondary btn-sm" href="?<?php echo $qs(['export' => 'csv']); ?>">CSV</a>
    <a class="btn btn-outline-secondary btn-sm" href="?<?php echo $qs(['export' => 'pdf']); ?>">PDF</a>
    <a class="btn btn-secondary btn-sm" href="report-occupancy.php">Reset</a>
  </div>
</div></div>

<div class="report-summary">
  <div class="rs-box"><div class="k">Occupancy</div><div class="v"><?php echo $pct; ?>%</div><div class="s"><?php echo $days; ?>-day range</div></div>
  <div class="rs-box"><div class="k">Booked nights</div><div class="v"><?php echo $totalBooked; ?></div><div class="s">sold room-nights</div></div>
  <div class="rs-box"><div class="k">Available nights</div><div class="v"><?php echo $avail; ?></div><div class="s">active rooms × days</div></div>
  <div class="rs-box"><div class="k">Free nights</div><div class="v"><?php echo max(0, $avail - $totalBooked); ?></div><div class="s">still sellable</div></div>
</div>

<div class="ad-card glass p-3">
  <div class="table-responsive"><table class="table table-sm report-table align-middle">
    <thead><tr><th>Room</th><th class="num">Booked nights</th><th class="num">Free nights</th><th>Occupancy</th></tr></thead>
    <tbody>
    <?php if (!$per): ?><tr><td colspan="4" class="report-empty">No active rooms.</td></tr><?php endif; ?>
    <?php foreach ($per as $p): ?>
      <tr>
        <td><b><?php echo esc($p['room']); ?></b></td>
        <td class="num"><?php echo $p['booked']; ?></td>
        <td class="num"><?php echo $p['free']; ?></td>
        <td style="min-width:180px"><div class="bar-row"><span class="lbl"><?php echo $p['pct']; ?>%</span><span class="bar"><i style="width:<?php echo $p['pct']; ?>%"></i></span><span class="v"><?php echo $p['booked']; ?>/<?php echo $days; ?></span></div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot><tr><td>Total</td><td class="num"><?php echo $totalBooked; ?></td><td class="num"><?php echo max(0, $avail - $totalBooked); ?></td><td><b><?php echo $pct; ?>%</b> of <?php echo $avail; ?> room-nights</td></tr></tfoot>
  </table></div>
</div>
<p class="small text-muted mt-2">Only active rooms count as available. Confirmed, checked-in, checked-out and completed stays occupy nights; cancelled bookings release them instantly.</p>
</div>
<?php admin_shell_close(); ?>
