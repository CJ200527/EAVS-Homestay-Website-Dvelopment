# Builds the pre-deployment QA & security report (DOCX).
# Screenshots: tools/.qa/crops (generated from live in-app browser captures).
import os
from docx import Document
from docx.shared import Pt, Inches, RGBColor
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.enum.table import WD_TABLE_ALIGNMENT
from docx.oxml.ns import qn
from docx.oxml import OxmlElement

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
CROPS = os.path.join(ROOT, "tools", ".qa", "crops")
OUT = os.path.join(ROOT, "EAVS_QA_Report_2026-12-06.docx")

OCEAN = RGBColor(0x0A, 0x4A, 0x7A)
INK = RGBColor(0x1A, 0x2A, 0x3A)
WOOD = RGBColor(0xC8, 0xA9, 0x7E)

doc = Document()

# Base styles
normal = doc.styles["Normal"]
normal.font.name = "Segoe UI"
normal.font.size = Pt(10.5)
normal.paragraph_format.space_after = Pt(6)

for name, size in [("Title", 30), ("Heading 1", 18), ("Heading 2", 13.5), ("Heading 3", 11.5)]:
    st = doc.styles[name]
    st.font.name = "Georgia"
    st.font.size = Pt(size)
    st.font.color.rgb = OCEAN
    st.font.bold = True

for section in doc.sections:
    section.top_margin = Inches(0.8)
    section.bottom_margin = Inches(0.8)
    section.left_margin = Inches(0.9)
    section.right_margin = Inches(0.9)


def para(text="", bold=False, italic=False, size=None, color=None, space_after=None, align=None):
    p = doc.add_paragraph()
    r = p.add_run(text)
    r.bold = bold
    r.italic = italic
    if size: r.font.size = Pt(size)
    if color: r.font.color.rgb = color
    if space_after is not None: p.paragraph_format.space_after = Pt(space_after)
    if align: p.alignment = align
    return p


def bullet(text, bold_lead=None):
    p = doc.add_paragraph(style="List Bullet")
    if bold_lead:
        r = p.add_run(bold_lead)
        r.bold = True
    p.add_run(text)
    return p


def shade(cell, hex_color):
    tcPr = cell._tc.get_or_add_tcPr()
    shd = OxmlElement("w:shd")
    shd.set(qn("w:val"), "clear")
    shd.set(qn("w:color"), "auto")
    shd.set(qn("w:fill"), hex_color)
    tcPr.append(shd)


def table(headers, rows, widths=None):
    t = doc.add_table(rows=1, cols=len(headers))
    t.style = "Table Grid"
    t.alignment = WD_TABLE_ALIGNMENT.CENTER
    hdr = t.rows[0].cells
    for i, h in enumerate(headers):
        hdr[i].text = ""
        p = hdr[i].paragraphs[0]
        r = p.add_run(h)
        r.bold = True
        r.font.size = Pt(9.5)
        r.font.color.rgb = RGBColor(0xFF, 0xFF, 0xFF)
        shade(hdr[i], "0A4A7A")
        if widths: hdr[i].width = Inches(widths[i])
    for row in rows:
        cells = t.add_row().cells
        for i, val in enumerate(row):
            cells[i].text = ""
            p = cells[i].paragraphs[0]
            r = p.add_run(str(val))
            r.font.size = Pt(9)
            if widths: cells[i].width = Inches(widths[i])
    doc.add_paragraph().paragraph_format.space_after = Pt(2)
    return t


def shot(name, caption, width=4.6):
    path = os.path.join(CROPS, name + ".jpg")
    if not os.path.exists(path):
        para("(screenshot missing: %s)" % name, italic=True)
        return
    doc.add_picture(path, width=Inches(width))
    doc.paragraphs[-1].alignment = WD_ALIGN_PARAGRAPH.CENTER
    cap = doc.add_paragraph()
    cap.alignment = WD_ALIGN_PARAGRAPH.CENTER
    r = cap.add_run(caption)
    r.italic = True
    r.font.size = Pt(8.5)
    r.font.color.rgb = RGBColor(0x5A, 0x6A, 0x7A)


