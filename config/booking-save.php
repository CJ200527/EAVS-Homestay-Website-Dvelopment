<?php
require_once __DIR__ . '/money.php';

// A rendered booking snapshot, independent of mysqli's numeric return types.
function booking_change_token(array $b): string {
    $snapshot = [];
    foreach (['room_id', 'guest_name', 'phone', 'email', 'num_guests', 'check_in', 'check_out',
        'total_amount', 'reservation_fee', 'amount_paid', 'payment_type', 'payment_method',
        'booking_status', 'payment_verified_at'] as $field) {
        $value = $b[$field] ?? null;
        if (in_array($field, ['room_id', 'num_guests'], true)) $value = (string)(int)$value;
        elseif (in_array($field, ['total_amount', 'reservation_fee', 'amount_paid'], true)) {
            $value = number_format((float)$value, 2, '.', '');
        } elseif ($value !== null) $value = (string)$value;
        $snapshot[$field] = $value;
    }
    return hash('sha256', json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
}

function booking_change_stmt($conn, string $sql, string $types, array $values) {
    $st = @$conn->prepare($sql);
    if (!$st) throw new RuntimeException('Booking query failed.');
    try {
        if (!$st->bind_param($types, ...$values) || !@$st->execute()) throw new RuntimeException('Booking query failed.');
    } catch (Throwable $e) {
        $st->close();
        throw $e;
    }
    return $st;
}

function booking_change_text($value, string $label, int $min, int $max): string {
    if (!is_string($value) || !preg_match('//u', $value)) throw new InvalidArgumentException('Enter a valid ' . $label . '.');
    $value = trim($value);
    $length = preg_match_all('/./us', $value);
    if ($length < $min || $length > $max) throw new InvalidArgumentException(ucfirst($label) . " must be between $min and $max characters.");
    return $value;
}

function booking_change_integer($value, string $label): int {
    if ((!is_string($value) && !is_int($value)) || !preg_match('/^[1-9][0-9]*$/D', (string)$value)
        || filter_var($value, FILTER_VALIDATE_INT) === false || (int)$value > 2147483647) {
        throw new InvalidArgumentException('Enter a valid ' . $label . '.');
    }
    return (int)$value;
}

// Caller owns authentication, authorization and CSRF. This helper owns one transaction.
// It never changes amount_paid, payment proof, reservation fee, hold or booking status.
function booking_save_changes($conn, int $id, string $mode, array $input, string $actor): array {
    $started = false;
    try {
        if (!in_array($mode, ['edit', 'extend'], true)) throw new InvalidArgumentException('Invalid booking change action.');
        $expected = $input['expected_booking'] ?? null;
        $stale = 'This booking changed or the form is out of date. Refresh and review it before trying again.';
        if (!is_string($expected) || !preg_match('/^[a-f0-9]{64}$/D', $expected)) throw new InvalidArgumentException($stale);
        if ($id < 1) throw new InvalidArgumentException('Booking not found.');
        if (!@$conn->begin_transaction()) throw new RuntimeException('Could not start booking save.');
        $started = true;
        $st = booking_change_stmt($conn, 'SELECT * FROM bookings WHERE id=? FOR UPDATE', 'i', [$id]);
        $b = $st->get_result()->fetch_assoc(); $st->close();
        if (!$b) throw new InvalidArgumentException('Booking not found.');
        if (!hash_equals(booking_change_token($b), $expected)) throw new InvalidArgumentException($stale);

        $status = $b['booking_status'];
        if ($mode === 'extend' && !in_array($status, ['Confirmed', 'CheckedIn'], true)) {
            throw new InvalidArgumentException('Only confirmed or checked-in stays can be extended. Cancelled or finished stays cannot be reopened here.');
        }
        $contactOnly = in_array($status, ['CheckedIn', 'CheckedOut', 'Completed'], true);
        $roomId = (int)$b['room_id'];
        if ($mode === 'edit' && !$contactOnly && array_key_exists('room_id', $input)) {
            $roomId = booking_change_integer($input['room_id'], 'room');
        }
        // Serialize availability checks with other room writers; stable order avoids
        // opposite-direction moves taking their two room locks in opposite order.
        $roomIds = array_unique([(int)$b['room_id'], $roomId]);
        sort($roomIds, SORT_NUMERIC);
        $rooms = [];
        foreach ($roomIds as $lockId) {
            $st = booking_change_stmt($conn, 'SELECT * FROM rooms WHERE id=? FOR UPDATE', 'i', [$lockId]);
            $room = $st->get_result()->fetch_assoc(); $st->close();
            if (!$room) throw new InvalidArgumentException('Room not found. Refresh and choose an existing room.');
            $rooms[$lockId] = $room;
        }
        $room = $rooms[$roomId];
        if ($roomId !== (int)$b['room_id'] && $room['status'] !== 'active') {
            throw new InvalidArgumentException('Choose an active room. The current room may be retained even when inactive.');
        }
        $next = $b;
        $next['room_id'] = $roomId;
        $total = (float)$b['total_amount'];
        $stayChanged = false;
        if ($mode === 'extend') {
            // Deliberately do not parse any other submitted booking field.
            $out = $input['check_out'] ?? null;
            if (!valid_ymd($out) || $out < '1000-01-01' || $out <= $b['check_out']) {
                throw new InvalidArgumentException('Choose a real check-out date later than the current check-out.');
            }
            $addedNights = nights_between($b['check_out'], $out);
            $addedCost = $addedNights * 3000;
            $total = round($total + $addedCost, 2);
            $next['check_out'] = $out;
            $stayChanged = true;
            $note = 'Stay extended: ' . $b['check_in'] . ' to ' . $b['check_out'] . ' -> '
                . $b['check_in'] . ' to ' . $out . '. Added ' . $addedNights . ' night(s), PHP '
                . number_format($addedCost, 2) . ' (PHP 3,000.00 per night); no new reservation fee. Existing fee and payments unchanged.';
        } else {
            foreach (['guest_name', 'phone', 'email', 'num_guests'] as $field) {
                if (array_key_exists($field, $input)) $next[$field] = $input[$field];
            }
            // DB guest_name is VARCHAR(150); the approved editor limit is 120.
            $next['guest_name'] = booking_change_text($next['guest_name'], 'guest name', 2, 120);
            $phone = booking_change_text($next['phone'], 'PH mobile number', 1, 50);
            $next['phone'] = ph_phone($phone);
            if ($next['phone'] === null) throw new InvalidArgumentException('Enter a valid Philippine mobile number (09XX XXX XXXX).');
            // bookings.email is VARCHAR(190), separate from the staff login email.
            $next['email'] = booking_change_text($next['email'], 'email address', 1, 190);
            if (!filter_var($next['email'], FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Enter a valid email address.');
            $next['num_guests'] = booking_change_integer($next['num_guests'], 'guest count');
            if ($next['num_guests'] > (int)$room['capacity']) throw new InvalidArgumentException('Guest count exceeds the selected room capacity.');
            if (!$contactOnly) {
                foreach (['check_in', 'check_out', 'payment_method'] as $field) {
                    if (array_key_exists($field, $input)) $next[$field] = $input[$field];
                }
                if (!valid_ymd($next['check_in']) || !valid_ymd($next['check_out'])
                    || $next['check_in'] < '1000-01-01' || $next['check_out'] <= $next['check_in']) {
                    throw new InvalidArgumentException('Choose real stay dates with check-out later than check-in.');
                }
                if (!in_array($next['payment_method'], ['GCash', 'Bank', $b['payment_method']], true)) {
                    throw new InvalidArgumentException('Choose GCash or Bank transfer, or keep the original booking method.');
                }
                $stayChanged = $roomId !== (int)$b['room_id'] || $next['check_in'] !== $b['check_in'] || $next['check_out'] !== $b['check_out'];
                if ($stayChanged) {
                    $total = round(nights_between($next['check_in'], $next['check_out']) * (float)$room['price_per_night'], 2);
                    if ($total < (float)$b['amount_paid']) {
                        throw new InvalidArgumentException('The revised total is below the amount already paid. Use the refund workflow before changing this stay.');
                    }
                }
            }
            $changes = [];
            $labels = ['room_id' => 'Room', 'guest_name' => 'Guest name', 'phone' => 'Contact number', 'email' => 'Email', 'num_guests' => 'Guests', 'check_in' => 'Check-in', 'check_out' => 'Check-out', 'payment_method' => 'Booking payment method'];
            foreach ($labels as $field => $label) {
                if ((string)$next[$field] === (string)$b[$field]) continue;
                $old = $b[$field]; $new = $next[$field];
                if ($field === 'room_id') { $old = $rooms[(int)$b['room_id']]['room_name']; $new = $room['room_name']; }
                elseif (in_array($field, ['check_in', 'check_out'], true)) { $old = fmt_d($old); $new = fmt_d($new); }
                $changes[] = $label . ': ' . $old . ' → ' . $new;
            }
            if ($total !== (float)$b['total_amount']) $changes[] = 'Total: ' . peso($b['total_amount']) . ' → ' . peso($total);
            $note = 'Booking edited. ' . ($changes ? implode('; ', $changes) . '.' : 'No field changes.')
                . ' Reservation fee, payment proof and recorded payments unchanged.';
        }
        if (!is_finite($total) || $total < 0 || $total > 99999999.99) {
            throw new InvalidArgumentException('The revised total is outside the supported booking amount.');
        }
        // Cancelled record corrections must not reserve inventory or reactivate it.
        // No earlier consistent read is made: availability's snapshot starts only
        // after the room locks, including any competing writer that just committed.
        if ($stayChanged && in_array($status, ['Confirmed', 'CheckedIn'], true)
            && !@is_room_available($conn, $roomId, $next['check_in'], $next['check_out'], $id)) {
            throw new InvalidArgumentException('The room is not available for those dates. Choose dates that do not overlap another confirmed or checked-in stay.');
        }
        $paymentStatus = money_status($b['amount_paid'], $total);
        if ($mode === 'extend') {
            $st = booking_change_stmt($conn, 'UPDATE bookings SET check_out=?,total_amount=?,payment_status=? WHERE id=?',
                'sdsi', [$next['check_out'], $total, $paymentStatus, $id]);
        } else {
            $st = booking_change_stmt($conn, 'UPDATE bookings SET room_id=?,guest_name=?,phone=?,email=?,num_guests=?,check_in=?,check_out=?,total_amount=?,payment_method=?,payment_status=? WHERE id=?',
                'isssissdssi', [$roomId, $next['guest_name'], $next['phone'], $next['email'], $next['num_guests'], $next['check_in'], $next['check_out'], $total, $next['payment_method'], $paymentStatus, $id]);
        }
        $st->close();
        if (!@money_event($conn, $id, 'status', 0, null, null, null, $note, $actor)) throw new RuntimeException('Could not append booking history.');
        if (!@$conn->commit()) throw new RuntimeException('Could not commit booking save.');
        $started = false;
        return ['ok' => true, 'msg' => $mode === 'extend' ? 'Stay extended. Existing reservation fee and recorded payments are unchanged.' : 'Booking changes saved.'];
    } catch (Throwable $e) {
        if ($started) {
            try { @$conn->rollback(); } catch (Throwable $ignored) { /* Keep database details private. */ }
        }
        return ['ok' => false, 'msg' => $e instanceof InvalidArgumentException ? $e->getMessage() : 'Could not save booking changes. Nothing was saved. Refresh and try again.'];
    }
}
