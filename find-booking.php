<?php
require 'config/session.php';
require 'config/db.php';
require 'config/helpers.php';
$metaTitle = "Find my booking — EAV's Homestay";
$metaDescription = "Open the receipt for an existing EAV's Homestay booking using your booking reference and the email used to book.";
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tries = (int)($_SESSION['find_booking_tries'] ?? 0);
    if ($tries >= 12) {
        $error = 'Too many attempts. Please message us with your booking reference instead.';
    } else {
        $_SESSION['find_booking_tries'] = $tries + 1;
        $ref = strtoupper(trim((string)($_POST['reference'] ?? '')));
        $email = trim((string)($_POST['email'] ?? ''));
        if (preg_match('/(\d+)/', $ref, $m)) $id = (int)$m[1]; else $id = 0;
        if ($id > 0 && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $st = $conn->prepare("SELECT id FROM bookings WHERE id=? AND LOWER(email)=LOWER(?) LIMIT 1");
            $st->bind_param('is', $id, $email);
            $st->execute();
            $found = $st->get_result()->fetch_assoc();
            $st->close();
            if ($found) {
                $_SESSION['booking_receipts'][(int)$found['id']] = true;
                header('Location: booking-success.php?id=' . (int)$found['id']);
                exit;
            }
        }
        $error = 'We could not match that reference and email. Check the reference (for example BKNG-012) and the email used when booking.';
    }
}
require 'includes/header.php';
?>
<section class="section">
  <div class="container" style="max-width:560px">
    <div class="text-center mb-4">
      <span class="eyebrow">Booking lookup</span>
      <h1 class="serif">Find my booking</h1>
      <p class="text-muted">Enter your booking reference and the email address you used. For your privacy, the receipt opens only when both match.</p>
    </div>
    <?php if ($error): ?><div class="alert alert-danger"><?php echo esc($error); ?></div><?php endif; ?>
    <div class="card"><div class="card-body">
      <form method="post" autocomplete="off">
        <label class="form-label" for="fbRef">Booking reference</label>
        <input class="form-control mb-3" id="fbRef" name="reference" placeholder="BKNG-012" required value="<?php echo esc($_POST['reference'] ?? ''); ?>">
        <label class="form-label" for="fbEmail">Email used to book</label>
        <input class="form-control mb-3" id="fbEmail" type="email" name="email" required value="<?php echo esc($_POST['email'] ?? ''); ?>">
        <button class="btn btn-ocean btn-pill btn-arrow w-100"><span>Open my receipt</span></button>
      </form>
      <p class="text-muted small mt-3 mb-0">Don't have the reference? Check your acknowledgement email or message us using the contact details in the footer.</p>
    </div></div>
  </div>
</section>
<?php require 'includes/footer.php'; ?>