# ---------------- Cover ----------------
para("EAV'S HOMESTAY", bold=True, size=12, color=WOOD, align=WD_ALIGN_PARAGRAPH.CENTER, space_after=2)
para("Booking & Management System", size=10, color=INK, align=WD_ALIGN_PARAGRAPH.CENTER, space_after=30)
para("Pre-Deployment QA &\nSecurity Test Report", size=26, color=OCEAN, align=WD_ALIGN_PARAGRAPH.CENTER, space_after=18)
para("Full system test · adversarial testing · design review · database audit", italic=True, size=11,
     align=WD_ALIGN_PARAGRAPH.CENTER, space_after=40)
table(
    ["Item", "Value"],
    [
        ["Report date", "December 6, 2026 (demo: December 7, 2026)"],
        ["System version", "v0.21.8"],
        ["Environment", "XAMPP · PHP 8.2 · MariaDB · localhost (offline-first)"],
        ["Scope", "Guest site, admin panel, database, uploads, reports, authentication"],
        ["Verdict", "PASS — ready for demo and deployment after the owner checklist in §7"],
    ],
    widths=[1.6, 4.9],
)
doc.add_page_break()

# ---------------- 1 Executive summary ----------------
doc.add_heading("1. Executive summary", level=1)
para("Every page, button, form and protected action was exercised against the live system on localhost, "
     "the same way a guest, a staff member and an attacker would use it. The audit combined manual UI testing "
     "in a real browser, direct URL and form probes, SQL/HTTP checks and a database review.")
para("The system passed the functional tests: guests can search availability, book, and read their receipt; "
     "staff can verify money, check guests in and out, cancel with the correct refunds; the owner can create, "
     "approve, deactivate and delete users and rooms. All reported defects were fixed in this round and "
     "re-verified, and the project's automated gate (tools/verify.ps1) reports ALL GREEN.")
table(
    ["Area", "Result", "Notes"],
    [
        ["Guest booking flow", "PASS", "Instant confirmation, 24-hour hold, overlap guard, receipt privacy"],
        ["Admin bookings & money", "PASS", "Ledger balanced; wrong password blocked; correct refund applied"],
        ["Users & approval", "PASS", "Pending → approve → login → deactivate (live session revoked) → delete + photo"],
        ["Rooms inventory", "PASS", "Pending hidden; approve shows; edit; deactivate hides; delete removes files"],
        ["Settings (6 tabs)", "PASS", "All tabs render warning-free; preferences save"],
        ["Reports, exports, print", "PASS", "CSV/PDF verified; print stylesheet hides chrome"],
        ["Authentication", "PASS", "DB-backed lockout, role gate, session revocation, receipt access control"],
        ["Injection / XSS", "PASS", "SQLi payloads and <script> payloads handled without errors or leaks"],
        ["Uploads", "PASS", "Real image check; spoofed extension rejected"],
        ["Design & responsiveness", "PASS", "No overflow or console errors at 494 px; motion has JS-off fallback"],
        ["Database & code hygiene", "PASS", "Every column/setting used or documented; dead code removed"],
    ],
    widths=[1.9, 0.7, 3.9],
)
para("Fixes made in this round: 12 (security 5, data integrity 3, UX consistency 2, performance/cleanup 2). "
     "Residual items are documented in §6; none block the demo.", bold=True)

# ---------------- 2 Method ----------------
doc.add_heading("2. Environment and method", level=1)
bullet("Live application at http://localhost/EAVS Homestay Website Development/ (source → mirror sync).", "Live system: ")
bullet("Qoder in-app browser at phone width (≈494 px) for UI flows and screenshots; HTTP probes with fresh cookie jars; MySQL queries to confirm stored state; PHP lint; Apache error log.", "Tools: ")
bullet("tools/verify.ps1 — parity, PHP lint, rendered-output leak scan, 13 routes, booking POST smoke tests, error-log delta. Run after every change block; final run ALL GREEN.", "Automated gate: ")
bullet("Only agent-created test records were removed. The owner's booking #1 and demo rows #47–54 were never modified or deleted.", "Data safety: ")

