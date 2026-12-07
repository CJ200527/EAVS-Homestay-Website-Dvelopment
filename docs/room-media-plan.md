# Room media, amenities and landing-page update

Status: APPROVED by owner with revised gallery limits — four photos per area, up to twenty per room. 2026-12-07.
Implemented and deployed as v0.24.8 on 2026-12-07 after the owner's explicit deployment/commit/push request; GitHub checkpoint branch feature/room-media-editor. Owner acceptance checks 1–26 remain pending.

Release verification: 25 runtime files passed remote lint/SHA-256 parity; 11 live HTTP page/asset checks passed with key20261207j. Live browser exercised pause/manual room/photo controls and the matching photo lightbox, with no page overflow. Existing hidden-curtain background-image 404 remains. No deployment database writes or media replacement; live config/db.php checksum unchanged. Production keeps supported legacy amenity strings until normal room edits save explicit JSON. Private rollback archive: /home/eavshomestay/eavs-v0248.RLcgHU/previous-v0246.tar.gz. Authenticated live editing and actual email delivery remain unverified.

## Payment and confirmation revision — v0.24.14 (2026-12-08, local only)

Owner-approved pale-ocean editable controls/gray locked controls, proof-first Verify, method-first Record with fresh proof, peso amount formatting and longer notes are implemented. Both Verify/Record are now GCash or Bank transfer only on UI/server; this supersedes older record-payment Cash/Maya guidance, not existing legacy records or refund methods. Shared Booking/Rooms/Users confirmations, password prompts and cancellation/refund review match the action-card design. No deployment/commit/push.

Verification:128 booking-change checks,65 payment/mail assertions,21 Node tests, six desk HTTP groups and full verify gate passed. Four targeted HTTP rejections covered Cash/Maya, malformed amount and absent fresh Record proof. Native522×616 browser exercised both layouts, Tab/Enter/rejection, centered upload,500-character note, confirmation Cancel retaining input/file, actual QA Record1234.50, Edit/Extend highlights, cancellation review/return, Rooms password stage and Users confirmation. Original fee1000 retained; paid2234.50. Removed exact QA booking88/room19/events/upload; other bookings/rooms/events hashes unchanged. No stuck backdrop/scroll lock/overflow; one Chromium aria-hidden focus warning on Users modal dismissal, no JavaScript errors. Other viewport/orientation and real inbox tests remain pending.

Pending owner acceptance:
42. Edit and Extend: blue fields are editable and gray fields locked. After check-in only guest details are blue; Extend highlights only later checkout. Try keyboard focus and phone scrolling.
43. Verify: attached proof first, tap to enlarge — the original proof is view-only and must not offer replacement (v0.24.15 supersedes the earlier optional-replacement requirement). GCash/Bank transfer only with supported booking method selected; the amount is read-only at the stored reservation fee. Enter1234.5 on Record then Tab or Enter: show1,234.50 with a permanent peso sign; Enter must not submit. Invalid3,00, negative/zero and over-balance amounts must not save.
44. Record on a checked-in disposable booking: method → amount → new proof → reference → long note. Old proof must not replace the new-upload requirement. Check centered preview, enlarge/remove/reselect, note over200 characters and confirmation Cancel preserving all input. Save once; receipt/history show exact amount and unchanged reservation fee.
45. Booking/Rooms/Users: inspect cream/ocean action-card confirmations, close/Cancel and two-step password stage. Cancel/refund reason cards show correct guest versus homestay refund; final review Cancel restores the form. Never submit destructive actions on real records just to test styling.
46. Repeat payment, Edit/Extend and confirmation flows on desktop,390×844/360×800 portrait and844×390 landscape. All fields and footer actions remain reachable without sideways page pan; no stuck overlay. These sizes are not covered by the available522×616 native viewport.
47. Verify lock (v0.24.15): on a walk-in or any verified booking the Verify choice is disabled with a reason; Record remains disabled until check-in. After check-in, Record asks for a fresh proof and the old booking proof still appears unchanged in history.
48. Cancel/refund (v0.24.15): choose Guest versus Homestay, type a short reason, then attach a GCash/Bank receipt only when a refund is due. The preview is centered, can be enlarged, and no reference field exists. Zero-refund cancellation asks for neither method, proof nor password. Cancel the confirmation once and confirm the form keeps the reason.
49. Settings → My profile (v0.24.15): the photo block reads normally (not one word per line), shows the saved avatar once, and Replace/Remove + enlarge still work. Check the same page on a phone width.

