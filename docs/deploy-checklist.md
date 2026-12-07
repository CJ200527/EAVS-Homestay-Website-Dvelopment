# Deployment checklist — EAV's Homestay

One page, click-only. Build the upload package first: double-click **`build-deploy.bat`**
in the project root (it runs `tools/build-deploy.ps1`). Upload the contents of
**`deploy/eavs-homestay/`** — 64 runtime files, no development tools.

## What the host needs

- PHP 8.1 or newer, MySQL/MariaDB, and HTTPS.
- A control panel with **File Manager** and **phpMyAdmin** (cPanel is the common one).
- The project's `database.sql` file (kept in the project folder, never uploaded).

## 1. Create the database

1. Panel → **MySQL Databases** → create a database, e.g. `eavs_homestay`.
2. Create a database user and give it **All Privileges** on that database.
3. Note the host (usually `localhost`), database name, user and password.

## 2. Import the tables

1. Panel → **phpMyAdmin** → select `eavs_homestay`.
2. **Import** → choose `database.sql` from the project folder → **Go**.
3. Check that tables `admins`, `rooms`, `room_images`, `bookings`, `booking_events`,
   `settings` and `login_attempts` now exist.

## 3. Upload the site

1. Panel → **File Manager** → open `public_html/` (or the subfolder you will use).
2. Upload **everything inside** `deploy/eavs-homestay/` — keep the folders:
   `admin/`, `assets/`, `config/`, `includes/`, `uploads/`, and the seven root
   PHP files plus `.htaccess`.
3. Confirm these folders exist after upload (create them if the uploader missed the
   empty ones): `uploads/proofs/`, `assets/images/rooms/`, `assets/images/profiles/`.

## 4. Connect the site to the database

1. File Manager → `config/db.php` → **Edit**.
2. Set `$DB_HOST`, `$DB_USER`, `$DB_PASS`, `$DB_NAME` to the values from step 1.
3. Save.

## 5. PHP settings

