# session.md — AI Agent Handoff (read every new session)

> Token-saving file. Read this + README.md + AGENTS.md first. Do not re-scan images unless design changes.

## Status (v0.16.1 current, handoff 2026-12-02)
- **v0.16.1 Round 3 image delivery:** guest heroes are preloaded via `$preloadImage` in `includes/header.php` + `fetchpriority="high"` (home 528041068; rooms/room-details/booking/terms 526532030). Below-fold gallery/room/admin images use `loading="lazy" decoding="async"`; the room-details cover carries real `width`/`height` so it no longer shifts text. No CSS/JS asset edits, so `?v=` unchanged. Heroes are still full-size originals (614 KB / 796 KB) — resized/WebP derivatives need owner approval.
- **v0.16.0 Round 1 security (deploy prep):** root `.htaccess` blocks `tools/`, SQL/MD/log/ini/ps1/zip files, old originals and dotfiles, disables directory listing and sends security headers. `install.php` is local-only. `config/session.php` is now the only session starter: `EAVSSESSID`, HttpOnly, SameSite=Lax, Secure under HTTPS, strict mode, cookies only; ID regenerated on login; logout deletes the cookie; admin HTML is `no-store`. 5 bad logins = 30-second lock. DB errors are logged; visitors get a generic message. **`admin/123` is kept on purpose for the demo.**
- **v0.15.3:** register sorts newest creation first (`created_at DESC, id DESC`). On owner request the booking register was emptied for end-to-end flow testing (12 bookings + 25 events removed; backup `tools/backup-bookings-20261122.sql`; AUTO_INCREMENT reset so the next booking is Client-001). Rooms (4), galleries (23) and users (1) untouched; proof files remain on disk.
- **v0.15.1 fix:** the guard password step now works (`admin.js` binds `#guardPassForm` via a delegated listener — it used to bind before the markup existed, so correct passwords did nothing).
- **v0.15.2 Booking register:** columns are Client Number (`Client-032`) · Guest (name / payment | method / phone) · Room · Dates+Duration · Pay · Total (+balance) · Proof · Status · Actions, all left aligned. One scroll pane: sticky header + frozen Client/Guest columns (solid rows), `⋯` menu removed, Check-in/Check-out/Complete/Cancel visible as icons with instant 120ms tooltips. Check-in/out/complete are now POST `booking_action` forms behind the 1-step confirm (GET handler removed). KPI numbers are upright (no italic) on every page. Assets `?v=20261122c` (CSS d); table cells are nowrap — zooming scrolls instead of squeezing.
- **Rooms are content-managed (v0.15).** `rooms.bed_type / amenities / perk_note` + `room_images` (max 8, cascade). Admin Add/Edit are centered modals; edit auto-opens from `?edit=id` and supports tick-to-remove gallery photos. Guest pages (`rooms.php`, `room-details.php`, `booking.php`, `index.php`, terms) read the DB — **never add per-room-id hardcoding again**.
- **Risky-action guard:** `form[data-guard="2"]` → confirm modal → own admin password (`admin_password_ok()`, server re-checks). 2-step: delete room, approve room, delete user, refund > 0. 1-step: hide room, activate/deactivate user, check-in/out/complete. All state changes are POST; wrong password = red toast + no change.
- **Rooms rows:** See details (modal), View guest page (external icon), Edit, Approve/Hide, Delete. Delete only removes files under `assets/images/rooms/`; blocked while Confirmed/CheckedIn bookings exist.
- **Uploads:** 50MB per image via `config/image.php` (GD downscale when loaded). php.ini on this machine: `upload_max_filesize=50M`, `post_max_size=256M`, `extension=gd` enabled (backup `php.ini.bak-eavs`). A fresh XAMPP needs the same settings.
- **Front end pass done (v0.14):** post-login skeleton mirrors the real shell 1:1 (measured geometry), all admin KPI strips use `.kpi-card`, analytics cards own labeled segmented filters, modals open in ~18ms with `eavModalIn`, row dropdowns (z1200) and notif/filter panels (z650) verified topmost, Reports KPI spacing fixed. `admin.css`/`admin.js?v=20261122`.
- **Money is a ledger.** `booking_events` is the source of truth; `amount_paid` = sum of its events. Kinds: created/payment/refund/status/note/expired. Every action is visible in Booking → View → History.
- **Guest booking records no money.** Submit creates `Confirmed` + `Unpaid` + `hold_expires_at = NOW()+24h`. Digital methods attach proof at booking; cash is paid at the desk. Unverified holds are released lazily by `money_expire_stale_holds()` → `Declined` / `cancel_reason='expired'`.
- **Staff verify money** with ✓ Record/verify payment (`money_record_payment`): transaction + `FOR UPDATE`, caps at balance, sets `payment_verified_at`, clears the hold, writes a ledger row. Cash proof is uploaded by staff.
- **Cancel/refund:** guest refund = `max(0, paid − ₱1,000)`; homestay refund = all paid. Required note, digital reference, owner-only when refund > 0. Dates release immediately.
- **Walk-in** requires proof and verifies the payment in the same request.
- **Reports** in the admin sidebar: hub + Booking Register / Revenue / Occupancy, each with CSV and PDF (hand-written `config/pdf.php`; peso is `PHP` in PDFs).
- ⚠️ **Never regress the overlap guard.** Use `blocking_status_sql()` → `('Confirmed','CheckedIn')`. A single quoted string matches nothing. Check-then-insert stays inside `begin_transaction` + `SELECT … FOR UPDATE`.
- ⚠️ Proof rules: guest digital = proof required at booking; guest cash = staff proof when paid; walk-in = proof required for every method. `amount_paid` is never typed directly.
- **Demo data:** 8 `DEMO-` bookings (#30–37) cover unpaid hold, verified partial, fully paid, checked-in walk-in, guest refund, homestay refund, expired hold, last-month revenue. Reset: `php tools/seed-demo.php --reset`, reseed: `php tools/seed-demo.php`. Demo proof: `uploads/proofs/demo-proof.jpg`.
- **Do not delete owner rows** (#6–8 and any non-`DEMO-` row) without explicit confirmation. Agent test rows (`verify-bot`, `verify-walkin`, `verify-flow`) are safe to remove.
- **Verified:** `verify.ps1` ALL GREEN (28-file parity incl. `.htaccess`, guest pages + `config/session.php`, 10 pages leak-scanned, 11 routes, guest POST + overlap + terms + walk-in POST). v0.16.1 also HTTP-checked preload/lazy hints on the five guest pages. E2E create/approve/update/delete and all guards tested, test rows removed.
- **Deploy prep:** Round 1 done; Round 2 = deploy zip + SQL dump + change-password screen + honest upload-limit copy + host dry run. Demo target is Monday. Owner still has to test the v0.14 front-end round + v0.15 rooms. Git still uncommitted/unpushed (offer a backup checkpoint, never commit unprompted).
- **Still open:** `uploads/proofs/*` is reachable by direct URL if the random filename is known (Round 2: authenticated viewer or storage outside the web root).

## Stack / Env
- XAMPP: PHP 8.2.12 (`C:\xampp\php\php.exe`), MariaDB 10.4.32 (`C:\xampp\mysql\bin\mysql.exe`), Apache+MySQL running.
- DB: `localhost/root/''/eavs_homestay`. Fresh install: `database.sql` or `install.php`. Admin `admin/123` (owner).
- Frontend: local vendor only. No composer/npm. System fonts (Georgia + Segoe UI).
- Lint: `& "C:\xampp\php\php.exe" -l <file>`. Serve: `http://localhost/EAVS%20Homestay%20Website%20Development/...`
- Gate: `powershell -NoProfile -ExecutionPolicy Bypass -File tools/verify.ps1` → must print ALL GREEN.

## Conventions
- Inventory blocks on Confirmed/CheckedIn only (`config/helpers.php:is_room_available()`).
- Payment: type Advance/Full; method Cash/GCash/Maya/Bank; `payment_status` Unpaid/Part Paid/Fully Paid.
- Admin guard: `admin/auth.php` (`require_owner()` for Users + refunds). State changes use POST forms with `data-guard="1|2"` (2 = confirm + own password) and centered modals.
- Sessions: every entry point requires `config/session.php`; **never call raw `session_start()`** or the hardened cookie flags are bypassed. Cookie name is `EAVSSESSID` (old `PHPSESSID` sessions are simply logged out once).
- Exposure: keep the root `.htaccess` (blocks tools, SQL/MD, dotfiles, old originals); `install.php` only runs from localhost; never upload `tools/` or `*.sql` backups.
- Login lockout is session-scoped (5 fails → 30s). It is a speed bump, not a substitute for changing `admin/123` before the public demo.
- Rooms: `status` pending/active; guests see active-only. Cover required. Bed/amenities/perk come from the room row; gallery from `room_images` (max 8). Never hardcode room content by id.
- Images: keep the hero preload (`$preloadImage` before `includes/header.php`) + `fetchpriority="high"` on `.telly-hero img.bg`; below-fold images stay `loading="lazy" decoding="async"`. Reserve space with CSS height/aspect-ratio or `width`/`height`; never lazy-load the hero.
- Uploads: 50MB images through `config/image.php` (`image_store`, `image_delete`). Delete only agent/app uploads under `assets/images/rooms/` or `uploads/proofs/`.
- Prices: per-room `price_per_night` (seeds ₱3,000/night). The scooter perk is Room 1's `perk_note`, not a code branch. Check-in 2:00 PM / out 11:00 AM.
- No email column. Terms required; content in `includes/terms-content.php`, modal inside `booking.php`, server gate on hidden `agree_terms`.
- Sync every source edit to `C:\xampp\htdocs\EAVS Homestay Website Development\` with the exact relative path; never dump into `assets/` root. Bump `?v=` after CSS/JS edits.
- Do NOT edit `Images of the Place/` originals. Web images: `assets/images/room1|room2|outside|rooms/`, logo `assets/images/logo.jpg`.
- No file deletions without explicit owner confirmation.
