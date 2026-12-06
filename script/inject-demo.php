<?php
// script/inject-demo.php — LOCAL ONLY.
// Injects labelled demo bookings (guest names start with DEMO-) so the dashboard,
// revenue and occupancy reports have something to show. Never deletes real rows.
// Open the page in a browser, or run it directly from VS Code / a terminal:
//   php script/inject-demo.php
// (VS Code needs "php.executables": { "php": "C:\\xampp\\php\\php.exe" }.)
date_default_timezone_set('Asia/Manila'); // match MySQL NOW() on XAMPP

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
require __DIR__ . '/../config/money.php';

/* ------------------------------------------------------------------ helpers */

function demo_proof_path() {
    $abs = dirname(__DIR__) . '/uploads/proofs/demo-proof.jpg';
    if (is_file($abs)) return 'uploads/proofs/demo-proof.jpg';
    if (!function_exists('imagecreatetruecolor')) return null;
    $pngAbs = dirname(__DIR__) . '/uploads/proofs/demo-proof.png';
    $im = imagecreatetruecolor(640, 360);
    $cream = imagecolorallocate($im, 255, 248, 236);
    $ocean = imagecolorallocate($im, 10, 74, 122);
    $ink   = imagecolorallocate($im, 26, 42, 58);
    imagefill($im, 0, 0, $cream);
    imagefilledrectangle($im, 0, 0, 640, 70, $ocean);
    imagestring($im, 5, 24, 26, "EAV'S HOMESTAY - DEMO PROOF", $cream);
    imagestring($im, 5, 24, 110, 'SAMPLE PAYMENT SCREENSHOT', $ink);
    imagestring($im, 4, 24, 150, 'This image exists only for the demo data.', $ink);
    imagestring($im, 4, 24, 180, 'It is not a real transaction.', $ink);
    imagestring($im, 5, 24, 280, 'Amount: PHP 1,000.00', $ocean);
    imagepng($im, $pngAbs);
    imagedestroy($im);
    return is_file($pngAbs) ? 'uploads/proofs/demo-proof.png' : null;
}

