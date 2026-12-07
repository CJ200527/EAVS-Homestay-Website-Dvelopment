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

function money_payment_amount($value) {
    if (!is_string($value)) return null;
    $value = trim($value);
    if (!preg_match('/^(?:[0-9]+|[1-9][0-9]{0,2}(?:,[0-9]{3})+)(?:\.[0-9]{1,2})?$/D', $value)) return null;
    $amount = (float)str_replace(',', '', $value);
    return is_finite($amount) ? $amount : null;
}

function money_payment_action_problem($b, $action) {
    if (!in_array($action, ['verify', 'record'], true)) return 'Choose Verify a payment or Record a payment first.';
    if ($b['booking_status'] === 'Declined') return 'This booking was cancelled; no payment can be recorded.';
    if ($action === 'verify') {
        if (money_is_verified($b) || (float)$b['amount_paid'] > 0) return 'The initial reservation fee has already been recorded. Use Record a payment for later payments.';
        if (trim((string)($b['proof_image'] ?? '')) === '') return 'The original booking payment proof is required for verification.';
        if (!is_numeric($b['reservation_fee'] ?? null) || !is_finite((float)$b['reservation_fee']) || (float)$b['reservation_fee'] <= 0
            || !is_numeric($b['total_amount'] ?? null) || !is_finite((float)$b['total_amount']) || (float)$b['total_amount'] <= 0) {
            return 'This booking does not have a valid stored reservation fee and total. Check the booking before verifying payment.';
        }
    } else {
        // Any live stay may settle its balance as soon as the fee is verified,
        // including a guest who wants to pay in full before check-in.
        if (!money_is_verified($b)) return 'Verify the initial reservation fee before recording later payments.';
    }
    return '';
}

/* ---- staff verifies / records a payment ----------------------------------- */
function money_record_payment($conn, $id, $amount, $method, $reference, $proof, $note, $actor, $when = null, $expectedPaid = null, $action = null) {
    $amount = round((float)$amount, 2);
    if ($amount <= 0) return ['ok' => false, 'msg' => 'Enter an amount greater than zero.'];
    if ($action !== null && !in_array($method, ['GCash', 'Bank'], true)) return ['ok' => false, 'msg' => 'Choose GCash or Bank transfer.'];
    if (!in_array($method, ['Cash', 'GCash', 'Maya', 'Bank'], true)) $method = 'Cash';

    try {
        $conn->begin_transaction();
        $st = $conn->prepare("SELECT * FROM bookings WHERE id=? FOR UPDATE");
        $st->bind_param('i', $id); $st->execute();
        $b = $st->get_result()->fetch_assoc();
        if (!$b) { $conn->rollback(); return ['ok' => false, 'msg' => 'Booking not found.']; }
        if ($b['booking_status'] === 'Declined') { $conn->rollback(); return ['ok' => false, 'msg' => 'This booking was cancelled; no payment can be recorded.']; }
        if ($action !== null && ($problem = money_payment_action_problem($b, $action)) !== '') {
            $conn->rollback();
            return ['ok' => false, 'msg' => $problem];
        }
        if ($expectedPaid !== null && abs((float)$b['amount_paid'] - (float)$expectedPaid) > 0.004) {
            $conn->rollback();
            return ['ok' => false, 'msg' => 'Payment history changed. Refresh and check the recorded payments before trying again.'];
        }
        if ($action === 'verify') {
            $fee = round(min((float)$b['reservation_fee'], (float)$b['total_amount']), 2);
            if (abs($amount - $fee) > 0.004) {
                $conn->rollback();
                return ['ok' => false, 'msg' => 'Verify exactly the stored reservation fee of ' . peso($fee) . '.'];
            }
            if ($proof !== null) {
                $conn->rollback();
                return ['ok' => false, 'msg' => 'Verification must use the original booking proof, not a replacement upload.'];
            }
            $proof = $b['proof_image'];
        } elseif ($action === 'record' && (trim((string)$proof) === '' || $proof === $b['proof_image'])) {
            $conn->rollback();
            return ['ok' => false, 'msg' => 'Upload fresh payment proof for this new payment.'];
        }

        $balance = money_balance($b);
        if ($balance <= 0.004) { $conn->rollback(); return ['ok' => false, 'msg' => 'This booking is already fully paid.']; }
        $applied = min($amount, $balance);
        $newPaid = round((float)$b['amount_paid'] + $applied, 2);
        $newStatus = money_status($newPaid, $b['total_amount']);

        // The original booking proof is immutable; later uploads belong to events only.
        $up = $conn->prepare("UPDATE bookings SET amount_paid=?, payment_status=?, payment_verified_at=COALESCE(payment_verified_at,NOW()), hold_expires_at=NULL WHERE id=?");
        $up->bind_param('dsi', $newPaid, $newStatus, $id);
        if (!$up->execute()) { $conn->rollback(); return ['ok' => false, 'msg' => 'Could not update the booking.']; }

        if ($action !== null) $note = ($action === 'verify' ? 'Payment verified.' : 'Payment recorded.') . ($note ? ' ' . $note : '');
        if (!money_event($conn, $id, 'payment', $applied, $method, $reference, $proof, $note ?: 'Payment received and verified by staff.', $actor, $when)) {
            $conn->rollback();
            return ['ok' => false, 'msg' => 'Could not save payment history. Nothing was recorded.'];
        }
        $st = $conn->prepare('SELECT * FROM bookings WHERE id=?');
        $st->bind_param('i', $id); $st->execute();
        $receiptBooking = $st->get_result()->fetch_assoc(); $st->close();
        $conn->commit();
    } catch (mysqli_sql_exception $e) {
        $conn->rollback();
        return ['ok' => false, 'msg' => 'Could not save the payment. Nothing was recorded. Refresh and try again.'];
    }

    $msg = 'Payment of ' . peso($applied) . ' recorded.';
    if ($applied < $amount) $msg .= ' The amount was capped at the remaining balance.';
    $msg .= $newStatus === 'Fully Paid' ? ' Booking is now fully paid.' : ' Remaining balance: ' . peso(max(0, (float)$b['total_amount'] - $newPaid)) . '.';
    return ['ok' => true, 'msg' => $msg, 'applied' => $applied, 'paid' => $newPaid, 'status' => $newStatus, 'booking' => $receiptBooking];
}

