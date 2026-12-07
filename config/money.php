<?php
// config/money.php — the money ledger (v0.13.0).
// One rule: amount_paid is ALWAYS the sum of booking_events. Never edit it directly.
// Payments are added by staff after verification; refunds subtract; every move is logged.
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/image.php';

// Admin pages load auth.php first; guest pages never cancel/refund.
if (!function_exists('is_owner')) {
    function is_owner() { return (($_SESSION['admin_role'] ?? 'staff') === 'owner'); }
}

// HOLD_HOURS lives in helpers.php (single source).

/* ---- proof upload (jpg/png/webp, <=50MB, auto-shrunk, random name) -------- */
function money_store_proof($file, &$err, $tag = 'pay') {
    if (empty($file['name']) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    return image_store($file, 'uploads/proofs', $tag, $err, 1600, 82);
}

/* ---- derived values -------------------------------------------------------- */
function money_status($paid, $total) {
    $paid = (float)$paid; $total = (float)$total;
    if ($paid <= 0.004) return 'Unpaid';
    return ($paid + 0.005 >= $total) ? 'Fully Paid' : 'Part Paid';
}
function money_balance($b) { return max(0, round((float)$b['total_amount'] - (float)$b['amount_paid'], 2)); }
function money_is_verified($b) { return !empty($b['payment_verified_at']); }

/* ---- append one ledger row ------------------------------------------------- */
function money_event($conn, $booking_id, $kind, $amount = 0, $method = null, $reference = null, $proof = null, $note = null, $actor = null, $when = null) {
    $st = $conn->prepare("INSERT INTO booking_events (booking_id,kind,amount,method,reference,proof_image,note,actor,created_at)
        VALUES (?,?,?,?,?,?,?,?,COALESCE(?,NOW()))");
    $amount = round((float)$amount, 2);
    $st->bind_param('isdssssss', $booking_id, $kind, $amount, $method, $reference, $proof, $note, $actor, $when);
    return $st->execute();
}

/* ---- staff verifies / records a payment ----------------------------------- */
function money_record_payment($conn, $id, $amount, $method, $reference, $proof, $note, $actor, $when = null, $expectedPaid = null) {
    $amount = round((float)$amount, 2);
    if ($amount <= 0) return ['ok' => false, 'msg' => 'Enter an amount greater than zero.'];
    if (!in_array($method, ['Cash', 'GCash', 'Maya', 'Bank'], true)) $method = 'Cash';

    $conn->begin_transaction();
    $st = $conn->prepare("SELECT * FROM bookings WHERE id=? FOR UPDATE");
    $st->bind_param('i', $id); $st->execute();
    $b = $st->get_result()->fetch_assoc();
    if (!$b) { $conn->rollback(); return ['ok' => false, 'msg' => 'Booking not found.']; }
    if ($b['booking_status'] === 'Declined') { $conn->rollback(); return ['ok' => false, 'msg' => 'This booking was cancelled; no payment can be recorded.']; }
    if ($expectedPaid !== null && abs((float)$b['amount_paid'] - (float)$expectedPaid) > 0.004) {
        $conn->rollback();
        return ['ok' => false, 'msg' => 'Payment history changed. Refresh and check the recorded payments before trying again.'];
    }

    $balance = money_balance($b);
    if ($balance <= 0.004) { $conn->rollback(); return ['ok' => false, 'msg' => 'This booking is already fully paid.']; }
    $applied = min($amount, $balance);
    $newPaid = round((float)$b['amount_paid'] + $applied, 2);
    $newStatus = money_status($newPaid, $b['total_amount']);

    $up = $conn->prepare("UPDATE bookings SET amount_paid=?, payment_status=?, payment_verified_at=COALESCE(payment_verified_at,NOW()), hold_expires_at=NULL, proof_image=COALESCE(?,proof_image) WHERE id=?");
    $up->bind_param('dssi', $newPaid, $newStatus, $proof, $id);
    if (!$up->execute()) { $conn->rollback(); return ['ok' => false, 'msg' => 'Could not update the booking.']; }

    money_event($conn, $id, 'payment', $applied, $method, $reference, $proof, $note ?: 'Payment received and verified by staff.', $actor, $when);
    $st = $conn->prepare('SELECT * FROM bookings WHERE id=?');
    $st->bind_param('i', $id); $st->execute();
    $receiptBooking = $st->get_result()->fetch_assoc(); $st->close();
    $conn->commit();

    $msg = 'Payment of ' . peso($applied) . ' recorded.';
    if ($applied < $amount) $msg .= ' The amount was capped at the remaining balance.';
    $msg .= $newStatus === 'Fully Paid' ? ' Booking is now fully paid.' : ' Remaining balance: ' . peso(max(0, (float)$b['total_amount'] - $newPaid)) . '.';
    return ['ok' => true, 'msg' => $msg, 'applied' => $applied, 'paid' => $newPaid, 'status' => $newStatus, 'booking' => $receiptBooking];
}

/* ---- cancel + refund ------------------------------------------------------- */
// guest cancel  -> refund everything above the non-refundable reservation fee
// homestay cancel -> refund everything actually paid
function money_cancel_booking($conn, $id, $reason, $method, $reference, $note, $actor) {
    if (!in_array($reason, ['guest', 'homestay'], true)) $reason = 'guest';
    if (!in_array($method, ['Cash', 'GCash', 'Maya', 'Bank'], true)) $method = 'Cash';

    $conn->begin_transaction();
    $st = $conn->prepare("SELECT * FROM bookings WHERE id=? FOR UPDATE");
    $st->bind_param('i', $id); $st->execute();
    $b = $st->get_result()->fetch_assoc();
    if (!$b) { $conn->rollback(); return ['ok' => false, 'msg' => 'Booking not found.']; }
    if ($b['booking_status'] === 'Declined') { $conn->rollback(); return ['ok' => false, 'msg' => 'This booking is already cancelled.']; }

    $paid = (float)$b['amount_paid'];
    $refund = $reason === 'homestay' ? $paid : refundable_on_cancel($b['total_amount'], $paid, $b['reservation_fee'] ?? null);
    $refund = round($refund, 2);

    if ($refund > 0 && !is_owner()) { $conn->rollback(); return ['ok' => false, 'msg' => 'Only the owner can issue a refund. Ask the owner to sign in.']; }

    $newPaid = round($paid - $refund, 2);
    $newStatus = money_status($newPaid, $b['total_amount']);
    $up = $conn->prepare("UPDATE bookings SET amount_paid=?, payment_status=?, booking_status='Declined', cancel_reason=? WHERE id=?");
    $up->bind_param('dssi', $newPaid, $newStatus, $reason, $id);
    if (!$up->execute()) { $conn->rollback(); return ['ok' => false, 'msg' => 'Could not cancel the booking.']; }

    if ($refund > 0) {
        money_event($conn, $id, 'refund', -$refund, $method, $reference, null, $note ?: 'Refund issued by staff.', $actor);
    }
    $label = $reason === 'homestay' ? 'Cancelled by the homestay' : 'Cancelled at the guest request';
    $tail = $refund > 0 ? ' Refunded ' . peso($refund) . ' via ' . $method . ($reference ? ' (ref ' . $reference . ')' : '') . '.' : ' Nothing refundable.';
    money_event($conn, $id, 'status', 0, null, null, null, $label . '.' . $tail, $actor);
    $conn->commit();

    return ['ok' => true, 'refund' => $refund, 'paid' => $newPaid, 'msg' => $label . '.' . $tail];
}

/* ---- 24h hold: lazily release dates of unverified bookings ----------------- */
function money_expire_stale_holds($conn) {
    $hold = policy_hold_hours();
    $q = $conn->query("SELECT id FROM bookings
        WHERE booking_status='Confirmed' AND payment_verified_at IS NULL
          AND (hold_expires_at < NOW() OR (hold_expires_at IS NULL AND created_at < DATE_SUB(NOW(), INTERVAL " . $hold . " HOUR)))
        LIMIT 50");
    $ids = [];
    while ($r = $q->fetch_assoc()) $ids[] = (int)$r['id'];
    $n = 0;
    foreach ($ids as $id) {
        $st = $conn->prepare("UPDATE bookings SET booking_status='Declined', cancel_reason='expired'
            WHERE id=? AND booking_status='Confirmed' AND payment_verified_at IS NULL");
        $st->bind_param('i', $id);
        $st->execute();
        if ($st->affected_rows > 0) {
            money_event($conn, $id, 'expired', 0, null, null, null, 'Hold expired after ' . $hold . ' hours without a verified payment. Dates released automatically.', 'system');
            $n++;
        }
    }
    return $n;
}

/* ---- read helpers ---------------------------------------------------------- */
function money_events($conn, $id) {
    $st = $conn->prepare("SELECT * FROM booking_events WHERE booking_id=? ORDER BY created_at, id");
    $st->bind_param('i', $id); $st->execute();
    return $st->get_result()->fetch_all(MYSQLI_ASSOC);
}
function money_hold_left($b) {
    if (money_is_verified($b) || $b['booking_status'] !== 'Confirmed' || empty($b['hold_expires_at'])) return null;
    $left = strtotime($b['hold_expires_at']) - time();
    return $left > 0 ? $left : 0;
}
function money_hold_text($b) {
    $s = money_hold_left($b);
    if ($s === null) return '';
    if ($s <= 0) return 'Hold expired';
    $h = floor($s / 3600); $m = floor(($s % 3600) / 60);
    return 'Hold: ' . ($h > 0 ? $h . 'h ' : '') . $m . 'm left';
}

/* ---- exports --------------------------------------------------------------- */
function csv_download($filename, $headers, $rows) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $headers);
    foreach ($rows as $r) fputcsv($out, $r);
    fclose($out);
    exit;
}
// PDF standard Helvetica cannot render the peso sign; print "PHP" instead.
function money_plain($v) { return 'PHP ' . number_format((float)$v, 2); }
