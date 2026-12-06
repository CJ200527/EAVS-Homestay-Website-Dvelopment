<?php require 'config/db.php'; require 'config/helpers.php';
$back = isset($_GET['from']) && $_GET['from'] === 'booking' ? 'booking.php' : 'index.php';
?>
<!DOCTYPE html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,user-scalable=no">
<title>Terms &amp; Conditions - EAV's Homestay</title>
<link rel="icon" href="assets/images/logo.jpg">
<link rel="preload" as="image" href="assets/images/outside/Eavs Homestay Outside View angle 2.jpg" fetchpriority="high">
<link href="assets/vendor/bootstrap.min.css?v=20251017" rel="stylesheet">
<link href="assets/css/style.css?v=20261203d" rel="stylesheet">
</head><body>
<nav class="navbar navbar-expand bg-white sticky-top">
  <div class="container">
    <a class="navbar-brand fw-bold" href="index.php"><img src="assets/images/logo.jpg" alt="EAV's Homestay logo" class="brand-logo"> <?php echo esc(site_info('name')); ?></a>
    <a class="btn btn-ocean btn-pill btn-sm" href="<?php echo esc($back); ?>">Back</a>
  </div>
</nav>

<header class="telly-hero" style="min-height:34vh">
  <img class="bg" src="assets/images/outside/Eavs Homestay Outside View angle 2.jpg" alt="EAV's Homestay" fetchpriority="high" decoding="async">
  <div class="overlay"></div>
  <div class="container content text-center">
    <h1 class="banner-title serif">Terms &amp; Conditions</h1>
    <p class="text-light"><?php echo esc(site_info('name')); ?> · <?php echo esc(site_info('address')); ?></p>
  </div>
</header>

<div class="container section">
  <div class="room-card p-4">
    <?php require 'includes/terms-content.php'; ?>
    <div class="d-flex gap-2 mt-4">
      <a href="<?php echo esc($back); ?>" class="btn btn-ocean btn-pill btn-arrow"><span>Go back</span></a>
    </div>
  </div>
</div>

<footer class="footer mt-5"><div class="container text-center small text-muted">
  © <?php echo date('Y'); ?> <?php echo esc(site_info('name')); ?> · <?php echo esc(site_info('address')); ?>
</div></footer>
<script src="assets/vendor/bootstrap.bundle.min.js?v=20251017"></script>
<script src="assets/js/motion.js?v=20261202d"></script>
</body></html>