# ---------------- 3 Fixes ----------------
doc.add_heading("3. Defects found and fixed", level=1)
table(
    ["#", "Area", "What was wrong", "Fix (and proof)"],
    [
        ["1", "Receipt privacy", "Any visitor could open another guest's receipt by changing ?id=", "Receipt opens only for the booking browser (session allow-list) or a signed-in admin; ids 9/50 tested"],
        ["2", "Date input", "Malformed dates could reach date math (and SQL) on booking/availability", "valid_ymd() gate everywhere; availability now rejects bad dates with clean JSON"],
        ["3", "Login lockout", "Lockout lived partly in the browser session — a fresh profile could retry", "DB table login_attempts (username+IP); 5 failures lock across new cookie jars; success clears"],
        ["4", "Session revocation", "A deactivated/deleted user kept working until logout", "auth.php re-checks active/pending/role every request; deactivate → next request redirected ?revoked=1"],
        ["5", "Config exposure", "config/ PHP files were reachable over HTTP", "config/.htaccess deny; /config/* → 403"],
        ["6", "XSS in room data", "Room JSON printed into booking JS without hex escaping", "JSON_HEX_* flags; quote payloads render escaped"],
        ["7", "Staff scope", "Staff could open room inventory by URL", "require_admin() on rooms"],
        ["8", "Report export", "Booking-number helper initialised after the export branch", "Moved before exports; CSV BKNG-049 + PDF verified"],
        ["9", "Upload spoofing", "A text file named .jpg was accepted by extension", "getimagesize() check after move; fake .jpg rejected with toast, no room created"],
        ["10", "Toast consistency", "Rooms/Users errors still rendered as inline alerts that push the layout", "toast_script() floating toast (verified live)"],
        ["11", "Dead code", "Unused helpers, old confirm modal, unused 276 KB FullCalendar include", "Removed; files kept on disk; verify green"],
        ["12", "Unescaped policy output", "Check-in/out setting echoed without escaping in guest pages", "esc() on every echo"],
    ],
    widths=[0.3, 1.1, 2.3, 2.8],
)

# ---------------- 4 Tests ----------------
doc.add_heading("4. Test results", level=1)

doc.add_heading("4.1 Authentication and session security", level=2)
table(
    ["Test", "Expected", "Result"],
    [
        ["Wrong password", "Generic failure, no session", "PASS"],
        ["SQL injection in login", "Rejected as bad credentials", "PASS"],
        ["5 failures then 6th attempt (new browser each)", "Locked out with countdown", "PASS"],
        ["Pending account, correct password", "\u201cWaiting for owner approval\u201d, no session", "PASS"],
        ["Approved account sign-in", "Dashboard, last-login recorded", "PASS"],
        ["Deactivate while signed in", "Next request → login.php?revoked=1", "PASS"],
        ["Receipt URL guessing (guest)", "Neutral \u201cnot available in this browser\u201d message", "PASS"],
        ["Direct /config/* request", "403 Forbidden", "PASS"],
    ],
    widths=[3.0, 2.5, 0.9],
)

doc.add_heading("4.2 Adversarial probes", level=2)
bullet("' OR 1=1-- , single quotes and UNION SELECT payloads on Users, Booking, Rooms and report search: no SQL errors, all pages 200 with normal output.", "SQL injection: ")
bullet("<script>alert(1)</script> in search: reflected as &lt;script&gt; — no execution.", "Cross-site scripting: ")
bullet("Text file uploaded as .jpg: rejected by byte inspection; no record created.", "Upload spoofing: ")
bullet("Receipt and admin pages requested without session: redirected to login; receipt ids blocked as above.", "Forced browsing: ")
bullet("Staff-style account cannot open Rooms (require_admin) or owner-only settings/refunds (server re-checks).", "Privilege checks: ")

doc.add_heading("4.3 Guest booking flow", level=2)
bullet("Invalid dates rejected by the availability endpoint; valid range returns correct nights and total (2027-03-10 → 12 = 2 nights, ₱6,000).", "Availability: ")
bullet("End-to-end booking #123 created from the form: instant Confirmed, Unpaid, 24-hour hold, receipt rendered in-page.", "Booking: ")
bullet("Terms hidden field gate, required contact fields, repopulation after errors, no sessionStorage draft.", "Form rules: ")
bullet("Overlap guard still rejects a second booking for the same room and dates inside the transaction lock.", "Double booking: ")

