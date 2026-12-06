<?php require 'config/db.php'; require 'config/helpers.php';
$id = (int)($_GET['id'] ?? 1);
$st = $conn->prepare("SELECT * FROM rooms WHERE id=?"); $st->bind_param('i',$id); $st->execute();
$room = $st->get_result()->fetch_assoc(); if(!$room||($room['status']??'active')!=='active') die('Room not available');
$preloadImage = 'assets/images/outside/Eavs Homestay Outside View angle 2.jpg';
require 'includes/header.php';
$coverRaw = room_cover($room);
$gal = array_values(array_filter(room_photos($conn, $room), function ($g) use ($coverRaw) { return trim($g) !== trim($coverRaw); }));
$amen = room_amenities($room);
$cover = esc($coverRaw);
$covDim = @getimagesize($coverRaw);
$perk = trim((string)($room['perk_note'] ?? ''));
?>
<!-- TELLY-STYLE BANNER (same as Rooms) -->
<section class="telly-hero" style="min-height:44vh">
  <img class="bg" src="assets/images/outside/Eavs Homestay Outside View angle 2.jpg" alt="Room details banner" fetchpriority="high" decoding="async">
  <div class="overlay"></div>
  <div class="container content text-center">
    <h1 class="banner-title serif">Room Details</h1>
    <p><a href="index.php" class="text-light">Home</a> &nbsp;/&nbsp; <a href="rooms.php" class="text-light">Rooms</a> &nbsp;/&nbsp; <?php echo esc($room['room_name']); ?></p>
  </div>
</section>

<div class="container section">
<!-- LARGE CARD (same style as rooms.php cards, larger cover) -->
<div class="room-card mb-4" data-motion>
  <a href="<?php echo $cover; ?>" data-photo data-caption="<?php echo esc($room['room_name']); ?>" data-sub="Front view" data-alt="<?php echo esc($room['room_name']); ?> front view"><img class="cover-full" src="<?php echo $cover; ?>" alt="<?php echo esc($room['room_name']); ?>" width="<?php echo $covDim ? (int)$covDim[0] : 1600; ?>" height="<?php echo $covDim ? (int)$covDim[1] : 1200; ?>" decoding="async"></a>
  <div class="p-4">
    <h2 class="serif"><?php echo esc($room['room_name']); ?></h2>
    <p><span class="price fs-4"><?php echo peso($room['price_per_night']); ?> / night</span> • Up to <?php echo (int)$room['capacity']; ?> guests</p>
    <!-- DETAILS BELOW (same spec-table as Rooms) -->
    <table class="spec-table mb-3" style="max-width:560px">
      <tr><td><b>Price:</b></td><td class="price"><b><?php echo peso($room['price_per_night']); ?></b> /night</td></tr>
      <tr><td><b>Capacity:</b></td><td>Up to <?php echo (int)$room['capacity']; ?> guests</td></tr>
      <tr><td><b>Bed:</b></td><td><?php echo esc(room_bed_label($room)); ?></td></tr>
      <tr><td><b>Check-in / out:</b></td><td>From <?php echo esc(policy_check_in()); ?> · by <?php echo esc(policy_check_out()); ?></td></tr>
    </table>
    <p><?php echo esc($room['description']); ?></p>
    <?php if($perk!==''): ?><div class="alert alert-warning"><?php echo stripos($perk,'scooter')!==false?'🛵':'🎁'; ?> <b><?php echo esc($perk); ?></b></div><?php endif; ?>
    <div class="row g-2 gallery mb-3">
      <?php foreach(array_slice($gal,0,6) as $gi => $img): ?><div class="col-6 col-md-4"><a href="<?php echo esc($img); ?>" data-photo data-caption="<?php echo esc($room['room_name']); ?>" data-sub="Photo <?php echo $gi + 1; ?>" data-alt="<?php echo esc($room['room_name']); ?> photo"><img src="<?php echo esc($img); ?>" alt="room photo" loading="lazy" decoding="async"></a></div><?php endforeach; ?>
    </div>
    <h4 class="serif">Features & Amenities</h4>
    <?php if($amen): ?><ul><?php foreach($amen as $a): ?><li><?php echo room_amenity_icon($a); ?> <?php echo esc($a); ?></li><?php endforeach; ?></ul>
    <?php else: ?><p class="text-muted">Amenities for this unit are being updated — message us for details.</p><?php endif; ?>
    <a href="booking.php?room_id=<?php echo $room['id']; ?>" class="btn btn-warning btn-pill btn-lg btn-arrow"><span>Book This Room</span></a>
    <a href="rooms.php" class="btn btn-outline-ink btn-pill ms-2">Back to Rooms</a>
  </div>
</div>
</div>
<!-- PHOTO LIGHTBOX -->
<div class="photo-lightbox" id="photoLightbox" aria-hidden="true">
  <div class="photo-lightbox__backdrop" data-lb-backdrop></div>
  <figure class="photo-lightbox__figure" role="dialog" aria-modal="true" aria-label="Photo viewer">
    <button type="button" class="photo-lightbox__close" data-lb-close aria-label="Close photo viewer"><span aria-hidden="true">&times;</span></button>
    <button type="button" class="photo-lightbox__nav prev" data-lb-prev aria-label="Previous photo">&#8249;</button>
    <img class="photo-lightbox__img" data-lb-img alt="">
    <button type="button" class="photo-lightbox__nav next" data-lb-next aria-label="Next photo">&#8250;</button>
    <figcaption class="photo-lightbox__caption">
      <span><b data-lb-caption></b><span class="photo-lightbox__sub" data-lb-sub></span></span>
      <span class="photo-lightbox__counter" data-lb-count></span>
    </figcaption>
  </figure>
</div>
<script src="assets/js/gallery.js?v=20261202b"></script>
<?php require 'includes/footer.php'; ?>
