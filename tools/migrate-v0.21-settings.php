<?php
// One-time migration for v0.21 System Settings. Local only.
// Run: C:\xampp\php\php.exe tools/migrate-v0.21-settings.php
if (PHP_SAPI !== 'cli') {
    $remote = $_SERVER['REMOTE_ADDR'] ?? '';
    if (!in_array($remote, ['127.0.0.1', '::1'], true)) { http_response_code(404); exit('Not found'); }
}
$host = 'localhost'; $user = 'root'; $pass = ''; $name = 'eavs_homestay';
$db = new mysqli($host, $user, $pass, $name);
if ($db->connect_error) die("DB failed: " . $db->connect_error . "\n");
$db->set_charset('utf8mb4');

$sql = [
"CREATE TABLE IF NOT EXISTS settings (
  skey VARCHAR(60) NOT NULL PRIMARY KEY,
  svalue TEXT NOT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"ALTER TABLE admins
  ADD COLUMN IF NOT EXISTS name VARCHAR(80) NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS phone VARCHAR(30) NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS photo VARCHAR(255) NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS reduce_motion TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS start_page VARCHAR(20) NOT NULL DEFAULT 'dashboard',
  ADD COLUMN IF NOT EXISTS last_login_at DATETIME NULL DEFAULT NULL",
];

$seed = [
  'homestay_name' => "EAV's Homestay",
  'homestay_tagline' => 'Oceanfront 2-room homestay in Camiguin. Ocean blue comfort, warm wood hospitality.',
  'homestay_address' => 'Catohugan, Mahinog Camiguin, 9101 Phil.',
  'homestay_phone' => '+63 966 419 7812',
  'homestay_email' => 'ricardo_macarine82@yahoo.com',
  'homestay_facebook' => '',
  'check_in_time' => '2:00 PM',
  'check_out_time' => '11:00 AM',
  'reservation_fee' => '1000',
  'hold_hours' => '24',
  'notif_payment' => '1',
  'notif_arrivals' => '1',
  'notif_departures' => '1',
  'login_max_attempts' => '5',
  'login_lock_seconds' => '30',
  'session_idle_minutes' => '0',
];

foreach ($sql as $q) {
    if (!$db->query($q)) die("FAILED: " . $db->error . "\n" . $q . "\n");
    echo "ok: " . substr(preg_replace('/\s+/', ' ', $q), 0, 70) . "...\n";
}
$st = $db->prepare("INSERT INTO settings (skey,svalue) VALUES (?,?) ON DUPLICATE KEY UPDATE skey=skey");
foreach ($seed as $k => $v) {
    $st->bind_param('ss', $k, $v); $st->execute();
}
echo "seeded " . count($seed) . " settings (existing values kept)\n";

$cols = [];
$r = $db->query("SHOW COLUMNS FROM admins");
while ($c = $r->fetch_assoc()) $cols[] = $c['Field'];
echo "admins columns: " . implode(', ', $cols) . "\n";
echo "DONE\n";