## Payment unlock + guest emails — v0.24.17 (2026-12-08, local only)

Record payment no longer waits for check-in. As soon as the reservation fee is verified, any live booking (Confirmed included) may record the rest — this supersedes check47's “Record remains disabled until check-in” and check40's “after check-in: both enabled”. Verify still only records the stored fee once. The guest now receives plain-text email for: booking acknowledgement (unchanged), reservation-fee verification receipt (unchanged), every recorded payment until Fully Paid (new), guest cancellation and homestay cancellation with refund-pending wording (new), check-in (new) and check-out (new). Localhost stays silent; delivery depends on the host's `mail()`/SMTP. The Booking desk flash now reports whether each email was accepted for delivery.

Pending owner acceptance:
50. Booking desk, a Confirmed booking with no verification: open the payment chooser — Verify is enabled, Record is disabled with “Verify the initial reservation fee”. Verify ₱1,000. Reopen the chooser: Record is now enabled *before* check-in, with the subtitle “any time after the reservation fee is verified”. Record a partial amount with a fresh proof: Pay column shows Partial and the guest gets “Payment received”.
51. Record the remaining balance on the same Confirmed booking: Pay column becomes Paid, the guest gets the “Fully paid” email, and a later Record attempt is refused because the balance is zero.
52. Cancellations: cancel one disposable booking as Guest and another as Homestay. Both guests get different subjects (“Booking cancelled at guest request” / “Booking cancelled by the homestay”); a positive refund says the booking is waiting for the refund, a zero refund explains the non-refundable fee, and the reason note appears in both.
53. Check in a verified booking: the guest receives “Checked in …” showing the remaining balance. Check it out: “Checked out …” confirms the stay and total. Both flashes say whether the email was accepted for delivery.
54. Open the real inbox and spam folder for the guest address used. Inbox formats were pre-sent to kuji27v@gmail.com; live delivery still depends on the host's mail transport (if nothing arrives, the next step is SMTP, not a code change).
55. Repeat the Record-before-check-in flow on a phone width: the chooser, modal, balance summary and confirmation stay reachable with no sideways page pan.

## Booking action revision — v0.24.13 (2026-12-07, local only)

Owner approved Edit/Extend and Verify/Record choices, superseding the deferred behavior and locked-room/read-only-contact expectations in check34 below. Edit is always accessible; after check-in/finished only guest details can change. Extend changes only later checkout at PHP3,000 per added night, preserving the original fee/payments. Cancelled and finished stays cannot extend or reopen. Before arrival Verify only; after check-in both payment actions. Server restrictions, transactional overlap checks, stale-form protection, confirmation warnings and session CSRF are implemented. Source/XAMPP synchronized; no deployment/commit/push.

Verification:128 isolated booking-change checks,45 payment/mail assertions,21 Node tests, five desk HTTP groups and full verify.ps1 ALL GREEN; invalid/missing CSRF returned403. Native browser430–522px exercised extension save/cancel, field locks, over-capacity rejection, checked-in guest-details save and both payment paths. One extra night raised total3000→6000 without another fee; verified1000 plus recorded500 gave paid1500. No leftover modal/backdrop, overflow or console errors. Exact QA booking83/room18/events removed, all other records unchanged. Desktop/orientation and true multi-connection concurrency remain unverified; owner acceptance below remains pending.

Pending owner acceptance:
38. Open a booking's pencil → Edit/Extend/Close. Before check-in, edit room/dates/contact/guest count; Save must warn. After check-in, only guest name/contact/email/count are editable. Cancel at the warning and confirm input remains.
39. Extend a confirmed or checked-in stay by one/two nights: only checkout editable; preview and saved total/balance increase PHP3,000/PHP6,000. Original check-in, fee and verified paid remain identical. Same/earlier checkout and overlap must fail without changes; refresh stale forms before retrying.
40. Payment chooser before check-in: Verify enabled, Record locked. After check-in: both enabled. Each actual payment adds one history entry; receipt/history totals match, and a repeated stale submission cannot credit twice.
41. Repeat chooser/back/close/confirmation flows on desktop, portrait and landscape; no stacked backdrops, cut-off footer or horizontal page overflow. Cancelled/finished Edit remains present, but Extend is disabled and cannot reopen the stay.

