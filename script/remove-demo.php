<?php
// script/remove-demo.php — LOCAL ONLY.
// Deletes ONLY the demo bookings injected by inject-demo.php (guest names start
// with DEMO-), their ledger rows and their proof files. Real bookings are never
// touched. Resets the auto numbers so the next booking starts at 1.
// Open the page in a browser, or run it directly from VS Code / a terminal:
//   php script/remove-demo.php
$isCli = PHP_SAPI === 'cli';
if (!$isCli) {
    $remote = $_SERVER['REMOTE_ADDR'] ?? '';
    if (!in_array($remote, ['127.0.0.1', '::1'], true)) {
        http_response_code(404);
        exit('Not found');
    }
}

require __DIR__ . '/../config/db.php';
require __DIR__ . '/../config/helpers.php';

function demo_remove($conn) {
    // Proof files that belong only to demo rows (shared demo proof is kept).
    $files = [];
    $q = $conn->query("SELECT proof_image p FROM bookings WHERE guest_name LIKE 'DEMO-%' AND proof_image IS NOT NULL
        UNION
        SELECT e.proof_image p FROM booking_events e
        JOIN bookings b ON b.id = e.booking_id
        WHERE b.guest_name LIKE 'DEMO-%' AND e.proof_image IS NOT NULL");
    while ($r = $q->fetch_assoc()) $files[$r['p']] = true;

    $del = $conn->query("DELETE FROM bookings WHERE guest_name LIKE 'DEMO-%'");
    if (!$del) throw new RuntimeException($conn->error);
    $count = $conn->affected_rows;

    $filesDeleted = 0;
    foreach (array_keys($files) as $rel) {
        if (basename($rel) === 'demo-proof.jpg' || basename($rel) === 'demo-proof.png') continue;
        if (strpos($rel, 'uploads/proofs/') !== 0) continue;
        $abs = dirname(__DIR__) . '/' . $rel;
        if (is_file($abs) && @unlink($abs)) $filesDeleted++;
    }

    $maxB = (int)$conn->query("SELECT COALESCE(MAX(id),0) m FROM bookings")->fetch_assoc()['m'];
    $maxE = (int)$conn->query("SELECT COALESCE(MAX(id),0) m FROM booking_events")->fetch_assoc()['m'];
    $conn->query("ALTER TABLE bookings AUTO_INCREMENT=" . ($maxB + 1));
    $conn->query("ALTER TABLE booking_events AUTO_INCREMENT=" . ($maxE + 1));

    $left = (int)$conn->query("SELECT COUNT(*) c FROM bookings WHERE guest_name NOT LIKE 'DEMO-%'")->fetch_assoc()['c'];
    return ['count' => $count, 'files' => $filesDeleted, 'next' => $maxB + 1, 'left' => $left];
}

$demoCount = (int)$conn->query("SELECT COUNT(*) c FROM bookings WHERE guest_name LIKE 'DEMO-%'")->fetch_assoc()['c'];
$realCount = (int)$conn->query("SELECT COUNT(*) c FROM bookings WHERE guest_name NOT LIKE 'DEMO-%'")->fetch_assoc()['c'];

$removed = null;
$error = null;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['action'] ?? '') === 'remove') {
    if ($demoCount === 0) {
        $error = 'There is no demo data to remove.';
    } else {
        try {
            $removed = demo_remove($conn);
            $demoCount = 0;
        } catch (Throwable $e) {
            $error = 'Removal failed: ' . $e->getMessage();
        }
    }
}

if ($isCli) {
    echo "EAV's Homestay - demo data remover\n";
    if ($demoCount === 0) {
        echo "Nothing to remove.\n";
        exit(0);
    }
    try {
        $r = demo_remove($conn);
        echo 'Removed ' . $r['count'] . ' demo booking(s) and ' . $r['files'] . " proof file(s).\n";
        echo $r['left'] . ' real booking(s) kept. Next booking number: #' . $r['next'] . ".\n";
        exit(0);
    } catch (Throwable $e) {
        echo 'Removal failed: ' . $e->getMessage() . "\n";
        exit(1);
    }
}

