<?php require 'config/db.php'; require 'config/helpers.php';
$preloadImage = 'assets/images/outside/526532030_122133411140410695_3817852151501581650_n.jpg';
require 'includes/header.php';
$rooms = $conn->query("SELECT * FROM rooms WHERE status='active' ORDER BY id")->fetch_all(MYSQLI_ASSOC);
$minPrice = $rooms ? min(array_map(fn($r)=>(float)$r['price_per_night'], $rooms)) : 0;
?>
<!-- TELLY-STYLE BANNER -->
<section class="telly-hero" style="min-height:44vh">
  <img class="bg" src="assets/images/outside/526532030_122133411140410695_3817852151501581650_n.jpg" alt="Rooms banner" fetchpriority="high" decoding="async">
  <div class="overlay"></div>
  <div class="container content text-center">
    <h1 class="banner-title serif">Rooms</h1>
    <p><a href="index.php" class="text-light">Home</a> &nbsp;/&nbsp; Rooms</p>
  </div>
</section>

<div class="container section">
<p class="text-muted">Showing <?php echo count($rooms); ?> unit<?php echo count($rooms)===1?'':'s'; ?><?php echo $minPrice? ' • From '.peso($minPrice).'/night' : ''; ?> • Free Wi-Fi</p>
<div class="row g-4">
<?php foreach($rooms as $r):
  $gal = room_photos($conn, $r); $amen = room_amenities($r);
?>
<div class="col-md-6"><div class="room-card">
  <a href="room-details.php?id=<?php echo $r['id']; ?>"><img src="<?php echo esc($r['image_urls']); ?>" alt="<?php echo esc($r['room_name']); ?>" loading="lazy" decoding="async"></a>
  <div class="p-3"><h3 class="serif"><a href="room-details.php?id=<?php echo $r['id']; ?>" class="text-dark text-decoration-none"><?php echo esc($r['room_name']); ?></a></h3>
    <table class="spec-table">
      <tr><td><b>Price:</b></td><td class="price"><b><?php echo peso($r['price_per_night']); ?></b> /night</td></tr>
      <tr><td><b>Capacity:</b></td><td>Up to <?php echo (int)$r['capacity']; ?> guests</td></tr>
      <tr><td><b>Bed:</b></td><td><?php echo esc(room_bed_label($r)); ?></td></tr>
      <tr><td><b>Check-in / out:</b></td><td>From <?php echo CHECK_IN_TIME; ?> · by <?php echo CHECK_OUT_TIME; ?></td></tr>
    </table>
    <p class="mt-2"><?php echo esc(substr($r['description'],0,150)); ?>...</p>
    <?php if($amen): ?><p class="small text-muted mb-2"><?php echo esc(implode(' · ', array_slice($amen,0,4))); ?></p><?php endif; ?>
    <div class="row g-1 gallery mb-2">
      <?php foreach(array_slice($gal,1,3) as $th): ?><div class="col-4"><img src="<?php echo esc($th); ?>" alt="thumb" loading="lazy" decoding="async"></div><?php endforeach; ?>
    </div>
    <a href="room-details.php?id=<?php echo $r['id']; ?>" class="btn btn-dark btn-pill btn-sm">More Details</a>
    <a href="booking.php?room_id=<?php echo $r['id']; ?>" class="btn btn-ocean btn-pill btn-sm">Book Now</a>
  </div>
</div></div>
<?php endforeach; ?>
</div></div>
<?php require 'includes/footer.php'; ?>
