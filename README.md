# EAV's Homestay — Web-Based Booking & Management System

2-room oceanfront vacation rental in Catohugan, Mahinog, Camiguin, Philippines.
Guests book directly with no account; the owner and staff manage bookings, rooms,
payments, users and reports from a role-based admin dashboard.

Current release: **v0.24.20** (2026-12-14).

## 1. Business Overview

**Name:** EAV's Homestay  
**Location:** Catohugan, Mahinog, Camiguin, 9101, Philippines  
**Contact:** +63 966 419 7812 | ricardo_macarine82@yahoo.com (configurable in Settings)  
**Inventory:** 2 active units (expandable via Admin → Rooms), ₱3,000/night each, up to 10 guests per unit.

| Room | Price | Highlights |
|------|-------|------------|
| Room 1 — Brown Unit | ₱3,000/night | FREE 1-day scooter, wooden bunk beds, AC, TV, hot/cold water, private dining setup |
| Room 2 — Blue Unit | ₱3,000/night | Queen bed, AC, TV, mini-fridge, hot/cold water, private wooden dining setup |

**Free Wi-Fi** is provided throughout the property (credentials are given at check-in and are never published on the public site).  
**Check-in from 2:00 PM · Check-out by 11:00 AM** (both editable in Settings → Booking).  
**Brand palette:** ocean `#0A4A7A` / `#0E6BA8`, cream `#FFF8EC`, wood `#C8A97E`, ink `#1A2A3A`, gray `#F4F1EA`; Georgia serif headings, Segoe UI body, system fonts only.

Room content (bed type, amenities, perk notes, photos and tour areas: outside/room/dining/bathroom/kitchen) is database-driven; room covers come from `rooms.profile_image` via `room_cover()`.

## 2. Feature Summary

**Guest site (no login):**
- Landing page: hero, about/mosaic gallery with lightbox, room galleries by tour area, amenities with reduced-motion-safe animations, database-driven KPIs, booking bar, contact section.
- Rooms list with filter chips (All stays / Groups / Free scooter), sorting and live count; Room details with 5-part room tour and empty-area slots.
- Booking form in three panels (stay → details → payment): live availability check, guest cap per room, GCash or Bank transfer only, **proof upload required**, Advance (reservation fee) or Full payment, terms checkbox.
- Submit creates a `Confirmed` booking immediately; dates are reserved for 24 hours while payment is verified. Receipt modal opens with a confirmation chime and Save as PNG.
- Booking lookup (`find-booking.php`): booking reference + email opens the receipt only when both match. Contact form (`contact.php`) emails the owner via the same offline-first mailer. Email required on bookings; privacy-preserving receipt access.
- SEO basics: meta description/OG tags, `robots.txt`, dynamic `sitemap.php`.

**Admin dashboard (Coastal Editorial theme, all pages):**
- Login with lockout, pending/deactivated messaging, onboarding briefing + optional chime; Admin curtain login from the guest nav.
- Role-based accounts: **owner / admin / staff**; new accounts require first/last name, unique email, PH mobile (`+63 9XX XXX XXXX`), profile photo and password ≥8 chars with upper + lower + number + symbol. New accounts start **Pending** and must be approved by the owner; the last active owner is protected.
- Dashboard: masthead, glance items with date ranges, KPIs, room timeline, revenue chart, occupancy, top rooms and recent activity.
- Booking desk: filters/search, view/edit, record/verify payments, check-in/out/complete, cancel/refund, receipts, two-step password-guarded destructive actions, audit ledger in `booking_events`.
- Rooms register: custom room photos (cover + gallery with area tags), add/edit/approve/deactivate/delete, view-only Today/Tomorrow/Active-stays modals.
- Reports hub: Booking Register, Revenue and Occupancy with date ranges, CSV/PDF exports and linked KPI cards.
- Six-tab Settings (`profile | homestay | booking | alerts | preferences | system`): owner-only homestay/booking/alerts/system-task controls, per-account profile and preferences, read-only system health, cron token generator and scheduled-task card.
- Alerts: new booking, sign-in, arrival-day reminder, check-in time notifications (guest + admin), with placeholder-address filtering for admin recipients.
- Mobile: compact sticky admin header on phones, slide-in ocean drawer, bottom-sheet filter/notification panels, scroll memory and no frozen columns ≤991.98 px.

