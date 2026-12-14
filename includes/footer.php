<?php
$ftrName = site_info('name'); $ftrAddr = site_info('address');
$ftrPhone = site_info('phone'); $ftrEmail = site_info('email'); $ftrFb = site_info('facebook');
?>
</main>
<footer class="eav-footer mt-0">
  <div class="container py-5">
    <div class="row">
      <div class="col-md-3"><h5 class="serif">About us</h5><p><?php echo esc(site_info('tagline')); ?></p></div>
      <div class="col-md-3"><h5 class="serif">Quick Links</h5><p class="mb-1"><a href="index.php#about">About</a></p><p class="mb-1"><a href="index.php#amenities">Activities</a></p><p class="mb-1"><a href="rooms.php">Rooms</a></p><p class="mb-1"><a href="booking.php">Booking</a></p><p class="mb-1"><a href="contact.php">Contact</a></p><p class="mb-1"><a href="find-booking.php">Find my booking</a></p><p class="mb-1"><a href="terms.php">Terms &amp; Conditions</a></p></div>
      <div class="col-md-3"><h5 class="serif">Contact</h5><p class="mb-1">📍 <?php echo esc($ftrAddr); ?></p><?php if($ftrPhone): ?><p class="mb-1">📞 <a href="tel:<?php echo esc(phone_href($ftrPhone)); ?>"><?php echo esc($ftrPhone); ?></a></p><?php endif; ?><?php if($ftrEmail): ?><p class="mb-1">✉️ <a href="mailto:<?php echo esc($ftrEmail); ?>"><?php echo esc($ftrEmail); ?></a></p><?php endif; ?><?php if($ftrFb): ?><p class="mb-1">🔗 <a href="<?php echo esc($ftrFb); ?>" target="_blank" rel="noopener">Facebook page</a></p><?php endif; ?></div>
      <div class="col-md-3"><h5 class="serif">Payment</h5><p>GCash • Bank transfer<br><small>₱<?php echo number_format(policy_fee(),0); ?> reservation fee only.</small></p><a href="booking.php" class="btn btn-light btn-pill btn-sm btn-arrow"><span>Book Direct</span></a></div>
    </div>
    <hr><small>© <?php echo date('Y'); ?> <?php echo esc($ftrName); ?></small>
  </div>
</footer>
<script src="assets/vendor/bootstrap.bundle.min.js?v=20251018"></script>
<!-- Admin curtain: roll-down login card (same Welcome Back design, centered). Back to site rolls it up. -->
<div id="adminCurtain" aria-hidden="true">
  <div class="curtain-bg"></div><div class="curtain-shade"></div>
  <div class="curtain-card">
    <img src="assets/images/logo.jpg" alt="EAV's Homestay logo" class="login-logo">
    <p class="eyebrow text-center" style="color:var(--ocean2)">EAV's Homestay • Owner Only</p>
    <h2 class="serif text-center">Welcome Back</h2>
    <p class="text-muted text-center">Sign in to manage bookings.</p>
    <form method="post" action="admin/login.php" autocomplete="off">
      <label class="form-label" for="curtainUser">Username</label>
      <div class="auth-field">
        <svg class="field-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21a8 8 0 0 0-16 0"/><circle cx="12" cy="7" r="4"/></svg>
        <input id="curtainUser" name="username" class="form-control" placeholder="Username" required autocomplete="off" autocapitalize="none" spellcheck="false" value="">
      </div>
      <label class="form-label mt-2" for="curtainPass">Password</label>
      <div class="auth-field">
        <svg class="field-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
        <input id="curtainPass" type="password" name="password" class="form-control" placeholder="••••••••" required autocomplete="new-password">
        <button type="button" class="pw-toggle" aria-label="Show password" aria-pressed="false">
          <svg class="ic-eye" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6-10-6-10-6Z"/><circle cx="12" cy="12" r="2.6"/></svg>
          <svg class="ic-eye-off" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" hidden><path d="m3 3 18 18"/><path d="M10.6 6.2A10.4 10.4 0 0 1 12 6c6.5 0 10 6 10 6a17.4 17.4 0 0 1-3 3.6"/><path d="M6.2 6.7C3.6 8.5 2 12 2 12s3.5 6 10 6c1.4 0 2.6-.3 3.7-.7"/></svg>
        </button>
      </div>
      <button class="btn btn-ocean btn-pill btn-arrow w-100 mt-3"><span>Login</span></button>
    </form>
    <a href="#" onclick="closeAdminCurtain();return false;" class="auth-back">← Back to site</a>
  </div>
</div>
<!-- Offline mode: local bundle. CDN fallback: https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js -->
<script src="assets/js/main.js?v=20261214b"></script>
<script src="assets/js/uploads.js?v=20261208c"></script>
<script src="assets/js/motion.js?v=20261207p"></script>
<script src="assets/js/chime.js?v=20261214b"></script>
<script src="assets/js/checkin-notify.js?v=20261214b"></script>
</body>
</html>
