<?php
// tools/seed-demo.php — demo bookings for testing the new money flow.
//   php tools/seed-demo.php            (replace only DEMO- rows, then seed)
//   php tools/seed-demo.php --reset    (remove only DEMO- rows)
// Owner's real bookings are never touched.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit('Not found'); }
require __DIR__ . '/../config/db.php';
require __DIR__ . '/../config/helpers.php';
require __DIR__ . '/../config/money.php';

$resetOnly = in_array('--reset', $argv ?? [], true);
$del = $conn->query("DELETE FROM bookings WHERE guest_name LIKE 'DEMO-%'");
echo "Removed " . $conn->affected_rows . " demo booking(s).\n";
if ($resetOnly) exit;

$roomCount = (int)$conn->query("SELECT COUNT(*) c FROM rooms WHERE id IN (1,2)")->fetch_assoc()['c'];
if ($roomCount < 2) { exit("Rooms 1 and 2 are required. Run install.php or add rooms first.\n"); }

// Small demo proof image so thumbnails are not empty.
$proofPath = null;
$proofJpg = __DIR__ . '/../uploads/proofs/demo-proof.jpg';
$proofAbs = __DIR__ . '/../uploads/proofs/demo-proof.png';
if (is_file($proofJpg)) {
    $proofPath = 'uploads/proofs/demo-proof.jpg';
} elseif (function_exists('imagecreatetruecolor')) {
    if (!is_dir(dirname($proofAbs))) @mkdir(dirname($proofAbs), 0755, true);
    $im = imagecreatetruecolor(640, 360);
    $cream = imagecolorallocate($im, 255, 248, 236);
    $ocean = imagecolorallocate($im, 10, 74, 122);
    $ink = imagecolorallocate($im, 26, 42, 58);
    imagefill($im, 0, 0, $cream);
    imagefilledrectangle($im, 0, 0, 640, 70, $ocean);
    imagestring($im, 5, 24, 26, "EAV'S HOMESTAY - DEMO PROOF", $cream);
    imagestring($im, 5, 24, 110, 'SAMPLE PAYMENT SCREENSHOT', $ink);
    imagestring($im, 4, 24, 150, 'This image exists only for the demo data.', $ink);
    imagestring($im, 4, 24, 180, 'It is not a real transaction.', $ink);
    imagestring($im, 5, 24, 280, 'Amount: PHP 1,000.00', $ocean);
    imagepng($im, $proofAbs);
    imagedestroy($im);
    $proofPath = 'uploads/proofs/demo-proof.png';
}