## Admin booking revision — v0.24.12 (2026-12-07, local only)

Add/Edit field order now matches the owner's layout, with Edit room locked and contact details read-only. Confirmation locking and broader edit behavior are deferred for extension planning; existing save rules remain. See details contains the shared guest receipt folio, history and proof viewer; only Save as PNG/Close in its footer, no separate receipt shortcut. PNG excludes history; cancellation uses a calendar-X icon. Live remains0.24.10; no deployment/commit/push.

Verification:20 Node tests, five HTTP desk checks and full verify.ps1 pass. At430×558, native browser exercised Add/Edit, receipt/history scrolling, proof overlay, Save as PNG and Close; actual900×980 export checked with no history and correct amounts/images, no console errors. Scoped review's heading contrast collision was reproduced and corrected. Other viewport/orientation acceptance is still pending; owner booking24 was not changed. Existing export truncation for detail values longer than36 characters is unchanged.

## Offers icon revision — v0.24.11 (2026-12-07, local only)

Owner now requests scooter motion only inside What We Offer, superseding the all-page motion requirements in checks28–29. Removed duplicate scooter cover badges on Home/Rooms, preserved actual perk information/filtering, added five hover-only amenity effects and made slideshow playback status screen-reader-only. Effects use native CSS/SVG, no dependencies; reduced-motion and non-hover pointers keep the new icons static. Live remains v0.24.10; no deployment/commit/push.

Verification: scooter scope red/green regression, 19 Node tests, 15 icon checks and full verify.ps1 passed. Local rendered DOM at430×558 has no overflow, no scooter cover badges, Offers-only ride bindings, five idle icons and clipped live status. Native pointer/screenshot testing was blocked by unavailable Qoder Browser viewport; Chrome DevTools and Playwright cannot launch because Chrome is not installed. Actual hover, mobile portrait/landscape, touch and reduced-motion UI remain pending, not passed. New owner checks30–32 below.

## Compact scooter revision — v0.24.10 (2026-12-07, deployed)

Owner requested original compact banner/badge sizing, no downward detour, and slower travel in front of the text, then explicitly approved deployment/commit/push. Source/XAMPP/Alwaysdata now0.24.10. Seven runtime files passed remote lint/SHA-256 checks; eight live HTTP page/asset checks passed, with public CSS/JS hashes matching source. Live browser confirmed compact padding and a4.04sec horizontal linear ride with no overflow; only the pre-existing hidden-curtain image404 appeared. Live database configuration checksum unchanged; no database writes or uploaded-media replacement. Private rollback: /home/eavshomestay/eavs-v02410.wGIYHy/previous-v0249.tar.gz. Git checkpoint targets feature/room-media-editor, not main. Test29 added; the old lower-lane requirement in28 is superseded.

Verification: updated tests failed against the old motion, then all18 Node regressions and full verify.ps1 passed; scoped review found no substantive issues. Local430px browser exercised Home/Rooms/details hover: original padding,4–4.04sec measured rides, no overflow, and zero relative vertical motion on measured Rooms perk/details banners with12px right endpoints. Compact text-line appearance inspected in screenshots. Physical touch, desktop/narrow-phone and reduced-motion UI remain unverified; automated touch/resize/reduced-motion cases pass. Owner acceptance of the new revision remains pending.

## Motion follow-up — v0.24.9 (2026-12-07)

Owner-approved scroll reveals and full-width rightward scooter rides are deployed. Eight runtime files passed remote lint/hash checks; eight live page/asset HTTP checks passed and served CSS/JS hashes match source. Database configuration/media unchanged; private rollback: /home/eavshomestay/eavs-v0249.PVaYZm/previous-v0248.tar.gz. No new commit/push. Motion tests27–28 extend the pending owner checklist to1–28.