/* ---- cancel + refund ------------------------------------------------------- */
// guest cancel  -> refund everything above the non-refundable reservation fee
// homestay cancel -> refund everything actually paid
// Fifth argument is an uploaded proof path, not a refund reference.
function money_cancel_booking($conn, $id, $reason, $method, $proof, $note, $actor, $expectedPaid = null) {
    if (!in_array($reason, ['guest', 'homestay'], true)) $reason = 'guest';
    $note = trim((string)$note);
    if (preg_match('/\A.{1,200}\z/us', $note) !== 1) return ['ok' => false, 'msg' => 'Enter a cancellation reason note of 1 to 200 characters.'];

    try {
        $conn->begin_transaction();
        $st = $conn->prepare("SELECT * FROM bookings WHERE id=? FOR UPDATE");
        $st->bind_param('i', $id); $st->execute();
        $b = $st->get_result()->fetch_assoc();
        if (!$b) { $conn->rollback(); return ['ok' => false, 'msg' => 'Booking not found.']; }
        if ($b['booking_status'] === 'Declined') { $conn->rollback(); return ['ok' => false, 'msg' => 'This booking is already cancelled.']; }
        if (!in_array($b['booking_status'], ['Confirmed', 'CheckedIn'], true)) {
            $conn->rollback();
            return ['ok' => false, 'msg' => 'Only a confirmed or checked-in stay can be cancelled. This stay is already finished.'];
        }
        if ($expectedPaid !== null && abs((float)$b['amount_paid'] - (float)$expectedPaid) > 0.004) {
            $conn->rollback();
            return ['ok' => false, 'msg' => 'Payment history changed. Refresh and check the refund before trying again.'];
        }

        $paid = (float)$b['amount_paid'];
        $refund = $reason === 'homestay' ? $paid : refundable_on_cancel($b['total_amount'], $paid, $b['reservation_fee']);
        $refund = round($refund, 2);
        if ($refund > 0) {
            if (!is_owner()) { $conn->rollback(); return ['ok' => false, 'msg' => 'Only the owner can issue a refund. Ask the owner to sign in.']; }
            if (!in_array($method, ['GCash', 'Bank'], true)) { $conn->rollback(); return ['ok' => false, 'msg' => 'Choose GCash or Bank transfer for the refund.']; }
            if (trim((string)$proof) === '') { $conn->rollback(); return ['ok' => false, 'msg' => 'Upload proof of the refund.']; }
        }

        $newPaid = round($paid - $refund, 2);
        $newStatus = money_status($newPaid, $b['total_amount']);
        $up = $conn->prepare("UPDATE bookings SET amount_paid=?, payment_status=?, booking_status='Declined', cancel_reason=? WHERE id=?");
        $up->bind_param('dssi', $newPaid, $newStatus, $reason, $id);
        if (!$up->execute()) { $conn->rollback(); return ['ok' => false, 'msg' => 'Could not cancel the booking.']; }

        if ($refund > 0 && !money_event($conn, $id, 'refund', -$refund, $method, null, $proof, $note, $actor)) {
            $conn->rollback();
            return ['ok' => false, 'msg' => 'Could not save refund history. Nothing was changed.'];
        }
        $label = $reason === 'homestay' ? 'Cancelled by the homestay' : 'Cancelled at the guest request';
        $tail = $refund > 0 ? ' Refunded ' . peso($refund) . ' via ' . $method . '.' : ' Nothing refundable.';
        if (!money_event($conn, $id, 'status', 0, null, null, null, $label . '.' . $tail . ' Reason: ' . $note, $actor)) {
            $conn->rollback();
            return ['ok' => false, 'msg' => 'Could not save cancellation history. Nothing was changed.'];
        }
        $conn->commit();
    } catch (mysqli_sql_exception $e) {
        $conn->rollback();
        return ['ok' => false, 'msg' => 'Could not cancel the booking. Nothing was changed. Refresh and try again.'];
    }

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