**Payments and money rules:**
- `total = nights × room price`; non-refundable reservation fee deducted (defaults ₱1,000). Advance pays the fee; Full pays the total.
- `bookings.amount_paid` is written only through `config/money.php` (`money_record_payment` / `money_event`). Verification records the reservation fee; later payments are recorded from the Booking desk.
- Cancellation refund = `max(0, amount_paid − fee stored on the booking)`; overpaid balances are refundable.
- Overlap guard runs inside a transaction with `SELECT … FOR UPDATE` on the room row using the quoted list `('Confirmed','CheckedIn')`; only `Declined` releases dates.
- Guest lifecycle emails: acknowledgement on booking (pending vs verified receipt wording), recorded payment follow-ups, both cancellation types, check-in, check-out, plus check-in time alerts.

**Check-in time notifications (v0.24.20):**
- Guest email + admin alert **10 minutes before** `check_in_time` and again **at check-in time**.
- Idempotent state columns on `bookings`: `checkin_notify_pre_at`, `checkin_notify_due_at` (stamped only when mail transport accepts at least one message). A late task skips the T-10 mail and sends only the check-in-time alert.
- In-app app-style notification bubbles (`assets/js/checkin-notify.js`) on admin pages (confirmed bookings today) and on the guest's receipt page for same-day check-ins, with chime, keyboard/close button and per-session de-duplication. These are in-app/email alerts, not a Facebook Messenger integration.
- Token-guarded JSON endpoint **`checkin-cron.php`** (`?token=<cron_token>` or header `X-EAV-Token`; `&dry=1` for a safe test) runs stale-hold expiry, arrival reminders and the check-in notifications, then returns `{ok, version, ran_at, dry_run, expired, reminders, notifications:{pre,due,admin,ready}, feed}`. `feed` is designed for a future companion app.

## 3. Tech Stack

- Backend: PHP 8.1+ native (verified 8.2.12), mysqli prepared statements, session auth.
- Database: MariaDB 10.4 / MySQL; schema in `database.sql`, idempotent local/mirror setup in `install.php` (never upload `install.php`).
- Frontend: HTML5, CSS3, vanilla JS; Bootstrap 5.3 vendored in `assets/vendor/` — **zero CDN, zero webfonts, no npm/composer build step**; runs offline.
- Mail: PHP `mail()` with host-aligned From address (`mail_from_address()`), RFC 2047 subjects, freemail Reply-To guard; guest mail stays silent on localhost/127.0.0.1/::1.
- Uploads: single pipeline `config/image.php` (`image_store`), 50 MB max, GD downscale when available; proofs under `uploads/proofs/` (not executable), room photos under `assets/images/rooms/`, avatars under `assets/images/profiles/`.
- PDF exports: self-contained PHP generator (`config/pdf.php`), no external library.
- Local server: XAMPP (Apache + MySQL). Live: Alwaysdata (`eavshomestay.alwaysdata.net`, web root `/home/eavshomestay/www`).

## 4. Project Structure

```
index.php, rooms.php, room-details.php, booking.php, booking-success.php,
terms.php, contact.php, find-booking.php, check-availability.php,
checkin-cron.php, sitemap.php, robots.txt, .htaccess
admin/            login, logout, auth, layout, dashboard, bookings, rooms, users,
                  settings, reports + report-bookings/revenue/occupancy, report_common
config/           db.php, helpers.php, money.php, image.php, pdf.php, session.php,
                  room-save.php, booking-save.php
includes/         header.php, footer.php, terms-content.php, booking-receipt.php
assets/           css/, js/ (main, motion, gallery, offers, receipt, admin,
                  booking-desk, room-editor, uploads, chime, checkin-notify, …),
                  images/ (logo, room1, room2, outside, rooms/, profiles/),
                  vendor/bootstrap
uploads/proofs/   guest payment proofs (never executed; see uploads/.htaccess)
database.sql      full schema + seed
install.php       local first-run helper (never upload)
script/           demo inject/remove tools (never upload)
tools/            verify.ps1, build-deploy.ps1, tests and local seeders (never upload)
docs/             QA report, ERP analysis, Gantt chart, activity diagrams,
                  deploy checklist, acceptance smoke sheet, room media plan
deploy/           generated upload package (git-ignored)
Images of the Place/ (originals) · _backup_original_*
README.md, CHANGELOG.md, session.md, AGENTS.md
```

## 5. Run Locally (Fresh Install)

Required: **XAMPP for Windows with PHP 8.2** — https://www.apachefriends.org/