doc.add_heading("4.4 Admin bookings and money", level=2)
bullet("Recorded ₱6,000 Cash → Fully Paid; booking_events holds the payment row.", "Payment: ")
bullet("Cancel with wrong owner password: rejected, nothing changed (row still Confirmed). Correct password: refund ₱5,000, fee retained, status Declined, ledger balanced (6,000 payment − 5,000 refund = 1,000 paid).", "Refund: ")
bullet("Check-in/out, walk-in create with proof, guest search all worked; test booking removed afterwards with its events.", "Other actions: ")

doc.add_heading("4.5 Users and approval workflow", level=2)
bullet("Created qa_demo with first/M.I./last, email, PH mobile and photo → stored Pending (active 0 / pending 1), USR-023.", "Create: ")
bullet("Sign-in blocked while pending; approval toast; sign-in works; deactivation revoked the live session; delete removed row, photo file and session access.", "Lifecycle: ")
bullet("Last-active-owner protection remains in place (not exercised destructively).", "Owner guard: ")

doc.add_heading("4.6 Rooms inventory", level=2)
bullet("Fake image rejected. Valid front + cover uploads stored; room created Pending and absent from index, rooms, details and booking.", "Create: ")
bullet("Owner-password approval made it visible on all guest pages; edit updated name and price instantly.", "Approve & edit: ")
bullet("Deactivate hid it (details URL shows the guest 404-style state without leaking data); delete removed row, gallery rows and image files.", "Hide & delete: ")

doc.add_heading("4.7 Settings", level=2)
bullet("All six tabs (Profile, Homestay, Booking, Alerts, Preferences, System) returned 200 with no PHP warnings; Preferences saved with a toast.", "Tabs: ")
bullet("Guest copy reads policy values (fee, hold, check-in/out, contact details) from the settings table, with offline fallbacks.", "Policy wiring: ")

doc.add_heading("4.8 Reports, print and exports", level=2)
bullet("Reports hub, Booking Register, Revenue and Occupancy render; KPI links filter paid=1 / bal=1; back links present.", "Pages: ")
bullet("CSV export contains BKNG-### ids and 'Dec 14, 2026' style dates; PDF opens (~45 KB) with readable headings.", "Exports: ")
bullet("Ctrl+P uses reports.css @media print: hides sidebar, header, toolbars and toasts; white background, bordered cards.", "Print: ")

doc.add_heading("4.9 Uploads", level=2)
bullet("Room front/cover/gallery, profile photos and payment proofs all go through image_store() with size/type checks and GD downscale.", "Pipeline: ")
bullet("Fake extension rejected; upload folders deny direct execution/listing via server rules; proofs directory returns 403 to the web.", "Safety: ")

doc.add_heading("4.10 Design, typography and motion", level=2)
bullet("Reviewed at 494 px: ocean/cream/wood palette and Georgia headings consistent on guest and admin; pill buttons and spec tables intact.", "Visual system: ")
bullet("No horizontal overflow on any tested page; images all load (the only 'broken' image is the empty lightbox placeholder before first open).", "Layout: ")
bullet("Zero console errors/warnings on Dashboard and Booking. Scroll-reveal motion triggers on scroll; CSS hides nothing when JS is off (hidden class is added by JS only).", "Motion & console: ")

doc.add_heading("4.11 Database and code audit", level=2)
table(
    ["Check", "Finding"],
    [
        ["Unused columns", "rooms.created_at is not read by any page (harmless; kept for future sorting) — everything else is used"],
        ["Settings keys", "All 16 keys are read somewhere (fee/hold/times, contacts, notifications, lockout, idle timeout, personal preferences)"],
        ["Unused helpers", "room_booked_dates(), reserve_booking(), commit_or_rollback() removed"],
        ["Unused JS", "askConfirm()/#cfModal removed; fullcalendar include removed (276 KB no longer loaded)"],
        ["Orphaned tables", "All tables (rooms, room_images, bookings, booking_events, admins, settings, login_attempts) are in active use"],
        ["Prepared statements", "Guest and admin queries use prepared statements or validated integers; search strings escaped"],
    ],
    widths=[1.6, 4.9],
)

