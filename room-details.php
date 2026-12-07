<?php require 'config/db.php'; require 'config/helpers.php';
$id = (int)($_GET['id'] ?? 1);
$st = $conn->prepare("SELECT * FROM rooms WHERE id=?"); $st->bind_param('i',$id); $st->execute();
$room = $st->get_result()->fetch_assoc(); if(!$room||($room['status']??'active')!=='active') die('Room not available');
$preloadImage = 'assets/images/outside/Eavs Homestay Outside View angle 2.jpg';
require 'includes/header.php';
$coverRaw = room_cover($room);
$tour = room_media_groups($conn, $room);
$tourIcons = ['outside'=>'outdoors', 'room'=>'bed', 'dining'=>'dining', 'bathroom'=>'shower', 'kitchen'=>'dining'];
$amen = room_amenity_entries($room);
$cover = esc($coverRaw);
$covDim = $coverRaw !== '' ? @getimagesize($coverRaw) : false;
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
  <?php if($coverRaw): ?><a href="<?php echo $cover; ?>" data-photo data-caption="<?php echo esc($room['room_name']); ?>" data-sub="Front view" data-alt="<?php echo esc($room['room_name']); ?> front view"><img class="cover-full" src="<?php echo $cover; ?>" alt="<?php echo esc($room['room_name']); ?>" width="<?php echo $covDim ? (int)$covDim[0] : 1600; ?>" height="<?php echo $covDim ? (int)$covDim[1] : 1200; ?>" decoding="async"></a><?php else: ?><p class="room-gallery__empty">No front photo added yet.</p><?php endif; ?>
  <div class="p-4">
    <h2 class="serif"><?php echo esc($room['room_name']); ?></h2>
    <p><span class="price fs-4"><?php echo peso($room['price_per_night']); ?> / night</span> • Up to <?php echo (int)$room['capacity']; ?> guests</p>
    <h3 class="serif">Important information</h3>
    <table class="spec-table mb-3" style="max-width:560px">
      <tr><td><b>Price:</b></td><td class="price"><b><?php echo peso($room['price_per_night']); ?></b> /night</td></tr>
      <tr><td><b>Capacity:</b></td><td>Up to <?php echo (int)$room['capacity']; ?> guests</td></tr>
      <tr><td><b>Bed:</b></td><td><?php echo esc(room_bed_label($room)); ?></td></tr>
      <tr><td><b>Check-in / out:</b></td><td>From <?php echo esc(policy_check_in()); ?> · by <?php echo esc(policy_check_out()); ?></td></tr>
    </table>
    <section class="room-detail-section"><h3 class="serif">Description</h3><p><?php echo nl2br(esc($room['description'] ?: 'No description has been added yet.')); ?></p></section>
    <section class="room-detail-section"><h3 class="serif">Amenities</h3>
      <?php if($amen): ?><ul class="room-amenity-list"><?php foreach($amen as $a): ?><li><?php echo room_amenity_icon($a['label'],$a['icon']); ?> <?php echo esc($a['label']); ?></li><?php endforeach; ?></ul>
      <?php else: ?><p class="text-muted">Amenities for this unit have not been listed yet — message us for details.</p><?php endif; ?>
      <?php if($perk!==''): ?><p class="perk-note <?php echo stripos($perk,'scooter')!==false?'scooter-perk':''; ?>"><?php echo room_amenity_icon($perk); ?> <span><?php echo esc($perk); ?></span></p><?php endif; ?>
    </section>
    <section class="room-detail-section"><h3 class="serif">Room gallery</h3>
      <div class="room-tour">
      <?php foreach($tour as $ta=>$tphotos): $tlabel=room_area_label($ta); ?>
        <section class="tour-block"><div class="tour-head"><h4 class="serif"><?php echo room_amenity_icon('', $tourIcons[$ta]); ?> <?php echo esc($tlabel); ?></h4><span class="tour-count"><?php echo count($tphotos); ?> photo<?php echo count($tphotos)===1?'':'s'; ?></span></div>
          <?php if($ta==='outside' && $coverRaw): ?><p class="text-muted small">The front photo is shown above.</p><?php endif; ?>
          <?php if($tphotos): ?><div class="room-gallery__photos">
            <?php foreach($tphotos as $photo): if($photo['path']===$coverRaw) continue; ?><a href="<?php echo esc($photo['path']); ?>" data-photo data-caption="<?php echo esc($room['room_name']); ?>" data-sub="<?php echo esc($tlabel); ?>"><img src="<?php echo esc($photo['path']); ?>" alt="<?php echo esc($room['room_name'].' — '.$tlabel); ?>" loading="lazy" decoding="async"></a><?php endforeach; ?>
          </div><?php else: ?><p class="room-gallery__empty">No photos added for this area yet.</p><?php endif; ?>
        </section>
      <?php endforeach; ?>
      </div>
    </section>
    <div class="cta-row">
      <a href="booking.php?room_id=<?php echo $room['id']; ?>" class="btn btn-warning btn-pill btn-lg btn-arrow"><span>Book This Room</span></a>
      <a href="rooms.php" class="btn btn-outline-ink btn-pill btn-lg">Back to Rooms</a>
    </div>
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
<script src="assets/js/gallery.js?v=20261207j"></script>
<?php require 'includes/footer.php'; ?>
