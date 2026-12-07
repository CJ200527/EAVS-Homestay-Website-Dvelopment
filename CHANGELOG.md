# Changelog — EAV's Homestay

## [v0.24.17] — Record payment before check-in and guest lifecycle emails (2026-12-08, deployed)
- Record a payment is unlocked as soon as the reservation fee is verified, regardless of stay status (Confirmed included), so a guest can settle the full balance before arrival; Declined bookings still refuse all money. Verify remains a one-time, stored-fee-only action, and Record still requires fresh proof, a balance cap and the stale-payment check. The chooser copy now reads “any time after the reservation fee is verified”, and the confirmation note says the guest is emailed.
- New plain-text guest emails, all through the shared localhost-silent sender: every recorded payment (Payment received … with running total and balance, switching to Fully paid on the last one), guest cancellation and homestay cancellation (separate subjects, refund-pending wording, non-refundable fee when nothing is due, reason included), check-in (remaining balance and front-desk note) and check-out (settled or outstanding balance). Booking acknowledgement and verification receipt are unchanged.
- Handlers report delivery in the toast (“email sent” / “could not be sent”), and cancellation reuses the pre-cancel snapshot so the email shows the payments actually received before the refund.
- Verification: verify.ps1 ALL GREEN (9 booking POST checks), booking-mail 159/159 with the fake transport (new composer, localhost-silence, Declined-guard, transport and pre-check-in record cases), booking-desk HTTP 12/12 (Record enabled and required-fresh-proof before check-in, Pay Partial→Paid). APP_VERSION 0.24.17, cache 20261208b, source/XAMPP synchronized.
- Live: 0.24.16 → 0.24.17 deployed to alwaysdata over SSH; `config/db.php` untouched (excluded from the upload), remote lint clean, all three changed files SHA-256 matched, guest routes 200, admin routes redirect to login as expected. Rollback archive `~/eavs-www-backup-20261208-pre-v02417.tar.gz`. Eight real sample emails (acknowledgement, verification receipt, partial and full payment, guest and homestay cancellation, check-in, check-out) were submitted to kuji27v@gmail.com from the server and all returned success; inbox delivery still needs the owner's confirmation.

## [v0.24.16] — Pay-column truth, finished-stay locks and editable user accounts (2026-12-08, local only)
- Booking register Pay column now reads the live ledger: “Paid” when Fully Paid, “Partial” while Part Paid, otherwise “Reservation fee”/“Full payment” by booking method. A partial deposit after check-in reads Partial until the balance is settled, then Paid; verified bookings no longer keep saying “Reservation fee”.
- Cancel & refund is offered only while a stay is Confirmed or CheckedIn; CheckedOut/Completed/Declined rows lose both the action and the modal, and `money_cancel_booking()` re-checks under the `FOR UPDATE` lock so a forced POST cannot refund a finished stay.
- Users gained See details (read-only account card: photo, identity, role/status, email, PH mobile, created, last sign-in) and Edit user, mirroring Settings → My profile: shared photo picker with replace/remove, person fields, role select locked to Staff/Admin, and an optional password reset confirmed by the signed-in admin’s own password. Unique username/email, PH mobile formatting, password policy, owner-row protection and the self-edit redirect to Settings are enforced server-side; a failed save keeps the entered values by reopening the modal with an inline reason, never a layout-shifting alert.
- `uploads.js` scopes the avatar preview to any `data-profile-photo` row, so the Users editor reuses the Settings picker and never renders a duplicate saved-photo tile.
- Verification: full verify.ps1 ALL GREEN (9 booking POST checks); booking-desk HTTP 12/12 groups (Pay Partial→Paid, finished-stay cancels hidden and server-refused with unchanged money); users HTTP 8/8 groups (view/edit, password reset, duplicate refusal, photo removal, fixture cleanup); 12/12 upload lifecycle tests. Native browser at the available ~632px viewport confirmed the Users register, read-only See details and Edit user modal (photo picker, person grid, password section with reveal eyes) with no application console errors. Desktop/phone widths and real inbox remain unverified. Version 0.24.16, cache 20261208b.

## [v0.24.15] — One-time verification, proof-bearing refunds and a working Settings photo picker (2026-12-08, local only)
- Verify is now a one-time reservation-fee check. The original booking proof is view-only (no file input, server rejects any replacement) and the amount is locked to the booking's stored reservation fee, normally ₱1,000. Once money or a verification exists the chooser disables Verify with the reason, so staff can no longer verify a second fee; walk-ins (fee recorded at creation) start locked. Record stays locked until the booking is checked in and verified, then requires a fresh proof that never overwrites the original booking proof.
- Both payment forms warn before saving that the amount, method, proof and note become permanent history. Failed submissions keep the entered text; uploads are cleaned when the save is rejected.
- Cancel/refund now offers GCash or Bank transfer only and drops the refund reference entirely. A Reason note (1–200 characters) is required, with the refund proof below it, centered, enlargeable and required only when money is actually refunded. Positive refunds remain owner-only and password-guarded, keep the stale `expected_paid` check, and attach the proof to the refund ledger event. A zero-refund cancellation needs no method, proof or password.
- Settings → My profile photo picker restored: the saved avatar is shown once, text no longer collapses to one word per line, and the generic preview panel sits outside the nowrap avatar row while keeping enlarge/remove/reselect. Normal upload fields are unchanged.
- Verification: full verify.ps1 ALL GREEN (parity, lint, leak scan, routes, nine booking POST checks including repeat-verify rejection and admin walk-in email). 128 payment/mail checks passed, the 3 booking-change checks passed, 11 upload-lifecycle tests passed and the booking-desk HTTP test now builds its own guest fixture, proves the endpoint rejects a ₱2,000 fee, a replacement proof and a CSRF-less cancellation without moving money, then verifies ₱1,000, checks in, and confirms Record requires a fresh proof (`9` groups PASS; fixture and proof removed in `finally`). APP_VERSION0.24.15/cache20261208a, source/XAMPP synchronized. Live remains0.24.10. Native browser at the available ~632px viewport confirmed the Settings picker reads normally with one centered saved avatar, and the refund modal shows reason → centered enlargeable proof → required password with the ₱3,000 hint, then closed with no backdrop, scroll lock, overflow or console errors. Desktop/phone widths remain unverified. No deployment, commit or push.

## [v0.24.14] — Clearer payments and action-card confirmations (2026-12-08, local only)
- Edit/Extend highlight genuinely editable controls in pale ocean; locked controls remain gray. Existing status, capacity, date and extension restrictions are unchanged.
- Verify shows centered saved proof first, then method, peso-formatted amount, reference and a larger note box. Record starts with method and amount, followed by a required new proof with centered preview, reference and note. Both actions now accept only GCash/Bank transfer in the UI and server; existing legacy records and refund methods remain unchanged.
- Amounts format on blur/Tab/Enter (1234.5 becomes 1,234.50); Enter never submits. Strict server parsing rejects malformed values. Payment notes support 2,000 characters; failed forms preserve text and explain reattaching uploads. Ledger locks, balance caps, stale-payment protection and original reservation fees remain intact.
- Booking, Rooms and Users share cream/ocean action-card confirmations and password prompts. Cancellation/refund uses reason cards and a final review step; cancellation returns to the filled form. Refund precheck now uses the booking's stored reservation fee, matching the actual refund calculation.
- Verification:128 isolated booking-change checks,65 payment/mail assertions,21 Node tests, six desk HTTP groups and full verify.ps1 passed. Four additional HTTP cases rejected Cash/Maya, malformed amounts and missing fresh Record proof. Native browser522×616 checked Verify/Record layouts, Tab/Enter/rejection, long notes, centered preview, confirmation-cancel preservation, Edit/Extend highlights, cancellation review, Rooms password stage and Users confirmation. QA Record saved1234.50 exactly with a517-character ledger note; original fee remained1000. Exact QA booking88/room19/events and uploaded copy removed; all other bookings/rooms/events matched pre-test hashes.
- No stuck backdrop, scroll lock or page overflow. One Chromium aria-hidden focus warning occurred while dismissing the shared Users modal; no JavaScript errors observed. Desktop/narrow-phone/landscape and real inbox testing remain pending. APP_VERSION0.24.14/cache20261207p, source/XAMPP synchronized; live remains0.24.10. No deployment, commit or push.

## [v0.24.13] — Edit/Extend and payment choices (2026-12-07, local only)
- Edit remains available through an Edit/Extend/Close chooser. Before check-in, edit room, dates, guest details and booking method; after check-in/checkout/completion, only name, phone, email and guest count. Every save uses the existing confirmation guard. Cancelled records remain cancelled; cancelled/finished stays cannot extend.
- Extend locks everything except a later check-out, adds exactly PHP3,000 per extra night to the existing total/balance, and never adds another reservation fee or changes verified payments. Live cost preview, room capacity, transactional availability checks, stale-form protection and readable history accompany the save.
- Verify/Record chooser: before check-in only Verify is enabled; after check-in both are available. Server rechecks the choice under lock, preserves duplicate-payment protection, and identifies the action in history. Edit/payment forms carry session CSRF protection. Booking methods remain GCash/Bank, with existing legacy methods retainable.
- APP_VERSION0.24.13, cache20261207o; source/XAMPP synchronized. Verification:128 isolated booking-change checks,45 payment/mail assertions,21 Node tests, five desk HTTP groups and full verify.ps1 ALL GREEN; missing/invalid edit/payment CSRF returned403. Native browser exercised extension preview/save/confirmation-cancel, pre/post-check-in field locks, guest-capacity rejection, guest-details save, Verify before arrival and Record after check-in. One extra night changed3000→6000; fee stayed1000; verified1000 plus recorded500 yielded paid1500. No stuck modal/backdrop, page overflow or console errors at the available430–522px widths. Exact QA booking83/room18/events removed; other records unchanged. Desktop/orientation and true concurrent-load tests remain unverified. Live remains0.24.10; no deployment, commit or push.

## [v0.24.12] — Booking forms and in-admin receipt (2026-12-07, local only)
- Reordered Add/Edit fields: Room + Guests, Check-in + Check-out, Guest name + Contact number, full-width Email; narrow screens retain the shared stacked form layout. Edit room is locked and contact details are read-only. Owner deferred edit eligibility/extension rules: existing save contract and edit availability remain unchanged, with no confirmation lock.
- See details now renders the same shared ocean/cream folio as the guest receipt, with scrollable history and in-page proof viewing. Removed separate receipt shortcuts and Open receipt; admin footer has Save as PNG and Close only. Shared JSON-based 900×980 export excludes history. Replaced cancel/refund undo arrow with a calendar-X icon.
- Extracted receipt markup/styles/export for guest/admin parity, preserving guest privacy, payment calculations and chime. Scoped review identified a heading-color collision; reproduced in-browser and fixed with receipt-specific CSS. APP_VERSION 0.24.12; cache key 20261207n.
- Verification: 20 Node tests, five booking-desk HTTP groups and full verify.ps1 passed. Native browser at430×558 exercised Add/Edit open/close, locked/read-only fields, receipt/history scrolling, payment proof overlay, Save as PNG and Close. Actual canvas checked at900×980 with correct amounts/images and no history; console clean. Owner booking24 was viewed only. Desktop and phone portrait/landscape acceptance remain pending; no deployment, commit or push. Existing PNG long-value truncation remains unchanged.

## [v0.24.11] — Offers-only icon motion (2026-12-07, local only)
- Removed duplicate scooter photo badges from Home room cards and Rooms; actual amenity/perk copy and scooter filtering remain. Scooter rides now bind only inside What We Offer, preserving its compact slow ride; room-detail and Rooms perk icons stay static.
- Added Offers-only hover effects: snowflake spin/pop, white glowing TV screen, droplet bounce, opposing cutlery clash and fan spin. New effects require a fine hover pointer and no reduced-motion preference, with no idle loops; shared dining SVG keeps its original idle geometry.
- Hid the slideshow status visually while retaining the polite screen-reader live region and all playback controls. APP_VERSION 0.24.11; shared cache key 20261207m.
- Verification: scooter scope regression failed before the change and passed afterward; all 19 Node tests, 15 PHP icon checks and full verify.ps1 gate passed. Local rendered DOM at 430×558 confirmed no horizontal overflow, no scooter photo badges, Offers-only ride bindings, five idle icons and clipped status text. Pointer/screenshot checks were blocked by the unavailable Qoder native viewport; external Chrome/Playwright could not start because Chrome is absent. Actual hover visuals, mobile portrait/landscape and touch/reduced-motion UI remain unverified, not claimed passed. Owner checklist 30–32 added. No deployment, commit or push.

## [v0.24.10] — Compact banners and slower inline scooter rides (2026-12-07, deployed)
- Owner requested removing the lower lane: restored original badge/banner padding and kept the scooter on its text line, painting in front of the stationary words. Shared behavior covers Home, Rooms and room details.
- Replaced the fast eased run with steady linear travel lasting4–9 seconds depending on width, followed by a brief fade/reset. Touch, linked-badge focus, finite runs and reduced-motion cancellation remain intact; scroll reveals/Offers transitions unchanged.
- Updated regressions failed against the old behavior, then passed: all18 Node tests and full verify.ps1 gate green; scoped review found no substantive issues. Browser at430px exercised Home/Rooms/details hover: original padding restored, 4-second badge/Home/details rides and approximately4.04-second Rooms perk ride, no horizontal overflow. Rooms perk/details measured zero vertical movement relative to the banner and a12px right endpoint; screenshots confirmed compact text-line paint. Physical touch, desktop/narrow-phone and reduced-motion UI remain owner-pending (automated touch/resize/reduced-motion tests pass).
- APP_VERSION0.24.10, asset key20261207l; deployed after explicit owner deployment/commit/push approval. Seven runtime files passed remote lint/SHA-256 checks, eight live HTTP page/asset checks passed and served CSS/JS hashes match source. Live browser confirmed compact padding and4.04sec linear horizontal travel without overflow; only the known hidden-curtain image404 appeared. Live database configuration checksum unchanged; no database writes or media replacement. Private rollback: /home/eavshomestay/eavs-v02410.wGIYHy/previous-v0249.tar.gz. Git checkpoint covers v0.24.9–v0.24.10 on feature/room-media-editor, not main. Owner checklist29 added; checklist28 updated to supersede the lower lane.

## [v0.24.9] — Scroll reveals and full-width scooter rides (2026-12-07, deployed)
- Landing gallery headings/photos and What We Offer now have once-only scroll reveals; offer photo and room-copy changes have finite entrance animations. Removed the eight-second eager reveal: slow scrolling still animates sections when they enter view. Content remains visible if JavaScript/observers/animations are unavailable.
- Scooter icons on landing banners/badges, Rooms badges/perk strips and room details travel right across their container in a reserved lower lane, then reset without shifting or covering the text. Each hover, touch or linked-badge keyboard focus starts one finite measured ride; reduced motion prevents/cancels it. The owner's full-width request supersedes the old seven-pixel leftward wiggle.
- Five new motion regressions reproduced the old failures and now pass; all 17 Node motion/carousel/upload/booking-media tests, 15 icon checks, 40 payment/email checks and the full verify.ps1 gate passed. Independent scoped review approved. Local browser at430px verified gallery reveals after nearly three minutes, landing badge/banner endpoints and Offers pause/manual room transitions. Native live Rooms badge/perk and details-banner hover rides reached12px from the right edge and3px from the bottom; inspected pages had no horizontal overflow. Desktop/narrow-phone, physical touch, reduced-motion/JS-off UI, full lower-section scrolling and current next-photo/lightbox retesting remain unverified.
- Deployed eight runtime files with remote PHP lint/SHA-256 parity and eight live HTTP page/asset checks; served CSS/JS hashes match source. APP_VERSION0.24.9; style/motion key20261207k. Live database configuration checksum unchanged; no database writes or media replacement. Private rollback: /home/eavshomestay/eavs-v0249.PVaYZm/previous-v0248.tar.gz. Live browser loaded the new assets/hooks; only the previously documented hidden-curtain image404 was reported. No new commit/push. Owner checks1–28 remain pending in docs/room-media-plan.md.

## [v0.24.8] — Room media and amenity editor (2026-12-07, deployed)
- Released to Alwaysdata after explicit deployment/commit/push approval: 25 runtime files, remote PHP lint and SHA-256 parity, 11 HTTP page/asset checks. Live database configuration checksum unchanged; no deployment database writes, uploaded media or originals replaced. Private rollback archive: /home/eavshomestay/eavs-v0248.RLcgHU/previous-v0246.tar.gz. Live browser verified pause/manual room/photo controls and matching lightbox; the previously documented hidden-curtain background 404 remains. GitHub checkpoint includes v0.24.6–v0.24.8 on feature/room-media-editor.
- Shared upload controls provide thumbnails, on-page enlargement and per-file removal across guest/admin forms. Late profile-photo resizing cannot restore removed/replaced selections; previews survive browser Back navigation.
- Add/Edit Room now has aligned fields, current front/fallback previews, five gallery-area tabs, saved removal/Undo, area moves and final-state counts: four gallery photos per area, twenty per room; main photos remain separate. Request limits are checked without truncation (local PHP allows twenty new files per save, including main photos).
- Room saves validate/stage/commit atomically and clean old app uploads only after success and when unreferenced. Invalid uploads or database failures preserve saved room data; failed JPEG encoding now returns an upload error instead of a nonexistent saved path. No original property images are deleted.
- Explicit amenity label/icon rows use the shared trusted SVG catalog. Both local rooms were migrated to JSON with exact wording/order/icon semantics retained and original values backed up in tools/room-media-originals-20261207-095452-652ad829.json; no schema or photo-area migration.
- Admin See details and guest details have ordered information/description/amenity/gallery sections. Landing galleries, cards and offers follow active-room data; Essentials sits below galleries. Offers rotate rooms every ten seconds and own photos every three seconds, with per-room position, manual controls, pause states and reduced-motion support. All amenity chips are visible; scooter hover is finite and leftward. Missing media has honest placeholders.
- Verification: full tools/verify.ps1 ALL GREEN, 15 room-media checks, 15 SVG checks, 40 email/payment checks, 23 transactional room-save checks, 16 guest visibility HTTP checks, 18 isolated HTTP form/upload assertions, 8 upload-lifecycle and 3 carousel tests, booking media/BFCache checks and forced JPEG-failure regression. Independent reviews completed; final important finding corrected and re-reviewed. Shared cache key 20261207j, APP_VERSION 0.24.8.
- Browser exercised guest proof preview/enlarge/remove, room-editor selection/counts/removal/Undo/enlargement/Escape, landing autoplay/pause/manual room/photo controls and mobile layouts without page overflow or console warnings/errors. Full desktop/narrow-phone, every account/payment upload click path, zero/one-room rendered layouts and real inbox delivery are not claimed tested. Owner acceptance checks 1–26 remain pending in docs/room-media-plan.md; owner's local booking24 is preserved. Deployment verification is recorded above; automated checks do not replace owner acceptance.

## [v0.24.7] — Theme-consistent amenity icons (2026-12-07)
- Replaced amenity and scooter/perk emoji with local, decorative ocean-outline SVGs across the landing offer cards, room chips, guest room details/booking choices and admin room previews. Rounded strokes follow the existing icon style; cream offer badges and chip alignment preserve the current layout.
- No dependencies, room-data changes or booking/payment behavior changes. Shared asset cache keys bumped to `20261207h`.
- Verified: 15 SVG/safety/alias checks, 40 email/payment regressions and full `verify.ps1` ALL GREEN. Browser inspected landing offer cards/chips at 430px, exercised Rooms filter/sort, and checked details/booking SVG sizing, accessibility attributes and no horizontal overflow. No console warnings/errors on inspected guest pages. Further desktop/narrow-phone and admin-modal visual checks remain pending because the browser surface became hidden; admin auth had expired.
- Owner testing of v0.24.6 remains pending; keep the cumulative email/payment checklist and add desktop/phone checks for the six offer icons, room chips and scooter perks. This icon update is local only; no deployment or commit/push requested.

