# Acceptance smoke sheet — v0.24.20

Condensed manual checklist for the owner/instructor demo (test on desktop + one phone, then once with Wi-Fi/data off). Tick each item only after seeing the result. Stop and report any FAIL with a screenshot.

## Guest site
1. **Landing loads offline** — open `index.php` with network off: hero, gallery lightbox (click a photo, arrow keys/Esc), room galleries by area, KPIs and contact section all render; no console errors.
2. **Rooms & details** — `rooms.php` filter chips (All / Groups / Free scooter) + sort + live count work; `room-details.php?id=1` shows the 5 tour sections (empty areas show "photos are coming soon") and cover is a real room photo.
3. **Booking happy path** — `booking.php`: pick dates from today, guests ≤ room capacity (try 11 → blocked), complete details, Advance/Full toggle, pay method GCash/Bank, upload proof (try removing proof with X then re-attach), agree to terms, submit.
4. **Receipt & lookup** — receipt modal opens with chime and Save as PNG works; `find-booking.php` with the booking reference + wrong email fails generically, correct email opens the receipt; another browser cannot open the receipt URL directly.
5. **Email content** — acknowledgement wording reflects pending verification (not "paid"); after admin verifies fee, guest receives a payment follow-up; check spam too. On localhost no guest email is sent (expected).
6. **Contact form** — `contact.php` empty/short message shows validation; valid submit on the live host arrives at the owner email; honeypot/duplicate rapid submit blocked.

## Admin
7. **Login & roles** — owner `admin` (local demo `123`; live password changed by owner) signs in; Pending account login is refused with "waiting for owner approval"; deactivated account refused; password eye toggle works in login, curtain, profile, Create account and refund guard.
8. **Dashboard & shell** — Coastal Editorial shell, KPIs/count-up, Today at a glance, timeline, Revenue/Occupancy date ranges swap reversed dates; on a phone the sticky compact header has burger · title/date · bell · avatar and the ocean drawer slides in.
9. **Booking desk** — create a walk-in booking; verify reservation fee (Record payment), then record a balance payment; receipt/view/cancel-guard require your own password; cancel with refund > 0 asks for password; audit history shows entries.
10. **Rooms register** — add a pending room with cover + gallery area tags, approve it (password-guarded), verify it appears on guest Rooms; edit/remove a photo; delete guarded and removes its files only under `assets/images/rooms/`.
11. **Users** — create Staff/Admin with first/last name, unique email, PH mobile `+63 9XX XXX XXXX`, photo, strong password (test weak password rejected + meter); approve from Pending; deactivate/activate; last-owner protections hold; delete removes photo.
12. **Reports** — Booking Register/Revenue/Occupancy open, KPI cards filter the register, CSV and PDF export download with matching data, "← Back to reports" works.
13. **Settings** — six tabs; non-owner sees only profile/preferences/system read-only; owner saves homestay/booking/alerts; guest pages reflect fee/hold/check-in/check-out/contact changes; Alerts switches include "Guest check-in time alerts".
14. **Check-in notifications (email)** — create a confirmed booking for **today**, set check-in time to ~10 minutes from now (Settings → Booking), generate the cron token (Settings → System health), run the test link (`&dry=1`) then the real endpoint URL once inside the window: guest + real admin receive "Check-in in 10 minutes"; run again → no duplicate; run at/after check-in time → "It's check-in time" once; late run skips pre and sends due only. Seeded placeholder `email@gmail.com` never receives mail.
15. **Check-in notifications (in-app)** — as admin on the same day, a bubble appears top-right at T-10 and again at T with chime (bell + booking desk link); as the guest on `booking-success.php?id=…` for a same-day check-in, the bubble appears once per session and can be dismissed; reduced-motion disables slide, not the alert.
16. **Phone checks** — portrait + landscape: menu closes on link/Escape/outside tap, booking form single-column with sticky summary collapsed, no horizontal page pan on admin Rooms/Users lists (tables scroll internally), filter/notification panels open as bottom sheets, CTA pairs equal width on guest pages.
17. **After reset / cleanup** — cancel or delete test bookings, remove test users/proofs/room, re-run `tools/verify.ps1` (local) and confirm no new Apache errors.
