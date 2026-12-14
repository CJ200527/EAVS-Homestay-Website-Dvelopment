# Deployment checklist — EAV's Homestay (v0.24.20)

Two paths: first-time install on a shared host (click-only) and updating the
existing **Alwaysdata** live site. Never upload development files: `install.php`,
`script/`, `tools/`, `docs/`, `database.sql`, `Images of the Place/`,
`_backup_original_*`, `.git/`, `.freebuff/`, `deploy/`.

## A. First-time install (cPanel/phpMyAdmin style)

**Host needs:** PHP 8.1+ with `mysqli`, `gd`, `mbstring`, `fileinfo`; MySQL/MariaDB; HTTPS; `upload_max_filesize=50M`, `post_max_size=256M`, timezone `Asia/Manila`.

1. **Database:** panel → MySQL Databases → create database `eavs_homestay` and a user with All Privileges; note host, DB name, user, password.
2. **Import:** phpMyAdmin → select DB → Import → `database.sql` → Go. Confirm tables: `admins`, `rooms`, `room_images`, `bookings`, `booking_events`, `settings`, `login_attempts`.
3. **Build package:** double-click `build-deploy.bat` (or `powershell -NoProfile -ExecutionPolicy Bypass -File tools\build-deploy.ps1`) → `deploy/eavs-homestay/`.
4. **Upload:** upload everything inside `deploy/eavs-homestay/` to the web root (`public_html/` or subfolder). Confirm `uploads/proofs/`, `assets/images/rooms/`, `assets/images/profiles/` exist and are writable (755).
5. **Credentials:** edit `config/db.php` (`$DB_HOST`, `$DB_USER`, `$DB_PASS`, `$DB_NAME`, timezone `Asia/Manila`). The package ships local XAMPP values — always replace them.
6. **First sign-in:** `https://yourdomain.com/admin/login.php` with `admin / 123` → Settings → My profile → set a strong password (8+ chars, upper, lower, number, symbol), name, email, photo. Never leave `123` active publicly.
7. **Smoke test:** see `docs/acceptance-smoke-sheet.md` (booking + proof, receipt, admin pages, email if host mail works).
8. **Scheduled task:** Settings → System health → Generate token → add cron every 5 minutes:
   `*/5 * * * * curl -fsS "https://yourdomain.com/checkin-cron.php?token=YOUR_TOKEN" >/dev/null 2>&1`

## B. Updating the live Alwaysdata site (current: v0.24.19 → v0.24.20)

Live facts: account `eavshomestay`, SSH host `ssh-eavshomestay.alwaysdata.net`, web root `/home/eavshomestay/www`, site `https://eavshomestay.alwaysdata.net`, live mailbox `~/admin/mail/alwaysdata.net/eavshomestay/new`, outbound mail From must be `eavshomestay@alwaysdata.net` (handled by `mail_from_address()`).

Order matters: **back up → database columns → files → lint/parity → smoke → cron token**. Old code ignores new columns, so the site keeps working between steps.

### B1. Back up

1. phpMyAdmin (`https://phpmyadmin.alwaysdata.com`) → select live DB → **Export** → save `.sql` on your laptop.
2. Keep the live `config/db.php` untouched (it holds live credentials and returns nothing after setting `$conn`). Never overwrite it during deploy.
3. Record a rollback copy of the live web root outside the web root, e.g. `/home/eavshomestay/eavs-v02420-backup/previous-v02419.tar.gz` (tar the current runtime files).

### B2. Migrate the live database (idempotent)

Run in phpMyAdmin → SQL (or through the Alwaysdata SSH `mysql` client). Safe even if already present:

```sql
ALTER TABLE bookings ADD COLUMN IF NOT EXISTS email VARCHAR(190) NULL DEFAULT NULL AFTER phone;
ALTER TABLE bookings ADD COLUMN IF NOT EXISTS checkin_reminded_on DATE NULL DEFAULT NULL;
ALTER TABLE bookings ADD COLUMN IF NOT EXISTS checkin_notify_pre_at DATETIME NULL DEFAULT NULL;
ALTER TABLE bookings ADD COLUMN IF NOT EXISTS checkin_notify_due_at DATETIME NULL DEFAULT NULL;
ALTER TABLE admins ADD COLUMN IF NOT EXISTS chime TINYINT(1) NOT NULL DEFAULT 1;
ALTER TABLE admins ADD COLUMN IF NOT EXISTS first_name VARCHAR(80) NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS mi VARCHAR(10) NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS last_name VARCHAR(80) NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS email VARCHAR(120) NULL DEFAULT NULL;
ALTER TABLE rooms ADD COLUMN IF NOT EXISTS profile_image VARCHAR(255) NULL DEFAULT NULL;
ALTER TABLE room_images ADD COLUMN IF NOT EXISTS area VARCHAR(20) NOT NULL DEFAULT 'room';
UPDATE rooms SET capacity=10 WHERE id IN (1,2) AND capacity<10;
```

If `bookings.image`/`amount_paid` or other v0.21–v0.24 columns are missing on a much older live DB, run `install.php` locally against a copy or compare with `database.sql` first — do not guess column names.

Quick readiness check (`checkin-cron.php?token=…&dry=1` returns `notifications.ready: true` when both check-in notify columns exist).

### B3. Build and upload

1. `powershell -NoProfile -ExecutionPolicy Bypass -File tools\build-deploy.ps1` → regenerates `deploy/eavs-homestay/` (runtime files only; includes `checkin-cron.php`, `contact.php`, `find-booking.php`, `sitemap.php`, `robots.txt`, `assets/js/checkin-notify.js`).
2. Do **not** edit or upload `deploy/eavs-homestay/config/db.php` over the live one. Either delete it from the package and upload the rest, or use the SSH tar method below which excludes `config/db.php`.
3. SSH method (verified pattern):

```bash
# from local project root, Git Bash
tar -czf /tmp/eavs-deploy.tar.gz -C deploy/eavs-homestay --exclude=config/db.php .
scp -i ~/.ssh/id_ed25519_eavs /tmp/eavs-deploy.tar.gz eavshomestay@ssh-eavshomestay.alwaysdata.net:/home/eavshomestay/
ssh -i ~/.ssh/id_ed25519_eavs eavshomestay@ssh-eavshomestay.alwaysdata.net \
  'cd /home/eavshomestay/www && tar -xzf ../eavs-deploy.tar.gz && rm ../eavs-deploy.tar.gz'
```

4. **Remote verification:**
   - `php -l` every changed PHP file under `/home/eavshomestay/www`.
   - Compare MD5 of uploaded files (at least `checkin-cron.php`, `config/helpers.php`, `admin/settings.php`, `admin/layout.php`, `booking-success.php`, `includes/header.php`, `includes/footer.php`, `assets/js/checkin-notify.js`, `assets/css/style.css`, `assets/css/admin.css`).
   - Confirm live `config/db.php` checksum is unchanged.
5. Remove any temporary scripts you uploaded (none should be needed).

### B4. Smoke test live

- Guest: `index.php`, `rooms.php`, `room-details.php?id=1`, `booking.php`, `contact.php`, `find-booking.php`, `sitemap.php` (XML) and `robots.txt` load; view source shows meta description/OG tags and `?v=20261214a` CSS.
- Admin: sign in → Dashboard, Booking, Rooms, Users, Settings → System health; page source includes `window.EAV_CHECKIN` and `checkin-notify.js`.
- Booking: submit one real test booking to your own email → receipt/chime → verify fee in Booking desk → guest receives payment email; check inbox + spam.
- Check-in alerts: set check-in time near now on a today booking; Settings → System health → **Generate token** → copy URL → open URL with `&dry=1` (JSON `ok:true`, `ready:true`) → run real URL once in the T-10 window and once at/after check-in time; repeat to confirm no duplicates. Add the Alwaysdata scheduled task (Cron / Scheduled tasks panel, every 5 minutes) using the generated URL.
- Live mailbox: check for new bounce notices in `~/admin/mail/alwaysdata.net/eavshomestay/new`; placeholder `email@gmail.com` is skipped by `mail_is_placeholder()`.
- Phone: portrait + landscape guest booking and admin tables; no page-wide horizontal pan.

### B5. Rollback

- **Code only:** restore previous runtime files from the rollback tar; the added columns are unused by old code and safe to leave.
- **Database:** import the B1 export only if data is broken — this drops bookings created after the export. Prefer code-only rollback.