# ---------------- 5 Evidence ----------------
doc.add_page_break()
doc.add_heading("5. Evidence (live screenshots)", level=1)
para("Captured from the running system on December 6, 2026. Phone width (≈494 px) so the mobile layout is shown; "
     "the same pages were checked in the admin shell at desktop width during the flows.", italic=True, size=9.5)

shot("login", "Admin sign-in: cream card with wood edge, logo badge, eye toggle.")
shot("dashboard", "Dashboard: greeting masthead, KPIs, Today at a glance, timeline, revenue/occupancy, recent activity.")
shot("bookings", "Booking desk with search and status chips; payment/refund actions in rows.")
shot("users", "Users register: USR-### ids, roles, status and guarded actions.")
shot("rooms-admin", "Rooms register with frozen columns and plain-language status.")
shot("settings-profile", "Settings — My profile (one of six tabs verified).")
shot("reports", "Reports hub with the three report cards.")
shot("report-bookings", "Booking Register with BKNG ids and readable dates.")
shot("landing", "Guest landing page (scrolled through so the reveal motion completed).")
shot("guest-booking", "Booking page — step 1 and the sticky summary.")
shot("guest-booking-mid", "Booking page — steps 2–3 (details, payment, terms).")
shot("guest-rooms", "Rooms page with the sticky filter bar and stay cards.")

# ---------------- 6 Residual risks ----------------
doc.add_heading("6. Residual risks and recommendations", level=1)
bullet("State-changing admin forms rely on the session + guard password for high-risk actions; there is no per-form CSRF token. Acceptable for a single-owner offline demo; add tokens before public hosting.", "CSRF: ")
bullet("Run the deployment behind HTTPS so the Secure cookie flag activates; move database credentials and remove install.php from the public host.", "Transport & secrets: ")
bullet("Guest phone numbers are stored in plain text (needed for front-desk contact). Restrict database access and back up off-device.", "Privacy: ")
bullet("Keep admin/123 only for the demo; change it immediately after the presentation (password policy is enforced).", "Demo credentials: ")
bullet("Keep the nightly/regular database export routine; booking_events is the source of truth for money.", "Backups: ")
bullet("The unused assets/vendor/fullcalendar.min.js remains on disk (no longer loaded). Delete only with owner approval.", "Housekeeping: ")

# ---------------- 7 Deployment checklist ----------------
doc.add_heading("7. Deployment readiness checklist (owner-run)", level=1)
para("These are the steps we will walk through together after the demo. Each one is done in the browser or XAMPP control panel — no command line required.", italic=True)
for i, step in enumerate([
    "Start Apache and MySQL in the XAMPP control panel; confirm the green 'Running' status.",
    "Open http://localhost/install.php once to build/reset the database, then sign in with admin/123.",
    "Change the owner password (Settings → Change password) and store it safely.",
    "Review Settings → Homestay and Booking rules so guest pages show the real contact details, fee and times.",
    "Approve the rooms that should be visible; create staff accounts and approve them.",
    "Upload a couple of real bookings/payments and confirm the receipts and reports look right.",
    "Export the database once (phpMyAdmin → Export) as a backup, and keep a copy of the project folder.",
    "For a public host: enable HTTPS, remove or block install.php, set DB credentials, and keep tools/ and config/ denied.",
    "Final rehearsal: run the guest flow and the booking desk flow end-to-end one last time before presenting.",
], 1):
    p = doc.add_paragraph(style="List Number")
    p.add_run(step)

# ---------------- 8 Sign-off ----------------
doc.add_heading("8. Sign-off", level=1)
para("The system is functionally complete and passed the pre-deployment test round. All defects found were fixed "
     "and re-verified on the live local server; the automated gate is green. The remaining items in §6 are "
     "deployment hardening tasks, not blockers for the December 7 demo.")
para("Prepared by: Qoder (automated audit with live evidence) · December 6, 2026", italic=True, size=9.5)
para("Version audited: v0.21.8 · Gate: tools/verify.ps1 ALL GREEN", size=9.5, color=OCEAN)

doc.save(OUT)
print("saved", OUT)
