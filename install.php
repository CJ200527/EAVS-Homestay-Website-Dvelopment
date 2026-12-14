<?php
// One-click installer for XAMPP. Visit: http://localhost/EAVS/install.php
// Local-only: it resets the admin password, so it must never run on a public host.
$remote = $_SERVER['REMOTE_ADDR'] ?? '';
if (!in_array($remote, ['127.0.0.1', '::1'], true)) {
    http_response_code(404);
    exit('Not found');
}
$host='localhost'; $user='root'; $pass='';
$mysqli = new mysqli($host,$user,$pass);
if ($mysqli->connect_error) die('MySQL not running in XAMPP: '.$mysqli->connect_error);
$mysqli->query("CREATE DATABASE IF NOT EXISTS eavs_homestay CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
$mysqli->select_db('eavs_homestay');
$sql = file_get_contents(__DIR__.'/database.sql');
// Remove comments before splitting: a semicolon inside a comment would cut a statement.
$sql = preg_replace('/^\s*--.*$/m','',$sql);
$sql = preg_replace('~/\*.*?\*/~s','',$sql);
// strip CREATE DATABASE / USE lines, run the rest
$sql = preg_replace('/CREATE DATABASE.*?;/is','',$sql);
$sql = preg_replace('/USE\s+.*?;/i','',$sql);
foreach (array_filter(array_map('trim', explode(';', $sql))) as $q) { $mysqli->query($q); }
// Migrate rooms table for approval workflow (pending rooms hidden from guests)
$mysqli->query("ALTER TABLE rooms ADD COLUMN IF NOT EXISTS status ENUM('pending','active') NOT NULL DEFAULT 'pending'");
$mysqli->query("UPDATE rooms SET status='active' WHERE id IN (1,2)");
$mysqli->query("ALTER TABLE admins ADD COLUMN IF NOT EXISTS role ENUM('owner','staff') NOT NULL DEFAULT 'staff'");
$mysqli->query("ALTER TABLE admins MODIFY COLUMN role ENUM('owner','admin','staff') NOT NULL DEFAULT 'staff'");
$mysqli->query("ALTER TABLE admins ADD COLUMN IF NOT EXISTS active TINYINT(1) NOT NULL DEFAULT 1");
// v0.13 money ledger columns (idempotent; MariaDB only)
$mysqli->query("ALTER TABLE bookings ADD COLUMN IF NOT EXISTS payment_verified_at DATETIME NULL DEFAULT NULL");
$mysqli->query("ALTER TABLE bookings ADD COLUMN IF NOT EXISTS hold_expires_at DATETIME NULL DEFAULT NULL");
$mysqli->query("ALTER TABLE bookings ADD COLUMN IF NOT EXISTS cancel_reason ENUM('guest','homestay','expired') NULL DEFAULT NULL");
// v0.22.2 guest receipt email
$mysqli->query("ALTER TABLE bookings ADD COLUMN IF NOT EXISTS email VARCHAR(190) NULL DEFAULT NULL AFTER phone");
$mysqli->query("ALTER TABLE bookings MODIFY COLUMN payment_method ENUM('Cash','GCash','Maya','Bank') NOT NULL DEFAULT 'Cash'");
$mysqli->query("UPDATE bookings SET payment_verified_at=created_at WHERE payment_verified_at IS NULL AND amount_paid>0");
// v0.23.5 notification columns (login chime preference + check-in reminder dedupe)
$mysqli->query("ALTER TABLE admins ADD COLUMN IF NOT EXISTS chime TINYINT(1) NOT NULL DEFAULT 1");
$mysqli->query("ALTER TABLE bookings ADD COLUMN IF NOT EXISTS checkin_reminded_on DATE NULL DEFAULT NULL");
// v0.24.20 check-in notification stamps (T-10 min + at check-in time)
$mysqli->query("ALTER TABLE bookings ADD COLUMN IF NOT EXISTS checkin_notify_pre_at DATETIME NULL DEFAULT NULL");
$mysqli->query("ALTER TABLE bookings ADD COLUMN IF NOT EXISTS checkin_notify_due_at DATETIME NULL DEFAULT NULL");
// Ensure admin admin/123 with a FRESH bcrypt hash (fixes placeholder hash in database.sql)
$hash = password_hash('123', PASSWORD_DEFAULT);
$st = $mysqli->prepare("INSERT INTO admins (username,password_hash,role,active) VALUES ('admin',?,'owner',1) ON DUPLICATE KEY UPDATE password_hash=VALUES(password_hash), role='owner', active=1");
$st->bind_param('s',$hash); $st->execute();
// v0.21 system settings: per-user profile columns + key/value settings table
foreach ([
  "ALTER TABLE admins ADD COLUMN IF NOT EXISTS name VARCHAR(80) NULL DEFAULT NULL",
  "ALTER TABLE admins ADD COLUMN IF NOT EXISTS phone VARCHAR(30) NULL DEFAULT NULL",
  "ALTER TABLE admins ADD COLUMN IF NOT EXISTS photo VARCHAR(255) NULL DEFAULT NULL",
  "ALTER TABLE admins ADD COLUMN IF NOT EXISTS reduce_motion TINYINT(1) NOT NULL DEFAULT 0",
  "ALTER TABLE admins ADD COLUMN IF NOT EXISTS start_page VARCHAR(20) NOT NULL DEFAULT 'dashboard'",
  "ALTER TABLE admins ADD COLUMN IF NOT EXISTS last_login_at DATETIME NULL DEFAULT NULL",
  "ALTER TABLE admins ADD COLUMN IF NOT EXISTS pending TINYINT(1) NOT NULL DEFAULT 0",
  "ALTER TABLE admins ADD COLUMN IF NOT EXISTS first_name VARCHAR(80) NULL DEFAULT NULL",
  "ALTER TABLE admins ADD COLUMN IF NOT EXISTS mi VARCHAR(10) NULL DEFAULT NULL",
  "ALTER TABLE admins ADD COLUMN IF NOT EXISTS last_name VARCHAR(80) NULL DEFAULT NULL",
  "ALTER TABLE admins ADD COLUMN IF NOT EXISTS email VARCHAR(120) NULL DEFAULT NULL",
  "CREATE TABLE IF NOT EXISTS settings (skey VARCHAR(60) NOT NULL PRIMARY KEY, svalue TEXT NOT NULL, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
  "CREATE TABLE IF NOT EXISTS login_attempts (username VARCHAR(80) NOT NULL, ip VARCHAR(45) NOT NULL, fails INT NOT NULL DEFAULT 0, locked_until DATETIME NULL DEFAULT NULL, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, PRIMARY KEY (username,ip)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
] as $q) $mysqli->query($q);
if (!$mysqli->query("SHOW INDEX FROM admins WHERE Key_name='admins_email_uq'")->num_rows)
  $mysqli->query("ALTER TABLE admins ADD UNIQUE KEY admins_email_uq (email)");
$mysqli->query("INSERT IGNORE INTO settings (skey,svalue) VALUES
('homestay_name','EAV''s Homestay'),('homestay_tagline','Oceanfront 2-room homestay in Camiguin. Ocean blue comfort, warm wood hospitality.'),
('homestay_address','Catohugan, Mahinog Camiguin, 9101 Phil.'),('homestay_phone','+63 966 419 7812'),
('homestay_email','ricardo_macarine82@yahoo.com'),('homestay_facebook',''),
('check_in_time','2:00 PM'),('check_out_time','11:00 AM'),('reservation_fee','1000'),('hold_hours','24'),
('notif_payment','1'),('notif_arrivals','1'),('notif_departures','1'),
('login_max_attempts','5'),('login_lock_seconds','30'),('session_idle_minutes','0')");
// Ensure rooms exist
$mysqli->query("INSERT IGNORE INTO rooms (id,room_name,color,capacity,price_per_night,description,image_urls,profile_image,status) VALUES
(1,'Room 1 - Brown Unit','Brown',10,3000.00,'Large-capacity brown unit with wooden bunk beds, air conditioning, flat-screen TV, hot/cold water dispenser, private dining setup. Base package includes FREE 1-day scooter rental.','assets/images/room1/Room 1 Front View.jpg','assets/images/room1/Room 1 Front View.jpg','active'),
(2,'Room 2 - Blue Unit','Blue',10,3000.00,'Large-capacity blue unit with queen bed, air conditioning, flat-screen TV, mini-fridge, hot/cold water dispenser, private wooden dining setup. Package to be updated.','assets/images/room2/Room 2 Front View .png','assets/images/room2/Room 2 Front View .png','active')");
$mysqli->query("UPDATE rooms SET capacity=10 WHERE id IN (1,2) AND capacity<10");
// v0.15 editable room content + gallery (idempotent; MariaDB only)
$mysqli->query("ALTER TABLE rooms ADD COLUMN IF NOT EXISTS bed_type VARCHAR(120) NULL DEFAULT NULL");
$mysqli->query("ALTER TABLE rooms ADD COLUMN IF NOT EXISTS amenities TEXT NULL DEFAULT NULL");
$mysqli->query("ALTER TABLE rooms ADD COLUMN IF NOT EXISTS perk_note VARCHAR(160) NULL DEFAULT NULL");
$mysqli->query("ALTER TABLE rooms ADD COLUMN IF NOT EXISTS profile_image VARCHAR(255) NULL DEFAULT NULL");
$mysqli->query("CREATE TABLE IF NOT EXISTS room_images (
  id INT AUTO_INCREMENT PRIMARY KEY,
  room_id INT NOT NULL,
  path VARCHAR(255) NOT NULL,
  area VARCHAR(20) NOT NULL DEFAULT 'room',
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_ri_room (room_id, sort_order),
  FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$mysqli->query("ALTER TABLE room_images ADD COLUMN IF NOT EXISTS area VARCHAR(20) NOT NULL DEFAULT 'room'");
// Default copy for the two seeded units (only fills blanks, never overwrites staff amenities).
require_once __DIR__ . '/config/helpers.php';
$seedAmenities = [
  1 => room_amenities_encode(['Air conditioning','Flat-screen TV','Hot/cold water dispenser','Private dining setup','Electric fan backup'], ['aircon','tv','water','dining','fan']),
  2 => room_amenities_encode(['Air conditioning','Flat-screen TV','Hot/cold water dispenser','Mini-fridge','Private dining setup'], ['aircon','tv','water','fridge','dining']),
];
$mysqli->query("UPDATE rooms SET bed_type='Wooden bunk beds', perk_note='Base package includes a FREE 1-day scooter rental.' WHERE id=1 AND (bed_type IS NULL OR bed_type='')");
$mysqli->query("UPDATE rooms SET bed_type='Queen bed + bunks', perk_note=NULL WHERE id=2 AND (bed_type IS NULL OR bed_type='')");
$amenitySeed = $mysqli->prepare("UPDATE rooms SET amenities=? WHERE id=? AND (amenities IS NULL OR amenities='')");
foreach ($seedAmenities as $rid => $json) { $amenitySeed->bind_param('si', $json, $rid); $amenitySeed->execute(); }
$amenitySeed->close();
// Gallery backfill from the original photo folders (cover first, max 8 each)
foreach ([1=>'room1', 2=>'room2'] as $rid=>$dir) {
  $cnt = (int)($mysqli->query("SELECT COUNT(*) c FROM room_images WHERE room_id=$rid")->fetch_assoc()['c'] ?? 0);
  if ($cnt > 0) continue;
  $cover = $mysqli->query("SELECT image_urls FROM rooms WHERE id=$rid")->fetch_assoc()['image_urls'] ?? '';
  $files = glob(__DIR__ . "/assets/images/$dir/*.jpg") ?: [];
  sort($files, SORT_STRING);
  $list = [];
  if ($cover) $list[] = $cover;
  foreach ($files as $f) {
    $rel = 'assets/images/' . $dir . '/' . basename($f);
    if (!in_array($rel, $list, true)) $list[] = $rel;
  }
  $list = array_slice($list, 0, 8);
  $ins = $mysqli->prepare("INSERT INTO room_images (room_id,path,area,sort_order) VALUES (?,?,?,?)");
  foreach ($list as $i => $rel) {
    $area = room_photo_area(['path'=>$rel]); // Infer only for newly seeded rows.
    $ins->bind_param('issi', $rid, $rel, $area, $i); $ins->execute();
  }
  $ins->close();
}
// Existing areas are authoritative, including 'room'. Invalid/missing legacy
// areas may be backfilled only by the explicit CLI room-media migration.
echo "<h2>EAV's Homestay installed OK</h2><p>Admin login: <b>admin</b> / <b>123</b></p><p><a href='index.php'>Go to site</a> | <a href='admin/login.php'>Admin login</a></p>";