function seed_booking($conn, $d, $proofPath) {
    $room = (int)$d['room'];
    $price = (float)$conn->query("SELECT price_per_night FROM rooms WHERE id=$room")->fetch_assoc()['price_per_night'];
    $total = nights_between($d['ci'], $d['co']) * $price;
    $paid = (float)$d['paid'];
    $ps = money_status($paid, $total);
    $fee = RESERVATION_FEE;
    $st = $conn->prepare("INSERT INTO bookings (room_id,guest_name,phone,num_guests,check_in,check_out,total_amount,reservation_fee,amount_paid,payment_type,payment_method,payment_status,proof_image,payment_verified_at,hold_expires_at,booking_status,cancel_reason,created_at)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
    $st->bind_param('ississddssssssssss',
        $room, $d['name'], $d['phone'], $d['guests'], $d['ci'], $d['co'],
        $total, $fee, $paid, $d['ptype'], $d['method'], $ps, $d['proof'],
        $d['verified'], $d['hold'], $d['status'], $d['cancel'], $d['created']);
    $st->execute();
    $bid = $st->insert_id;
    money_event($conn, $bid, 'created', 0, $d['method'], null, $d['proof'], 'Demo record: ' . $d['note'], 'demo-seed', $d['created']);
    foreach ($d['events'] as $e) {
        money_event($conn, $bid, $e[0], $e[1], $e[2] ?? null, $e[3] ?? null, null, $e[4] ?? null, 'demo-seed', $e[5] ?? $d['created']);
    }
    return [$bid, $total];
}

$today = date('Y-m-d');
$d = function ($offset) { return date('Y-m-d', strtotime(($offset >= 0 ? '+' : '') . $offset . ' days')); };
$t = function ($offset, $time = '10:00:00') { return date('Y-m-d ', strtotime(($offset >= 0 ? '+' : '') . $offset . ' days')) . $time; };
$lastFirst = strtotime('first day of last month');
$proof = $proofPath;

$rows = [
    // 1. Fresh website booking, no payment yet — the 24h hold is running.
    [
        'name' => 'DEMO-Unpaid Hold', 'phone' => '0999 000 0001', 'room' => 1, 'guests' => 2,
        'ci' => $d(4), 'co' => $d(6), 'ptype' => 'Advance', 'method' => 'GCash',
        'paid' => 0, 'proof' => null, 'verified' => null, 'hold' => date('Y-m-d H:i:s', strtotime('+' . HOLD_HOURS . ' hours')),
        'status' => 'Confirmed', 'cancel' => null, 'created' => $t(0, '08:30:00'),
        'note' => 'Awaiting verification. Hold expires in 24 hours.',
        'events' => [],
    ],
    // 2. GCash reservation fee received and verified.
    [
        'name' => 'DEMO-GCash Verified', 'phone' => '0999 000 0002', 'room' => 2, 'guests' => 4,
        'ci' => $d(7), 'co' => $d(8), 'ptype' => 'Advance', 'method' => 'GCash',
        'paid' => 1000, 'proof' => $proof, 'verified' => $t(-2, '09:10:00'), 'hold' => null,
        'status' => 'Confirmed', 'cancel' => null, 'created' => $t(-2, '09:00:00'),
        'note' => 'Reservation fee verified.',
        'events' => [['payment', 1000, 'GCash', 'DEMO-GC-1001', 'Reservation fee received via GCash.', $t(-2, '09:10:00')]],
    ],
    // 3. Fully paid in two instalments.
    [
        'name' => 'DEMO-Fully Paid', 'phone' => '0999 000 0003', 'room' => 1, 'guests' => 3,
        'ci' => $d(9), 'co' => $d(11), 'ptype' => 'Full', 'method' => 'GCash',
        'paid' => 6000, 'proof' => $proof, 'verified' => $t(-5, '14:20:00'), 'hold' => null,
        'status' => 'Confirmed', 'cancel' => null, 'created' => $t(-5, '14:00:00'),
        'note' => 'Paid in full.',
        'events' => [
            ['payment', 1000, 'GCash', 'DEMO-GC-1002', 'Reservation fee received.', $t(-5, '14:20:00')],
            ['payment', 5000, 'Cash', null, 'Balance paid in cash at the homestay.', $t(-1, '16:00:00')],
        ],
    ],
    // 4. Walk-in guest, currently checked in, fully paid cash.
    [
        'name' => 'DEMO-Walk-in CheckedIn', 'phone' => '0999 000 0004', 'room' => 1, 'guests' => 2,
        'ci' => $d(-1), 'co' => $d(1), 'ptype' => 'Full', 'method' => 'Cash',
        'paid' => 6000, 'proof' => $proof, 'verified' => $t(-1, '13:40:00'), 'hold' => null,
        'status' => 'CheckedIn', 'cancel' => null, 'created' => $t(-1, '13:30:00'),
        'note' => 'Walk-in, paid in full at the desk.',
        'events' => [
            ['payment', 6000, 'Cash', null, 'Walk-in payment received and verified.', $t(-1, '13:40:00')],
            ['status', 0, null, null, 'Guest checked in.', $t(-1, '14:00:00')],
        ],
    ],
    // 5. Guest cancelled after paying in full: 1000 fee kept, 2000 refunded.
    [
        'name' => 'DEMO-Guest Cancelled', 'phone' => '0999 000 0005', 'room' => 2, 'guests' => 2,
        'ci' => $d(-10), 'co' => $d(-8), 'ptype' => 'Full', 'method' => 'GCash',
        'paid' => 1000, 'proof' => $proof, 'verified' => $t(-12, '11:00:00'), 'hold' => null,
        'status' => 'Declined', 'cancel' => 'guest', 'created' => $t(-12, '10:45:00'),
        'note' => 'Guest cancelled; fee retained, balance refunded.',
        'events' => [
            ['payment', 6000, 'GCash', 'DEMO-GC-3001', 'Full payment received.', $t(-12, '11:00:00')],
            ['refund', -5000, 'GCash', 'DEMO-RF-2001', 'Guest cancelled. Refunded everything above the reservation fee.', $t(-9, '09:00:00')],
            ['status', 0, null, null, 'Cancelled at the guest request. Refunded PHP 5,000.00 via GCash.', $t(-9, '09:00:00')],
        ],
    ],
    // 6. Homestay cancelled: everything returned.
    [
        'name' => 'DEMO-Homestay Cancelled', 'phone' => '0999 000 0006', 'room' => 1, 'guests' => 5,
        'ci' => $d(-6), 'co' => $d(-4), 'ptype' => 'Full', 'method' => 'Cash',
        'paid' => 0, 'proof' => $proof, 'verified' => $t(-8, '10:00:00'), 'hold' => null,
        'status' => 'Declined', 'cancel' => 'homestay', 'created' => $t(-8, '09:30:00'),
        'note' => 'Homestay cancelled; full refund.',
        'events' => [
            ['payment', 6000, 'Cash', null, 'Full payment received at the desk.', $t(-8, '10:00:00')],
            ['refund', -6000, 'Cash', null, 'Homestay cancelled the stay. Full refund.', $t(-7, '08:30:00')],
            ['status', 0, null, null, 'Cancelled by the homestay. Refunded PHP 6,000.00 via Cash.', $t(-7, '08:30:00')],
        ],
    ],
    // 7. Hold expired without any verified payment.
    [
        'name' => 'DEMO-Expired Hold', 'phone' => '0999 000 0007', 'room' => 2, 'guests' => 2,
        'ci' => $d(2), 'co' => $d(3), 'ptype' => 'Advance', 'method' => 'Maya',
        'paid' => 0, 'proof' => null, 'verified' => null, 'hold' => $t(-3, '11:00:00'),
        'status' => 'Declined', 'cancel' => 'expired', 'created' => $t(-4, '11:00:00'),
        'note' => 'No payment within 24 hours; dates released.',
        'events' => [
            ['expired', 0, null, null, 'Hold expired after 24 hours without a verified payment. Dates released automatically.', $t(-3, '11:00:00')],
        ],
    ],
    // 8. Last month, completed — gives the revenue comparison something to show.
    [
        'name' => 'DEMO-Last Month Completed', 'phone' => '0999 000 0008', 'room' => 2, 'guests' => 4,
        'ci' => date('Y-m-d', $lastFirst + 18 * 86400),
        'co' => date('Y-m-d', $lastFirst + 20 * 86400),
        'ptype' => 'Full', 'method' => 'GCash',
        'paid' => 6000, 'proof' => $proof, 'verified' => date('Y-m-d H:i:s', $lastFirst + 12 * 86400),
        'hold' => null, 'status' => 'Completed', 'cancel' => null,
        'created' => date('Y-m-d H:i:s', $lastFirst + 12 * 86400),
        'note' => 'Completed last month, fully paid.',
        'events' => [['payment', 6000, 'GCash', 'DEMO-GC-4001', 'Full payment received.', date('Y-m-d H:i:s', $lastFirst + 12 * 86400)]],
    ],
];

$ids = [];
foreach ($rows as $r) {
    list($id, $total) = seed_booking($conn, $r, $proof);
    $ids[] = '#' . $id . ' ' . $r['name'] . ' (' . peso($total) . ', ' . $r['status'] . ')';
}
echo "Seeded " . count($ids) . " demo bookings:\n";
foreach ($ids as $line) echo "  $line\n";
echo "Demo proof image: " . ($proof ?: 'GD not available (no image)') . "\n";
echo "Undo any time with: php tools/seed-demo.php --reset\n";