## [v0.24.6] — Booking acknowledgements and verified payment receipts (2026-12-07)
- Website bookings send an acknowledgement showing the stored reservation fee as awaiting verification and a conditional arrival balance; the fee is explicitly included in the total.
- Successful staff payment recording sends a receipt with the amount received, verified total and actual remaining balance. Desk bookings send one verified receipt. Opening/refreshing a receipt never sends email.
- Admin verification defaults to the reservation fee, shows pending versus verified money, and rejects stale payment submissions under the booking lock. Guest folio and PNG use the same conditional/verified wording.
- Email content uses the committed booking/payment snapshot so later payments cannot rewrite an earlier acknowledgement or receipt. Unverified check-in/check-out/completed states never imply verified money.
- Guarded modal forms hide before confirmation and reopen with their inputs intact on cancellation; this prevents the payment form from covering its confirmation. Shared asset cache keys bumped to `20261207g`.
- Verified locally: 40 receipt/ledger/transport assertions (`php -d disable_functions=mail tools/test-booking-mail.php`), full `verify.ps1` ALL GREEN, real browser fee verification/cancel path and 900×980 PNG inspection; no browser warnings/errors. Agent-created booking/proof removed; owner's local booking preserved.
- Deployed 10 runtime files to alwaysdata after explicit server confirmation; remote PHP lint, SHA-256 parity, six HTTP route checks and read-only pending/verified email formatting passed. Live `config/db.php` checksum unchanged; no schema/data migration or real-guest test emails. Inbox delivery has not been verified. Live browser exposed one pre-existing 404 for the hidden admin-curtain background photo (unchanged CSS reference), outside this feature.

## [v0.24.5] — Profile photo matches the bell and opens My profile (2026-12-07)
**Why:** on the phone bar the profile photo looked smaller than the bell, and the owner wanted a shortcut to their account.

- `admin/layout.php`: `.ad-user` is now an anchor to `settings.php?tab=profile` (aria-label "Open my profile"), keeping the same contents and desktop look (underline removed, inherits ink). Verified in headless Edge: clicking it lands on Settings with the "My profile" tab active.
- `assets/css/admin.css` (≤860 px): the avatar is 36 px — the same as the bell. A soft ocean ring on hover and an outline on keyboard focus mark it as clickable; desktop keeps its 44 px photo and "Welcome, Name" text.
- Verified: `verify.ps1` ALL GREEN; APP_VERSION 0.24.5, admin.css `?v=20261207f`; deployed live with `config/db.php` untouched.

## [v0.24.4] — One-row phone bar in portrait, bell before the profile photo (2026-12-07)
**Why:** the owner preferred the landscape bar in portrait too, with the bell and profile photo swapped (photo on the far right).

- `assets/css/admin.css` (≤860 px): portrait now uses the same single row as landscape — burger · title + date · bell · profile photo, with the tools pinned right (`flex:0 0 auto`, `margin-left:auto`) and the welcome text hidden. Order is set per child: action buttons, then bell, then the avatar last. Title 1.05 rem, date 0.68 rem on one ellipsized line, 36 px bell/burger, 30 px avatar.
- The bar is 54 px in both orientations (6% of a portrait screen, 14% of landscape). Five admin pages scanned with no page-wide horizontal overflow; Booking's "New booking" action still lives in the toolbar.
- Verified: `verify.ps1` ALL GREEN; APP_VERSION 0.24.4, admin.css `?v=20261207e`; deployed live with `config/db.php` untouched.

## [v0.24.3] — Compact admin header on phones, portrait + landscape (2026-12-07)
**Why:** on the owner's phone the sticky header took 211 px of an 844 px portrait screen (25%) and 161 px of a 390 px landscape one (41%), hiding the dashboard rows behind it.

- `assets/css/admin.css` (≤860 px): the eyebrow is hidden, the title drops to 1.1 rem, the date line is a single ellipsized row, the burger/bell shrink to 36 px and the avatar to 28 px, and the role badge moves inline on the welcome line instead of a second line (`<br>` hidden). The strip is now 95 px in portrait — 11% of the screen.
- Landscape (`≤860 px` + `orientation:landscape`): burger + title/date + avatar + bell sit on one nowrap row and the welcome text hides — 54 px, 14% of the screen (was 41%).
- Portrait keeps the two-row app bar (title, then welcome + bell); all five admin pages measured with no page-wide horizontal overflow.
- Verified: `verify.ps1` ALL GREEN; APP_VERSION 0.24.3, admin.css `?v=20261207d`; deployed live with `config/db.php` untouched.

## [v0.24.2] — Admin dashboard panned sideways on phones: glance rows overflowed (2026-12-07)
**Why:** after the zoom lock, the owner's phone could still be swiped left/right on the live dashboard with "Today at a glance" rows running past their card. Reproduced headless at 390 px with real-length guest names: the phone grid rule was `grid-template-columns:1fr`, whose min size is the content width, so the no-wrap names widened the track — `.today-item` measured 403 px and the document 437 px on a 390 px screen, making the whole page horizontally scrollable.

- `assets/css/admin.css`: the ≤767.98 px rule is now `grid-template-columns:minmax(0,1fr)` plus `.today-item{min-width:0}` — names ellipsize as designed (verified: scrollWidth back to 390, zero overflowing elements, arrows visible).
- Backstop: `@media(max-width:767.98px){body.theme-paper{overflow-x:clip}}` — no admin page can be panned sideways again, while `overflow:clip` (unlike `hidden`) adds no scroll container, so the sticky strip, drawer, sheets and modals keep working.
- Verified: `verify.ps1` ALL GREEN; live CSS serves both rules; `APP_VERSION` 0.24.2, admin assets `?v=20261207c`; `config/db.php` md5 unchanged.

## [v0.24.1] — Stronger phone zoom lock: pan-x pan-y + touchstart guard (2026-12-07)
**Why:** the live admin was still pinch-zoomable on the owner's phone after v0.24.0. `touch-action:manipulation` is shorthand for "pan + **pinch-zoom**", so the browser was explicitly told pinch is allowed and could claim the gesture before the `touchmove` preventDefault ran. Also, a tab opened before the deploy keeps the old document — a fresh load is required.

- `assets/css/style.css` + `admin.css`: `html{touch-action:manipulation}` → `html{touch-action:pan-x pan-y}` (scrolling and horizontal table pan stay, pinch-zoom is refused at the compositor level).
- `assets/js/main.js`, `admin.js`, `admin/login.php`: two-finger `touchstart` now also calls `preventDefault` (Chrome can mark pinch `touchmove`s non-cancelable once the gesture is claimed; canceling the second touch at start stops it). `gesturestart` guards stay for Safari.
- Verified: `verify.ps1` ALL GREEN; live serves `touch-action:pan-x pan-y`, `?v=20261207b`, `APP_VERSION` 0.24.1; `config/db.php` md5 unchanged.
- Note: if the device has Chrome **Settings → Accessibility → Force enable zoom** (or system Magnification) on, the browser overrides every page lock; that is a device setting, not a site bug.

## [v0.24.0] — Proof removal, password eyes, phone zoom lock, no Couples filter (2026-12-07)
**Why (owner, with three phone screenshots):** after attaching a payment proof there was no way to remove it; the live Settings password form had no reveal eyes; a zoomed-in phone could not be zoomed back out and the admin drawer/table broke; and the Couples filter made no sense for a 10-guest unit.

- **Proof removal (`booking.php`):** once a file is attached, a `.proof-remove` X button appears on the dropzone (26 px round, wood hairline, red on hover). It clears `#proofInput`, revokes the object URL, hides the preview/name, restores the required hint and hides itself. Click is `preventDefault`+`stopPropagation` so the wrapping `<label>` does not re-open the picker. Verified in the in-app browser: upload → `files:1`, preview + X visible; click X → `files:0`, preview/X hidden, hint back to "Required…".
- **Password eyes (`admin/settings.php`, `admin/users.php`, `admin/bookings.php`):** all three Settings password fields (current / new / repeat), the Create-account password and the refund admin-password now sit in an `.input-group` with the existing delegated `[data-toggle-pass]` eye — the guard modal already used it. `admin.js` now also swaps `#a-hide`/`#a-eye` and updates the aria-label. Verified both directions on Settings and Create account (`type` text↔password, icon swaps).
- **Couples filter removed (`rooms.php`):** chip and its `cap <= 2` branch deleted; filter bar is All stays / Groups / Free scooter. Verified in the browser.
- **Phone zoom lock:** `includes/header.php`, `admin/layout.php`, `admin/login.php` and `terms.php` viewports now carry `maximum-scale=1, user-scalable=no`; `html{touch-action:manipulation}` added to `style.css` and `admin.css`; `main.js`, `admin.js` and the login script block `gesturestart`/`gesturechange` and two-finger `touchmove` for Safari, which ignores the viewport meta. Verified served meta + computed `touch-action: manipulation` on guest, admin and login; no console errors. This is a deliberate accessibility trade-off (owner-approved) to stop the demo layout from being pinched apart.
- **Verified:** `php -l` clean, `node --check` clean, `verify.ps1` ALL GREEN; APP_VERSION 0.24.0, assets `?v=20261207a`.

## [v0.23.9] — Blank cream admin page, real root cause: entrance animation could hide the whole shell (2026-12-06)
**Why:** the owner's laptop still showed a full cream admin page (`/admin/bookings.php`, 452×692 in Edge) after the v0.23.8 skeleton backstop, with DevTools proving the DOM was complete (grid overlays for the edit modals existed). Client CSS-only diagnosis: the sidebar-arrival cascade applies `.cascade-unveil` to **every** `.ad-body` child — the `.head-strip` included — and that class carried `opacity:0` as its **base style**, revealed only by a delayed CSS animation. Any state where the animation does not run or finish (frozen rendering, laptop power saving, `body.reduce-motion` with its `animation:none!important`) left the entire shell invisible: cream body, full scroll height, nothing painted. Proven in headless Edge: after a healthy arrival, adding `body.reduce-motion` collapsed all six `.ad-body` children, strip included, to `opacity:0` (`animation:none`).