// Availability check against real blocking rows + demo rows already planned.
function demo_is_free($conn, array &$taken, $roomId, $ci, $co) {
    foreach ($taken[$roomId] ?? [] as $span) {
        if ($span[0] < $co && $span[1] > $ci) return false;
    }
    $st = $conn->prepare("SELECT COUNT(*) c FROM bookings
        WHERE room_id=? AND booking_status IN (" . blocking_status_sql() . ")
          AND check_in < ? AND check_out > ?");
    $st->bind_param('iss', $roomId, $co, $ci);
    $st->execute();
    return ((int)$st->get_result()->fetch_assoc()['c']) === 0;
}

function demo_method() {
    $roll = random_int(1, 100);
    if ($roll <= 46) return 'GCash';
    if ($roll <= 78) return 'Cash';
    if ($roll <= 92) return 'Maya';
    return 'Bank';
}

function demo_guest($n) {
    $first = ['Maria', 'Jose', 'Ana', 'Mark', 'Liza', 'Carlo', 'Grace', 'Paulo', 'Rica', 'Ben',
              'Nena', 'Jomar', 'Aileen', 'Rodel', 'Mayumi', 'Erick', 'Jenny', 'Fidel', 'Karla', 'Nonoy',
              'Trina', 'Dario', 'Shiela', 'Victor', 'Bea', 'Alvin', 'Monique', 'Ryan', 'Cecile', 'Dante'];
    $last  = ['Santos', 'Dela Cruz', 'Reyes', 'Villanueva', 'Fernandez', 'Mendoza', 'Lim', 'Navarro',
              'Torres', 'Aquino', 'Bautista', 'Salazar', 'Gomez', 'Castro', 'Tanaka', 'Ramos', 'Ong',
              'Dizon', 'Mercado', 'Padilla', 'Villamor', 'Lapuz', 'Manalo', 'Abad', 'Cordero', 'Tapia'];
    return 'DEMO-' . $first[$n % count($first)] . ' ' . $last[($n * 7 + 3) % count($last)];
}

function demo_phone($n) {
    return sprintf('+63 917 %07d', 3000000 + $n * 733);
}

// Insert one booking plus its ledger rows. amount_paid is always the sum of events.
function demo_insert_booking($conn, array $b) {
    $paid = 0.0;
    $verified = null;
    $proof = null;
    foreach ($b['events'] as $e) {
        if ($e['kind'] === 'payment' || $e['kind'] === 'refund') $paid += (float)$e['amount'];
        if ($e['kind'] === 'payment') {
            $verified = $e['when'];
            if (!$proof && $e['proof']) $proof = $e['proof'];
        }
    }
    $paid = round($paid, 2);
    $pstatus = money_status($paid, $b['total']);

    $st = $conn->prepare("INSERT INTO bookings
        (room_id,guest_name,phone,num_guests,check_in,check_out,total_amount,reservation_fee,amount_paid,
         payment_type,payment_method,payment_status,proof_image,payment_verified_at,hold_expires_at,
         booking_status,cancel_reason,created_at)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
    $st->bind_param('ississdddsssssssss',
        $b['room'], $b['name'], $b['phone'], $b['guests'], $b['ci'], $b['co'],
        $b['total'], $b['fee'], $paid, $b['ptype'], $b['method'], $pstatus, $proof,
        $verified, $b['hold'], $b['status'], $b['cancel'], $b['created']);
    $st->execute();
    $id = (int)$st->insert_id;

    foreach ($b['events'] as $e) {
        money_event($conn, $id, $e['kind'], $e['amount'], $e['method'], $e['ref'], $e['proof'],
            $e['note'], 'demo-seed', $e['when']);
    }
    return [$id, $paid];
}

// Build one finished past stay (Completed, or Declined for every 9th booking).
function demo_build(array $room, $roomId, $ci, $co, $nights, $n, $proof, $feeCap, $declined, $reason) {
    $price = (float)$room['price_per_night'];
    $total = round($nights * $price, 2);
    $fee = min((float)$feeCap, $total);
    $method = demo_method();
    $ptype = random_int(1, 100) <= 70 ? 'Advance' : 'Full';
    $proofPay = $method === 'Cash' ? null : $proof;

    $created = (new DateTimeImmutable($ci))
        ->modify('-' . random_int(5, 20) . ' days')
        ->setTime(random_int(8, 20), random_int(0, 59));
    $t1 = $created->modify('+' . random_int(2, 30) . ' hours');
    $ciDay = new DateTimeImmutable($ci);

    $events = [[
        'kind' => 'created', 'amount' => 0, 'method' => null, 'ref' => null, 'proof' => null,
        'note' => 'Demo booking created from the website.', 'when' => $created->format('Y-m-d H:i:s'),
    ]];

    $status = 'Completed';
    $cancel = null;
    $payments = [];

    if ($ptype === 'Advance') {
        $payments[] = [$fee, $method, $t1];
        $payments[] = [$total - $fee, $method, $ciDay->modify('-1 day')->setTime(15, 0)];
    } else {
        $payments[] = [$total, $method, $t1];
    }

    if ($declined && $reason === 'expired') {
        $created = $ciDay->modify('-2 days')->setTime(random_int(8, 18), random_int(0, 59));
        $holdUntil = $created->modify('+' . policy_hold_hours() . ' hours');
        $events = [[
            'kind' => 'created', 'amount' => 0, 'method' => null, 'ref' => null, 'proof' => null,
            'note' => 'Demo booking created from the website.', 'when' => $created->format('Y-m-d H:i:s'),
        ], [
            'kind' => 'expired', 'amount' => 0, 'method' => null, 'ref' => null, 'proof' => null,
            'note' => 'Hold expired after ' . policy_hold_hours() . ' hours without a verified payment. Dates released automatically.',
            'when' => $holdUntil->format('Y-m-d H:i:s'),
        ]];
        $status = 'Declined';
        $cancel = 'expired';
        $payments = [];
    } else {
        $paidSoFar = 0.0;
        foreach ($payments as $p) {
            $events[] = [
                'kind' => 'payment', 'amount' => $p[0], 'method' => $p[1], 'ref' => null,
                'proof' => $p[1] === 'Cash' ? null : $proof,
                'note' => $p[0] < $total ? 'Reservation payment received and verified.' : 'Payment received and verified.',
                'when' => $p[2]->format('Y-m-d H:i:s'),
            ];
            $paidSoFar += $p[0];
        }

        if ($declined) {
            $status = 'Declined';
            $cancel = $reason === 'homestay' ? 'homestay' : 'guest';
            $cancelAt = $t1->modify('+' . random_int(2, 6) . ' days')->setTime(10, 0);
            $refund = $cancel === 'homestay' ? $paidSoFar : max(0, $paidSoFar - $fee);
            if ($refund > 0) {
                $events[] = [
                    'kind' => 'refund', 'amount' => -$refund, 'method' => $method, 'ref' => null, 'proof' => null,
                    'note' => $cancel === 'homestay'
                        ? 'Homestay cancelled the stay. Full refund issued.'
                        : 'Guest cancelled. Everything above the reservation fee was refunded.',
                    'when' => $cancelAt->format('Y-m-d H:i:s'),
                ];
            }
            $events[] = [
                'kind' => 'status', 'amount' => 0, 'method' => null, 'ref' => null, 'proof' => null,
                'note' => ($cancel === 'homestay' ? 'Cancelled by the homestay.' : 'Cancelled at the guest request.')
                    . ($refund > 0 ? ' Refunded ' . peso($refund) . ' via ' . $method . '.' : ' Nothing refundable.'),
                'when' => $cancelAt->format('Y-m-d H:i:s'),
            ];
        } else {
            $events[] = [
                'kind' => 'status', 'amount' => 0, 'method' => null, 'ref' => null, 'proof' => null,
                'note' => 'Guest checked in.', 'when' => $ciDay->setTime(14, 5)->format('Y-m-d H:i:s'),
            ];
            $events[] = [
                'kind' => 'status', 'amount' => 0, 'method' => null, 'ref' => null, 'proof' => null,
                'note' => 'Guest checked out.', 'when' => (new DateTimeImmutable($co))->setTime(11, 5)->format('Y-m-d H:i:s'),
            ];
            $events[] = [
                'kind' => 'status', 'amount' => 0, 'method' => null, 'ref' => null, 'proof' => null,
                'note' => 'Stay marked as completed.', 'when' => (new DateTimeImmutable($co))->setTime(11, 30)->format('Y-m-d H:i:s'),
            ];
        }
    }

    return [
        'room' => $roomId, 'name' => demo_guest($n), 'phone' => demo_phone($n), 'guests' => random_int(1, (int)$room['capacity']),
        'ci' => $ci, 'co' => $co, 'total' => $total, 'fee' => $fee, 'ptype' => $ptype, 'method' => $method,
        'status' => $status, 'cancel' => $cancel, 'hold' => null,
        'created' => $events[0]['when'], 'events' => $events,
    ];
}

// Shift a special booking forward until the dates are free.
function demo_shift_free($conn, array &$taken, $roomId, DateTimeImmutable &$ci, DateTimeImmutable &$co, $nights) {
    for ($i = 0; $i < 20; $i++) {
        if (demo_is_free($conn, $taken, $roomId, $ci->format('Y-m-d'), $co->format('Y-m-d'))) return true;
        $ci = $ci->modify('+2 days');
        $co = $ci->modify('+' . $nights . ' days');
    }
    return false;
}

/* -------------------------------------------------------------------- inject */

function demo_inject($conn, array $rooms) {
    $proof = demo_proof_path();
    $feeCap = policy_fee();
    $now = new DateTimeImmutable('now');
    $today = $now->format('Y-m-d');
    $roomIds = array_keys($rooms);
    $taken = [];
    $rows = [];

    $volumes = [5 => 9, 4 => 11, 3 => 13, 2 => 15, 1 => 16, 0 => 4];
    $n = 0;
    $conn->begin_transaction();
    try {
        for ($mo = 5; $mo >= 0; $mo--) {
            $first = $now->modify('first day of this month')->modify('-' . $mo . ' months');
            $dayCap = (int)$first->format('t') - 2;
            if ($mo === 0) {
                $dayCap = min($dayCap, (int)$now->format('j'));
            }
            if ($dayCap < 2) continue;

            for ($i = 0; $i < $volumes[$mo]; $i++) {
                for ($try = 0; $try < 80; $try++) {
                    $roomId = $roomIds[$n % count($roomIds)];
                    $ci = $first->modify('+' . (random_int(1, $dayCap) - 1) . ' days');
                    $nights = random_int(1, 3);
                    $co = $ci->modify('+' . $nights . ' days');
                    $ciS = $ci->format('Y-m-d');
                    $coS = $co->format('Y-m-d');
                    if ($coS > $today) continue;
                    if (!demo_is_free($conn, $taken, $roomId, $ciS, $coS)) continue;

                    $declined = $n > 0 && $n % 9 === 0;
                    $reason = ['guest', 'guest', 'homestay', 'expired'][intdiv($n, 9) % 4];
                    $b = demo_build($rooms[$roomId], $roomId, $ciS, $coS, $nights, $n, $proof, $feeCap, $declined, $reason);
                    list($id, $paid) = demo_insert_booking($conn, $b);
                    $taken[$roomId][] = [$ciS, $coS];
                    $rows[] = [
                        'id' => $id, 'name' => $b['name'], 'room' => $rooms[$roomId]['room_name'],
                        'dates' => $ciS . ' to ' . $coS, 'status' => $b['status'],
                        'total' => $b['total'], 'paid' => $paid,
                    ];
                    $n++;
                    break;
                }
            }
        }

        // ---- specials so every filter has a live example -----------------------
        $mk = function ($label, $roomId, $ciDays, $nights, $createdDays, $pay, $ptype, $method,
                        $status, $extra) use ($conn, $rooms, $proof, $feeCap, $now, $today, &$taken, &$rows) {
            $ci = $now->modify(($ciDays >= 0 ? '+' : '') . $ciDays . ' days')->setTime(0, 0);
            $co = $ci->modify('+' . $nights . ' days');
            if (!demo_shift_free($conn, $taken, $roomId, $ci, $co, $nights)) return;
            $ciS = $ci->format('Y-m-d');
            $coS = $co->format('Y-m-d');
            $room = $rooms[$roomId];
            $total = round($nights * (float)$room['price_per_night'], 2);
            $fee = min((float)$feeCap, $total);
            $created = $now->modify(($createdDays >= 0 ? '+' : '') . $createdDays . ' days');
            $paid = 0.0;
            $events = [[
                'kind' => 'created', 'amount' => 0, 'method' => null, 'ref' => null, 'proof' => null,
                'note' => 'Demo booking created from the website.', 'when' => $created->format('Y-m-d H:i:s'),
            ]];
            if ($pay === 'full') {
                $paid = $total;
                $events[] = ['kind' => 'payment', 'amount' => $total, 'method' => $method, 'ref' => null,
                    'proof' => $method === 'Cash' ? null : $proof, 'note' => 'Payment received and verified.',
                    'when' => $created->modify('+2 hours')->format('Y-m-d H:i:s')];
            } elseif ($pay === 'fee') {
                $paid = $fee;
                $events[] = ['kind' => 'payment', 'amount' => $fee, 'method' => $method, 'ref' => null,
                    'proof' => $method === 'Cash' ? null : $proof, 'note' => 'Reservation fee received and verified.',
                    'when' => $created->modify('+2 hours')->format('Y-m-d H:i:s')];
            }
            foreach ($extra as $e) $events[] = $e;
            $b = [
                'room' => $roomId, 'name' => demo_guest(200 + count($rows)), 'phone' => demo_phone(200 + count($rows)),
                'guests' => random_int(1, (int)$room['capacity']), 'ci' => $ciS, 'co' => $coS,
                'total' => $total, 'fee' => $fee, 'ptype' => $ptype, 'method' => $method,
                'status' => $status, 'cancel' => null, 'hold' => null,
                'created' => $created->format('Y-m-d H:i:s'), 'events' => $events,
            ];
            if ($label === 'hold') {
                $b['hold'] = $now->modify('+22 hours')->format('Y-m-d H:i:s');
                $b['created'] = $now->modify('-2 hours')->format('Y-m-d H:i:s');
                $b['events'][0]['when'] = $b['created'];
            }
            list($id, $paidFinal) = demo_insert_booking($conn, $b);
            $taken[$roomId][] = [$ciS, $coS];
            $rows[] = [
                'id' => $id, 'name' => $b['name'], 'room' => $room['room_name'],
                'dates' => $ciS . ' to ' . $coS, 'status' => $status, 'total' => $total, 'paid' => $paidFinal,
            ];
        };

        $roomA = $roomIds[0];
        $roomB = $roomIds[count($roomIds) - 1];

        // 1. website booking, no payment yet — the 24h hold is running
        $mk('hold', $roomA, 4, 2, 0, 'none', 'Advance', 'GCash', 'Confirmed', []);
        // 2. reservation fee verified, balance due
        $mk('fee', $roomB, 7, 2, -2, 'fee', 'Advance', 'GCash', 'Confirmed', []);
        // 3. paid in full before arrival
        $mk('full', $roomA, 11, 2, -5, 'full', 'Full', 'Maya', 'Confirmed', []);
        // 4. fee paid via bank transfer
        $mk('bank', $roomB, 14, 1, -1, 'fee', 'Advance', 'Bank', 'Confirmed', []);
        // 5. walk-in guest, checked in today
        $ci = $now->modify('-1 day')->setTime(0, 0);
        $co = $now->modify('+1 day')->setTime(0, 0);
        if (demo_shift_free($conn, $taken, $roomB, $ci, $co, 2)) {
            $created = $now->modify('-4 days');
            $b = [
                'room' => $roomB, 'name' => demo_guest(250), 'phone' => demo_phone(250), 'guests' => 2,
                'ci' => $ci->format('Y-m-d'), 'co' => $co->format('Y-m-d'),
                'total' => round(2 * (float)$rooms[$roomB]['price_per_night'], 2),
                'fee' => min((float)$feeCap, round(2 * (float)$rooms[$roomB]['price_per_night'], 2)),
                'ptype' => 'Full', 'method' => 'Cash', 'status' => 'CheckedIn', 'cancel' => null, 'hold' => null,
                'created' => $created->format('Y-m-d H:i:s'),
                'events' => [
                    ['kind' => 'created', 'amount' => 0, 'method' => null, 'ref' => null, 'proof' => null,
                     'note' => 'Demo walk-in booking created at the desk.', 'when' => $created->format('Y-m-d H:i:s')],
                    ['kind' => 'payment', 'amount' => round(2 * (float)$rooms[$roomB]['price_per_night'], 2),
                     'method' => 'Cash', 'ref' => null, 'proof' => null,
                     'note' => 'Walk-in payment received and verified.', 'when' => $created->modify('+30 minutes')->format('Y-m-d H:i:s')],
                    ['kind' => 'status', 'amount' => 0, 'method' => null, 'ref' => null, 'proof' => null,
                     'note' => 'Guest checked in.', 'when' => $ci->setTime(14, 10)->format('Y-m-d H:i:s')],
                ],
            ];
            list($id, $paidFinal) = demo_insert_booking($conn, $b);
            $taken[$roomB][] = [$b['ci'], $b['co']];
            $rows[] = ['id' => $id, 'name' => $b['name'], 'room' => $rooms[$roomB]['room_name'],
                'dates' => $b['ci'] . ' to ' . $b['co'], 'status' => 'CheckedIn', 'total' => $b['total'], 'paid' => $paidFinal];
        }
        // 6. checked out, waiting to be completed
        $mk('out', $roomA, -4, 2, -9, 'full', 'Full', 'GCash', 'CheckedOut', [[
            'kind' => 'status', 'amount' => 0, 'method' => null, 'ref' => null, 'proof' => null,
            'note' => 'Guest checked out.', 'when' => $now->modify('-2 days')->setTime(11, 5)->format('Y-m-d H:i:s'),
        ]]);

        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        return ['error' => 'Injection failed: ' . $e->getMessage()];
    }

    $sumTotal = 0.0;
    $sumPaid = 0.0;
    $byStatus = [];
    foreach ($rows as $r) {
        $sumTotal += $r['total'];
        $sumPaid += $r['paid'];
        $byStatus[$r['status']] = ($byStatus[$r['status']] ?? 0) + 1;
    }
    return ['rows' => $rows, 'total' => $sumTotal, 'paid' => $sumPaid, 'byStatus' => $byStatus, 'proof' => $proof];
}

/* ---------------------------------------------------------------------- page */

$demoCount = (int)$conn->query("SELECT COUNT(*) c FROM bookings WHERE guest_name LIKE 'DEMO-%'")->fetch_assoc()['c'];
$totalBookings = (int)$conn->query("SELECT COUNT(*) c FROM bookings")->fetch_assoc()['c'];

$rooms = [];
$q = $conn->query("SELECT id, room_name, capacity, price_per_night FROM rooms WHERE status='active' ORDER BY id");
while ($r = $q->fetch_assoc()) $rooms[(int)$r['id']] = $r;

$result = null;
$error = null;
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['action'] ?? '') === 'inject') {
    if ($demoCount > 0) {
        $error = 'Demo data is already injected (' . $demoCount . ' bookings). Open remove-demo.php first.';
    } elseif (!$rooms) {
        $error = 'No active rooms found. Add or activate a room before injecting demo data.';
    } else {
        $result = demo_inject($conn, $rooms);
        if (isset($result['error'])) { $error = $result['error']; $result = null; }
    }
}