Local browser at430px verified gallery reveals after nearly three minutes, landing banner/badge rides reaching12px from the right edge in a lower lane, and Offers pause/manual room transitions. Live Rooms badge/perk and room-details banner rides also reached12px from the right edge and3px from the bottom, with no horizontal page overflow. Desktop/narrow-phone, physical touch, reduced-motion/JS-off UI and full lower-section scroll coverage remain unverified; reduced-motion/touch/resize behavior has automated regression coverage. Existing hidden-curtain background404 remains.

## Implementation progress

- Baseline: full verification passed; existing uncommitted work backed up under tools/.qa. Owner booking24 preserved.
- Shared foundation: explicit amenity catalog/JSON helpers, authoritative gallery areas, four-per-area final-state validation and dry-run migration implemented; 15 new helper checks and 15 SVG checks passed. Independent review complete; migration narrowed to amenities only, no photo-area writes.
- Shared selected-photo preview/enlarge/remove controls, guest active-room galleries/offer rotation and admin transactional editor implemented. Admin save rolls back staged changes and keeps saved images on failure; post-commit cleanup checks references. Shared asset key20261207j, APP_VERSION0.24.8.
- Local amenity migration applied to rooms1/2; original backup tools/room-media-originals-20261207-095452-652ad829.json. Wording/order/icon semantics compared with the backup and preserved. No photo-area/schema migration; owner booking24 preserved.
- Verification: full tools/verify.ps1 ALL GREEN; helper15, SVG15, email/payment40, transactional room-save23, guest HTTP16, isolated HTTP form/upload18, upload lifecycle8, carousel3, booking missing-media/BFCache and forced JPEG-failure regression. Independent final review approved after correcting failed-encoding propagation.
- Browser exercised guest proof preview/enlarge/remove; admin gallery selection/counts/removal, saved remove/Undo, viewer/Escape/focus return; active landing autoplay/pause/manual room/photo controls. Phone-sized inspected layouts had no horizontal page overflow or console warnings/errors. Wider desktop/narrow-phone, every account/payment upload UI, zero/one-room rendered layouts and real inbox delivery remain unverified. This implementation-phase record is supplemented by the release verification above; owner acceptance is not claimed.
- Ruling: preserve the current source checkout and its uncommitted work on a separate feature branch rather than creating an unrequested worktree or committing/stashing existing work. Model selection is unavailable; agents inherit the session model.
- Ruling: max_file_uploads is 20 locally; room storage remains twenty gallery photos plus separate main images. Save at most twenty new files per request, with explicit guidance to save main images separately when needed. Do not change server settings or silently truncate.
- Ruling: approved migration converts both existing local rooms' amenity strings without changing their wording/order. Only amenities are migrated; valid photo areas stay untouched.

## Outcome

Manage each room once in Add/Edit Room. Its saved photos, photo areas, amenity labels/icons and visibility then drive the admin preview, guest room details, landing galleries, What We Offer and room cards. Keep the current ocean/cream/wood palette, Georgia headings, Segoe UI body, SVG style and offline operation.

## Findings behind the plan

- `index.php:12–25` hardcodes the About gallery independently of the active-room query at line 5. This explains why Room 2 photos remain after hiding Room 2.
- `index.php:68–73` places Essentials inside the photo mosaic. Lines 81–101 hardcode the Room 1 photo and shared offer cards.
- `admin/rooms.php:4–18` enforces eight gallery photos per room; lines 63–80 remove photos, update areas and upload another batch. Edit disables uploads at eight even when a removal is being selected.
- `room_images` already associates each photo with a room, area and display order. No folder scan or hardcoded room ID is needed.
- `config/helpers.php:155–182` stores amenities as lines and chooses icons from words. Explicit user-selected icons require persisted icon keys, not just keyword inference.
- Guest proof upload already has preview/remove; account settings already has a profile preview. Other upload fields need the same behavior. Account photo downscaling is asynchronous and must not restore a file after the user removes/replaces it.
- Current image replacement can delete an old file before the entire edit succeeds. The revised room save must preserve existing images on failure.

## 1. Consistent upload controls throughout the system

Scope: guest booking proof; admin walk-in and Record Payment proof; Add/Edit Room front, fallback cover and gallery; Create Account photo; Settings profile photo.

