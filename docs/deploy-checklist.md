# Deployment checklist — EAV's Homestay

One page, click-only. Build the upload package first: double-click **`build-deploy.bat`**
in the project root (it runs `tools/build-deploy.ps1`). Upload the contents of
**`deploy/eavs-homestay/`** — 63 runtime files, no development tools.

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