if ($isCli) {
    echo "EAV's Homestay - demo data injector\n";
    if ($demoCount > 0) {
        echo "Demo data is already present ($demoCount bookings).\nRun script/remove-demo.php first.\n";
        exit(1);
    }
    if (!$rooms) {
        echo "No active rooms found. Add or activate a room first.\n";
        exit(1);
    }
    $r = demo_inject($conn, $rooms);
    if (isset($r['error'])) {
        echo $r['error'] . "\n";
        exit(1);
    }
    echo 'Injected ' . count($r['rows']) . " demo bookings.\n";
    foreach ($r['rows'] as $row) {
        echo '  #' . $row['id'] . '  ' . $row['name'] . '  ' . $row['room'] . '  ' . $row['dates']
            . '  ' . $row['status'] . '  total ' . peso($row['total']) . '  paid ' . peso($row['paid']) . "\n";
    }
    $parts = [];
    foreach ($r['byStatus'] as $s => $c) $parts[] = $c . ' ' . $s;
    echo 'Statuses: ' . implode(', ', $parts) . "\n";
    echo 'Stay value ' . peso($r['total']) . ', collected ' . peso($r['paid']) . ".\n";
    echo "Remove with: php script/remove-demo.php\n";
    exit(0);
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Inject demo data — EAV's Homestay</title>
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
  .btn{display:inline-block;border:0;cursor:pointer;border-radius:999px;padding:13px 30px;font-size:16px;font-weight:600;color:#fff;background:linear-gradient(135deg,var(--ocean2),var(--ocean));box-shadow:0 8px 18px rgba(10,74,122,.22)}
  .btn:disabled{opacity:.45;cursor:not-allowed;box-shadow:none}
  .btn.gray{background:#dfe6ee;color:#4a5a6b;box-shadow:none}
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
  .pill{display:inline-block;border-radius:999px;padding:2px 10px;font-size:12px;background:#eef3f8;color:var(--ocean)}
</style>
</head>
<body>
<main class="wrap">
  <div class="tag">Local tool — delete this folder before public hosting</div>
  <h1>Inject demo analytics data</h1>
  <p class="lead">Adds labelled bookings (guest names start with <b>DEMO-</b>) across the last six months plus a few live examples, so the dashboard, revenue chart, occupancy report and booking register have data to show. Every peso follows the real ledger rules. Only demo rows are ever added or removed.</p>

  <div class="stats">
    <div class="stat"><b><?php echo count($rooms); ?></b><span>Active rooms</span></div>
    <div class="stat"><b><?php echo $totalBookings; ?></b><span>Bookings now</span></div>
    <div class="stat"><b><?php echo $demoCount; ?></b><span>Demo bookings</span></div>
  </div>

  <?php if ($error): ?><div class="note bad"><?php echo esc($error); ?></div><?php endif; ?>

  <?php if ($result): ?>
    <div class="note ok">
      Injected <b><?php echo count($result['rows']); ?></b> demo bookings —
      stay value <?php echo peso($result['total']); ?>, collected <?php echo peso($result['paid']); ?>.
      <?php $parts = []; foreach ($result['byStatus'] as $s => $c) $parts[] = $c . ' ' . $s; echo esc(implode(' · ', $parts)); ?>.
      <?php if ($result['proof']): ?>Payment proofs use <code><?php echo esc($result['proof']); ?></code>.<?php else: ?><b>No demo proof image</b> (GD missing); digital payments have no thumbnail.<?php endif; ?>
    </div>
    <div class="card">
      <h2>Injected bookings</h2>
      <div class="scroll">
        <table>
          <thead><tr><th>#</th><th>Guest</th><th>Room</th><th>Stay</th><th>Status</th><th class="right">Total</th><th class="right">Paid</th></tr></thead>
          <tbody>
          <?php foreach ($result['rows'] as $r): ?>
            <tr>
              <td><?php echo (int)$r['id']; ?></td>
              <td><?php echo esc($r['name']); ?></td>
              <td><?php echo esc($r['room']); ?></td>
              <td><?php echo esc($r['dates']); ?></td>
              <td><span class="pill"><?php echo esc($r['status']); ?></span></td>
              <td class="right"><?php echo peso($r['total']); ?></td>
              <td class="right"><?php echo peso($r['paid']); ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>

  <div class="card">
    <h2>Ready when you are</h2>
    <p class="hint" style="margin-top:0">The dashboard and the three reports will pick the data up immediately. To start over, open <a href="remove-demo.php">remove-demo.php</a> first.</p>
    <form method="post">
      <input type="hidden" name="action" value="inject">
      <button class="btn" type="submit" <?php echo ($demoCount > 0 || !$rooms) ? 'disabled' : ''; ?>>Inject demo data</button>
      <?php if ($demoCount > 0): ?><span class="hint" style="margin-left:12px">Demo data already present.</span><?php endif; ?>
    </form>
  </div>
</main>
</body>
</html>
