<?php
require 'config/session.php';
require 'config/db.php';
require 'config/helpers.php';
$metaTitle = "Contact us — EAV's Homestay";
$metaDescription = "Message EAV's Homestay in Catohugan, Mahinog, Camiguin for direct booking questions, directions and island tips.";
if (empty($_SESSION['contact_csrf'])) $_SESSION['contact_csrf'] = bin2hex(random_bytes(16));
$notice = ''; $error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string)($_POST['csrf'] ?? '');
    $honey = trim((string)($_POST['website'] ?? ''));
    $name = trim((string)($_POST['name'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $message = trim((string)($_POST['message'] ?? ''));
    $last = (int)($_SESSION['contact_last'] ?? 0);
    if ($honey !== '') {
        $notice = 'Thank you — your message was sent.';
    } elseif (!hash_equals((string)$_SESSION['contact_csrf'], $token)) {
        $error = 'Your session expired. Please reload the page and try again.';
    } elseif ($last > 0 && time() - $last < 45) {
        $error = 'Please wait a moment before sending another message.';
    } elseif (strlen($name) < 2 || strlen($name) > 80 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($message) < 10 || strlen($message) > 2000) {
        $error = 'Please add your name, a valid email and a message of at least 10 characters.';
    } else {
        $to = site_info('email');
        $subject = 'Website enquiry from ' . $name;
        $body = implode("\r\n", [
            'New message from the website contact form.',
            '',
            'Name: ' . $name,
            'Email: ' . $email,
            '',
            $message,
            '',
            'Reply directly to ' . $email . '.',
        ]);
        if ($to !== '' && guest_mail_to($to, $subject, $body)) {
            $_SESSION['contact_last'] = time();
            $_SESSION['contact_csrf'] = bin2hex(random_bytes(16));
            $notice = 'Thank you — your message was sent. We will reply to the email you provided.';
        } else {
            $error = 'We could not send the form right now. Please email or call us using the details below.';
        }
    }
}
require 'includes/header.php';
?>
<section class="section">
  <div class="container" style="max-width:900px">
    <div class="text-center mb-4">
      <span class="eyebrow">Get in touch</span>
      <h1 class="serif">Contact us</h1>
      <p class="text-muted">Questions about the rooms, directions or island tips? Send a message and we will reply by email.</p>
    </div>
    <div class="row g-4">
      <div class="col-lg-7">
        <?php if ($notice): ?><div class="alert alert-success"><?php echo esc($notice); ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-danger"><?php echo esc($error); ?></div><?php endif; ?>
        <div class="card"><div class="card-body">
          <form method="post" novalidate>
            <input type="hidden" name="csrf" value="<?php echo esc($_SESSION['contact_csrf']); ?>">
            <div style="position:absolute;left:-9999px" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
            <div class="row g-3">
              <div class="col-md-6"><label class="form-label" for="ctName">Your name</label><input class="form-control" id="ctName" name="name" maxlength="80" required value="<?php echo esc($_POST['name'] ?? ''); ?>"></div>
              <div class="col-md-6"><label class="form-label" for="ctEmail">Email</label><input class="form-control" id="ctEmail" type="email" name="email" maxlength="120" required value="<?php echo esc($_POST['email'] ?? ''); ?>"></div>
              <div class="col-12"><label class="form-label" for="ctMsg">Message</label><textarea class="form-control" id="ctMsg" name="message" rows="5" minlength="10" maxlength="2000" required><?php echo esc($_POST['message'] ?? ''); ?></textarea></div>
            </div>
            <button class="btn btn-ocean btn-pill btn-arrow mt-3"><span>Send message</span></button>
          </form>
        </div></div>
      </div>
      <div class="col-lg-5">
        <div class="card h-100"><div class="card-body">
          <h2 class="serif h5">EAV's Homestay</h2>
          <p class="mb-2"><?php echo esc(site_info('address')); ?></p>
          <?php $cp = site_info('phone'); if ($cp): ?><p class="mb-2">Phone: <a href="tel:<?php echo esc(phone_href($cp)); ?>"><?php echo esc($cp); ?></a></p><?php endif; ?>
          <?php $ce = site_info('email'); if ($ce): ?><p class="mb-2">Email: <a href="mailto:<?php echo esc($ce); ?>"><?php echo esc($ce); ?></a></p><?php endif; ?>
          <?php $cfb = site_info('facebook'); if ($cfb): ?><p class="mb-2"><a href="<?php echo esc($cfb); ?>" target="_blank" rel="noopener">Facebook page</a></p><?php endif; ?>
          <p class="text-muted small mb-0">Check-in from <?php echo esc(policy_check_in()); ?> · Check-out by <?php echo esc(policy_check_out()); ?>.</p>
        </div></div>
      </div>
    </div>
  </div>
</section>
<?php require 'includes/footer.php'; ?>