Each control provides:
- A thumbnail immediately after selection, filename and a clear Remove selection button.
- An enlarged on-page preview without reopening the file picker.
- Per-file removal for multiple selection; adding another batch preserves the existing selected queue.
- Clear Current saved / New selection / Remove on save states where applicable.
- Consistent normal, hover, focus, disabled and error styles, including readable file-button text.

Safety contract:
- Removing a new selection only clears the pending upload. In Edit, the saved image reappears.
- Removing a saved gallery/profile photo is a separate explicit action with Undo until Save. Cancel does not delete anything.
- The required room fallback cover may be replaced but cannot be left empty. An optional front image may be removed, revealing the fallback cover.
- Existing payment evidence is not given a destructive delete action. Only the newly selected, not-yet-recorded proof can be cleared; required-proof validation remains authoritative.
- Preview object URLs are revoked on removal/replacement/modal reset; late resize callbacks cannot reinsert cleared files.
- JPG/PNG/WebP and current server limits remain. Check individual and combined request limits, invalid images and interrupted uploads. No silent truncation.
- Validation errors preserve text and saved-photo state. If the server rejects a POST, clearly request reselection of unsaved files; do not claim the browser retained files it cannot retain.

## 2. Add/Edit Room: deliberate layout and photo-area tabs

Use the same layout in both forms, within the existing centered, scrollable record-modal shell.

Unit information:
- Full-width Room name.
- Equal-width Colour / Capacity row.
- Equal-width Price per night / Bed type row.
- Full-width Description, Amenities and Package note sections.
- Shared field heights, aligned labels/hints and uniform gaps; one column on phones.

Main photos:
- Two matching panels: Front photo (used on guest cards) and Fallback cover.
- Both display their current saved image beside/below their upload control, plus any new selection.
- Explain the front-versus-fallback relationship instead of presenting two unexplained cover fields.

Gallery tabs:
`Outside / front | Bedroom / interior | Dining | Bathroom | Kitchen`

Each tab shows an area label, saved/pending counts, its own Add photos control, existing thumbnails, selected thumbnails, preview, remove/undo and an explicit Move to area control for reclassification. Area is determined by the chosen tab, not one ambiguous global dropdown. Tab changes preserve all unsaved work.

Owner-approved limit: four gallery photos in EACH of the five areas, up to twenty per room. Show a per-tab counter (for example, 3 of 4) and an overall count. Enforce each area's final count in the browser and server, including saved photos, pending additions, removals and moves between areas; unused slots in one area cannot be borrowed by another. Removing a saved photo frees a pending slot in its area immediately. Main front/fallback photos remain outside these gallery limits. Existing areas already above four must not be silently truncated or have photos deleted: display every existing photo and require explicit removal or reassignment before saving a gallery change. Check the combined request-size and PHP file-count limits for twenty gallery files plus two main photos before enabling full-batch submission; do not silently drop files or raise server limits without approval.

Save validates the complete change before publishing it. Stage new uploads, update room/gallery records transactionally, then delete only eligible old app-uploaded files after success and only when no longer referenced. Failure rolls back records and cleans up only new staged files. Never modify/delete seeded property originals.

## 3. Explicit amenity rows and icon selection

Replace the plain textarea UI with a visible list: icon preview + one amenity label + icon picker + remove row. An Add amenity button creates another row. Presets offer current icons such as Air conditioning, TV, Wi-Fi, Water dispenser, Dining, Fridge, Shower, Parking, Beds and Fan. Custom text remains allowed, with a visible generic icon or a deliberately chosen icon.

Use the same whitelisted SVG catalog for the editor and all guest/admin displays. Do not accept raw SVG/HTML from form input. A label change must not silently change an explicitly selected icon.

Persist ordered label/icon-key entries as JSON in the existing amenities TEXT field. Use an explicit, backed-up migration to convert current newline values, preserving wording/order and the icons currently inferred by the existing helper. Update every consumer together; no invented amenities, no silent rewrite based on guesses and no runtime schema alterations. Keep a plain form fallback when enhancement JS is unavailable.

## 4. Organized See details

The request includes the admin Rooms “See details” modal; reorganize it and the guest Room Details page consistently:
1. Cover/front photo, with click-to-enlarge.
2. Important information: nightly rate, capacity, bed type and check-in/out; admin-only status/metadata stay in admin.
3. Description.
4. Amenities and actual package note.
5. Room gallery grouped Outside/front → Bedroom/interior → Dining → Bathroom → Kitchen.