Ask the host (or use the panel's PHP settings) for:

- `upload_max_filesize = 50M`
- `post_max_size = 256M`
- `extension = gd` enabled
- timezone **Asia/Manila**

Without these, room photos and payment proofs larger than the default 2 MB are rejected.

## 6. First sign-in (do this immediately)

1. Open `https://yourdomain.com/admin/login.php`.
2. Sign in with **admin / 123**.
3. Settings → **My profile** → set a new strong password (8+ characters, upper + lower +
   number + symbol), add your name and photo.
4. Never leave the demo password active on a public site.

## 7. Smoke test

- Landing page, Rooms, Room details, Booking form — submit one booking with a proof photo.
- Receipt appears, and the booking shows in Admin → Booking.
- Admin: Dashboard, Booking, Rooms, Users, Settings, Reports all open.
- `uploads/proofs/` receives the uploaded file.

Delete that test booking afterwards (Booking → Cancel) or from phpMyAdmin.

## 8. Never upload these

`install.php` · `script/` · `tools/` · `docs/` · `database.sql` · `Images of the Place/` ·
`_backup_original_20250928/` · `.git/` · `.freebuff/` · `deploy/` itself.

The package already leaves them out; this list matters when copy-pasting by hand.

## If something looks wrong

| Symptom | Check |
|---|---|
| HTTP 500 | `config/db.php` credentials; MySQL is running |
| Blank page | PHP version is below 8.1 |
| Upload rejected | PHP upload limits from step 5 |
| Photos save but do not show | `assets/images/rooms/` exists and is writable (755) |
| Login says "waiting for owner approval" | The account is Pending — approve it in Admin → Users |

---

# Updating a live site (v0.22.0 → v0.23.0)

Order matters: **database first, then files.** New code expects new columns; old code ignores them, so the site keeps working between the two steps.

## 1. Back up the live site

1. phpMyAdmin (`https://phpmyadmin.alwaysdata.com`) → select the database → **Export** → Go. Save the `.sql` file on your laptop.
2. In the host's file manager / FileZilla, download the live `config/db.php` (it holds the host DB credentials — the local copy does not).

## 2. Migrate the live database

phpMyAdmin → **SQL** tab → paste and run:

```sql
ALTER TABLE bookings ADD COLUMN IF NOT EXISTS email VARCHAR(190) NULL DEFAULT NULL AFTER phone;
ALTER TABLE room_images ADD COLUMN IF NOT EXISTS area VARCHAR(20) NOT NULL DEFAULT 'room';
UPDATE rooms SET capacity=10 WHERE id IN (1,2) AND capacity<10;
```

Then check the gallery rows: `SELECT COUNT(*) FROM room_images;`

- If it returns **0** (the v0.22.0 import created the table empty, which is why the hosted room page had no photos), seed the 12 rows:

```sql
INSERT INTO room_images (room_id,path,area,sort_order) VALUES
(1,'assets/images/room1/Room 1 Front View.jpg','outside',0),
(1,'assets/images/room1/Room 1 1st Room Master Bunk Bed angle 1.jpg','room',1),
(1,'assets/images/room1/Room 1 Second Room Double Deck Bed Angle 2.jpg','room',2),
(1,'assets/images/room1/Room 1 Second Room double Deck Bed.jpg','room',3),
(1,'assets/images/room1/Room 1 Dining Area angle 1.jpg','dining',4),
(1,'assets/images/room1/Room Dining Area angle 2.jpg','dining',5),
(1,'assets/images/room1/Room 1 Dining Area Angle 3.jpg','dining',6),
(1,'assets/images/room1/Room 1 Dining Area Angle 4.jpg','dining',7),
(2,'assets/images/room2/Room 2 Front View .png','outside',0),
(2,'assets/images/room2/Room 2 Master Bed angle 1.jpg','room',1),
(2,'assets/images/room2/Room 2 Master Bed with Dining Area Angle 1.jpg','dining',2),
(2,'assets/images/room2/Room 2 Master Bed with Dining Area Angle 2.jpg','dining',3);
```

- If it returns rows already, instead run the filename backfill:

```sql
UPDATE room_images SET area='outside'  WHERE area='room' AND path LIKE '%Front View%';
UPDATE room_images SET area='dining'   WHERE area='room' AND path LIKE '%Dining%';
UPDATE room_images SET area='bathroom' WHERE area='room' AND (path LIKE '%Bath%' OR path LIKE '%Comfort%');
UPDATE room_images SET area='kitchen'  WHERE area='room' AND path LIKE '%Kitchen%';
```

## 3. Rebuild and upload

1. Double-click **`build-deploy.bat`** — this regenerates `deploy/eavs-homestay/` from the current source.
2. **Open `deploy/eavs-homestay/config/db.php` and put the live credentials back in** (host, DB name, user, password, Asia/Manila). The package ships the local XAMPP values — uploading it unedited points the live site at a database that does not exist there.
3. Upload **everything inside** `deploy/eavs-homestay/` over the live web root (FileZilla → drag the folder contents → **Overwrite all**). Never delete `uploads/proofs/` — guest payment proofs live there, and overwriting a folder does not remove files inside it.

## 4. Smoke test on the live site

- Room details on a phone → the five tour sections appear with photos.
- Booking → email is required, only GCash / Bank transfer, proof required, guests capped at 10.
- Submit a real test booking to your own email → receipt page shows the email row; check the inbox **and spam** (`@mail()` may be flagged — if it never arrives, SMTP is the next step, not a code bug).
- Admin → Booking / Rooms on a phone → no frozen columns; actions reachable by scrolling.
- Hard-refresh the phone once (the `?v=` bumps handle CSS/JS cache).

## 5. Rollback

Keep the DB export and a copy of the previous web root before starting.

- **Code only:** re-upload the old file backup. Safe — v0.22.0 ignores `bookings.email`, `room_images.area` and the capacity change.
- **Database:** import the export from step 1. This drops bookings made after the export, so prefer the code-only rollback unless data is broken. The migration added no table and removed nothing.

---

# Updating a live site (v0.24.16 → v0.24.17)

No database change. Record payment now opens after the reservation fee is verified (check-in no longer required), and guests receive emails for recorded payments, both cancellation types, check-in and check-out. Guest mail uses the host's `mail()`: if messages never arrive, the host needs SMTP configured — the code already reports “could not be sent” instead of pretending.

1. Rebuild the package, put the live credentials back into `deploy/eavs-homestay/config/db.php`, upload over the live web root.
2. Smoke test: verify a test booking's fee → Record the balance before check-in → Pay column reads Paid and the guest inbox shows “Fully paid”. Cancel another test booking as Guest and as Homestay and compare the two subjects. Check in and out a test stay and confirm both emails.
3. Confirm the guest address is real; `bookings.email` is the only recipient for these messages.

**Rollback:** re-upload the previous files. No schema change to undo.

---

# Updating a live site (v0.23.4 → v0.23.5)

Same order — database first, then files. Both changes are additive and old code ignores them.

```sql
ALTER TABLE admins ADD COLUMN IF NOT EXISTS chime TINYINT(1) NOT NULL DEFAULT 1;
ALTER TABLE bookings ADD COLUMN IF NOT EXISTS checkin_reminded_on DATE NULL DEFAULT NULL;
```

Then rebuild the package, put the live credentials back into `deploy/eavs-homestay/config/db.php`, upload, and smoke test:

- Admin sign-in → briefing popup appears once with a chime (Preferences → **Confirmation sound** turns it off).
- Settings → Alerts → **Email alerts** four switches exist and save.
- Alert mail needs a recipient: the signed-in account must have an email in Settings → **My profile** (or another Active, approved account must). Fresh installs seed `admin` without an email, so nothing is sent until one is saved.
- Guest booking → receipt opens with the chime.

**Rollback:** re-upload the previous files. The two new columns are unused by v0.23.4, so leaving them in place is safe.
