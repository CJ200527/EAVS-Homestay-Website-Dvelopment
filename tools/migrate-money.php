<?php
// One-time, idempotent migration for the money-ledger model (v0.13.0).
// CLI only:  C:\xampp\php\php.exe tools/migrate-money.php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit('Not found'); }
require __DIR__ . '/../config/db.php';

function col_exists($conn, $table, $col) {
    $col = $conn->real_escape_string($col);
    $r = $conn->query("SHOW COLUMNS FROM `$table` LIKE '$col'");
    return $r && $r->num_rows > 0;
}

$done = [];

if (!col_exists($conn, 'bookings', 'payment_verified_at')) {
    $conn->query("ALTER TABLE bookings ADD COLUMN payment_verified_at DATETIME NULL DEFAULT NULL AFTER proof_image");
    $done[] = 'bookings.payment_verified_at';
}
if (!col_exists($conn, 'bookings', 'hold_expires_at')) {
    $conn->query("ALTER TABLE bookings ADD COLUMN hold_expires_at DATETIME NULL DEFAULT NULL AFTER payment_verified_at");
    $done[] = 'bookings.hold_expires_at';
}
if (!col_exists($conn, 'bookings', 'cancel_reason')) {
    $conn->query("ALTER TABLE bookings ADD COLUMN cancel_reason ENUM('guest','homestay','expired') NULL DEFAULT NULL AFTER booking_status");
    $done[] = 'bookings.cancel_reason';
}

// Add Bank Transfer to the method enum (MariaDB + MySQL both accept MODIFY).
$conn->query("ALTER TABLE bookings MODIFY COLUMN payment_method ENUM('Cash','GCash','Maya','Bank') NOT NULL DEFAULT 'Cash'");
$done[] = 'bookings.payment_method + Bank';

$conn->query("CREATE TABLE IF NOT EXISTS booking_events (
    id INT AUTO_INCREMENT PRIMARY KEY,
    booking_id INT NOT NULL,
    kind ENUM('created','payment','refund','status','note','expired') NOT NULL,
    amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    method VARCHAR(20) NULL DEFAULT NULL,
    reference VARCHAR(100) NULL DEFAULT NULL,
    proof_image VARCHAR(255) NULL DEFAULT NULL,
    note TEXT NULL DEFAULT NULL,
    actor VARCHAR(80) NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_be_booking (booking_id, created_at),
    KEY idx_be_kind_date (kind, created_at),
    CONSTRAINT fk_be_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$done[] = 'booking_events table';

// Backfill: every existing peso already recorded becomes one verified payment event.
$res = $conn->query("SELECT COUNT(*) c FROM bookings b
    WHERE b.amount_paid > 0
      AND NOT EXISTS (SELECT 1 FROM booking_events e WHERE e.booking_id=b.id AND e.kind='payment')");
$n = (int)$res->fetch_assoc()['c'];
if ($n > 0) {
    $conn->query("INSERT INTO booking_events (booking_id,kind,amount,method,proof_image,note,actor,created_at)
        SELECT b.id,'payment',b.amount_paid,b.payment_method,b.proof_image,'Backfilled from amount_paid','system',b.created_at
        FROM bookings b
        WHERE b.amount_paid > 0
          AND NOT EXISTS (SELECT 1 FROM booking_events e WHERE e.booking_id=b.id AND e.kind='payment')");
    $done[] = "backfilled $n payment event(s)";
}

$conn->query("UPDATE bookings SET payment_verified_at=created_at WHERE payment_verified_at IS NULL AND amount_paid>0");
$conn->query("UPDATE bookings SET hold_expires_at=DATE_ADD(created_at, INTERVAL 24 HOUR) WHERE hold_expires_at IS NULL");

echo "Migration complete.\n";
foreach ($done as $d) echo "  - $d\n";
$chk = $conn->query("SELECT id,guest_name,booking_status,payment_status,amount_paid,payment_verified_at,hold_expires_at,cancel_reason FROM bookings ORDER BY id");
echo "\nBookings now:\n";
while ($r = $chk->fetch_assoc()) {
    echo "  #{$r['id']} {$r['guest_name']} | {$r['booking_status']} | {$r['payment_status']} | paid {$r['amount_paid']} | verified " . ($r['payment_verified_at'] ?: '-') . " | hold " . ($r['hold_expires_at'] ?: '-') . " | cancel " . ($r['cancel_reason'] ?: '-') . "\n";
}
echo "\nEvents: " . $conn->query("SELECT COUNT(*) c FROM booking_events")->fetch_assoc()['c'] . "\n";