Use clear headings, themed icons and calm spacing. Empty areas say no photos have been added; never borrow another room's pictures. Keep guest booking actions, admin edit actions and existing lightbox accessibility. Show the main front photo in Outside without duplicating it where already present.

## 5. Landing gallery follows active-room data

Replace the fixed room-photo list with one named gallery section for each active room, grouped by area and sourced from saved room images/front cover. Keep shared property exterior imagery clearly separate from room-specific sections.

- A newly created Pending room stays hidden; approval adds its section.
- Hiding a room removes its gallery, lightbox entries, room card and offer-slide participation on the next public page load.
- Reactivation restores the saved gallery; it does not delete/re-upload photos.
- Saved additions/removals/reclassifications appear on the next public page load, from the same room data.
- Preserve original file folders, including room1/room2/outside. Database room/area ownership, not folder names, controls display for current and future uploads.
- Move Essentials below the complete gallery, outside the photo grid. Its copy must not claim every room has amenities that are not shared by the active rooms; use accurate shared data or neutral wording.
- Use responsive photo grids without empty reserved room columns; retain uncropped image viewing and lightbox behavior.

This proposal is data-driven on page load, not live polling. The 10-second interval below controls presentation, not database refresh. An already-open guest page sees admin changes after refresh.

## 6. What We Offer: active-room carousel

Retain the photo/amenities split layout but identify the current room clearly. Cycle active rooms every 10 seconds. Each room shows only its saved amenities, selected icons, package note and own photos. New approved rooms join automatically; hidden rooms never enter the rendered rotation.

Provide Previous/Next room, room indicators and Pause/Play. Within the current room, photos advance around every 3 seconds with manual photo controls and an area caption. Remember each room's photo position between room turns so all photos eventually appear instead of restarting at its first dining photo. Do not rush up to twenty photos through a single 10-second interval; users can pause the room rotation to view every picture.

Keep the selected room's text, perks, photo and lightbox target synchronized. Pause autoplay during hover/focus, an open photo viewer, or a hidden browser tab; avoid keyboard-focus jumps. Reduced-motion mode defaults to manual navigation. Without JS, render usable static room sections. One active room needs no room rotation; zero active rooms and missing photos/amenities receive honest empty states without showing another room's content.

## 7. Explore Rooms and guest interaction polish

- Show every saved amenity on both landing Explore Rooms and the Rooms listing. Remove +N more truncation; chips wrap normally.
- Small ocean/wood hover emphasis and restrained lift on amenity chips, without suggesting they perform an action when they do not.
- Owner amendment (v0.24.10, 2026-12-07; deployed after approval): restore compact guest badges/banners and run the scooter right across the full width on its original line, in front of stationary text. This supersedes v0.24.9's lower lane and extra padding. Use steady linear motion, 4–9 seconds per ride depending on width, with a brief fade/reset. Cover landing, Rooms and room-detail instances; hover/touch/linked-badge focus starts one finite ride; reduced motion prevents/cancels it.
- Keep one remaining room card left-aligned rather than centered, and avoid a misleading blank placeholder for a hidden room.

## Delivery order and technical scope

1. Read-only baseline checks and backups; preserve existing uncommitted v0.24.6/v0.24.7 work.
2. Shared upload preview/remove behavior, room save safety, gallery tabs and amenity persistence migration.
3. Admin and guest details sections.
4. Data-driven landing room galleries and separate Essentials.
5. Room/photograph rotation, complete amenity chips and guest-only hover polish.
6. Browser/regression verification, documentation and cumulative testing checklist update.

Main existing code: admin/rooms.php, admin/bookings.php, admin/users.php, admin/settings.php, booking.php, index.php, rooms.php, room-details.php, config/helpers.php, config/image.php, assets/js/admin.js, assets/js/main.js, assets/js/gallery.js, assets/css/admin.css and assets/css/style.css. Add only the small shared upload/catalog/migration files genuinely needed; update installer/schema assumptions and deployment manifest if new runtime files are added. Bump affected cache keys in all shared loaders.

No new CDN, package dependency, external icon service or background framework. Preserve booking overlap locks, ledger, email stages, receipt privacy, roles and required proofs. No direct production modifications without separate deployment authorization.