- **`assets/css/admin.css`:** `.cascade-unveil` no longer sets `opacity:0`/transform in the base rule; the hidden state lives only in `@keyframes revealUp{from{…}}` with `animation-fill-mode:both`. Reduced-motion / disabled-animation states now paint the block fully. Normal motion is unchanged (verified: strip 0.38 at 0.35 s → 1 at 1.5 s).
- **`assets/js/admin.js`:** 3 s entrance failsafe — strips `.cascade-unveil`/`.rise-in` and inline `animation-delay` from any element still carrying them, and removes a lingering `#skeleton-overlay`. A frozen-animation page now reveals itself (verified with `Animation.setPlaybackRate(0)`: all children at 0 at 0.6 s, all visible ≤3.8 s).
- **Receipt "admin redirect" fix (`booking-success.php`):** after a guest booking the owner landed on `/admin/bookings.php`. Access-log referer (`booking-success.php?id=3`) shows no automatic redirect — the receipt rendered "Back to bookings" because the same browser also held an admin session. The receipt now decides its labels from the booking's own origin (first `booking_events` row, `kind='created'`, `actor`): guest bookings always show "Back to Home"/"Confirm"/"Book another stay"; desk walk-ins keep "Back to bookings"/"Done". Proven over HTTP: guest booking with an admin cookie → guest labels; same row with `actor='staff'` → admin labels. Test booking #7 and its proof file deleted.
- **Verified:** `verify.ps1` ALL GREEN. `APP_VERSION` 0.23.9, admin assets `?v=20261206l`. **Deployed to Alwaysdata 2026-12-06** (`admin.css`, `admin.js`, `admin/layout.php`, `config/helpers.php`, `booking-success.php` scp'd, md5 match both sides, `config/db.php` md5 still `ead628962d05dd254f55051dfcd0fc5d`, live login 200, new rules present in the served CSS/JS).

## [v0.23.8] — Blank cream admin page on laptop: skeleton auto-hide backstop (2026-12-06)
**Why:** after the v0.23.7 deploy the owner's **laptop** Edge login to the live admin showed a completely blank cream viewport (no sidebar, no scrollbar) while his phone worked. Diagnosis: a clean Edge profile renders the live dashboard fully (headless CDP login → `h1 "Good evening, …"`, full body, 0 console errors), so the fault was client state — the `#skeleton-overlay` (fixed, `inset:0`, cream `--pp-canvas` under `theme-paper`) only cleared through `admin.js`; a stale cached script, a frozen tab or a dead JS context left it covering the whole page forever.

- **CSS-only auto-hide (`assets/css/admin.css`):** `#skeleton-overlay.show` now carries `animation:skelAutoHide 1ms linear 3s forwards` (ends `opacity:0;visibility:hidden`) and `pointer-events:none`, so the dashboard appears even if `admin.js` never runs. The JS fade at 1.1 s still wins when scripts work.
- **`assets/js/admin.js`:** after the fade the overlay is **removed from the DOM** instead of `display:none`.
- **Verified:** headless Edge at 1440×900 on the local mirror — skeleton visible at 0.5 s, then `Emulation.setScriptExecutionDisabled` + reload `dashboard.php?welcome=1`: at 4.5 s the full dashboard is shown (computed opacity ≈ 0, real text 1375 chars). Normal login unchanged (overlay absent after login). `verify.ps1` ALL GREEN.
- **Deployed to Alwaysdata (2026-12-06):** `admin.css`/`admin.js`/`admin/layout.php` uploaded directly (md5 match on both sides), `?v=20261206k`, `config/db.php` md5 still `ead628962d05dd254f55051dfcd0fc5d`, live login 200 / dashboard 302. Live CSS serves the backstop rule. A temporary live diagnostic admin was **not** created — the production DB write was blocked by policy, so live login rendering was proven earlier with a clean-profile headless Edge session instead.

## [v0.23.7] — Water-droplet chime, 10-minute idle, desk receipt, receipt buttons (2026-12-06)
**Why:** after v0.23.6 the owner reported the chime sounding only on the first sign-in, an admin session that survived closing the phone app, a live database full of test bookings, "cartoon" mismatched receipt buttons that did not sit in one row on phones, no receipt for bookings created from the admin desk, and asked for the notification sound to become water droplets.

- **Chime reliability + water droplets (`assets/js/chime.js`):** rewritten as a soft three-drop water sound (sine "plip" with an upward pitch glide, a faint 2× sparkle, 0.34 s decay). `play(onFail)` now verifies the audio context: suspended contexts get `resume()`, a 600 ms guard calls `onFail` when a browser's resume promise never settles (the real cause of the "played once, then silent" bug — the page had marked the sound as played forever), and the callbacks reset so the next tap retries. The briefing (`admin/layout.php`) and the guest/desk receipt (`booking-success.php`) use one shared play() path, so the chime sounds on **every** sign-in and every receipt.
- **10-minute idle sign-out (`admin/auth.php`, `admin/settings.php`):** the default idle timeout is now **10 minutes** (Settings → Alerts & access, 0 still = never) and the local settings row that had been saved as `0` was corrected to 10 — a saved 0 disables the check entirely, which is why the session survived. The session cookie stays `lifetime 0` (session-only). ⚠ Browsers can restore session cookies after an app close/crash, so the enforced guarantee is "10 minutes without a request = signed out"; the host session file is what actually runs the check.
- **Receipt buttons (`assets/css/style.css`, `booking-success.php`):** the purple/green/blue Bootstrap pills are replaced by theme pills — Save PNG = white with wood border, Confirm/Done = ocean, Close = quiet outline. `.rcpt-actions` is a flex row; at ≤767.98 px the three buttons split the row equally (smaller font/padding), with the chime-retry button (when shown) taking its own full-width line above them.
- **Receipt for admin bookings (`admin/bookings.php`, `admin/layout.php`):** a successful walk-in now opens `booking-success.php?id=…` directly (the same folio, with the chime); each register row gained a receipt action (`#a-receipt` icon, opens in a new tab) and the View modal a footer "Open receipt" button. On the guest folio an admin sees "Back to bookings" / "Done" instead of the guest home links, and "Book another stay" is hidden.
- **Verified:** `verify.ps1` ALL GREEN (lint, parity, leak scan, routes, guest/walk-in smoke, 0 bookings, proofs unchanged). Curl: session forced to `last_activity = 1700000000` → dashboard returns `302 login.php?expired=1`. In-app browser 522 px: receipt buttons render on one row (three ×145 px) in ocean/cream/wood with "Back to bookings" for the admin; screenshot checked. Assets `?v=20261206m` (`style.css`, `chime.js`); `APP_VERSION` 0.23.7. Test booking #44 deleted.
- **Deployed to Alwaysdata (2026-12-06):** web root backed up to `~/eavs-www-backup-20261206-pre-v0237.tar.gz`, DB dumped to `~/eavs-db-backup-20261206-pre-v0237.sql` and proofs tarred to `~/eavs-proofs-backup-20261206-pre-v0237.tar.gz`; the live DB was then reset to a clean demo state on the owner's explicit instruction — all `bookings`, `booking_events` and proof files removed, auto-increments reset, **admin accounts, rooms (`2` active), `room_images` and settings kept**; `login_attempts` emptied and live `session_idle_minutes` set to 10 (it had been saved as 0 there too). Package (64 files, tar excluding `config/db.php`) extracted into `~/www`, `chmod -R u+rwX,go+rX`; live `config/db.php` md5 still `ead628962d05dd254f55051dfcd0fc5d`. Live smoke: home/rooms/booking/terms/admin login/chime 200, `style.css?v=20261206m` + `chime.js?v=20261206m`, droplet synth present, admin routes 302 to login. Live `admin` still has no email set, so alert mail has no recipient yet.

## [v0.23.6] — Receipt folio redesign + desk parity + tap-to-play chime (2026-12-06)
**Why:** the owner tested v0.23.5 live on his phone: admin sign-in made no sound, the walk-in desk still offered Cash/Maya with an "Advance" label, and the downloadable receipt PNG looked dated (its photo overlapped the footer text).

- **Receipt redesign (`booking-success.php` + `assets/css/style.css`):** the receipt dialog and the 900×980 downloaded PNG are now one torn-ticket folio — gradient ocean letterhead with logo and `BKNG-###` chip, cream paper, letterspaced micro-labels on dashed hairline rows, photo on a white matte, a white amount card with a wood top rule (serif total, reservation fee/paid/balance, status badges), a perforated edge with punched notches, and footer copy with check-in/out times. Canvas heights are computed to fit; nothing overlaps.
- **Tap-to-play chime (guest + admin):** phones block Web Audio until the screen is touched, so the first tap anywhere on the receipt or briefing screen now plays the chime once; if the browser still refuses, the footer button reads "Tap to play your confirmation sound" / "Tap to play the welcome sound". Desktop autoplay unchanged.
- **Walk-in desk parity (`admin/bookings.php`):** the New booking desk now offers **GCash / Bank transfer only** (server whitelist narrowed, default GCash, label "Bank transfer") and the locked line reads "Reservation fee — ₱1,000.00 (non-refundable)" like the guest page; the register and View modal print "Reservation fee" instead of "Advance". Record-payment and refund modals keep Cash/Maya because they log money actually received, not the booking rule.
- **Verified:** `verify.ps1` ALL GREEN (parity incl. style.css, lint, leak scan, routes, guest/walk-in smoke, 0 bookings). In-app browser: receipt modal at 522 px plus the generated PNG inspected (letterhead, rows, amount card, notches, footer; 461 KB data URL, 0 console errors); the walk-in modal DOM shows exactly `GCash` / `Bank transfer` and the locked fee line. Test booking #41 and its proof deleted. Assets `?v=20261206k`; `APP_VERSION` 0.23.6. **Deployed to Alwaysdata 2026-12-06** (web root tar `~/eavs-www-backup-20261206-pre-v0236.tar.gz` first, package extracted excluding `config/db.php`).

## [v0.23.5] — Confirmation chimes, login briefing, admin email alerts (2026-12-06)
**Why:** the owner asked for a sound when a guest booking succeeds and when an admin signs in, a popup after sign-in that summarises what is new, and email alerts to admin accounts on bookings, arrival days and sign-ins (SMS deliberately skipped).

- **Chime (`assets/js/chime.js`, new):** a three-note Web Audio chime — no sound files, no CDN, works offline. `window.EAVChime(onFail)` falls back to a callback when the browser blocks autoplay. The guest receipt (`booking-success.php`) plays it when `#receiptModal` opens and reveals a hidden "Play confirmation sound" button in the footer if blocked; the admin shell plays it once per sign-in behind the briefing.
- **Login briefing (`admin/login.php` + `admin/layout.php`):** every successful sign-in stores `$_SESSION['prev_login']`/`just_logged_in`; the first admin page then renders a once-per-login modal — "Welcome back, X · Since your last visit <time>" with counted rows for new bookings, payments to verify, arrivals today, accounts to approve (owner only) and rooms to activate. Rows link to the matching filtered lists (`filter=verify`, `factive=pending`, `fstatus=pending`; the scroll-memory anchor now recognises `factive|fstatus`). Zero rows shows an all-clear note. `.brief-*` styles scoped to `body.theme-paper`.
- **Admin email alerts (`config/helpers.php`):** `alert_mail()` sends plain text via `@mail()` (From no-reply@host, Reply-To site email) to every active, approved account that has a valid email; `alert_new_booking()` fires after guest submit and walk-in create (guest copy states whether proof is attached), `alert_signin()` on every successful login, and `alert_checkin_reminders()` on dashboard load (one email per booking per day, deduped by the new `bookings.checkin_reminded_on`, which is only stamped when mail actually sent). Master + per-trigger switches live in Settings → Alerts (default on via `setting_bool`, no seed rows). Localhost/127.0.0.1 return 0 before sending, so the offline demo never errors or mails.
- **Per-account chime switch:** Settings → Preferences gained "Confirmation sound" (`admins.chime`, default 1); the preferences POST now saves `reduce_motion`, `start_page` and `chime` together.
- **Schema:** `database.sql` + `install.php` add `admins.chime TINYINT(1) NOT NULL DEFAULT 1` and `bookings.checkin_reminded_on DATE NULL`; the local DB was migrated with the same ALTERs.
- **Verified:** `verify.ps1` ALL GREEN (parity now includes `chime.js`; lint, leak scan, routes, booking/walk-in smoke; `uploads/proofs/` 193 → 193, 0 bookings). In-app browser: fresh login → briefing "Since your last visit Dec 6, 2026 | 9:49 pm" with all-clear state, chime function loaded and played (retry stayed hidden), 0 console errors; reload → modal absent; Preferences chime saved 1 → 0 → 1 in the DB; Alerts save wrote all four `alert_*` keys; a real guest booking (#36) opened its receipt modal with the chime, then the test row + proof were deleted. Assets `?v=20261206j`; `APP_VERSION` 0.23.5. **Deployed to Alwaysdata 2026-12-06** (v0.23.2–v0.23.5 together): live DB backed up (`~/eavs-db-backup-20261206-pre-v0235.sql`) and migrated with the two ALTERs, web root backed up (`~/eavs-www-backup-20261206-pre-v0235.tar.gz`), package uploaded as tar excluding `config/db.php` (live credentials untouched, md5 `ead62896…` unchanged), perms reset to 644/755, guest pages + `chime.js` 200. Note: the live `admin` account has **no email yet**, so alert mail reaches nobody until an address is saved in Settings → My profile (or another approved account has one).

## [v0.23.4] — Admin scroll memory + filtered deep-link landing (2026-12-06)
**Why:** the owner asked that filtering, refreshing or opening a KPI-filtered page should not dump him back at the masthead — on a phone the sticky header filled the screen and the filtered table sat far below.

- **Scroll memory (`admin.js`, new IIFE):** admin pages save the window scroll position per `location.pathname` in `sessionStorage` (150 ms debounce) and restore it on the next load when the referrer is the same pathname — i.e. a refresh, a filter-chip reload, or a POST-redirect back to the same list. Navigations from another page are untouched. Re-applied via `requestAnimationFrame` + `load` so late layout shifts cannot lose it.
- **Filtered deep-links land on the table:** loading the page with `?filter=`, `?paid=`, `?bal=`, `?q=` or `?status=` from a *different* page (dashboard KPIs → `bookings.php?filter=Confirmed`, timeline bars, report `.rs-box` hits) scrolls the results card to just below the sticky strip (`.bookings-grid`/`.rooms-grid`/`.users-grid` → `.ad-card`, fallback first `.table-responsive`). `?tab=`, `?start=`, `?welcome=1` deliberately do not anchor.
- **Verified:** `verify.ps1` ALL GREEN (193 → 193 proofs, 0 bookings). In-app browser 522×616: scrolled to 386 px → filter chip reload kept y=386 (URL changed to `?filter=all`); dashboard KPI click → `bookings.php?filter=Confirmed` landed at max scroll with the results card at 229 px, just below the 160 px strip (un-anchored it would sit at 615 px). Screenshot confirms pinned strip + table together. Assets → `?v=20261206i`; `APP_VERSION` 0.23.4. **Local only — deploy v0.23.2–v0.23.4 together after owner approval.**

## [v0.23.3] — Booking-desk parity + sticky phone masthead (2026-12-06)
**Why:** the owner asked the admin **New walk-in booking** modal to follow the new guest rules (email, PH phone, no Full payment), and reported the phone dashboard header: a wide gap between the burger and the page title, the bell/welcome cluster pushed left, and the header scrolling away with the page (forcing a scroll back up to open the drawer).

- **Walk-in parity (`admin/bookings.php`):** the desk form now requires a **guest email** (validated, stored in `bookings.email`, shown in the View modal) and is **Advance-only** — `payment_type` is forced to `Advance` server-side and the form shows a read-only "Advance — ₱1,000.00 reservation fee" line instead of the old Advance/Full select. Desk methods stay Cash/GCash/Maya/Bank with proof required for every method, matching the guest page's 24 h rules.
- **Failed walk-in POST keeps its state:** the modal **reopens** with guest name, email, phone, dates, room, guests and method repopulated and a persistent `.nu-err` reason; the payment proof must be re-picked (browser security on `<input type=file>`).
- **PH phone display:** the register and View modal render `ph_phone($b['phone']) ?: $b['phone']`, so legacy 11-digit rows (e.g. `09359167682`) read `+63 935 916 7682` without rewriting stored data.
- **Sticky phone masthead (`admin.css` + `admin.js`):** ≤860 px `.head-strip` is now `position:sticky; top:0` (z 900, full-bleed, bottom-rounded corners) with the burger and title left-aligned on row 1 and row 2 reading avatar → "Welcome, X" → bell on the far right (`margin-left:auto`). A scroll check toggles `.is-stuck` for the pinned shadow. Desktop (>860 px) is untouched.
- **Gate:** `verify.ps1` walk-in smoke now posts an email and asserts `bookings.email` actually landed, so a silently rejected POST can no longer read as green. The booking smoke block also snapshots `uploads/proofs/` before it runs and deletes only the files its own POSTs created afterwards (including the orphan an overlap-rejected POST stores before the availability check), so repeated runs leave the directory byte-identical.
- **Verified:** `verify.ps1` ALL GREEN with `uploads/proofs/` count unchanged (193 → 193) and 0 bookings after the run. In-app browser 510×558: strip pinned at top after a 386 px scroll, burger→title gap 11 px, bell flush right; bad-phone POST reopened the modal with values + red note; valid POST saved an Advance/Part-Paid row showing `+63 917 123 4567` (agent test row, events and proof file removed). Assets → `?v=20261206h`; `APP_VERSION` 0.23.3. **Local only — not deployed.**

## [v0.23.2] — Create-account recovery + phone bottom-sheet filters (2026-12-06)
**Why:** the owner reported (1) creating a staff account "won't save — I clicked Confirm many times" on the live site, (2) his laptop's create POST hung for 5 minutes, and (3) the phone filter panel floated detached over the KPI cards. Diagnosis: create flow was healthy (a valid POST on live returned 302 + row), but a rejected POST reloaded the page, closed the modal, wiped every value and showed only a toast that vanished in 4 s; the hang was a full-size camera photo uploading over a 4–16 KB/s link (server killed the request at 303 s); the panel was an absolute popover trapped inside the toolbar card's stacking context, so its on-screen position followed the button's scroll offset.

- **Create account keeps its state (`admin/users.php`):** after a validation or upload failure the page re-renders with the modal **reopened**, every text field repopulated (username, names, M.I., email, phone, role — never the password), and a persistent inline `.nu-err` note that states the reason and says password + photo must be re-entered. The 4 s toast still fires alongside it.
- **Photo downscale before upload (`admin.js`):** the create-account photo input shrinks images over 800 KB to max 1200 px JPEG (q 0.85, white matte) in the browser via canvas + `DataTransfer`, updating the hint ("shrunk from X KB to Y KB"). The server's `image_store()` still validates type/size and shrinks to 600 px.
- **One POST per click:** the create form disables "Create account" and shows "Creating…" on submit, so repeated taps cannot queue duplicate accounts (the old behavior also hid the fact that a request was still running).
- **Phone filter/notification panels are bottom sheets (`admin.js` + `admin.css`):** ≤575.98 px, opening either panel moves it to `<body>` (out of `.tool-card{z-index:30}`), docks it 8 px from the left/right/bottom edges (max height `min(70vh,480px)`, 16 px radius, ocean shadow) and shows a dim `.pop-backdrop`; the body scrolls locked (`body.pop-open`), and Escape, backdrop tap, the same button, scrolling, resizing or opening a modal all close it and restore the panel to its original DOM slot. Closing on desktop runs the unchanged path (no `.pop-fixed`).
- **Phone toolbar layout:** ≤575.98 px the search box takes a full row (its placeholder no longer truncates) and the filter button + "New account" share the next row, with the account button filling the remaining width.
- **Verified:** `verify.ps1` ALL GREEN. In-app browser at 543×558: filter sheet 8–8 px margins docked at the bottom over a dim backdrop, body scroll locked; Escape, backdrop and second tap all close and restore `filter-wrap`; notification panel docks the same way; weak-password POST reopens the modal with all values + "Password must be at least 8 characters." visible after the toast expired; a 3.3 MB JPEG becomes 623 KB before submit; submit event disables the button ("Creating…"). Local DB stayed at one owner account (failure happens before insert, no orphan photo). Assets → `?v=20261206g`; `APP_VERSION` 0.23.2.

## [v0.23.1] — PH mobile enforcement on guest + walk-in phone fields (2026-12-06)
**Why:** the booking form accepted digit strings past 11 characters and any junk shape (owner reported typing more than 11 digits).

- **Guest booking (`booking.php`):** the phone field now keeps digits only, caps at 11, shows `0917 123 4567` while typing and `+63 917 123 4567` once complete (`data-ph-phone` + formatter in `main.js`), carries `maxlength="17"` and an inline hint. Server-side, `ph_phone()` is authoritative: anything that is not a PH mobile (09 + 9 digits, or +63 equivalent) is rejected with "Enter a valid PH mobile number…", and valid numbers are stored once as `+63 9XX XXX XXXX`.
- **Admin walk-in (`admin/bookings.php` + `admin.js`):** same field behaviour and the same `ph_phone()` server check — a desk entry can no longer store an unformatted or over-long number.
- **Verified:** `verify.ps1` ALL GREEN; in-app browser at phone width — 19 typed digits cap to `0917 123 4567`, paste of `+63 917 123 4567` normalises, blur rewrites to `+63 917 123 4567`, invalid POST returns the validation toast, and the walk-in modal does the same. Assets → `?v=20261206f`.
- **Deployed to Alwaysdata on 2026-12-06** as part of v0.23.0/0.23.1: live DB migrated (`bookings.email`, `room_images.area`, capacity 10, 12 gallery rows + room bed/amenity copy seeded), package uploaded without touching `config/db.php` or existing proofs. Live booking POST verified end-to-end (receipt rendered, email sent to the homestay address), test booking and proof removed; the owner's existing checked-in booking was untouched.

## [v0.23.0] — Mobile tables, room tour, GCash/Bank-only bookings, receipt email (2026-12-06)
**Why:** family testers on phones could not reach the Booking Register actions because Client/Guest stayed frozen, the deployed room page showed no zone photos, and the owner's rules changed: guests pay the reservation fee only via GCash or bank transfer, both units take up to 10 guests, and every guest gets an emailed receipt.

- **Frozen columns on narrow screens:** the Booking register (`Client`, `Guest`) and Rooms register (`Room Number`, `Cover`, `Room Name`) freeze only above 991.98 px. At ≤991.98 px those cells become normal columns, so the table scrolls as one; booking min-width drops to 1240 px and rooms to 1040 px. Desktop behaviour is unchanged (verified `position:sticky` at 1024 px, `static` at 390 px).
- **Room tour (`room-details.php`):** new `room_images.area` (`room|outside|dining|bathroom|kitchen`) with `room_area_options()`, `room_area_label()`, `room_gallery_rows()`, `room_photo_area()` and `room_area_photos()` in helpers. The guest page renders five bordered sections in order (Outside view, Bedroom/interior, Dining area, Bathroom, Kitchen) with photo grids wired to the existing `[data-photo]` lightbox; empty areas keep a dashed "photos are coming soon" slot. The front cover also counts as the first outside-view photo.
- **Admin photo areas (`admin/rooms.php`):** both Add and Edit Room forms gain an "Area for new gallery photos" select; each existing photo tile gets its own `area[ID]` dropdown (saved on Edit submit), and file tiles were restructured so the dropdown does not toggle removal. `room_gallery_add()` stores the whitelisted area.
- **Guest booking rules (`booking.php`):** email is required and validated (`FILTER_VALIDATE_EMAIL`), stored in the new `bookings.email`, and repopulated after errors. Payment is always **Advance** (reservation fee only); a static lock card replaces the Advance/Full switch. Payment methods are **GCash and Bank transfer only**; the proof upload is required for every booking. Guest count is capped by the selected room's `capacity` (10) server-side and in JS/stepper/summary.
- **Receipt email:** `booking_receipt_mail()` (helpers) sends a plain-text receipt through `@mail()` from the live host only — localhost/127.0.0.1 return false, and `booking-success.php` says so honestly instead of claiming delivery. The receipt page, its table and the Save-canvas PNG now include the email; `admin/bookings.php` view modal links it.
- **Copy/data:** `terms-content.php` rewritten for GCash/bank only, reservation-fee-only, 10 guests and email privacy; footer no longer advertises Cash/Maya/Full. `database.sql` and `install.php` add `bookings.email` and `room_images.area`, seed capacity 10 and backfill areas from the illustrative filenames. `tools/verify.ps1` guest POSTs now send `email` + `GCash`; admin walk-in keeps desk Cash and enforces room capacity.
- **Verified:** `verify.ps1` ALL GREEN (routes, overlap guard, terms gate, walk-in), in-app browser booking at 390 px submits and opens the receipt with the email row, room tour renders (outside cover, 3 bedroom photos, 4 dining photos, bathroom/kitchen placeholders), and registers are `static` at 390 px / `sticky` at 1024 px. Assets → `?v=20261206e`. `config/helpers.php` `APP_VERSION` = 0.23.0. Temporary test bookings deleted; DB back to 0 bookings.

## [v0.22.1] — Mobile admin shell: left drawer + phone-safe popovers (2026-12-06)
**Why:** on a phone the admin rail was a horizontal strip above every page (hard to reach), the bell panel was a 320 px absolute box that clipped off-screen (looked blank), and the Revenue KPI value overflowed its half-width card.
- **Left drawer ≤860 px:** the rail is now `position:fixed` off-canvas (`translateX(-104%)`) and slides in from the left; `#adBurger` (new `i-menu` sprite symbol) sits in the masthead strip of every admin page, with `#adNavBackdrop`, `body.nav-open` scroll lock, Escape/backdrop/link-tap close, focus move + return, and auto-close when resized back to desktop. Closed drawer is `visibility:hidden` so its links stay out of the tab order. Desktop (>860 px) is unchanged: burger hidden, 230 px rail, main offset.
- **Phone-safe popovers ≤575 px:** `admin.js` pins `.notif-panel`/`.filter-panel` to the viewport (`.pop-fixed`) under their button, clamped to 12 px side margins, 340 px max width, opens upward when there is no room below, and closes on scroll. This also fixes the filter panel on Booking/Rooms/Users.
- **No clipped values:** paper KPI value/money sizes drop on phones (`1.7rem` / `1.12rem`) and the masthead/body gutters tighten; `₱103,000.00` still fits a 167 px card with no spill.
- **Verified:** `verify.ps1` ALL GREEN; in-app browser at 390×844 — drawer opens to x=0 (300 px wide) with backdrop + scroll lock, bell panel sits at 15–349 px under the button, bookings filter panel 29–362 px, closed drawer hidden, 0 horizontal page overflow, desktop 1280 px regression unchanged. Assets `admin.css`/`admin.js` → `?v=20261206c`. No DB or server-contract changes.

## [v0.22.0] — Deployment package + clean file tree (2026-12-06)
**Why:** get the project ready to upload without touching the paths the local demo depends on.
- **File tree:** QA report (DOCX/PDF), ERP analysis DOCX, Gantt XLSX and `activity_assets/` moved into `docs/`. The stray 370 MB `script/oracleJdk-27/` was removed. `.gitignore` now ignores `/deploy/` and that JDK path.
- **`tools/build-deploy.ps1` + root `build-deploy.bat`:** rebuilds `deploy/eavs-homestay/` from an explicit runtime list (63 files, 6.2 MB) — seven guest pages, `admin/`, `config/`, `includes/`, `assets/` (without the unused `fullcalendar.min.js`), empty `uploads/proofs/` + `assets/images/rooms|profiles/`. Never copies `install.php`, `script/`, `tools/`, `docs/`, `database.sql`, originals, backups or `.git`.
- **`uploads/.htaccess` (new):** disables directory listing and denies PHP/CGI/HTML/SVG execution under guest uploads; shipped in the package and mirrored locally.
- **`docs/deploy-checklist.md` (new):** click-only DB creation, `database.sql` import, upload, `config/db.php`, PHP limits/timezone, first sign-in and smoke test.
- **Verified against the package alone** (`php -S 127.0.0.1:8099`, docroot = deploy folder): guest pages and admin login/dashboard/bookings/rooms/users/settings/reports all 200 with no PHP leaks; `admin/123` signs in; a booking POST stored its proof, reserved the dates and opened the receipt. Test rows/proofs were deleted and AUTO_INCREMENT reset to 1. `verify.ps1` ALL GREEN.
- README structure/status refreshed; AGENTS.md gained the deployment rule.

## [v0.21.10] — Demo tools run from VS Code too (2026-12-06)
**Why:** owner wants to run the inject/remove tools from VS Code instead of pasting browser URLs; the editor's Run button failed with `php.executables` missing.
- Both tools now detect the CLI (`PHP_SAPI === 'cli'`): `php script/inject-demo.php` injects and prints a per-booking summary, `php script/remove-demo.php` removes and prints counts. Running the injector twice still refuses; running the remover with nothing present says so. The HTTP-only `REMOTE_ADDR` localhost guard stays for browser requests, and the pages are unchanged.
- VS Code configured to use XAMPP: user setting `"php.executables": { "php": "C:\\xampp\\php\\php.exe" }` and `php.validate.executablePath` set to the same binary (settings backed up as `settings.json.bak-20261206` before the edit).
- Verified: CLI inject → 74 bookings; CLI remove → 0 bookings, 0 events, AUTO_INCREMENT 1; browser GET/POST inject→remove still 200; `verify.ps1` ALL GREEN.

## [v0.21.9] — Clean deployment data + click-run demo tools (2026-12-06)
**Why:** owner order — remove the demo data before committing, reset the auto numbers, keep rooms and users, and give him click-only scripts to inject/remove analytics demo data before a presentation.
- **Database reset:** all booking rows and ledger rows deleted (`bookings` + `booking_events` = 0), both AUTO_INCREMENT back to 1, `login_attempts` cleared. Rooms (2 active), `room_images`, admins and settings are untouched. Proof files belonging to the deleted rows were removed; `uploads/proofs/demo-proof.jpg` is kept as the shared demo thumbnail.
- **`script/inject-demo.php` (browser page, localhost only):** refuses to run when any `DEMO-` booking already exists or when there is no active room. Builds ~74 labelled bookings across six months with a growth curve (volume 9→16/month), both rooms, 1–3 nights at the room's stored price, Advance/Full mixes, Cash/GCash/Maya/Bank, and statuses Completed / CheckedOut / CheckedIn / Confirmed / Declined (guest with fee-kept refund, homestay full refund, expired hold). Every `amount_paid` equals the sum of its `booking_events` rows; `payment_status`, `payment_verified_at`, `hold_expires_at`, `cancel_reason` follow the real money rules; timestamps are explicit so revenue/occupancy reports show a realistic spread. Live examples include a running 24 h hold, fee-verified, fully paid and fee-paid-via-bank upcoming stays, plus a checked-in walk-in. Overlap-safe: it checks the real blocking query and shifts or skips specials, never double-books a room.
- **`script/remove-demo.php` (browser page, localhost only):** previews what will go, deletes only `guest_name LIKE 'DEMO-%'` rows (events cascade), removes their proof files (shared demo proof kept), and resets both AUTO_INCREMENTs to `MAX(id)+1` (1 when empty). Real bookings are never touched — verified with a planted real booking that survived a full inject/remove cycle.
- **`script/.htaccess`:** `Require local` (Apache 2.4) with a deny-all fallback, so the folder is dead on any public host even if it is uploaded by mistake. Both pages also 404 any request whose `REMOTE_ADDR` is not 127.0.0.1/::1.
- **Verified live:** inject → 74 bookings, 396 ledger rows, 0 ledger mismatches, 0 payment-status mismatches, 0 overlap pairs; dashboard collected ₱368,000 (₱392,000 paid − ₱24,000 refunded); revenue/occupancy/register all 200 with populated figures. Remove → 0 bookings, 0 events, AUTO_INCREMENT 1, real test row kept. Final DB left clean. `verify.ps1` ALL GREEN.

## [v0.21.8] — Pre-deployment security/QA hardening (2026-12-06)
**Why:** owner order — full pre-deployment test (buttons, CRUD, approval, hacking attempts, database sanity, uploads, reports, login security) before the demo and deployment.
- **Receipts are private:** `booking-success.php` now requires the booking's browser (session receipt allowlist set at submit, last 10 kept) or a signed-in admin. Opening another guest's receipt id by URL shows a neutral "not available in this browser" message. Verified with ids 9 and 50.
- **Strict date gate:** new `valid_ymd()` (`config/helpers.php`) checks format + `checkdate`; used by `is_room_available()`, booking submit, walk-in create/edit and `check-availability.php`. Malformed dates can no longer reach date math or SQL. Live: invalid availability date → clean JSON rejection; 2027-03-10→12 → 2 nights, ₱6,000.
- **Login throttle is DB-backed:** new `login_attempts(username,ip,fails,locked_until)` (install.php + database.sql + live DB). Lockouts survive a fresh browser profile; success clears the row; stale rows purged daily. Live: 5 failures lock, 6th blocked across new cookie jars.
- **Live session revocation:** `admin/auth.php` re-reads `role/active/pending` on every admin request; deactivated/deleted/pending accounts are signed out immediately (`login.php?revoked=1` toast) and the role is refreshed. Live: deactivating a signed-in staff account → next request 302 to `?revoked=1`.
- **Uploads must be real images:** `config/image.php` runs `getimagesize()` after moving the file and deletes anything that is not JPEG/PNG/WebP. Live: a text file named `fake.jpg` is rejected with a toast and no room is created.
- **Config folder sealed:** `config/.htaccess` denies direct web access (verified 403) on top of the root rules that block `tools/` and SQL/MD files.
- **XSS:** the room payload printed into `booking.php` JS now uses `JSON_HEX_*` flags; admin search reflects quotes escaped (verified `&lt;script&gt;`).
- **Permissions:** `admin/rooms.php` calls `require_admin()`; staff can no longer open room inventory by URL.
- **Report export fix:** the Booking Register `BKNG-###` helper was defined after the export branch — moved above it; CSV/PDF verified (CSV `BKNG-049`, readable dates; PDF ~45 KB).
- **UI consistency found in QA:** Rooms and Users action errors were still rendered as inline `.alert` blocks — now `toast_script()` (same floating toast as the rest of the admin).
- **Dead code removed:** unused helpers `room_booked_dates()`, `reserve_booking()`, `commit_or_rollback()`; unused `askConfirm()` JS + `#cfModal` markup; the 276 KB `fullcalendar.min.js` include (nothing referenced it, no PHP fallback used). Vendor file kept on disk.
- **Verified:** `verify.ps1` ALL GREEN. Live end-to-end: guest booking #123 created (₱6,000, 24 h hold) → staff recorded ₱6,000 Cash (Fully Paid, ledger entry) → cancel with **wrong** owner password rejected with no change → cancel with correct password refunded ₱5,000, fee retained, `Declined`; test booking deleted with its events. Users: create pending with photo → sign-in blocked ("waiting for owner approval") → approve → sign-in works → deactivate → live session revoked → delete removes row + photo. Rooms: fake-image upload rejected → create pending with front+cover → hidden on all guest pages → approve → visible on rooms/details/booking → edit price/name → deactivate → hidden → delete removes row, gallery rows and files. Settings: six tabs render warning-free; Preferences save toast. SQLi probes on users/bookings/rooms/report search: no SQL errors; XSS payload escaped. Reports/print: pages 200, print stylesheet hides chrome; exports 200. Console: 0 errors on Dashboard and Booking. No owner rows touched.

## [v0.21.7] — Floating error toasts, in-page photo viewers, report back links + clickable KPIs, Booking Register IDs (2026-12-06)
**Why:** owner order — notifications must never push the layout around, photos must stop opening risky new tabs on phones/tablets, and the reports needed a way back, working KPI cards and the agreed booking-number + date formats.
- **Floating notifications:** new `toast_script()` (`config/helpers.php`) queues messages through `showToast()` on `DOMContentLoaded`. Settings validation ("Please fix these first") and Booking action errors are no longer inline alerts — they float top-centre, auto-dismiss after 4 s, and nothing in the page shifts. Success messages keep using the existing `flash()` toast. Persistent contextual notes (refund-owner notice, perk note, payment info) stay in place on purpose.
- **No more new-tab photos (admin):** `#eavImgPop` viewer in `admin/layout.php` + delegated `a[data-img-pop]` handling in `admin.js` (bound lazily so it works before the markup exists). Opens the booking-proof thumbnail and payment-history proof, room cover, room-detail modal gallery and "Current front photo"; closes on ✕, backdrop or Escape, locks page scroll, keeps focus, z-index 2000 so it sits above Bootstrap modals, and scales to phones/tablets via CSS.
- **No more new-tab photos (guest):** `room-details.php` reuses the landing lightbox (`gallery.js` + `#photoLightbox`): cover and gallery photos are `[data-photo]` with captions, arrows, keyboard, swipe and focus return. The duplicate front view (cover = first gallery photo) is filtered out, so the count is honest (4 unique photos for Room 2). `index.php` was already correct.
- **Reports navigation + KPIs:** "← Back to reports" on Booking Register, Revenue and Occupancy. The four Booking Register KPI cards are now links — Bookings/Total value reset to all bookings, Collected filters to `paid=1`, Balance filters to `bal=1`; the active filter gets a “show all bookings” note. Hover lift + focus ring match the other admin KPI cards.
- **Booking Register table:** first column is **Booking Number** with `BKNG-050` (zero-padded), stay column reads `Dec 4, 2026 → Dec 6, 2026` via `fmt_d()`. CSV and PDF exports mirror the IDs, readable dates and header labels (PDF column widths rebalanced).
- **Assets:** `admin.css?v=20261206b`, `admin.js?v=20261206b`; `room-details.php` loads `gallery.js?v=20261202b` (unchanged file).
- **Verified:** `verify.ps1` ALL GREEN (parity, lint, leak scan, routes, booking POST smoke, no log delta). In-app browser: login → Booking Register shows `Booking Number` / `BKNG-050` / `Dec 4, 2026 →`; Balance → `?bal=1` + note + empty state; Collected → `?paid=1` shows the row; booking proof opens in-page with caption "Proof of payment · …", scroll locked, Escape closes without navigation; rooms cover and the stacked gallery-over-modal popup both open above the modal; room-details lightbox lists 4 unique photos, next/close/synthetic-Escape work with focus return; an invalid Settings email produced a floating toast and zero `.set-alert`; Back to reports landed on the Reports hub. No database changes.

## [v0.21.6] — Owner/Admin/Staff roles, reject instead of unapprove, password policy, readable dates, friendlier form fields (2026-12-05)
**Why:** owner order — distinguish the owner's own account from manager accounts, stop un-approving approved users, enforce real password strength, standardise how dates read, and make the forms easier for non-technical staff.
- **Roles:** `admins.role` is now `ENUM('owner','admin','staff')` (guarded MODIFY in `install.php`; `database.sql`; live DB). The original `admin` account stays **Owner**; the create-account Role list now offers **Staff** (default) and **Admin** — Owner is never created from the form. New helpers `role_label()`, `is_admin()`, `require_admin()` (`admin/auth.php`). Users page is open to Owner + Admin; an Admin sees no action buttons on the Owner row and the server refuses such actions ("Only the owner can change the owner account."). Owner-only settings tabs and refunds are unchanged.
- **Row actions:** Unapprove is gone — approved users are only deactivated. Pending rows now show **Approve** (`#a-check`) and **Reject** (`#a-down` thumbs-down). Reject is owner-password protected (`data-guard="2"`), only works on pending rows, and permanently removes the account plus its photo. Active → Deactivate/Activate (`#a-power`) + Delete. Inactive → Activate + Delete.
- **Date/time format:** new `fmt_dt()` → "Jan 1, 2026 | 12:00 pm" and `fmt_d()` → "Jan 1, 2026" (`config/helpers.php`). Applied to Users (Created), Settings (nav footer, member since, last sign-in, recent sign-ins), Bookings (stay dates, hold expiry, payment history), Rooms (created, occupied-until, active-stay dates, availability date), Dashboard (today label, recent-activity feed). Report range labels and date-input values keep their existing formats.
- **Password policy:** `password_problem()` — min 8 characters **and** uppercase + lowercase + a number + a special character; numbers-only or letters-only passwords are rejected. Enforced server-side on Create account and Settings → Change password. Both forms carry a live `.pw-meter` (Poor / Fair / Good / Strong; Poor is red and explains what is missing). Demo login `admin` / `123` is unchanged for the presentation.
- **Settings → My profile:** the photo tile is now one big click target (avatar + "Choose a photo" + hint inside a single `<label for="photoInput">`); "Remove my current photo" moved outside the label. First/Last name auto title-case on blur, M.I. auto-uppercases and gains its period, the phone field reformats to `+63 9XX XXX XXXX` on blur/change (server still normalizes on save; email keeps native + server validation). The same helpers run on the Users create modal fields.
- **Assets:** `admin.css` → `?v=20261205m` (clickable photo tile, password meter).
- **Verified:** `verify.ps1` ALL GREEN (parity, lint, leak scan, routes, booking smoke checks, no log delta). Live: digits-only password rejected with the policy message and no row created; strong password created `admtest1` as **Admin / Pending**; pending sign-in showed the approval message; approve → sign-in worked; the active row shows Deactivate + Delete and no Unapprove; reject with a wrong password kept the account, correct password removed row + photo; Users markup shows `USR-001`/`USR-021`, Owner/Admin badges, `st-pending`, "Dec 5, 2026 | 11:53 pm"; Settings shows `set-avatar-pick` and the `setPwMeter`. Test accounts and photos removed; DB back to the single owner row.

## [v0.21.5] — Users approval workflow, readable register columns, proper action icons (2026-12-05)
**Why:** owner order — account creation must not grant access immediately; the owner approves new accounts, and the register needed scannable columns plus correct action icons.
- **Approval state:** new `admins.pending` (`TINYINT`, default 0; guarded ALTER in `install.php`, `database.sql`, live DB). Existing accounts are unaffected (not pending, still active). Create account now inserts `active=0, pending=1` and the toast/foot note say the account must be approved first.
- **Status model:** Pending (active 0 / pending 1) · Active (1/0) · Inactive (0/0). Only Active accounts can sign in.
- **Row actions:** Pending → **Approve** (`#a-check`, green). Active → **Deactivate** (proper `#a-power` symbol replacing the wrong curved-arrow icon) and **Unapprove** (`#a-down` thumbs-down → back to Pending). Inactive → **Activate** (power icon). Delete stays owner-password protected. Last-active-owner protection now also covers deactivate and unapprove.
- **Login gate:** with correct credentials, pending accounts see "This account is waiting for owner approval."; deactivated accounts see "This account is deactivated. Contact the owner."; wrong credentials keep the generic message and lockout.
- **Register:** columns are User ID · User · Full name · Email · Role · Status · Created · Actions. User ID is `USR-001` (zero-padded account id, so the existing `admin` is USR-001); Full name and Email are separate columns; the User cell is avatar + `@username`. Status filter gains **Pending**; "Inactive" now means deactivated only. Table uses `.users-grid` (`min-width:1040px`) inside the scroll pane.
- **Assets:** `admin.css` → `?v=20261205l` (pending badge, user-id style).
- **Verified:** `verify.ps1` ALL GREEN (parity, lint, 15-page leak scan, 13 routes, 4 booking POST smoke checks, no log delta). Live: created `pendtest` → stored active 0 / pending 1; login blocked with the approval message and no session; approve → sign-in works; unapprove → blocked again; approve + deactivate → "deactivated" message; Pending filter lists it (Inactive filter does not); markup shows USR-001/USR-020, Full name/User ID headers, `#a-power`, `#a-check`, `#a-down`, pending badge; deleting the test account removed both row and photo. Test account cleaned up.

## [v0.21.4] — Users: real identity + required photo, PH mobile numbers; Settings profile parity (2026-12-05)
**Why:** owner order — a staff account should carry the person's actual identity (First name, M.I., Last name, Email, Philippine mobile) and a photo, not only a username.
- **Database:** `admins` gains `first_name` (80), `mi` (10), `last_name` (80), `email` (120) plus the unique key `admins_email_uq`. Added idempotently in `install.php` (index guarded by `SHOW INDEX`), reflected in `database.sql`, and applied to the live DB. `admins.name` remains the display name, now composed automatically as `First M.I. Last`.
- **Create account (`admin/users.php`):** modal widens to full `.eavm` and becomes scrollable, with three sections — **Person** (first 4 / M.I. 2 / last 6 · email 6 / phone 6), **Photo** (required, jpg/png/webp ≤50 MB via `image_store` → `assets/images/profiles/`, 600 px), **Sign-in details** (username / password / role). Server checks: names required, valid unique email (clear message), username pattern, **Philippine mobile** accepted as `09XXXXXXXXX`, `639XXXXXXXXX` or `+63 9XX XXX XXXX` and stored normalized `+63 9XX XXX XXXX`, photo upload required. New helpers `admin_full_name()` + `ph_phone()` in `config/helpers.php`.
- **Users list:** shows the email under `@username`; search now matches username, name and email; deleting an account also deletes its profile photo file.
- **Settings → My profile:** replaces the free-text Display name with First / M.I. / Last / Email and applies the same PH-mobile rule; saving recomposes `name` and checks email uniqueness excluding the current account. Photo behavior unchanged (optional there, required only at creation).
- **Heads-up:** the existing `admin` account has no stored names/email, so the first profile save asks for them; no values were invented.
- **No asset version bump** (no CSS/JS edits).
- **Verified:** `verify.ps1` ALL GREEN (parity, lint, 15-page leak scan, 13 routes, 4 booking POST smoke checks, no log delta). Live: created `testuser1` through the real form — stored `Test M. User`, `+63 917 123 4567`, photo in `assets/images/profiles/`; duplicate email and bad phone both blocked with the intended messages and left no orphan file; search by email found the row; deleting the account removed both the row and its photo; Settings shows the new fields and rejects blanks/invalid phone without writing. Test account removed afterwards.

## [v0.21.3] — Add/Edit record modals: shared `.eavm` shell, sections, 12-column grid (2026-12-05)
**Why:** owner order — the Add/Edit pop-ups were structurally loose (headers and labels drifted, fields sat in uneven rows). Restructure all of them to a modern, consistent record-form pattern; **no new inputs, no field renames, server contract unchanged**.
- **New shared modal system (`.eavm`), scoped to `body.theme-paper`:** icon header on an ocean gradient tile + uppercase eyebrow + serif title + subtitle; grouped sections (`.eavm-sec`) with an ocean section title and optional hint; a 12-column field grid (`span-3/4/6/8/12`); uppercase micro labels; required asterisk drawn by CSS (`label:has(+ [required])::after`) so no markup gained text; dashed cream file fields with an ocean `::file-selector-button`; `.eavm-gallery` / `.eavm-thumb` check-to-remove photo tiles; `.eavm-note` callouts; sticky `.eavm-foot` with a plain-language note and pill actions; `.eavm-sm` (560 px) for short forms. ≤640 px collapses to one column, hides the footer note and stretches the actions.
- **Coverage — five record modals rebuilt:**
  - **Rooms · Add room** (`#newRoom`): "Unit details" (name 6 / colour 3 / capacity 3 · price 4 / bed 8), "Photos" (front 6 / cover 6 required · gallery 12), "Description & amenities" (description 12 · amenities 6 / package note 6); footer note "New rooms start as Pending until you approve them."
  - **Rooms · Edit room** (`#editRoom`): same sections; existing photos become `.eavm-thumb` tiles with Remove checkboxes; still scrollable.
  - **Users · Create account** (`#newUser`, `.eavm-sm`): one "Sign-in details" section, `autocomplete="off"` / `new-password` on the password.
  - **Booking · New walk-in** (`#newBook`): "Stay" (room 6 / in 3 / out 3 · guest 4 / phone 4 / guests 4) and "Payment" (type 6 / method 6 · proof 12 required); footer note "Saving marks the payment verified and blocks the dates."
  - **Booking · Edit booking** (`#e{id}`, `.eavm-sm`): "Stay" section, ids suffixed, money split called out in an `.eavm-note`.
- **Deliberately untouched:** view/record, record-payment, cancel/refund, receipt and the two-step guard modals (they are confirmation surfaces, not record forms). All original `name=` attributes and hidden fields are byte-identical.
- **Assets:** `admin.css` → `?v=20261205k` (no JS change).
- **Verified:** `verify.ps1` ALL GREEN (parity 38 files, lint, 15-page leak scan, 13 routes, 4 booking POST smoke checks, no log delta). Live DOM/CSS: all five modals carry the `.eavm` shell; every original field name confirmed present; 12-col spans resolve (6→205, 3→97, 4→133, 8→277 px); required marker computed `" *"`; gallery check styling applies; at 510 px the body scrolls (413/1541 px) with one column and hidden footer note.

## [v0.21.2] — Rooms front photo + scrollable edit modal, renamed image library (2026-12-05)
**Why:** owner review — the Edit Room modal clipped its lower fields with no scrollbar, the Cover column showed a bed photo instead of the unit's front door, and the image files were renamed in the asset folder so every old reference had to follow.
- **Edit/add modal scroll:** `.modal-dialog-scrollable` was defeated because the `<form>` inside `.modal-content` was the growing flex item. Scoped CSS makes the form the column flex child (`min-height:0`), so the body now scrolls (live: 475 px viewport, 1558 px content) in both Add and Edit Room.
- **New `rooms.profile_image`:** a dedicated front/outside photo. The Add and Edit Room modals have a **Front photo (room profile)** file field (`image_store`, 2000 px, same 50 MB pipeline); it becomes the Cover thumbnail in the Rooms register and on every guest surface. Falls back to `image_urls` when empty. Deleting a room now removes the front photo file too.
- **Guest covers use the front photo:** new `room_cover($room)` helper in `config/helpers.php`; used by `index.php` room cards, `rooms.php` stay cards, all three booking picker/summary spots and `room-details.php` cover, plus `booking-success.php` receipt.
- **Renamed image library applied end to end:** DB `rooms` / `room_images` paths remapped to the descriptive filenames (e.g. `Room 1 Front View.jpg`, `Room 2 Front View .png`, `Eavs Homestay Outside View angle 1/2.jpg`); `install.php` seeds and `database.sql` updated (`profile_image` column added). Landing mosaic, amenity tile, all guest heroes/preloads and the admin login background now point at the new names. Logo and promo poster files stay out of the gallery.
- **Assets:** `admin.css` → `?v=20261205j`.
- **Verified:** `verify.ps1` ALL GREEN (parity 38 files, lint, 15-page leak scan, 13 routes, 4 booking POST smoke checks, no log delta). Live browser: edit modal scrolls; every DB and page image path returns 200; admin thumbnails render the front views (1284 / 385 px); created a temporary room with cover + front photo, confirmed the list used the front photo, deleted it — row and both uploaded files removed. Landing/rooms/room-details/booking picker all show the front views.

## [v0.21.1] — Rooms register: readable columns, frozen room columns, view-only KPI pop-ups (2026-12-05)
**Why:** owner review of Rooms — the table was hard to scan (description crammed under the name, "Cap / Price" merged, a cryptic "1 active" chip), and the two inventory KPIs dumped the admin onto other pages.
- **Table:** `#` → **Room Number**, `Room` → **Room Name**, and Description / Capacity / Price are now their own columns. Wide layouts scroll horizontally; Room Number, Cover and Room Name are frozen (sticky) so they stay visible, matching the Booking register pattern.
- **Status column:** the per-room booking count chip ("1 active") is gone; the column now reads **"This Room is Activated"** / **"This Room is not activated"** with a colored dot. Same language in the See-details modal.
- **Free Tonight KPI:** no longer jumps to the Dashboard. The card opens a view-only "Rooms free tonight" modal listing every unit — rate, capacity, and Free tonight / Occupied (guest + until-date) — for today's date.
- **Active Stays KPI:** no longer jumps to Booking. The card opens a view-only summary of confirmed + checked-in stays (guest, room, dates, status), each row with a **Booking desk →** button (pre-filtered to that guest/status) and a footer button to the Booking dashboard. No mutations from the modal.
- **Total Stays helper:** the cryptic `Room 1 · 4 · Room 2 · 2` foot is replaced with "Every booking ever made, all rooms combined".
- **Guard password:** the browser's native reveal eye is hidden inside the confirm-with-password modal (Edge showed it beside our own toggle — two eyes).
- **Assets:** `admin.css` → `?v=20261205i`.
- **Verified:** `verify.ps1` ALL GREEN (parity, lint, leak scan, routes, 4 booking POST smoke checks, no log delta). Live browser: table headers/rows correct, both modals open with real data and filtered Booking links, scroll test pinned the three frozen columns (scrollLeft 400 → same left offsets), no `?>` leak.

## [v0.21.0] — System Settings: profile, homestay, booking rules, alerts, preferences, system health (2026-12-05)
**Why:** owner order — build a real Settings module, starting with a profile photo + editable account info, then everything the system actually needs, with room to tweak after review.
- **New page `admin/settings.php`** (Settings link at the bottom of the admin rail): six server-rendered tabs (`?tab=`) — My profile, Homestay, Booking rules, Alerts & access, Preferences, System health. Tabs stack into a 3×2 grid ≤991 px and 2×3 ≤575 px so none hide behind a horizontal scroller.
- **My profile (everyone):** display name, username (validated + unique), phone, profile photo (jpg/png/webp ≤50 MB, GD-shrunk to 600 px, stored in `assets/images/profiles/`) with preview + remove option, and password change (current password required). The display name, photo and initial appear in the admin strip and sidebar account chip.
- **Homestay (owner):** name, short description, address, phone, email, optional Facebook URL. Wired into the guest footer, landing contact card and terms contact line; empty email/Facebook simply disappear.
- **Booking rules (owner):** check-in/check-out times, reservation fee (₱0–50,000), date hold (1–168 h). These now drive `booking.php` (server text, hero chip, JS `RESFEE`), `booking-success.php`, `rooms.php`, `room-details.php`, `index.php`, `terms-content.php` and the 24 h expiry SQL — no more hardcoded constants on guest pages. Refunds on old bookings keep the fee stored on the booking.
- **Alerts & access (owner):** bell toggles for payments to verify / arrivals / departures; failed sign-ins allowed (3–10), lockout wait (10–600 s), idle sign-out (0–240 min). Login lockout and `admin/auth.php` idle timeout read these; Recent sign-ins lists each account's `last_login_at`.
- **Preferences (per account):** Reduce motion (adds `body.reduce-motion`, disabling admin rise-in/count-up) and post-login start page (Dashboard or Booking desk).
- **System health:** GD status, upload-folder writability, DB connection, free disk, plus version/rooms/bookings/accounts/ledger/photo totals and a collapsed Technical details block.
- **Data:** new `settings` key/value table (16 seeds) and `admins.name/phone/photo/reduce_motion/start_page/last_login_at`; `database.sql`, `install.php` and `tools/migrate-v0.21-settings.php` all idempotent. `config/helpers.php` adds `setting*()`, `policy_fee()/hold/check-in/out`, `site_info()`, `phone_href()` with constants as offline fallbacks. Admin config requires switched to `require_once` so `auth.php` can preload db/helpers safely.
- **Unchanged:** booking contract, overlap guard, money ledger, terms gate, proof rules, reports. No page passes `navi`/`'ocean'`; settings CSS is scoped to `body.theme-paper`.
- **Assets:** `admin.css` → `?v=20261205h`, `admin.js` → `?v=20261205c`.
- **Verified:** `verify.ps1` ALL GREEN (parity incl. settings/auth, lint, 15-page leak scan incl. all six tabs, 13 routes, guest/overlap/terms/walk-in POST smoke, no log delta). Live in-app browser: fee 1,000→1,200 + hold 24→48 immediately showed on `booking.php` (`RESFEE 1200`, “48h date hold”, 48-hour note) then restored; homestay phone/Facebook propagated to landing contact + footer then restored; profile photo uploaded, shown in strip/Users, removed (file deleted); display name changed and restored; password 123→1234→123; start page → bookings verified on re-login, reduce-motion class applied, then restored; payment-notification toggle removed the bell dot and restored it; all six tabs render clean. Test values all reverted in DB.

## [v0.20.1] — Dashboard refinements: quieter header, date-range analytics (2026-12-05)
**Why:** owner review of the v0.20 Dashboard — remove the header action buttons and the wood dashes before eyebrow labels, and replace the fixed analytics presets with real start/end dates.
- **Header:** the Dashboard masthead no longer prints “View site” / “Booking desk”; only the notification bell and account chip remain. Other pages never used those buttons.
- **Section labels:** the wood dash before `EAV'S HOMESTAY` and every `.eyebrow` (Front desk, Operations, Money, Capacity, Latest) is gone — the `::before` rules are disabled in the paper theme.
- **Revenue card:** 3m/6m/12m pills replaced by From/To date inputs + Apply. Payments are grouped per month between the dates (payment date), the subtitle shows the exact range, and the right-hand total is the net for that range. Reversed ranges swap automatically; ranges are capped at 24 months for chart legibility (label thinning + hidden point values beyond 12 points).
- **Occupancy card:** 30d/60d/90d pills replaced by From/To dates. Booked nights are intersected with the inclusive range and divided by active rooms × range days; KPI title follows the chosen length (“Occupancy · 5 days”). Capped at 366 days; reversed ranges swap.
- **Interaction:** each card preserves the other card’s range and the timeline window; timeline Prev/Today/Next keep all four dates. No schema, route or booking-logic changes.
- **Assets:** `admin.css` → `?v=20261205e`.
- **Verified:** `verify.ps1` ALL GREEN. CDP at 1440/390: 0 head buttons, eyebrow `::before` content/display `none`, defaults 2026-07-01→2026-12-05 (6 points, ₱23,000 net) and 2026-11-06→2026-12-05 (30 days, 4%, 5/120); custom revenue → 3 points; custom occupancy 5 days → 10%; reversed range swapped; 0 page overflow, 0 failed page requests.

## [v0.20.0] — Coastal Editorial applied to every admin page (2026-12-05)
**Why:** the owner approved the Coastal Editorial pilot (“now thats much better”) and ordered it everywhere — no admin page left on the old skin.
- **Shell:** all eight pages now call `admin_shell_open(...,false,false,'paper')` — Dashboard, Booking, Rooms, Users, Reports, Booking Register, Revenue, Occupancy. Navi and `theme-ocean` remain in `admin.css` but no page passes them anymore (dormant).
- **New surface coverage:** filter panel now opens flush right (was overflowing on paper), dropdown menus paper with cream hover, checkboxes/radios ocean, outline buttons wood-tinted, Bootstrap `text-success`/`text-danger` retinted to the palette, report tables get cream headers with ocean labels, paper tfoot and soft row rules, summary `.rs-box` paper cards, `.report-card` hub cards with wood hover, `.report-pill` segmented control (active = ocean), booking-history timeline in the view modal, gallery thumbs on cream.
- **Mobile fix:** Rooms and Users listings (`min-width:900px` inside `.table-responsive` under 861 px) now scroll sideways instead of crushing six columns into 324 px. Page-level overflow stays 0.
- **Unchanged:** server contract, queries, CSV/PDF exports, money ledger, guards, modals. All v0.20 CSS is appended after the v0.19 block and scoped to `body.theme-paper`.
- **Assets:** `admin.css` → `?v=20261205d` (`admin/layout.php`).
- **Verified:** `verify.ps1` ALL GREEN. Headless Edge + CDP (1440 + 390) on all 8 pages: body `theme-paper`, canvas `#F5EFE2`, strip/cards `#FFFDF8`, table head `#F4ECDC` / ocean labels, `hasThemeBg:false`, 0 console exceptions, 0 page overflow; rooms filter panel `right 1256 ≤ 1440`, booking filter `right 1230`, paper modals with cream footers and booking-history timeline `#E8DDC9`; revenue summary ₱12,000/₱0/₱12,000/₱8,000; mobile tables scroll internally (900 px vs 324 px pane). A transient `ERR_CONNECTION_REFUSED` flood from the reused headless profile did not reproduce with `Network.enable` — 0 failed requests on re-run.

## [v0.19.0] — Coastal Editorial light pilot: Dashboard + Booking (2026-12-05)
**Why:** the owner rejected the v0.18 dark glass pilot — it read as a separate tech theme, not the light landing site. This round replaces it on the same two pages with a light “coastal editorial” direction the owner picked from three options: cream paper, white cards, ocean rail, wood accents, serif numerals.
- **Shell:** `admin_shell_open(...,false,false,'paper')` → `body.theme-paper` with no `.theme-bg` or `navi`. Cream canvas `#F5EFE2` with soft radial washes; ocean gradient rail (`#0B4C7E → #062C4A`) with a wood hairline and a cream active pill; paper masthead strip (20 px radius, wood rule eyebrow) with “View site / Booking desk” pill actions and a greeting headline (“Good morning, Admin · Saturday, December 5, 2026 · 4 rooms · ocean-view ops”).
- **Dashboard:** editorial KPI cards — left-aligned uppercase label, muted foot note, serif ink number (`₱` in smaller size for money), quiet tinted icon badge (cyan/green/wood tones), wood foot rule, hover lift + wood border. “Today at a glance” tiles, timeline, occupancy donut and recent activity restyled to paper/cream with ocean accents; recent activity is a two-column feed above 1200 px. Revenue chart recolored to ocean on paper with a warmer grid and fixed label clipping (top padding 14 → 26 px, label y clamped to ≥ 12).
- **Booking:** sticky cream toolbar with live status-count chips (`?filter=`), cream table header with ocean labels, paper rows with cream hover, ocean/wood client-column highlight, retinted Bootstrap badges (ocean primary, green success, red danger, amber warning, muted secondary), guest avatar tints, softened alerts and paper modals with cream footers.
- **Motion:** the v0.18 pilot motion (KPI count-up, one-time card rise-in) is now scoped to `body.theme-paper` as well; still reduced-motion gated, still with final values in the HTML.
- **Fix:** base `body.modal-open` forced dark backgrounds onto `.ad-card.glass`, `.kpi-card` and `.head-strip`; a higher-specificity `body.theme-paper.modal-open` rule keeps the paper surfaces while a modal is open.
- **Unchanged:** server contract, queries, money/ledger, overlap guard, terms gate, table columns, filters and modals. All new CSS is appended at the end of `admin.css` and scoped to `body.theme-paper`; other admin pages stay plain Navi. v0.18 `theme-ocean` rules remain dormant.
- **Assets:** `admin.css` + `admin.js` → `?v=20261205b` (`admin/layout.php`).
- **Verified:** `verify.ps1` ALL GREEN (parity, lint, 10-page leak scan, 11 routes, booking/overlap/terms/walk-in POST smoke, no Apache log delta). Headless Edge + CDP at 1440 and 390: body `theme-paper`, canvas `#F5EFE2`, cards `#FFFDF8`, 20 px radius, ink serif KPIs, wood eyebrow `#9A7B3F`, ocean rail gradient, sticky toolbar, ocean active chip, cream table header `#F4ECDC`, 9 register rows, `?filter=verify` → 1 row, 0 horizontal overflow at both widths, 0 console errors/exceptions, chart top label fully visible after the padding fix.

## [v0.18.0] — Deep Ocean Glass v2 pilot: Dashboard + Booking (2026-12-05)
**Why:** the owner asked to see the dashboard brought up to the guest site's design language — modern dashboard practices, motion, and a theme that matches the landing page — with Dashboard and Booking as the pilot before a rollout decision.
- **Landing language inside the glass:** warmer cream-tinted panels (`--gl-panel-warm`), landing-style uppercase wood `.eyebrow` labels, serif numerals, cream KPI icon badges with a wood foot rule, and a cream pill “New booking” CTA. The scrim behind the shell was lightened and warmed (ocean + cyan/wood glow) so it reads as the same brand rather than a separate tech theme.
- **Front-desk brief:** new “Today at a glance” card under the KPIs — arrivals, departures and payments to verify, each a working filter link with guest names. When nothing is due today it shows the next scheduled arrival/departure date instead of a dead “Nothing due”.
- **Booking register:** sticky toolbar that stays in reach while the table scrolls; live status chips (All · To verify · Confirmed · Checked in · Checked out · Completed · Declined) with real server-side counts; guest initials avatars; and a proper empty state with a “Clear filters” link.
- **Motion (pilot-scoped):** KPI numbers count up once, cards rise in with an 80 ms stagger, the revenue line draws and the occupancy donut sweeps. All of it is gated by `prefers-reduced-motion`, limited to `body.theme-ocean`, and the final values are always in the HTML — nothing depends on JS to be readable. A `setTimeout` snap was added because rAF pauses in background tabs.
- **Data honesty:** all counts stay SQL-driven (`bookings`, `booking_events`); no fabricated values. DEMO- rows were reseeded for the walkthrough (`tools/seed-demo.php`); owner booking #1 was not touched.
- **Server contract unchanged:** no POST field, money, overlap-guard, terms or modal logic changes. Other admin pages still render plain Navi.
- **Assets:** `admin.css` + `admin.js` → `?v=20261205a` (`admin/layout.php`).
- **Verified:** `verify.ps1` ALL GREEN (parity, lint, leak scan, 11 routes, booking/overlap/terms/walk-in POST smoke, no log delta); headless Edge + CDP at 1280 and 390: `navi theme-ocean` body, KPIs reach final values, chips navigate and mark active, toolbar `position:sticky`, cream CTA shape, 9 guest avatars, empty state, verify-payment modal opens centered and closes on Cancel and a real Escape, 0 horizontal overflow, 0 console errors.

## [v0.17.1] — Admin login polish + sign-out toast (2026-12-03)
**Why:** the admin card was a plain white box with unlabeled fields, and logging out dropped staff back with no confirmation.
- **Shared auth card:** cream background, 4 px wood top edge, wood ring around the logo, softer ocean shadow and a 350 ms rise-in (disabled under `prefers-reduced-motion`). Styled once in `style.css` for both `/admin/login.php` and the landing Admin curtain, so the two entry points match exactly.
- **Inputs:** inline user/lock icons, warm ocean focus ring, a keyboard-accessible show/hide password button (`aria-pressed` + label/icon swap) and a Caps Lock hint.
- **Fix (double eye):** the browser's native password-reveal/autofill controls sat on the same spot as our eye. Hid `::-ms-reveal`, `::-ms-clear` and `::-webkit-credentials-auto-fill-button` inside `.auth-field`, and forced `.pw-toggle svg[hidden]` to `display:none`, so only one eye ever shows. Also fixed the icon swap: `.hidden` on an SVG only sets a JS property (the attribute never changes), so both scripts now use `toggleAttribute('hidden', …)`.
- **Feedback:** Login disables and reads “Signing you in…” on submit. The 5-attempt lockout now renders a live countdown (“Try again in 0:28”), disables the button until zero, then restores it; the countdown toast is exempt from the 4 s auto-dismiss. With JS off the form and the static lock message still work.
- **Sign-out:** `admin/logout.php` redirects to `login.php?out=1` (the session is already destroyed, so a query flag instead of `flash()`) and the page shows a green “You're signed out. See you soon.” toast.
- **Assets:** `style.css` → `?v=20261203c` (header, footer, login, terms), `main.js` → `?v=20261203b` (footer).
- **Verified:** `verify.ps1` ALL GREEN; headless Edge + CDP at 1280, 390 and 320 px: cream/wood card computed, icon padding, reveal toggle round-trip, “Signing you in…” disabled state, invalid-credential toast, live lockout 0:28 → 0:26 with disabled button, signed-out toast, real `admin/123` login from both the page and the curtain → dashboard “Welcome back, admin.”, logout → `login.php?out=1`, 0 horizontal overflow at 320/390, no console errors.

## [v0.17.0] — Header interactivity + mobile audit (2026-12-03)
**Why:** the header was static, and a six-width audit found the landing hero copy flush against the screen edge on phones plus a wrapped header at 320 px.
- **Scroll state:** `.eav-nav` gains `.is-scrolled` after 24 px (`main.js`, rAF-throttled). It turns frosted white with a soft ocean shadow; nav height never changes, so no content jump. `@supports` fallback stays solid.
- **Active links:** animated wood underline sweeps on hover/focus; the current page (Rooms, Booking) is underlined, and the landing page highlights About Us / Activities / Contact as their sections cross the viewport midline (scroll listener, no library). “Home” is active at the top. On mobile the active row gets a cream pill instead.
- **Mobile menu:** replaced the Bootstrap icon with three cream bars that morph into an X via `aria-expanded`; the menu closes on link tap, Escape, or any tap outside the nav (Admin link still opens the curtain). Book Now's arrow nudges 3 px on hover. All transitions disable under `prefers-reduced-motion`.
- **Mobile fixes:** `.telly-hero .content` keeps `clamp(1rem,3vw,1.5rem)` side padding (the `padding:4rem 0` shorthand had zeroed it — landing and Terms heroes were flush to the edge). Under 360 px the brand font/logo and nav padding shrink, so the header stays one 59 px row instead of wrapping to 105 px.
- **Assets:** `style.css` + `main.js` → `?v=20261203a` (header, footer, login, terms).
- **Verified:** `verify.ps1` ALL GREEN; headless Edge + CDP at 320/360/390/414/480/768 and 1440: 0 horizontal overflow, hero text 16–23 px from the edge, header one row, scrolled shadow active, scrollspy Home → Activities → Contact, underline `scaleX(1)`, menu `aria-expanded="true"` + X morph, Escape/outside close, Admin link opens the curtain and closes the menu, Rooms/Booking highlight correctly, no console errors. Terms page also checked at 320/360 (0 overflow, hero padded).

## [v0.16.7] — Rooms & Booking redesign (2026-12-02)
**Why:** Rooms and Booking were the last two guest pages still on the old template layout. This round turns Rooms into a browsable list and Booking into a guided checkout, using light vanilla JS only — no new libraries.
- **Rooms hero + toolbar:** the existing photo hero stays (crumb, lead, units/from-price/free Wi-Fi chips, CTA). Below it, a sticky control bar (top 62 px, cream + blur) carries filter chips — All stays / Couples / Groups / Free scooter — a sort select (Recommended / price low→high / price high→low) and a live “N stays” count. A filter with no matches reveals an empty state with “Show all stays”.
- **Stay cards:** 16/10 cover with a price chip and free-scooter badge, hover cross-fade to the second room photo when one exists, bed/capacity/check-in meta, description, up to four amenity chips (+N more), and aligned View details / Book buttons. All content still comes from `rooms`, `room_amenities()`, `room_bed_label()` and `room_photos()` — no per-room branches. Progressive: with JS off every card is visible and both links work.
- **Booking guided layout:** hero + three numbered panels — **1 Choose your stay** (native radio room cards + facts chips), **2 Your details** (dates, nights pill, guest stepper 1–12, inline availability), **3 Payment** (Advance/Full segmented control, Cash/GCash/Maya/Bank cards, proof dropzone with image preview, terms box). A sticky summary card (inline above the form on mobile) shows room, dates, guests, nights × rate, total, ₱1,000 fee, balance and terms state; all totals are also server-rendered so JS-off still shows them.
- **Bug fixed during UI testing:** the inline availability function was overwritten by `main.js`’s global `checkAvail` (which early-returns on `#bookForm`), so the live check never ran. Renamed to `bookingCheckAvail()` and wired all listeners to it.
- **Server contract unchanged:** same POST fields (`room_id`, `check_in`, `check_out`, `guest_name`, `phone`, `num_guests`, `payment_type`, `payment_method`, `proof`, `agree_terms`), 24 h hold, immediate `Confirmed/Unpaid`, overlap guard still inside `begin_transaction` + `SELECT … FOR UPDATE`, digital proof required / cash optional, server-side terms gate, `money_event(...'created')` ledger call. `#agreeChk` keeps no `name`; the hidden `agree_terms` is synced by `syncAgree()`, and the terms modal stays inside `booking.php` so input is never lost.
- **Assets:** `style.css`, `motion.js` bumped to `?v=20261202d` (header, footer, login, terms). No new files.
- **Verified:** `verify.ps1` ALL GREEN (36-file parity, 11 routes, guest POST + overlap + terms + walk-in smoke, no log delta); headless Edge + CDP at 1440×900 and 390×844: filters/sort/count, 0 horizontal overflow, room switch + live availability (“Available. 2 nights · ₱6,000.00 total”), GCash proof required + preview, Cash proof optional, guest stepper, terms-block toast, and a real submit that created a `Confirmed/Unpaid` row and redirected to `booking-success.php?id=…` (test row deleted, no console errors).

## [v0.16.6] — Booking form autofill off (2026-12-02)
- Added `autocomplete="off"` to `#bookForm` and the Full Name / Phone fields, plus `inputmode="tel"` on Phone. Browsers are now asked not to offer saved names or numbers while a guest fills the booking form. Field names, validation, routes and stored data are unchanged.
- **Limitation:** a website cannot delete autofill entries the browser already saved. Guests who still see old entries can clear them in their browser’s Autofill settings; the form will not invite new saves.
- **Verified:** `verify.ps1` ALL GREEN; the rendered booking form contains the new attributes.

## [v0.16.5] — Footer credit cleanup (2026-12-02)
- Removed “• BSIT SIA 101 Project • Offline-ready” from the shared guest footer (`includes/footer.php`); it now reads “© 2026 EAV's Homestay”. No layout, asset or data changes.
- **Verified:** `verify.ps1` ALL GREEN; footer renders on the guest pages with no leaked PHP tags.

## [v0.16.4] — Landing KPI cards (2026-12-02)
**Why:** the “Our Place in Numbers” block read as one four-cell table. These are the landing page’s quick proof points, so each now stands as its own card with a matching icon and a quiet motion cue.
- **Four KPI cards:** `.kpi-grid` / `.kpi-card` replaces `.stat-band`. Each card uses a cream icon badge + serif ocean value + uppercase label: house = Cozy Units, price tag = Per Night, guests = Guests Capacity, calendar-check = Direct Booking. Values still come from `rooms` (`$nRooms`, `peso_compact($minPrice)`, `$totalCap`, 100%); no hardcoded prices or room counts.
- **Lightweight motion:** `motion.js` now counts `[data-count-to]` values from 0 over 900 ms with an ease-out once the card enters the viewport. Prefix/suffix attributes keep `₱`, `k` and `%` intact; final values are already in the HTML, so JS-off and reduced-motion visitors see the real numbers immediately.
- **Hover:** 4 px lift, ocean-tinted shadow, wood border, icon badge fills ocean/cream, and a 3 px ocean accent bar grows from the left. Touch layouts keep the static state.
- **Responsive:** 4 columns on desktop, 2×2 below 992 px, tighter padding/icon sizes below 576 px; labels reflow without overflow (390 px tested).
- **Assets:** `style.css?v=20261202c` (header/login/terms) and `motion.js?v=20261202c` (footer/terms). `gallery.js` stays at `20261202b`; no new files.
- **Verified:** `verify.ps1` ALL GREEN (36-file parity); `php -l index.php`; `node --check motion.js`; headless Edge + CDP at 1440×900 and 390×844: 4/2 columns, 0 horizontal overflow, hover computed `translateY(-4px)` + ocean icon fill, count-up sampled 0 → 2 → 4, ₱0k → ₱2k → ₱3k, 1 → 12 → 21 → 22, 5% → 53% → 94% → 100%.

## [v0.16.3] — Landing page photo story + lightbox (2026-12-02)
**Why:** the landing page still read like a template. Its “gallery” mixed a logo square and a promo poster in with property photos, the image blocks used different heights and crops, room cards did not line up, and guests could not inspect a photo. This round makes the pictures the structure, not decoration.
- **Real-photo mosaic:** replaced the four-image About row with a 4-column bento of six property/room photos — exterior 528041068 (2×2 feature), Room 2 bedroom/living, Room 1 dining/bedroom, and a 2×1 wide Room 2 interior — plus a cream “Comfort is already included” tile. The logo and promo poster are no longer presented as photos. Desktop 4 columns, tablet/mobile 2 columns; the feature still spans 2×2.
- **Lightweight lightbox:** new local `assets/js/gallery.js`. Every photo is a normal link to its full image, so JS-off still works; with JS it opens a dark viewer with caption, sub-caption, counter, prev/next arrows, Escape/Arrow keys, Tab focus trap, click-outside close, swipe on touch, body-scroll lock and focus return. Seven photos are in the set (six mosaic + the amenity image). No new library.
- **Hero:** added a short lead, three meta chips (units / from-price / free Wi-Fi), put **Book Now** first, and added a quiet “Scroll to explore” cue. The hero photo now uses the same editorial treatment as the rest of the page.
- **Aligned sections:** new `.section-head` system (kicker + serif title + lead, split or centered), consistent `.section` rhythm, full-bleed amenity photo with click-to-enlarge, and a full-bleed contact band with a cream contact card. `id="contact"` moved from the footer to the contact band so the nav lands on the section; the footer keeps the contact details.
- **Amenities fix:** Free Wi-Fi is now a permanent tile instead of disappearing whenever the scooter tile rendered. Room 1’s free scooter is a separate note under the grid.
- **Room cards:** equal-height flex cards, 4:3 cover with hover zoom, price chip, free-scooter badge, bed label, first three database amenities as chips (+N more), and aligned Details/Book actions. All content still comes from `rooms` / `room_amenities()` / `room_bed_label()` — no per-room branches.
- **Booking bar:** cream panel with a centered header and a 4-field + button grid (2 columns on tablet, 1 on mobile), plus the reservation-fee note.
- **Assets/verify:** `style.css?v=20261202b` (header/login/terms), `gallery.js?v=20261202b`. `tools/verify.ps1` parity now includes `assets/js/gallery.js` (36 files).
- **Verified:** `verify.ps1` ALL GREEN; `node --check assets/js/gallery.js`; headless Edge + CDP full-page captures at 1440×900 and 390×844; 0 unrevealed motion blocks after scrolling; lightbox opened at 1/7, ArrowRight advanced to 2/7, Escape closed and focus returned to “Open photo: The blue-roof bungalow”.
- **Heads-up:** “Room 3 - Garden Unit (TEST)” and “Room 4 test” are still `active`, so the new room cards show their test images, including the AI poster cover. No data was changed. Deactivate or rename them in Admin → Rooms before the demo if they should not be public.

## [v0.16.2] — Round 4 subtle motion for a smooth demo (2026-12-02)
**Why:** the pages were static while scrolling; the demo needs a little movement to feel polished, but not slow, distracting, or dependent on a new library.
- **Hero drift:** `.telly-hero img.bg` slowly scales `1.001 → 1.04` over 18 seconds, then stops (no infinite loop). Every guest hero uses it; the image stays clipped by the existing `overflow:hidden`.
- **Hero copy rise:** eyebrow, headline and supporting line fade/rise in with staggered delays. The animation ends at `transform:none`, so nothing is left offset.
- **Scroll reveals:** a new local `assets/js/motion.js` (1.7 KB) marks only below-the-fold `[data-motion]` blocks with `.motion-pending`, then reveals each one once through `IntersectionObserver`. `[data-motion-stagger]` groups get 80 ms steps. Applied to Home sections, stats, room cards, booking bar and contact; Rooms cards; the Room Details card; and Booking's two form cards plus details card. Admin pages are untouched.
- **Safe by default:** if JS is off, the file fails, or `prefers-reduced-motion: reduce` is set, nothing is hidden and no hero animation runs. An 8-second fallback reveals anything the observer missed. Only `opacity` and `transform` animate.
- **Assets:** `style.css?v=20261202`, `motion.js?v=20261202` (header/footer/login/terms updated). `tools/verify.ps1` parity now also covers header, footer, terms, style.css, main.js, motion.js and admin/login (35 files).
- **Verified:** `verify.ps1` ALL GREEN; `node --check` passes; headless Edge + CDP with real scrolling showed 16 blocks queued at load → 2 revealed after `scrollTo(0,1800)` → all 16 revealed at the bottom; reduced-motion flag and JS-disabled runs both produced 0 queued and 0 hidden.

## [v0.16.1] — Round 3 image delivery for a smooth demo (2026-12-02)
**Why:** the home hero is ~614 KB and the shared inner-page hero is ~796 KB; every gallery and room photo was requested immediately, even far below the fold, so the first screen competed with ~2 MB of images on a slow connection. The room-details cover also had no reserved height, so text jumped when it arrived.
- **Hero preload:** `includes/header.php` accepts an optional `$preloadImage` and emits `<link rel="preload" as="image" … fetchpriority="high">` before the stylesheets. `index.php` preloads the ocean hero (528041068); `rooms.php`, `room-details.php`, `booking.php` and `terms.php` preload the shared lawn hero (526532030). Each hero `<img class="bg">` also carries `fetchpriority="high" decoding="async"`, so the LCP photo starts first and is not fetched twice.
- **Below-the-fold images are lazy:** `loading="lazy" decoding="async"` added to the home gallery/amenities/room cards/contact photo, room cards and thumbnails, room-details gallery, the booking JS thumbnail template, and admin proof/gallery/cover images (modals load theirs when opened). The initial screen now downloads the hero, logo and CSS, not the whole gallery.
- **Layout shift:** the room-details cover now carries its real `width`/`height` from `getimagesize()` (fallback 1600×1200). CSS still renders it at `width:100%` / `height:auto`, so appearance is unchanged but the browser reserves the correct box before the photo arrives. Room cards (`height:260px`) and galleries (`aspect-ratio:4/3`) already reserved their space.
- **No CSS/JS asset edits**, so `?v=` stays as-is. Verified over HTTP: each of the five pages returns its preload + two `fetchpriority="high"` hints; home renders 10 lazy images, rooms 8, room-details its gallery; `verify.ps1` ALL GREEN.
- **Limitation:** the two heroes are still the full-size originals (614 KB / 796 KB). Resized/WebP copies would cut LCP further but change the owner's photo files, so they need explicit approval before Round 4.

## [v0.16.0] — Round 1 security hardening for a public demo (2026-12-02)
**Why:** the system is being prepared for a free-host demo. `install.php` could be opened publicly (it resets the admin password to `123`), there was no root `.htaccess` (SQL dumps, docs and dev scripts were downloadable), the admin session cookie was not hardened, and login had no attempt limit. The owner deliberately keeps `admin/123` for demo sign-in.
- **Root `.htaccess`:** denies `tools/`, `_backup_original_*`, `Images of the Place/`, `*.sql|md|log|ini|ps1|zip|…` and dotfiles; disables directory listing; sends `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy` and a self-only CSP (`'unsafe-inline'` kept because the app uses inline scripts/styles; still no CDN).
- **`install.php` is local-only:** returns 404 unless the request comes from `127.0.0.1` / `::1`.
- **One session policy** in `config/session.php`: `EAVSSESSID`, `HttpOnly`, `SameSite=Lax`, `Secure` under HTTPS, strict mode, cookies only. ID is regenerated on login; logout deletes the cookie; admin HTML is `no-store`.
- **Login throttle:** 5 wrong passwords → 30-second lock with a clear message. It is session-scoped, so clearing cookies resets it — it stops casual guessing, not a distributed attack.
- **DB errors:** the real reason is logged; visitors get a generic "temporarily unavailable" message; localhost/CLI still gets the detailed setup hint.
- **Verified on the live server:** `database.sql`, `AGENTS.md`, `tools/verify.ps1`, `.git/config`, `_backup_original_*` and `uploads/proofs/` return 403; home/login 200; cookie flags `HttpOnly; SameSite=Lax`; login changes the session ID; admin pages redirect to login after logout; calendar endpoint 403 when signed out; 5 bad logins lock; `verify.ps1` ALL GREEN (now parity-checks `.htaccess` and `config/session.php` too).
- **Still open (Round 2):** proof files under `uploads/proofs/` remain reachable by direct URL if the random filename is known; deploy packaging and a change-password screen come next.

## [v0.15.3] — Newest booking first + clean register for flow testing (2026-11-22)
- **Register order:** `ORDER BY created_at DESC, id DESC` — a booking created from the website or the walk-in form now lands as the first row (Client number still grows, e.g. Client-001 next).
- **Data reset (owner request):** removed the 12 existing bookings and their 25 ledger events; rooms (4), room galleries (23) and users (1) untouched. `AUTO_INCREMENT` reset on `bookings`/`booking_events`, so the next booking is **Client-001**.
- **Backup before delete:** `tools/backup-bookings-20261122.sql` (mysqldump of `bookings` + `booking_events`). Restore with `mysql -u root eavs_homestay < tools/backup-bookings-20261122.sql`.
- Uploaded proof files stay on disk; only database records were cleared. `verify.ps1` was ALL GREEN before the reset (it creates test rows, so it was not re-run afterwards).

## [v0.15.2] — Booking register grid, visible actions, instant tooltips (2026-11-22)
**Why:** the register was cramped and hid Check-in / Cancel inside a "⋯" menu, the header scrolled away, names carried an avatar and guest count nobody needed, and native tooltips took a second to appear in a tiny font.
- **New columns, left aligned:** Client Number (`Client-032`) · Guest (name / `Fully Paid | GCash` / phone) · Room · Dates & Duration (`Nov 30, 2026 - Dec 2, 2026` + `2 | Nights`) · Pay · Total (+ balance) · Proof · Status · Actions. Avatar, guest count and created date removed.
- **One scroll pane:** the table body scrolls both ways; the header stays visible and the Client Number + Guest columns stay frozen (`position:sticky`, solid row background so nothing shows through).
- **No more "⋯":** all actions are visible — View, Edit, Verify payment, **Check-in** (`a-in`), **Check-out** (`a-out2`), **Complete** (`a-flag`), **Cancel & refund** (`a-undo`). Check-in/out/complete are now POST forms behind the one-step confirm (the old GET `?action=` handler is gone), so a refresh cannot replay them.
- **Faster hover helper:** titles become instant body-level tooltips (120ms, `.85rem`, bordered) that scroll containers cannot clip; applies to every admin page.
- **KPI font:** removed Georgia italic from `.kpi-value`, so booking/report KPI numbers match the dashboard everywhere.
- **No squeeze on browser zoom:** every cell is `white-space:nowrap` and the table's minimum width is 1460px, so zooming shrinks the visible area and the existing horizontal scrollbar takes over — room names, dates and statuses stay on one line. Guest column keeps its natural width (sticky at 118px).
- `admin.css` / `admin.js` → `?v=20261122c` (CSS d). Verified: POST transitions Confirmed → CheckedIn → CheckedOut → Completed on a scratch booking (row removed after), `verify.ps1` ALL GREEN.

## [v0.15.1] — Guard password step actually submits (2026-11-22)
**Why:** approving a room showed the password box, but typing the correct password did nothing — the page just reloaded.
- **Cause:** `admin.js` is loaded in the admin head, while the `#guardPassForm` markup is printed later by `admin_shell_close()`. The listener was bound at parse time to a `null` element, so the modal posted its own empty form (no `action`/`id`) instead of continuing the guarded request.
- **Fix:** the password step now uses a delegated `submit` listener on `document` that matches `#guardPassForm`, so load order no longer matters. Verified in the browser: confirm → Continue → password `123` → room approved; wrong password still flashes "Wrong password — nothing was changed."
- Bumped `admin.js` to `?v=20261122b`. `verify.ps1` ALL GREEN.

## [v0.15.0] — Scalable room content, two-step guards, 50MB images (today)
**Why:** creating a room only updated its cover — bed type, amenities and the gallery were hardcoded per room id, so a new room showed Room 2's photos and text. Deleting a room had only a one-click confirm, and uploads were capped at 2MB.

### Rooms are content-managed (no more hardcoding)
- **Schema:** `rooms` gains `bed_type`, `amenities` (one per line), `perk_note` (optional highlighted note). New `room_images` table (`room_id`, `path`, `sort_order`, FK cascade) holds up to **8 gallery photos** per room. `install.php` migrates idempotently and backfills rooms 1–2 from their photo folders (8 and 4 photos).
- **Admin Add/Edit** are centered modals with bed type, amenities, package note, cover, multi-photo gallery. Edit shows existing thumbnails with tick-to-remove checkboxes and refuses a 9th photo. Edit is reached with `?edit=id`, auto-opens once, then cleans the URL.
- **Guest pages read the database:** `rooms.php`, `room-details.php`, `booking.php` (JSON card + spec table + thumbnails), `index.php` (hero line, scooter tile, unit/guest stats now computed) and `terms-content.php` ("Select rooms include…"). Amenities render one bullet each with an icon chosen from the words (unknown → ✔). The package note appears as the yellow alert only when set.
- **Feedback after create:** green toast + a banner on Rooms: "added as Pending — not visible on the site until you approve it", with an *Approve now* button. Approval reports "now live on the landing page".

### Row actions and guards
- Rooms row: **See details** (magnifier → modal with cover, spec, amenities, perk, gallery, status and active bookings, no page hop), **View guest page** (external-link icon), Edit, Approve/Hide, Delete.
- **Two-step = confirm → own admin password** (verified server-side against the signed-in account): **delete room, approve room, delete user, cancellation with a refund > 0**. One-step confirm: hide room, activate/deactivate user, check-in/check-out/complete. Wrong password = red toast, nothing changes.
- All these state changes are now **POST forms** (`form[data-guard="1|2"]`). The generic guard UI lives in `admin/layout.php` (`#guard1` / `#guard2`) and `admin.js`; the password field has a show/hide eye. Users can no longer toggle/delete their own account.
- Delete room removes only app-uploaded files under `assets/images/rooms/` (cover + gallery rows). Seeded photos in `room1/room2/outside` are never touched. Still blocked while `Confirmed`/`CheckedIn` bookings exist.

### Images
- **One pipeline:** `config/image.php` — 50MB per file, jpg/png/webp, random names, GD downscale (rooms 2000px, proofs 1600px, re-encoded to jpg) when GD is loaded. `money_store_proof()` now uses it.
- **php.ini:** `upload_max_filesize=50M`, `post_max_size=256M`, `extension=gd` enabled (backup at `C:\xampp\php\php.ini.bak-eavs`), Apache restarted. All "under 2MB" labels updated (booking form, terms, walk-in proof hint, room form).

### Verified
- E2E on the live server: create room with cover + 2 gallery photos → `pending`, guest page "Room not available"; approve with a wrong password → still pending; correct → active and guest page shows all data; delete wrong → blocked; correct → room, gallery rows and only its 3 uploaded files removed (pre-existing file untouched). Update test: fields saved, ticked photo deleted from disk, new photo added, cover retained; then deleted. User delete and refund guards tested (wrong → unchanged; correct refund wrote `-1,000` and kept `amount_paid=1,000`). All test rooms/users/bookings removed; owner rows #20–21 and DEMO rows intact.
- `verify.ps1` ALL GREEN (26-file parity now includes guest pages + `config/image.php`, 10 pages leak-scanned, 11 routes, POST smoke, no new log lines).

### Handoff
- `admin.css` + `admin.js` bumped to `?v=20261122`. `php.ini` is outside the repo — a fresh XAMPP install needs the same three settings.
- Open: owner still has to test the v0.14 front-end round; deployment parked; git checkpoint only on request.

## [v0.14.0] — Front-end furnishing: KPIs, skeleton, analytics filters, modals (today)
**Why:** the post-login skeleton did not match the shell, the KPI strips still used the old dribbble cards, analytics filters were three different styles, create-record modals felt slow and had no entrance, and the Reports KPIs sat too tight under the header.

### Front end (admin)
- **Skeleton = the real shell.** New markup/CSS mirrors the dashboard 1:1, measured at 1440×900: floating rail (16/16/230/868, radius 20), strip 99px, four 277×154 KPI cards, timeline 341px, chart/donut 407px. Breakpoints follow Bootstrap (`<1200` 2-up KPIs, `<768` stacked split, `≤860` no rail). The overlay reuses the ocean photo + scrim so the cross-fade has no background jump.
- **CPSC-style KPI cards (`.kpi-card`).** Centered badge + uppercase label + italic Georgia value + quiet foot line, hover lift, tone badges (cyan/green/wood). Applied to Dashboard, Booking, Rooms, Users and Reports. Every stretched-link slice, delta and foot figure preserved; values shrink at `<576px` so 2-up cards never clip.
- **Per-card analytics filters.** Each card owns a compact control: Timeline `WINDOW` seg (← Prev / Today / Next →, `Today` highlighted when active), Revenue `RANGE` 3m/6m/12m, Occupancy `PERIOD` 30d/60d/90d. Titles got a quiet sub-line; existing query params (`start`, `rev`, `occ`) unchanged.
- **Modals feel instant.** Dialog transition 300→150ms with a 200ms `eavModalIn` pop (translate 14px + scale .965); backdrop 130ms. While a modal is open, card `backdrop-filter` is paused (opaque fallback) so the animation does not re-blur dozens of layers. Measured open: 18ms, dialog relocated to `<body>`, animation confirmed.
- **Pop-outs always in front.** Row dropdown menus z1200, notif/filter panels z650, any card owning a dropdown paints at z25 (toolbars stay z30/z600); panels hide while a modal is open. Verified with `elementFromPoint`: filter, notification and row menu are the topmost elements at their centers.
- **Reports spacing.** The KPI strip now uses `.kpi-card` with 16px under the strip, 22px above "Choose a report", 8px before the report grid — the cramped seam is gone.

### Handoff
- `admin.css` bumped to `?v=20261121` in `admin/layout.php`. `verify.ps1` ALL GREEN after mirroring.
- Open from earlier round unchanged: room-create → landing-page notice (next), deployment (parked), git checkpoint (offer only).

## [v0.13.0] — Money ledger, 24h holds, reports hub, PDF/CSV (today)
**Why:** payment was a typed label with no proof trail, a full booking could vanish without a refund record, and the only report was the dashboard. Money is now an append-only ledger, every date is held for 24 hours until staff verify a payment, and three reports export to CSV and PDF.

### Money flow
- **`booking_events` is the ledger.** `created`, `payment`, `refund`, `status`, `note`, `expired` rows; `amount_paid` is always the sum of its events. Every payment, refund, verification, cancellation and expiry is visible in **View → History**, with method, reference, note and actor.
- **Guest submit records no money.** The booking is `Confirmed` + `Unpaid` with `hold_expires_at = NOW() + 24h` (`HOLD_HOURS`). Digital methods attach proof at booking; cash is paid at the desk. `money_expire_stale_holds()` releases unverified holds lazily (no cron) on booking/availability/admin loads — the booking becomes `Declined` / `cancel_reason='expired'`.
- **Staff verify payments** with the ✓ action (`money_record_payment`): transaction + `FOR UPDATE`, caps at balance, sets `payment_verified_at`, clears the hold, writes a `payment` event. **Cash proof is uploaded by staff** when the money arrives.
- **Cancellation is auditable.** Guest cancel refunds `max(0, paid − ₱1,000)`; homestay cancel refunds everything. Refunds are negative ledger rows with a required note and a reference for GCash/Maya/Bank; refunds above zero are owner-only.
- **Walk-in** (guest already at the homestay) requires proof, creates the booking and verifies the payment in one request.
- Schema: `bookings.payment_verified_at`, `hold_expires_at`, `cancel_reason ENUM('guest','homestay','expired')`, `payment_method` gains **Bank**, new `booking_events` table; `install.php` migrates old installs idempotently.

### Reports
- **Reports hub** in the admin sidebar: Bookings This Month, Collected This Month, Outstanding, Occupancy. Three drill-downs:
  - **Booking Register** — date range, status incl. `verify`, room, guest search; totals; CSV + landscape PDF.
  - **Revenue** — by payment date or stay date, monthly + by method, gross/refunds/net/outstanding; CSV + PDF.
  - **Occupancy** — active rooms, booked vs free nights, per-room bars; CSV + PDF.
- **PDF without libraries:** `config/pdf.php` (`SimplePdf`) — Helvetica, striped tables, page breaks, logo, footer. PF peso sign is rendered as `PHP` because the core font cannot draw ₱.

### Handoff
- `tools/migrate-money.php` (idempotent, CLI-only) and `tools/seed-demo.php` — 8 `DEMO-` bookings covering unpaid hold, verified partial, fully paid, checked-in walk-in, guest refund, homestay refund, expired hold, and last-month revenue. `--reset` removes only `DEMO-%` rows.
- `uploads/.htaccess` denies script execution in the uploads folder.
- **Verified:** `verify.ps1` ALL GREEN (22-file parity, 10 pages leak-scanned, 11 routes, guest POST/overlap/terms/walk-in POSTs); CSV + PDF return 200 with valid `%PDF` headers; live E2E: ₱6,000 payment → Fully Paid → homestay cancel → ₱6,000 refund → Declined, then the test row was removed.

## [v0.12.3] — Cash requires proof, walk-in proof, centering, draft removed (today)
- **Proof of payment is now required for EVERY method, cash included.** A face-to-face handover is still evidence and settles disputes about what was paid. Server guard drops the Cash exemption; upload relabelled *"Required for every payment method, cash included. jpg/png/webp, under 2MB."* and marked `required`. Removed `paintProof()` in `booking.php` **and** the duplicate `toggleProof()` in `assets/js/main.js` (a second copy of the same hide-for-Cash logic).
- **Money model unified:** `amount_paid` now follows `payment_type` for all methods — Advance → ₱1,000 `Part Paid`, Full → total `Fully Paid`. The old "Cash = collect nothing up front" case is gone, because a proof now means money changed hands.
- **Admin walk-in accepts proof.** The walk-in form was `<form method="post">` with **no `enctype`**, so a file upload would have silently failed. Added `enctype="multipart/form-data"`, a required `walkin_proof` field, and a validating handler that stores `proof_image`. This is the path for a guest who is already at the homestay and can't upload.
- **Form draft removed entirely** (`saveDraft/loadDraft/clearDraft`, their listeners, and the `sessionStorage` cleanup in `booking-success.php`). A refresh now always gives a blank form. Validation-error recovery is unaffected — `$pref` repopulation still preserves input after a failed submit.
- **Centering:** `Your Details` heading and the Book Now block (button + reservation-fee note) are centred; form fields stay left-aligned.
- **Terms §2 updated** to state proof is required for every method including cash, and that the homestay can create a booking on a guest's behalf when they're already at the property. Flows to the standalone page and the modal automatically.
- **Fixes found while building:** duplicate Phone field in the walk-in modal (left over from removing Email in v0.12); `main.js`'s own `checkAvail()` was competing with `booking.php`'s richer price breakdown for `#availMsg`/`#totalHint` — now guarded so the booking page owns those; walk-in `bind_param` type string was 14 types for 13 placeholders (fatal on every walk-in, second time this mistake was made in this codebase).
- **`verify.ps1` gained an admin walk-in POST test** — the guest-form test could not catch that defect. Verified by hand: Cash without proof rejected, Cash+proof records ₱1,000 `Part Paid`, Full+Cash records total `Fully Paid`, walk-in stores its proof, and the walk-in race guard is intact.

## [v0.12.2] — Dropdown clipping, centered toasts, form copy trim (today)
- **Admin row action menu no longer clipped.** `.table-responsive` is `overflow-x:auto`, and CSS makes a `visible` cross-axis compute to `auto` — so the wrapper clipped the ⋯ dropdown mid-item. `.book-table .table-responsive{overflow:visible}`, restoring `overflow-x:auto` under 860px for phones. Fixing the container covers every row; `dropup`/padding would only patch the last row and break on any row count.
- **Guest notifications are now centered pop-up toasts** (`.toast-wrap` + `.eav-toast` in `style.css`, guest-styled — the admin keeps its own dark toasts). Auto-dismiss at **8s for errors, 4s for info/success**, click-to-dismiss, stacked, `aria-live="polite"`, `prefers-reduced-motion` respected. Server-side `$errors` now fire as toasts instead of inline alert boxes, and the native `alert()` in the terms gate became a toast (a blocking browser dialog was jarring and inconsistent). `#availMsg` stays an inline strip — it is a live status indicator tied to date selection, not a transient message.
- **Form reset after a successful booking.** `booking-success.php` clears the `eavs_book_draft` sessionStorage draft on load, so the next visit to `booking.php` is a clean form instead of silently refilling the previous guest's details. Added a "Book another stay" button on the receipt.
- **Copy trims:** reservation-fee note moved *below* the Book Now button; removed "Opening the terms keeps everything you have typed here."; `Cash (on arrival)` → `Cash`; removed the "Instant confirmation…" info block. Check-in/out times remain on the page via the Room Details spec table (plus terms modal + receipt), so the AGENTS.md rule still holds.
- Assets `?v=20251017`. Verified: lint clean, `verify.ps1` ALL GREEN, every copy/state change confirmed present in the served output.

## [v0.12.1] — Terms as a modal + agreement sync fix (today)
- **Terms now open in a modal over the booking form**, so the guest never leaves the page and nothing they typed is lost — nothing is submitted or reloaded, so the fields are preserved structurally (no restore needed). Modal is `modal-lg modal-dialog-centered modal-dialog-scrollable`, placed *after* `</form>` so it sits outside the booking form's submit scope; trigger is `type="button"` so it can never submit the form.
- Modal footer: `Close` (dismiss, nothing lost) + **`I Agree & Continue`**, which ticks the checkbox, syncs the hidden field, clears `is-invalid`, saves the draft, closes, and scrolls the guest to the Book Now button.
- **Bug fixed — hand-ticking the checkbox did nothing.** `agreeChk` has no `name` attribute, so it was never submitted; the hidden `agree_terms` input is what the server reads, and nothing kept them in sync. A guest who ticked the box by hand and pressed Book was rejected with *"You must agree to the Terms & Conditions"* despite having agreed. `syncAgree()` now writes the hidden field in both directions and is wired to the change handler, the modal button, and the sessionStorage draft.
- **Single source of truth:** terms markup moved to `includes/terms-content.php`, included by both `terms.php` (kept as the standalone/printable page, now linked from the footer Quick Links) and the booking modal — so the wording can only be edited in one place.
- Assets `?v=20251016` (header + footer). Verified: lint clean, `verify.ps1` ALL GREEN, modal renders all 10 sections after the form, agreement POST reaches the receipt.

## [v0.12.0] — Instant Reservation: no approval step, real double-booking protection (today)
**Why:** bookings sat at `Pending` until an admin approved, and `Pending` did not block inventory — so two guests could book the same room+dates, both pay (Advance/Full + proof), and the second was rejected only *after* paying. A booking now reserves its dates the instant it is created.

### Changed
- **Status model:** `booking_status ENUM('Confirmed','Declined','Completed','CheckedIn','CheckedOut')` — `Pending` and `Approved` both removed. Guest *and* walk-in bookings insert as `Confirmed`. Admin actions are now Check in · Check out · Complete · **Mark Fully Paid** · Decline; Approve/Unapprove removed. `Declined` is the only path that releases dates.
- **Overlap guard now actually works.** `Confirmed`/`CheckedIn` block inventory, rendered via `blocking_status_sql()` as a quoted list.
- **Race guard:** check-then-insert moved inside `begin_transaction` + `SELECT … FROM rooms WHERE id=? FOR UPDATE`, so two simultaneous submissions cannot both claim the same night.
- **Money model:** added `reservation_fee` (₱1,000, non-refundable) and `amount_paid`. Advance pays the fee, Full pays the total, Cash collects nothing up front. `refundable_on_cancel() = max(0, amount_paid − 1,000)` makes the cancellation rule computable. `payment_status` is now Unpaid|Part Paid|Fully Paid; **Advance Paid removed**. **Mark Fully Paid requires a proof photo** and hides itself once paid.
- **Email removed** from the guest form, admin table/search/modal, walk-in form and receipt — and `DROP COLUMN email` from `bookings` (the collected PII is actually gone).
- **Terms & Conditions** (`terms.php`, owner-drafted): required checkbox, enforced **server-side**, plus a client-side reminder. Check-in 2:00 PM / check-out 11:00 AM shown on the form, the terms page and the receipt.
- **Form resilience:** every field repopulates from `$pref` on validation failure (payment_type/method previously silently reset), plus a `sessionStorage` draft so a 500 can't wipe a half-filled form. Live price breakdown + availability hint.
- **Ripple:** dashboard KPI "Pending"→"Confirmed", bookings KPI "Needs Review"→"Arriving Today", bell + timeline legend/colours, calendar colours, rooms delete guard, receipt PNG rows. README gains free Wi-Fi + booking rules.
- **Data:** all bookings deleted for a clean slate (owner-approved); orphaned proofs removed; backup at `tools/../database-backup-20261018.sql` (temp).

### Bugs found and fixed while testing
- **Overlap guard was a no-op.** Refactoring the blocking statuses into a constant produced `IN ('Confirmed,CheckedIn')` — ONE string matching no row, so every booking was accepted. Caught only by an explicit double-booking test. This silently disabled the most important business rule; `AGENTS.md` now forbids that exact string.
- `bind_param()` cannot take a **constant** by reference (fatal on every guest booking) → bind a variable.
- Wrong `bind_param` type string (14 types for 13 placeholders) → fatal; fixed in both guest and walk-in inserts.
- Proof upload wrote to `uploads/proofs/uploads/proofs/...` (doubled path) in both booking and admin proof handlers.
- `$pref` missing `guest_name`/`phone`/`num_guests` defaults → PHP warnings on first page load.

### Verification
`tools/verify.ps1` gained a **POST smoke test** — GET-only checks could not see any of the fatal errors above (the pages returned 200 and linted clean while every submission died). It now asserts: booking confirms instantly, same room+dates is rejected, terms gate blocks. Verified by hand: back-to-back bookings (out Nov 12 / in Nov 12) still allowed, true overlaps rejected, Mark Fully Paid rejects a missing proof, walk-in/check-in/decline work, and `?action=Approved` is now ignored.

## [v0.11.4] — Notification/filter panel layering + legibility (today)
- **Layering root cause found:** `backdrop-filter` creates a stacking context. `.head-strip` gets glass blur but had **no `position`/`z-index`**, so it became a stacking context at `z-index:auto` — the notification panel's `z-index:500` was trapped inside it and could only compete with siblings *within* the strip, so the KPI `.row` following it in the DOM painted on top. The toolbar never had this bug because `.ad-card.tool-card` already carries `position:relative;z-index:30` (added v0.8.0); the header strip was simply missed.
- Fix: `.head-strip{position:relative;z-index:600;}` — beats `tool-card`'s 30, and stays trapped inside `.ad-main`'s own `z-index:1` context so the sidebar (z-index 100) is unaffected. `.notif-wrap` remains the panel's containing block, so its `right:0` anchoring is unchanged.
- **Legibility:** panel base raised `rgba(8,32,52,.62)` → `rgba(7,28,48,.90)` with blur `22px` → `30px saturate(180%)`. At 62% opacity, high-contrast card text punched through and collided with panel text; blur alone only softens it, so opacity is what actually fixes it. Brighter hairline border + deeper shadow. `@supports` fallback stays near-solid.
- **Filter panel investigated:** structurally sound (lives inside the properly-stacked `.tool-card`), so no behavioural fix was needed — given the same treatment for visual consistency and `.filter-wrap` raised to `z-index:600` as belt-and-braces.
- Assets `?v=20251015`. Verified: rules present in served CSS, `verify.ps1` ALL GREEN, zero new Apache errors.

## [v0.11.3] — Orphaned `?>` bug + verification gate (today)
- **Fixed a bug I introduced in v0.9.8–v0.10.0:** when the KPI rows were added to Rooms/Bookings/Users, the inserted markup opened HTML mode with its own `?>` while the original file's `?>` (the one after `admin_strip(...)`) was left behind as literal text — so PHP, already in HTML mode, echoed a visible `?>` between the KPI row and the toolbar. Removed the stray tags at `users.php:70`, `rooms.php:107`, `bookings.php:109`. Dashboard + login were never affected (their `?>` tags all follow real PHP statements).
- **Why lint missed it:** an orphaned `?>` in HTML mode is *valid* PHP — it just prints two characters. Page returned 200 and my earlier greps only looked for `toast-icon`, so the leak went unnoticed for several blocks.
- **New `tools/verify.ps1` gate** (runs after every change block): source↔mirror MD5 parity, full PHP lint, **rendered-output leak scan** (no `?>`, no `toast-icon`, no PHP warnings echoed), route status, and baseline-aware Apache error-log delta. Negative-tested: injecting a stray `?>` into the mirror correctly fails the gate.

## [v0.11.2] — Rail/content dead-space fix (today)
- Sidebar is a **floating** card (`left:1rem`, `width:230px`) but `.ad-main` only cleared `230px`, and `.ad-body`'s padding added a second inset — leaving a dead gap between the navigation rail and the first card.
- Introduced `--rail-w` / `--rail-inset` tokens; `.ad-main` now clears `calc(rail-w + rail-inset)` so the rail no longer overlaps the content column, and `.ad-body` keeps `.5rem` left padding because Bootstrap rows carry a negative gutter margin (`-.5 * gutter`) that must cancel for cards to sit **flush** against the rail.
- Mobile reset re-asserted (`@media(max-width:860px)`) since the new rule lands after it.
- Assets `?v=20251014`. Verified: rules present in served CSS, 200 on all 4 admin pages, zero new Apache errors.

## [v0.11.1] — Emoji removal, glass panels, filters, area chart (today)
- **Removed the `??` toast glyph.** Root cause: `🔔` U+1F514 (astral-plane emoji) was emitted by both `config/helpers.php` and `assets/js/admin.js`; machines without a colour-emoji font render it as `??`. Icon dropped from both toast builders — toast is now message + close button. Verified: no `toast-icon` in rendered HTML.
- **Notification panel = real glass** (was solid `#163038` from the Navi block, so page text bled through): `blur(22px) saturate(160%)`, brighter title with separator, row hover tint, `@supports` fallback.
- **Filter panel opens LEFT** (`left:auto;right:0`) — the funnel button lives in right-aligned `.tool-right`, so `left:0` pushed it off-card and clipped it. Fixes Bookings/Rooms/Users.
- **Uniform vertical rhythm.** Regression fix: `.row > .ad-card` was a *direct-child* selector, so wrapping the timeline in `col-12` silently re-enabled its `margin-bottom:1rem`, making timeline→analytics 32px vs header→KPI 16px. Now `.row .ad-card` (descendant) + `--dash-gap:1rem` token on `.head-strip`, `.ad-body` padding and every row.
- **Timeline shows its window** — `Oct 18 – Nov 1, 2026` chip beside Prev/Today/Next (month-spanning aware); nav preserves active analytics filters.
- **Analytics filters added:** Revenue `3/6/12` months (`?rev=`), Occupancy `30/60/90` days (`?occ=`) as glass segmented controls. Verified honest: 30d=28%, 60d=14%, 90d=9% (17 booked nights over 120/180 available). Independent of `?start=`, no param collisions.
- **Revenue bars → pointy crypto-style area chart:** straight `L`-only polyline (sharp vertices, zero `C` curves / no smoothing), cyan gradient fill, ₱k axis, point tooltips, current month highlighted in white.
- **Theme rolled out to all 4 admin pages** (owner approved pilot): Rooms + Users now `theme-ocean`.
- Fixed a bug I introduced mid-pass: `$cat`/`$f['cat']` in `flash_html()` (caught by the error-log delta check, not by lint).
- Assets `?v=20251013`. Verified: 200 on 12 routes incl. filter/timeline variants, zero new Apache errors.

## [v0.11.0] — Deep Ocean Glass pilot + inspection readiness (today)
- **New admin theme (pilot: Dashboard + Booking).** Oceanfront photo (`outside/528041068…jpg`) → ocean gradient scrim + cyan/wood radial glows → frosted panels (`blur(18px) saturate(140%)`, `rgba(255,255,255,.09)`, hairline border, inset highlight) with `@supports` solid fallback. Wood `#C8A97E` joins cyan `#2dd4bf` as brand accent (first use of wood in admin).
- Shell gains optional 5th param: `admin_shell_open($title,$active,$glass,$navi,$theme)` → `body.theme-ocean` + `.theme-bg`. Rooms/Users untouched (still Navi) so the pilot isolates one variable; rollout later = pass `'ocean'` on two more pages.
- **Layout fixes:** timeline now wrapped in `col-12` (was a bare `.ad-card` child of `.row`); `.row > .ad-card` margin zeroed (its `margin-bottom:1rem` was double-stacking with `g-3` gutters); hardcoded `100/14` ×3 and in-loop `array_search()` replaced by a precomputed `$dayIdx`/`$dayW` map.
- **Data reconciled:** #6/#8 → CheckedOut, #7 → Declined (all ended Oct 6). Seeded 4 demo bookings dated around today (Maria CheckedIn R1, Paolo Pending R2, Ana Approved+Paid R1, Liza CheckedOut+Paid R2) — created through the real `booking.php` endpoint, which also exercised the never-before-tested `uploads/proofs/` GCash path. Revenue now shows Sep ₱21k + Oct ₱18k; timeline has 3 bars (was 0).
- **Tests:** overlap guard verified (conflicting Room 1 stay rejected; Pending correctly does *not* block); 200 on all 12 routes; **zero new Apache error-log entries**; proof upload + admin flow verified. Test rows removed after.
- **Repo fix:** `assets/images/outside|room1|room2` (17 photos) were missing from source — restored, so the GitHub repo is no longer photo-less.
- **Gantt:** Progress column corrected to reality (T1 100, T2 100, T3 90, T5 95, T6 90, T7 80, T9 30, T12 50; T4/T8/T10/T11 honestly 0). Dates/scope untouched.
- Assets `?v=20251012`.

## [v0.10.0] — Users KPIs + clickable KPI cards (today)
- Users page: 4 Navi `.kpi-dash glass` cards (Total Accounts · Active · Owners · Staff-zero, absolute counts) — every card whole-card clickable to its exact slice (`users.php`, `?factive=1`, `?frole=owner`, `?frole=staff`).
- Click-through everywhere via Bootstrap `.stretched-link` (vendored, offline): dashboard Pending/Checked-In → bookings `?filter=`; Rooms Total → reset; Bookings Review/Total → `?filter=Pending`/reset. Revenue, Occupancy, Movements, Awaiting Payment, Free Tonight, Active/Total Stays stay static (no exact slice — never a fake link). Inner `kpi-more` anchors converted to spans (no nested links).
- affordance CSS: pointer + hover lift + keyboard focus ring (`.has-link`). Assets `?v=20251011`.
- Verified: lint clean ×4 pages, 200 on all pages + all 9 click destinations, DB cross-check (1 account: owner/active; staff slice = honest empty + Reset).

## [v0.9.9] — Booking KPI cards (today)
- 4 Navi `.kpi-dash glass` cards between strip and toolbar (global pipeline, ignore search/filter): Needs Review (pending → `?filter=Pending`), Today's Movements (arrivals/departures), Awaiting Payment (count + ₱ to collect, collection framing), Total Bookings (status split).
- Absolute counts only, no percentages; existing sprite icons, no CSS changes.
- Verified: lint clean, bookings 200, DB cross-check (1 review · 0 in/2 out · 3 unpaid ₱9,000 · 5 total).

## [v0.9.8] — Rooms KPI cards (today)
- 4 Navi `.kpi-dash glass` cards between strip and toolbar (global inventory, ignore search/filter): Total Units (2 live), Free Tonight (overlap rule, names listed), Active Stays (`Approved/CheckedIn` + `check_out >= today`, checked-in/approved split), Total Stays (non-declined per-unit leaderboard, no money per owner call).
- Absolute counts only, no percentages; existing sprite icons (`i-bed/k-key/i-book/k-bed`), no CSS changes.
- Verified: lint clean, rooms 200, DB cross-check (2 units · 2 free · 2 active stays · 5 total stays: Room 1 × 3, Room 2 × 2).

## [v0.9.7] — Honest absolute KPI chips (today)
- Removed MoM % deltas (+50% / −100% misled at n=5): chips now show absolute change (`+1 vs Sep`, `−₱21,000 vs Sep`) with hover titles giving the exact month breakdown.
- Revenue sub-row now states this-month collected (`₱0.00 collected in Oct`); neutral muted chip color (no green/red editorializing); `—` when both months are zero.
- Assets `?v=20251010`. Verified: lint clean, dashboard 200, chips match DB (3 vs 2 bookings, ₱0 vs ₱21,000).

## [v0.9.6] — Dashboard simple & convincing (today)
- KPIs uniform Navi frosted (no dark/light split, no sparklines): honest MoM delta or `new` chip, sub-context + Review/View links.
- Revenue rebuilt as single-metric bars (Fully Paid sums, 6 months, ₱k axis, current month teal, value labels + tooltips). Removed crypto 3-line + dual axes + gradient.
- Removed Room Rented card (duplicated occupancy) + hover popup JS + FullCalendar month collapse. Timeline stays the single calendar.
- Occupancy kept (donut + per-room x/30 bars) + new `Available tonight` ops line. Recent Activity now full-width with Open bookings link.
- Style locked to Navi tokens (teal `#2dd4bf` + ocean `#0E6BA8`, muted labels). Assets `?v=20251009`.
- Verified: lint clean, dashboard 200, DB cross-check (₱21k Sep Fully Paid, 1 pending / 1 checked-in, 9/60 nights ≈ 15%), no leftover spark/rent/calendar refs.

## [v0.1.0] — 2026-09-21 (Tonight)
### Added
- Initial guest site: landing (exterior+lawn hero), rooms, room-details gallery, booking flow (no login), success page, AJAX availability
- Booking fields: Name/Phone/Email/Guests + Advance/Full + Cash/GCash/Maya + proof upload to `uploads/proofs/`
- Admin: login/logout, dashboard stats, FullCalendar, approve/decline/check-in/check-out/complete, payment verify (Pending/Advance Paid/Fully Paid), proof viewer
- DB: `rooms`, `bookings`, `admins` + seed 2x ₱3,000 rooms + admin `admin/123`, overlap-safe logic
- Assets: 17 real photos wired from `Images of the Place/` to `assets/images/`
- Theme: ocean blue + white + wood/cream, Bootstrap 5

### Fixed
- `database.sql`: replaced placeholder admin hash with real bcrypt for `123` (verified), idempotent room seeds (fixed IDs 1/2)
- PHP lint clean on PHP 8.2.12, DB import tested, site returns HTTP 200 on XAMPP

### Deployed
- Mirror: `C:\xampp\htdocs\EAVS\` (to be renamed to `EAVS Homestay Website Development`)
- URLs: `/index.php`, `/booking.php`, `/admin/login.php`

## [v0.2.0] — Offline mode (today)
- Vendored `assets/vendor/bootstrap.min.css`, `bootstrap.bundle.min.js`, `fullcalendar.min.js` — zero CDN at runtime
- Rewired `includes/header.php`, `includes/footer.php`, `admin/login.php`, `admin/dashboard.php` to local vendor
- Admin calendar offline fallback: PHP list table shows when FullCalendar JS unavailable
- Verified offline: index 200, login 200, vendor CSS 200, check-availability JSON OK, bookings table reachable

## [v0.9.5] — Revenue crypto style + Room Rented + reorder (today)
- "Bookings Analytics" renamed Revenue (legend Revenue-first). Crypto concept: jagged lines, green gradient area under revenue, red bookings line.
- New Room Rented card: per-room rental counts per check-in month with hover popup (mini bars per unit, cursor-following, offline JS).
- Order: Header → KPIs → Timeline → [Revenue | Occupancy] → [Room Rented | Recent Activity].
- Verified against DB (per-room month counts match), no PHP errors.

## [v0.9.4] — Profit-led chart + bigger occupancy
- Chart is backend-fed (was only *looking* decorative): dual axes — left ₱ profit ticks (Fully Paid sums), right counts; month names, value tooltips, honest flat baselines.
- Occupancy scaled up (190px donut, larger rows, vertically centered to fill card).
- Verified ticks match DB (₱21k Sep), no PHP errors.

## [v0.9.3] — Analytics upgrade: centered donut + multi-line chart
- Donut % moved out of rotated SVG into an HTML overlay (always horizontal); card contents centered, label untouched.
- Bookings bars replaced by smooth 3-line SVG chart (bookings teal / revenue purple / check-ins yellow, Catmull-Rom, gridlines + legend, all-zero safe); swapped left, occupancy right.
- Verified live, no PHP errors.

## [v0.9.2] — Navi wins, rollout everywhere
- Dashboard converted to Navi (KPIs/analytics/timeline/skeleton re-skinned teal-frosted; neon sparklines kept).
- Aura-dark removed (CSS block + shell flag + per-page calls; tokens preserved in v0.9.0 entry). Shell signature now `($title,$active,$glass,$navi)`.
- Verified: navi on all 4 pages, sparklines intact, no errors. Assets `?v=20251008`.

## [v0.9.1] — Navi frosted-teal pilot on bookings/rooms/users
- `body.navi` theme (gray rail per owner call): turquoise-glow backdrop, frosted panels, white-pill active nav; dashboard stays Aura for comparison.
- Verified: navi on 3 pages, Aura only on dashboard, no PHP errors. Assets `?v=20251007`.

## [v0.9.0] — Aura-dark dashboard pilot
- Full-dark theme scoped to dashboard (`body.aura-dash`): navy bg/panels, dark sidebar + strip + tables/forms, neon SVG sparklines on all 4 KPIs (real monthly data), white numbers. Flat colors = old-browser safe. Other pages untouched.

## [v0.8.4] — Receipt button hover fix
- Root cause: Close cleared its inline background on mouse-out but kept white text → invisible. All three receipt buttons now use stylesheet classes (white text locked in every state); repo-wide scan confirms no inline hover handlers remain.

## [v0.8.3] — Booking receipt modal + save-as-image
- `booking-success.php` keeps its URL but opens a centered receipt modal on load: logo + name + location header, 2-col body (details left, room photo right), Save/Confirm/Close footer.
- Save renders an offline canvas PNG receipt (ocean header, ref/guest/room/dates/total, room photo, pending stamp) and downloads `booking-#id.png`.
- Hovers: Save violet-lighten, Confirm green-brighten, Close ocean-lighten. Confirm → home, Close → dismiss.
- Verified modal markup live; test booking #5 removed, 2 demo bookings intact.

## [v0.8.2] — Centered modals + docs closeout
- All admin modals now `modal-dialog-centered` (create/view/edit on bookings, rooms, users; confirm already was).
- Docs: README + AGENTS.md updated with modal-centering rule.

## [v0.8.1] — Uniform toolbars CPSC order
- All three toolbars now `[search + refresh] … [funnel icon + Create]` via shared `.tool-left`/`.tool-right` (can't drift again).
- Verified: order + icon-only funnel on all pages, filters/search work, no warnings.

## [v0.8.0] — Room approval workflow + toolbar uniformity
- Rooms: `status` pending/active; new rooms start pending (hidden from guests), Approve goes live, Deactivate hides again. Delete guard kept.
- Room creation requires cover photo upload (jpg/png/webp ≤2MB → `assets/images/rooms/`); edit keeps cover unless replaced.
- Landing/rooms/booking/details all query active-only; landing cards + count auto-render (pending 404s on direct URL).
- Users toolbar: [+ New account] [Filter] [search 46%] [refresh]; filter = created dates + active status + role. Rooms toolbar same + search; filter = created dates + status.
- Dashboard strip cleaned (no action buttons). Glass backdrop now pure blue (cream blob removed, all pages).
- Layering fixed at source: toolbar cards `z-30` stacking, Bootstrap modals relocated to `<body>` (glass filters trap fixed positioning).
- Verified end-to-end: pending hidden → approve → live on landing/rooms → deactivate → hidden; upload saves uniquely; test rows removed.

## [v0.7.3] — Glass on Rooms + Users, uniform tables
- Rooms + Users now glass (all 4 admin pages). Tables share frosted style: sticky ocean header, avatar-initials, chip badges, icon actions.
- Users search capped at 46% like Booking. Verified: all pages 200, 1 strip each, rooms edit form OK.

## [v0.7.2] — Booking glass + table redesign (today)
- Dashboard strip: New booking button removed (Booking-only now); Review pending kept.
- Booking page glass (same ocean pilot). Toolbar: search capped at 46%, New booking beside refresh.
- Table: frosted glass card, sticky ocean header, avatar-initial guests, nights chips, zoomable proof thumbs; actions = View/Approve/Edit + ⋯ overflow menu (rest unchanged, confirms kept).
- Verified: strip button gone, approve toast round-trip, data intact.

## [v0.7.1] — Unified header, equal analytics, recent activity
- One header only: `admin_strip()` glass card (title + actions + bell + user) on all pages; old shell bar removed.
- Analytics cards equal height (`h-100` flex). Recent Activity card after timeline (latest 8 bookings → filtered view).
- Verified: 1 strip + bell on all 4 pages, no PHP errors.

## [v0.7.0] — Glass dashboard pilot + KPI/analytics/calendar
- Glass pilot (dashboard only): ocean-mesh backdrop, floating glass sidebar rail, frosted KPI/analytics/calendar cards, `@supports` solid fallback. Other pages untouched; remove `glass` flag to revert.
- KPI cards (Dribbble anatomy, EAV palette): SVG chips (inbox/key/peso/bed), honest MoM deltas (hidden without prior data), dark/light alternation.
- Rounded header strip: title + live date + New booking / Review pending actions.
- Analytics A+B: 30-day occupancy donut (per-room bars) + 6-month stacked bookings bars with legend. C+D (revenue area, payment mix) deferred.
- Calendar: 14-day room-row timeline (click bar → filtered bookings) primary; FullCalendar month collapsed secondary.
- Verified: all admin pages 200, no PHP errors, timeline empty-correct (demo bookings are September).

## [v0.6.1] — Logo, toasts, icon buttons, filter fix
- Official badge (`Logo and outside/471376988…`) copied to `assets/images/logo.jpg`; wired to login card, curtain card, sidebar brand, guest nav + favicons.
- Login errors now floating toasts (card never shifts); successful login flashes CPSC-style "Welcome back" toast on dashboard arrival.
- Action buttons → inline-SVG icon set (view/edit/approve/decline/trash/check/in/out/flag/undo, currentColor) with CPSC hover tints + lift on bookings/users/rooms.
- Filter/notif panels raised above tables (`z-500`, toolbar card `overflow:visible`).
- Verified: bad-login toast (no alert), welcome toast, icons/filter markup live, guest index 200. Assets `?v=20251005`.

## [v0.6.0] — CPSC motion port (EAV theme kept)
- Shell: categorized sidebar (Main/Manage, logout pinned bottom), SVG sprite icons, hover lift animations.
- Toasts: `flash()` helper + top-center bounce cards; all booking/user/room actions flash ("Approved successfully." etc).
- Bell: activity panel (5 newest Pending + today's check-ins/outs, badge count).
- Skeleton shimmer overlay only on login→dashboard arrival (`?welcome=1`, auto-cleaned).
- Cascade unveil on sidebar/filter navigation (sidebar stays pixel-still); View Transitions skipped for classroom-PC safety.
- Toolbars: search + funnel filter panel + refresh + Create modals (walk-in booking as Approved, room add, staff account).
- Verified: skeleton+bell on dash, approve toast, walk-in create (removed after), demo data intact.

## [v0.5.1] — Curtain card final
- Restored roll-down login card (Welcome Back design, centered via flex) over blurred home; Back to site / ESC / backdrop roll it back up (two-step close so the slide animates).
- Removed page-wipe navigation; `admin/login.php` direct page kept as fallback with plain Back link. Assets `?v=20251001`.

## [v0.5.0] — Admin redesign (today)
- New shared shell `admin/layout.php` + `assets/css/admin.css`: left sidebar (Dashboard/Booking/Rooms/Users/Logout, owner-gated Users), header with title + welcome fullname + role + initial avatar. Matches landing theme, collapses on mobile.
- Dashboard: KPIs (Pending, Checked-In Now, Total Check-In, Revenue=Fully Paid sum) + CSS-bar analytics (by status, revenue by month) + calendar (kept fallback).
- Bookings page: search (guest/phone/email + status + room, prepared), View modal, Approve/Unapprove(Pending)/Edit(dates+guests+pay, overlap re-checked, total recalculated)/Check-in/out/Complete/Decline + Adv/Full pay — all state changes behind Bootstrap confirm modal.
- Rooms CRUD page: add/edit/delete with active-booking delete guard + cover preview + View link.
- Users restyled into same shell + username search. Fixed stale `filter` warning (page rewritten + resynced).
- Verified: approve→unapprove→pay→edit→rooms add/delete round-trips OK, guest data intact.

## [v0.4.1] — Fix stale-asset sync
- Root cause: earlier sync copied style.css/main.js into `assets/` root instead of `css/`/`js/` — server kept serving old JS (modal, no navigate) + old CSS (no visibility:hidden) = yellow bleed + stuck wipe. Removed strays, synced correct paths.
- Bumped assets to `?v=20250929`. Verified served JS navigates + CSS hides curtain + login still 200.

## [v0.4.0] — Curtain wipe + staff accounts (today)
- Curtain: Admin nav rolls down blur wipe, navigates to single `admin/login.php`; Back to site rolls up. No duplicate login card, no scrollbars.
- Staff (Option A, owner-only): `admins.role/active`, `admin/users.php` create/toggle/delete (last-owner guard), staff blocked from Users (403), deactivated logins rejected.
- Hardened dashboard filter whitelist. Verified: owner create → staff login → dashboard 200 → users 403 → deactivate → login blocked.

## [v0.3.0] — Telly-inspired design (reversible)
- Backup: `_backup_original_20250928/` (index/rooms/details/booking + header/footer + style.css). Revert = copy back.
- New Telly order on landing: full-bleed hero + Welcome + amenities-as-activities + spec-table room cards + booking bar + contact split + gray footer
- Pill-arrow buttons, Georgia serif headings (offline system fonts), section spacing. Still 100% offline (vendored Bootstrap).
- Logic untouched: booking validation, availability, admin approve/pay flow identical.

## [Unreleased] — Next
- Continue admin redesign (owner's pending list)
- Midterm demo rehearsal (offline, WiFi off)
- GitHub push (`eavs-homestay` planned; ignore `uploads/proofs/*`)
