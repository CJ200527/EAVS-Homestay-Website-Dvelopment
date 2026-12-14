-- EAV's Homestay Booking and Management System
-- Import in phpMyAdmin (XAMPP) or: mysql -u root < database.sql
CREATE DATABASE IF NOT EXISTS eavs_homestay CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE eavs_homestay;

-- Rooms Table
CREATE TABLE IF NOT EXISTS rooms (
  id INT AUTO_INCREMENT PRIMARY KEY,
  room_name VARCHAR(100) NOT NULL,
  color VARCHAR(50) NOT NULL,
  capacity INT NOT NULL DEFAULT 4,
  price_per_night DECIMAL(10,2) NOT NULL DEFAULT 3000.00,
  description TEXT,
  image_urls TEXT,
  profile_image VARCHAR(255) DEFAULT NULL,
  bed_type VARCHAR(120) DEFAULT NULL,
  amenities TEXT DEFAULT NULL,
  perk_note VARCHAR(160) DEFAULT NULL,
  status ENUM('pending','active') NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Room gallery (v0.15): every uploaded photo, in display order. The cover photo
-- stays in rooms.image_urls (this table feeds the guest gallery and room cards).
CREATE TABLE IF NOT EXISTS room_images (
  id INT AUTO_INCREMENT PRIMARY KEY,
  room_id INT NOT NULL,
  path VARCHAR(255) NOT NULL,
  area VARCHAR(20) NOT NULL DEFAULT 'room',
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_ri_room (room_id, sort_order),
  FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Bookings Table
-- v0.12 "Instant Reservation": booking_status 'Confirmed' replaces the old
-- Pending/Approved pair. A booking reserves its dates immediately (no admin
-- approval), which is what stops two guests paying for the same night.
-- email is used only to send the guest their booking receipt (v0.23.0).
-- reservation_fee (non-refundable) + amount_paid make the cancellation refund
-- rule computable instead of a guess.
CREATE TABLE IF NOT EXISTS bookings (
  id INT AUTO_INCREMENT PRIMARY KEY,
  room_id INT NOT NULL,
  guest_name VARCHAR(150) NOT NULL,
  phone VARCHAR(50) NOT NULL,
  email VARCHAR(190) DEFAULT NULL,
  num_guests INT NOT NULL DEFAULT 1,
  check_in DATE NOT NULL,
  check_out DATE NOT NULL,
  total_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
  reservation_fee DECIMAL(10,2) NOT NULL DEFAULT 1000.00,
  amount_paid DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  payment_type ENUM('Advance','Full') NOT NULL DEFAULT 'Advance',
  payment_method ENUM('Cash','GCash','Maya','Bank') NOT NULL DEFAULT 'Cash',
  payment_status ENUM('Unpaid','Part Paid','Fully Paid') NOT NULL DEFAULT 'Unpaid',
  proof_image VARCHAR(255) DEFAULT NULL,
  payment_verified_at DATETIME DEFAULT NULL,
  hold_expires_at DATETIME DEFAULT NULL,
  checkin_reminded_on DATE DEFAULT NULL,
  checkin_notify_pre_at DATETIME DEFAULT NULL,
  checkin_notify_due_at DATETIME DEFAULT NULL,
  booking_status ENUM('Confirmed','Declined','Completed','CheckedIn','CheckedOut') NOT NULL DEFAULT 'Confirmed',
  cancel_reason ENUM('guest','homestay','expired') DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE,
  INDEX idx_room_dates (room_id, check_in, check_out),
  INDEX idx_status (booking_status)
);

-- Money ledger (v0.13): amount_paid is always the sum of these rows.
-- kind=payment adds money, kind=refund subtracts, everything else is history.
CREATE TABLE IF NOT EXISTS booking_events (
  id INT AUTO_INCREMENT PRIMARY KEY,
  booking_id INT NOT NULL,
  kind ENUM('created','payment','refund','status','note','expired') NOT NULL,
  amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  method VARCHAR(20) DEFAULT NULL,
  reference VARCHAR(100) DEFAULT NULL,
  proof_image VARCHAR(255) DEFAULT NULL,
  note TEXT DEFAULT NULL,
  actor VARCHAR(80) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_be_booking (booking_id, created_at),
  KEY idx_be_kind_date (kind, created_at),
  FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Admins Table (owner creates staff, no public signup)
CREATE TABLE IF NOT EXISTS admins (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(80) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('owner','admin','staff') NOT NULL DEFAULT 'staff',
  active TINYINT(1) NOT NULL DEFAULT 1,
  pending TINYINT(1) NOT NULL DEFAULT 0,
  name VARCHAR(80) NULL DEFAULT NULL,
  phone VARCHAR(30) NULL DEFAULT NULL,
  photo VARCHAR(255) NULL DEFAULT NULL,
  first_name VARCHAR(80) NULL DEFAULT NULL,
  mi VARCHAR(10) NULL DEFAULT NULL,
  last_name VARCHAR(80) NULL DEFAULT NULL,
  email VARCHAR(120) NULL DEFAULT NULL,
  reduce_motion TINYINT(1) NOT NULL DEFAULT 0,
  start_page VARCHAR(20) NOT NULL DEFAULT 'dashboard',
  chime TINYINT(1) NOT NULL DEFAULT 1,
  last_login_at DATETIME NULL DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY admins_email_uq (email)
);

-- System settings (single row per key; editable in admin Settings)
CREATE TABLE IF NOT EXISTS settings (
  skey VARCHAR(60) NOT NULL PRIMARY KEY,
  svalue TEXT NOT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Login throttling independent of the browser session (username + IP).
CREATE TABLE IF NOT EXISTS login_attempts (
  username VARCHAR(80) NOT NULL,
  ip VARCHAR(45) NOT NULL,
  fails INT NOT NULL DEFAULT 0,
  locked_until DATETIME NULL DEFAULT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (username, ip)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO settings (skey, svalue) VALUES
('homestay_name', 'EAV''s Homestay'),
('homestay_tagline', 'Oceanfront 2-room homestay in Camiguin. Ocean blue comfort, warm wood hospitality.'),
('homestay_address', 'Catohugan, Mahinog Camiguin, 9101 Phil.'),
('homestay_phone', '+63 966 419 7812'),
('homestay_email', 'ricardo_macarine82@yahoo.com'),
('homestay_facebook', ''),
('check_in_time', '2:00 PM'),
('check_out_time', '11:00 AM'),
('reservation_fee', '1000'),
('hold_hours', '24'),
('notif_payment', '1'),
('notif_arrivals', '1'),
('notif_departures', '1'),
('login_max_attempts', '5'),
('login_lock_seconds', '30'),
('session_idle_minutes', '0')
ON DUPLICATE KEY UPDATE skey=skey;

-- Seed Rooms (both P3000 for now, Room 2 package TBD)
-- Fixed IDs so re-import does not create duplicates
INSERT INTO rooms (id, room_name, color, capacity, price_per_night, description, image_urls, profile_image, status, amenities) VALUES
(1, 'Room 1 - Brown Unit', 'Brown', 10, 3000.00, 'Large-capacity brown unit with wooden bunk beds, air conditioning, flat-screen TV, hot/cold water dispenser, private dining setup. Base package includes FREE 1-day scooter rental.', 'assets/images/room1/Room 1 Front View.jpg', 'assets/images/room1/Room 1 Front View.jpg', 'active', '[{"label":"Air conditioning","icon":"aircon"},{"label":"Flat-screen TV","icon":"tv"},{"label":"Hot/cold water dispenser","icon":"water"},{"label":"Private dining setup","icon":"dining"},{"label":"Electric fan backup","icon":"fan"}]'),
(2, 'Room 2 - Blue Unit', 'Blue', 10, 3000.00, 'Large-capacity blue unit with queen bed, air conditioning, flat-screen TV, mini-fridge, hot/cold water dispenser, private wooden dining setup. Package to be updated.', 'assets/images/room2/Room 2 Front View .png', 'assets/images/room2/Room 2 Front View .png', 'active', '[{"label":"Air conditioning","icon":"aircon"},{"label":"Flat-screen TV","icon":"tv"},{"label":"Hot/cold water dispenser","icon":"water"},{"label":"Mini-fridge","icon":"fridge"},{"label":"Private dining setup","icon":"dining"}]')
ON DUPLICATE KEY UPDATE room_name=VALUES(room_name), price_per_night=VALUES(price_per_night), description=VALUES(description);

-- Seed Admin: username=admin password=123 (real bcrypt hash for '123', owner role)
INSERT INTO admins (username, password_hash, role, active) VALUES
('admin', '$2y$10$kYKSeUgM6ehKwLRPJnrYge3bOIJHlXCPOmx2Een8Him..0XSoZeUO', 'owner', 1)
ON DUPLICATE KEY UPDATE password_hash=VALUES(password_hash), role='owner', active=1;