$preview = [];
if ($demoCount > 0) {
    $q = $conn->query("SELECT id, guest_name, check_in, check_out, booking_status, total_amount, amount_paid
        FROM bookings WHERE guest_name LIKE 'DEMO-%' ORDER BY id LIMIT 200");
    while ($r = $q->fetch_assoc()) $preview[] = $r;
}

$totalBookings = (int)$conn->query("SELECT COUNT(*) c FROM bookings")->fetch_assoc()['c'];
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Remove demo data — EAV's Homestay</title>
<style>
  :root{--ocean:#0A4A7A;--ocean2:#0E6BA8;--cream:#FFF8EC;--wood:#C8A97E;--ink:#1a2a3a;--gray:#f4f1ea;--line:#e3d9c6}
  *{box-sizing:border-box}
  body{margin:0;font-family:"Segoe UI",Arial,sans-serif;background:var(--gray);color:var(--ink);line-height:1.5}
  .wrap{max-width:1060px;margin:0 auto;padding:28px 18px 60px}
  .tag{display:inline-block;font-size:12px;letter-spacing:.08em;text-transform:uppercase;color:#8a4b00;background:#fff2d9;border:1px solid #f0d9a8;border-radius:999px;padding:5px 12px;margin-bottom:14px}
  h1{font-family:Georgia,serif;color:var(--ocean);margin:0 0 6px;font-size:30px}
  .lead{margin:0 0 20px;color:#45566a;max-width:760px}
  .stats{display:flex;gap:12px;flex-wrap:wrap;margin:0 0 20px}
  .stat{background:#fff;border:1px solid var(--line);border-top:4px solid var(--wood);border-radius:14px;padding:12px 18px;min-width:150px}
  .stat b{display:block;font-family:Georgia,serif;font-size:24px;color:var(--ocean)}
  .stat span{font-size:12px;text-transform:uppercase;letter-spacing:.06em;color:#6b7a8c}
  .card{background:#fff;border:1px solid var(--line);border-radius:18px;padding:22px;margin-bottom:18px}
  .card h2{font-family:Georgia,serif;color:var(--ocean);margin:0 0 10px;font-size:21px}
  .btn{display:inline-block;border:0;cursor:pointer;border-radius:999px;padding:13px 30px;font-size:16px;font-weight:600;color:#fff;background:linear-gradient(135deg,#b23a30,#8c1d16);box-shadow:0 8px 18px rgba(140,29,22,.22)}
  .btn:disabled{opacity:.45;cursor:not-allowed;box-shadow:none}
  .note{border-radius:12px;padding:12px 16px;margin:0 0 16px;font-size:14px}
  .note.ok{background:#e8f6ee;border:1px solid #b9e2c8;color:#14603a}
  .note.bad{background:#fdeceb;border:1px solid #f3c4c1;color:#8c1d16}
  table{width:100%;border-collapse:collapse;font-size:13.5px}
  th{background:var(--cream);color:var(--ocean);text-align:left;padding:9px 10px;border-bottom:2px solid var(--wood);position:sticky;top:0}
  td{padding:8px 10px;border-bottom:1px solid #efe8da;vertical-align:top}
  tr:nth-child(even) td{background:#fdfaf3}
  .scroll{max-height:460px;overflow:auto;border:1px solid var(--line);border-radius:12px}
  .right{text-align:right}
  .hint{color:#6b7a8c;font-size:13px}
  .hint a{color:var(--ocean)}
</style>
</head>
<body>
<main class="wrap">
  <div class="tag">Local tool — delete this folder before public hosting</div>
  <h1>Remove demo data</h1>
  <p class="lead">Deletes only the bookings whose guest name starts with <b>DEMO-</b>, together with their ledger rows and proof files. Real bookings are never touched. The auto numbers are reset afterwards.</p>

  <div class="stats">
    <div class="stat"><b><?php echo $demoCount; ?></b><span>Demo bookings</span></div>
    <div class="stat"><b><?php echo $realCount; ?></b><span>Real bookings kept</span></div>
    <div class="stat"><b><?php echo $totalBookings; ?></b><span>Bookings now</span></div>
  </div>

  <?php if ($error): ?><div class="note bad"><?php echo esc($error); ?></div><?php endif; ?>

  <?php if ($removed): ?>
    <div class="note ok">
      Removed <b><?php echo (int)$removed['count']; ?></b> demo booking(s) and <b><?php echo (int)$removed['files']; ?></b> proof file(s).
      <?php echo (int)$removed['left']; ?> real booking(s) kept. Next booking number: <b>#<?php echo (int)$removed['next']; ?></b>.
    </div>
  <?php endif; ?>

  <?php if ($demoCount > 0): ?>
    <div class="card">
      <h2>What will be removed (<?php echo $demoCount; ?>)</h2>
      <div class="scroll">
        <table>
          <thead><tr><th>#</th><th>Guest</th><th>Stay</th><th>Status</th><th class="right">Total</th><th class="right">Paid</th></tr></thead>
          <tbody>
          <?php foreach ($preview as $r): ?>
            <tr>
              <td><?php echo (int)$r['id']; ?></td>
              <td><?php echo esc($r['guest_name']); ?></td>
              <td><?php echo esc($r['check_in'] . ' to ' . $r['check_out']); ?></td>
              <td><?php echo esc($r['booking_status']); ?></td>
              <td class="right"><?php echo peso($r['total_amount']); ?></td>
              <td class="right"><?php echo peso($r['amount_paid']); ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>

  <div class="card">
    <h2>Ready when you are</h2>
    <p class="hint" style="margin-top:0">This also clears the ledger rows behind the dashboard and reports. Add demo data again any time with <a href="inject-demo.php">inject-demo.php</a>.</p>
    <form method="post">
      <input type="hidden" name="action" value="remove">
      <button class="btn" type="submit" <?php echo $demoCount === 0 ? 'disabled' : ''; ?>>Remove demo data</button>
      <?php if ($demoCount === 0): ?><span class="hint" style="margin-left:12px">Nothing to remove.</span><?php endif; ?>
    </form>
  </div>
</main>
</body>
</html>