## Cumulative owner testing queue — all pending owner acceptance

Agent verification above is separate from your acceptance tests. Start local XAMPP Apache/MySQL, open http://localhost/EAVS%20Homestay%20Website%20Development/, and hard-refresh once. Use disposable local test records, never delete a real booking or original photo. New room/media features are not on the hosted site yet; real inbox tests require the already-deployed email flow.

1. Website booking for a ₱3,000 stay: acknowledgement shows ₱1,000 fee awaiting verification and conditional ₱2,000 arrival balance; fee is included, not extra.
2. Admin first verification: defaults to ₱1,000; Cancel preserves inputs; Confirm records once.
3. Verification email: amount received and verified paid ₱1,000; actual remaining ₱2,000.
4. Partial, later and full payments: actual balance, no second reservation-fee deduction.
5. Repeat/stale payment submit: no duplicate ledger credit.
6. Desk booking: one verified receipt email.
7. Reopen/refresh receipt: no additional email.
8. Receipt dialog and downloaded PNG: same figures/status.
9. Actual inbox/spam folder: both email stages arrive; failures are reported honestly. Localhost intentionally sends nothing.
10. What We Offer amenity icons and scooter strip: consistent ocean-outline style on desktop/phone; only current-room amenities.
11. Landing and Rooms chips: all amenities, working filters and sorting.
12. Guest details/booking perks and admin Rooms See details: same trusted amenity icons.

New v0.24.8 acceptance checks:

13. Each upload form: select → preview → enlarge → remove → reselect → submit; clearing a required selection blocks submit.
14. Current versus selected photos: clearing replacement restores current image; deleting saved gallery/photo shows pending removal; Undo and Cancel preserve it.
15. Gallery tabs: several areas in one save, four-photo limit per area and twenty total; fifth photo rejected even if another area has space; full target-area moves rejected; remove-and-replace at capacity; legacy over-limit photos preserved; combined upload count/size handled without silent loss.
16. Failed/invalid/oversized/mixed uploads: no half-applied room edits, lost original files, silent skipped photos or misleading success.
17. Amenities: presets/custom label, explicit icon, add/remove/order retention, same result in every public/admin display.
18. Add/Edit field alignment, scrollable modals and readable upload hover states on phone/tablet/desktop.
19. Admin See details and guest details: correct section order, area grouping, current cover and no duplicate photos.
20. Room visibility lifecycle: Pending → approved → hidden → reactivated affects galleries/lightboxes/offers/cards together after reload; no owner's room must be toggled merely for automated testing.
21. Saved photo/amenity edits reflect on the landing page; hidden-room photos never appear in another room's gallery.
22. Essentials sits below galleries and makes no unsupported all-room claims.
23. Room rotation at 10 seconds; own-photo slideshow; next/previous/pause; progress resumes so all photos can be viewed; correct lightbox.
24. All amenity chips visible; hover styles and full-width rightward scooter animation without text/layout movement (owner's v0.24.9 amendment).
25. Edge states: no active rooms, one room, more than two rooms, no gallery/amenities, long labels, twenty photos across five full areas, reduced motion, JS off, hidden tab and narrow screens.
26. Re-run existing booking/payment/email/auth regressions; source/mirror parity, PHP lint, rendered-output leak scan, HTTP routes and Apache error delta through tools/verify.ps1 after each implementation block.

New v0.24.9 acceptance checks (implementation/deployment approved; acceptance pending):

27. Wait longer than eight seconds before scrolling: gallery headings/photos, Offers, KPIs, room cards, booking and contact reveal on arrival without missing content; offer room/photo changes animate while pause/manual/lightbox behavior still works. With reduced motion or JavaScript off, content remains visible.
28. Hover scooter banners and badges on Home, Rooms and room details: the scooter reaches the far right and resets without clipping or shifting layout. Repeat after resizing; test phone taps and linked-badge keyboard focus; reduced motion prevents/cancels rides. The original lower-lane requirement is superseded by check29.
29. v0.24.10 (local and live): confirm banners/badges are compact again, with no empty lower lane. Hover each Home, Rooms and room-details scooter: it stays on its original text line, visibly travels in front of the words at a steady slower pace (4–9 seconds total), then fades/resets. Text and container height must not move; repeat hover must work without stacking rides. Check phone taps, linked-badge keyboard focus and reduced motion. Deployment was subsequently explicitly approved and completed; broader owner acceptance remains pending.

30. Local Home → What We Offer: hover Air conditioning (snowflake spins then pops), Flat-screen TV (white glowing screen), water dispenser (droplet bounce), dining (fork/knife clash), and electric fan (spin). Move away and hover again; no idle loops, shifted labels or clipped icons. Repeat on each room's offer slide; unrelated amenity chips/admin previews stay static.
31. Local Home room cards and Rooms: duplicate Free scooter photo badges are gone; amenity/perk text and Free scooter filter still work. Hover Rooms/details scooter icons: no ride. Only the What We Offer perk banner retains its slow compact horizontal ride. The slideshow status sentence is no longer visible, but Pause/Play, room/photo arrows and the photo lightbox must still work. This supersedes the all-page scooter scope in28–29.
32. Test local Home/Rooms/details at phone portrait (390×844 and360×800) and landscape (844×390): no horizontal page pan, clipped icons/text or inaccessible controls. Touch-only devices keep the five new hover effects static; Offers scooter retains its finite tap ride. Enable reduced motion: no new icon motion/glow or scooter ride. Actual browser orientation/hover checks are currently blocked, not marked passed; 430×558 read-only DOM inspection is not a substitute for this test.

33. Local Admin → Booking → New booking: check Room beside Guests, Check-in beside Check-out, Guest name beside Contact number, then full-width Email on desktop. On phones, fields stack in that order and the body scrolls while footer actions remain reachable. Existing payment method/proof requirements remain.
34. Open Edit on an existing non-cancelled booking: same information order, room locked, contact details read-only, dates/guests still editable. Cancel without saving. Confirmation locking is intentionally deferred for extension planning, not a missing implementation.
35. See details: receipt matches the guest folio with correct booking number, guest, dates, room photo, total, verified payment and remaining/conditional balance. History and proof links remain below it. Footer contains only Save as PNG and Close; no extra receipt action or new-tab navigation.
36. Save as PNG: inspect the900×980 image for the correct booking/amounts/photo and no history. Open another booking and export again to confirm isolation. Close returns to the register without a stuck backdrop; proof opens/closes in the in-page viewer.
37. Check the new calendar-X cancel/refund icon and tooltip without submitting a cancellation. Repeat Add/Edit/See details at desktop, narrow-phone portrait and landscape; verify scrolling, visible buttons, white receipt heading and no page overflow. Automated/browser430px checks passed; other viewports and owner acceptance remain pending.

New v0.24.16 acceptance checks:

38. Booking register Pay column: a checked-in stay with only part of the total recorded shows “Partial”; after recording the remaining balance it shows “Paid”; a verified booking must never keep saying “Reservation fee”. Untouched bookings still show “Reservation fee” (advance) or “Full payment”.
39. Finished and cancelled rows (CheckedOut, Completed, Declined) show no cancel/refund action and open no cancel modal; Confirmed/CheckedIn still do. A stale form cannot cancel a finished stay — the server refuses and the booking/money stay unchanged.
40. Users → See details: read-only card (photo, name, username, role/status, email, phone, created, last sign-in), no password fields. Edit user: replace/remove photo, edit names/email/username/phone, choose Staff/Admin (Owner locked), and optionally reset the password using your own current password. Wrong password, duplicate username/email or a weak password keeps the modal open with the reason and your typed values. Your own row offers See details only; edit yourself via Settings → My profile.
41. Repeat Users view/edit on desktop, phone portrait and landscape: scrolling inside the modal, footer reachable, reveal-eye buttons work, no duplicate saved-photo tile, no page overflow.

Use disposable agent-created local fixtures for state-changing checks and remove only those fixtures afterward. Preserve owner records, original assets and live configuration. Record automated checks separately from owner's acceptance and real inbox testing.

## Approval boundary

Owner approved the plan with four gallery photos per area (twenty total per room), replacing the proposed eight-photo shared limit. Room rotation stays every 10 seconds, photo rotation around 3 seconds, and public updates after Save plus page refresh. Deployment, commit and push remain separate decisions.