1. Open XAMPP Control Panel → Start **Apache** and **MySQL**.
2. Copy the project folder to `C:\xampp\htdocs\EAVS Homestay Website Development\`.
3. Create the database either way:
   - Option A (recommended): visit `http://localhost/EAVS%20Homestay%20Website%20Development/install.php` (creates DB, tables, upgrades and seeds).
   - Option B: phpMyAdmin → Import `database.sql`.
4. If the DB already existed before v0.24.20, add the new columns:
   ```sql
   ALTER TABLE bookings ADD COLUMN IF NOT EXISTS checkin_notify_pre_at DATETIME NULL DEFAULT NULL;
   ALTER TABLE bookings ADD COLUMN IF NOT EXISTS checkin_notify_due_at DATETIME NULL DEFAULT NULL;
   ```
5. Sign in at `admin/login.php` — seeded demo owner `admin` / `123` (change immediately outside local demos).
6. Guest site: `index.php`. DB defaults: host `localhost`, user `root`, empty password, database `eavs_homestay`.

## 6. Verification & Tests

Run after every change block:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File tools\verify.ps1
```

It checks source ↔ XAMPP mirror parity, lints every PHP file, scans rendered admin pages for leaked tags/PHP errors, checks guest/admin routes and cron token rejection, runs a self-cleaning booking POST smoke test, and fails on new Apache error-log entries from the app.

Focused suites (run from the project root with XAMPP MySQL started):

```powershell
C:\xampp\php\php.exe -d disable_functions=mail tools\test-booking-mail.php
C:\xampp\php\php.exe -d disable_functions=mail tools\test-checkin-notify.php
node tools\test-motion.js
node tools\test-receipt.js
node tools\test-booking-editor.js
node tools\test-booking-media.js
node tools\test-offers.js
node tools\test-upload-lifecycle.js
python tools\test-booking-desk.py
python tools\test-users.py
python tools\test-room-http.py
```

`test-checkin-notify.php` covers placeholder filtering, T-10/due windows, late-run skip, guest toggle, transport-failure retry, idempotency, feed shape and dry-run safety using temporary tables and a fake `mail()` transport.

## 7. Deployment (Alwaysdata)

1. **Back up** the live DB (phpMyAdmin export) and note the live `config/db.php` credentials.
2. **Migrate the live DB first** (additive, old code ignores new columns):
   ```sql
   ALTER TABLE bookings ADD COLUMN IF NOT EXISTS checkin_notify_pre_at DATETIME NULL DEFAULT NULL;
   ALTER TABLE bookings ADD COLUMN IF NOT EXISTS checkin_notify_due_at DATETIME NULL DEFAULT NULL;
   ```
3. **Build the package**: `powershell -NoProfile -ExecutionPolicy Bypass -File tools\build-deploy.ps1` → `deploy/eavs-homestay/` (runtime files only; excludes `install.php`, `tools/`, `docs/`, `script/`, `database.sql`, originals, `.git`, deploy folder). It ships the local `config/db.php`, so **never overwrite the live `config/db.php`** — exclude it when uploading (SSH/tar) or keep the live file untouched if using a file manager.
4. **Upload** the package over `/home/eavshomestay/www`, excluding `config/db.php`, verify file parity (MD5/SHA-256) and run remote `php -l` on changed PHP files. Keep a rollback archive of the previous files outside the web root.
5. **Smoke test** guest pages, booking submit, admin login, Settings → System health, and the cron endpoint with `&dry=1`.
6. **Scheduled task**: in Admin → Settings → System health (owner), click **Generate token**, copy the endpoint URL, and add an Alwaysdata scheduled task (every 5 minutes is ideal):
   ```cron
   */5 * * * * curl -fsS "https://eavshomestay.alwaysdata.net/checkin-cron.php?token=YOUR_TOKEN" >/dev/null 2>&1
   ```
   The same endpoint is callable from any external cron/app using the token query parameter or `X-EAV-Token` header. `&dry=1` runs the feed/readiness check without mail or writes.

Full click-by-click runbook and rollback: `docs/deploy-checklist.md`.  
Manual acceptance sheet: `docs/acceptance-smoke-sheet.md`.  
Sync rule: source of truth is this folder; mirror every change to `C:\xampp\htdocs\EAVS Homestay Website Development\` (exact relative paths). Bump `?v=` in `includes/header.php`, `includes/footer.php`, `admin/login.php`, `admin/layout.php` after CSS/JS edits. See `CHANGELOG.md`, `session.md`, `AGENTS.md`.
