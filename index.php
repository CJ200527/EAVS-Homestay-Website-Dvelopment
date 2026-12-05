<?php require 'config/db.php'; require 'config/helpers.php';
$preloadImage = 'assets/images/outside/Eavs Homestay Outside View angle 1.jpg';
require 'includes/header.php';
$siteRooms = [];
try { $siteRooms = $conn->query("SELECT * FROM rooms WHERE status='active' ORDER BY id")->fetch_all(MYSQLI_ASSOC); } catch (Exception $e) { $siteRooms = []; }
$nRooms = count($siteRooms);
$minPrice = $siteRooms ? min(array_map(fn($r)=>(float)$r['price_per_night'], $siteRooms)) : 0;
$totalCap = array_sum(array_map(fn($r)=>(int)$r['capacity'], $siteRooms));
$priceCount = $minPrice ? ($minPrice >= 1000 ? round($minPrice / 1000, 1) : round($minPrice)) : 0;
$scooterRoom = null;
foreach($siteRooms as $sr){ if(stripos($sr['perk_note']??'','scooter')!==false){ $scooterRoom=$sr; break; } }
$landingPhotos = [
  ['src'=>'assets/images/outside/Eavs Homestay Outside View angle 1.jpg',
   'caption'=>'The blue-roof bungalow','sub'=>'Oceanfront lawn, Catohugan','class'=>'photo-tile--feature','pos'=>'center 58%'],
  ['src'=>'assets/images/room2/Room 2 Master Bed angle 1.jpg',
   'caption'=>'Room 2 · Bedroom','sub'=>'Wood bed and air-conditioning','class'=>'','pos'=>'center 55%'],
  ['src'=>'assets/images/room2/Room 2 Master Bed with Dining Area Angle 1.jpg',
   'caption'=>'Room 2 · Living area','sub'=>'Sofa, TV and cold water','class'=>'','pos'=>'center 50%'],
  ['src'=>'assets/images/room1/Room 1 Dining Area angle 1.jpg',
   'caption'=>'Room 1 · Dining','sub'=>'Solid wood table for shared meals','class'=>'','pos'=>'center 55%'],
  ['src'=>'assets/images/room1/Room 1 Second Room double Deck Bed.jpg',
   'caption'=>'Room 1 · Bedroom','sub'=>'Quiet corner with fresh linens','class'=>'','pos'=>'center 60%'],
  ['src'=>'assets/images/room2/Room 2 Master Bed with Dining Area Angle 2.jpg',
   'caption'=>'Inside Room 2','sub'=>'One open, airy space for the group','class'=>'photo-tile--wide','pos'=>'center 55%'],
];
?>
<!-- HERO (Telly-style full-bleed) -->
<section class="telly-hero telly-hero--home">
  <img class="bg" src="assets/images/outside/Eavs Homestay Outside View angle 1.jpg" alt="Oceanfront homestay" fetchpriority="high" decoding="async">
  <div class="overlay"></div>
  <div class="container content">
    <span class="eyebrow">Best Homestay With Cozy Rooms • Camiguin</span>
    <h1 class="banner-title serif">Just Experience A New Level of Island Calm.</h1>
    <p class="hero-lead">A blue-roof bungalow on the Camiguin coast — wide lawns, warm wood interiors and the sea in view.</p>
    <div class="hero-meta">
      <span><b><?php echo $nRooms; ?></b> cozy unit<?php echo $nRooms===1?'':'s'; ?></span>
      <span>From <b><?php echo $minPrice ? peso_compact($minPrice) : '—'; ?></b> / night</span>
      <span><b>Free</b> Wi-Fi</span>
    </div>
    <div class="hero-actions">
      <a href="booking.php" class="btn btn-warning btn-pill btn-arrow"><span>Book Now</span></a>
      <a href="rooms.php" class="btn btn-outline-cream btn-pill btn-arrow"><span>Explore Rooms</span></a>
    </div>
  </div>
  <a href="#about" class="hero-scroll" aria-label="Scroll to explore">Scroll to explore <span></span></a>
</section>

<!-- ABOUT + PHOTO MOSAIC -->
<section id="about" class="section">
  <div class="container">
    <div class="section-head section-head--split" data-motion>
      <div>
        <span class="kicker">The stay</span>
        <h2 class="serif">Welcome to EAV's Homestay</h2>
        <p class="section-lead">Blue-roof bungalow facing the sea, shaded by palms and a century-old tree, with a wide grassy lawn for sunset gatherings. Warm wood interiors, cream walls, and heartfelt hospitality.</p>
      </div>
      <a href="assets/images/outside/Eavs Homestay Outside View angle 1.jpg" class="btn btn-outline-ink btn-pill btn-arrow" data-gallery-open aria-label="Open photo gallery"><span>Open gallery</span></a>
    </div>
    <div class="photo-mosaic" data-motion-stagger>
      <?php foreach($landingPhotos as $p): $alt = $p['caption'].' — '.$p['sub']; ?>
      <a href="<?php echo esc($p['src']); ?>" class="photo-tile <?php echo esc($p['class']); ?>" data-photo data-caption="<?php echo esc($p['caption']); ?>" data-sub="<?php echo esc($p['sub']); ?>" data-alt="<?php echo esc($alt); ?>" aria-label="Open photo: <?php echo esc($p['caption']); ?>" data-motion>
        <img src="<?php echo esc($p['src']); ?>" alt="" loading="lazy" decoding="async" style="--photo-pos:<?php echo esc($p['pos']); ?>">
        <span class="photo-tile__shade" aria-hidden="true"></span>
        <span class="photo-tile__tag" aria-hidden="true"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 3H3v6M15 3h6v6M21 15v6h-6M3 15v6h6"/></svg></span>
        <span class="photo-tile__caption"><b><?php echo esc($p['caption']); ?></b><small><?php echo esc($p['sub']); ?></small></span>
      </a>
      <?php endforeach; ?>
      <div class="photo-note" data-motion>
        <span class="kicker">The essentials</span>
        <h3 class="serif">Comfort is already included.</h3>
        <p>Every unit has air-conditioning, a flat-screen TV, hot and cold drinking water, private dining and free Wi-Fi.</p>
        <a href="#amenities" class="photo-note__link">See what's included →</a>
      </div>
    </div>
  </div>
</section>

<!-- AMENITIES -->
<section id="amenities" class="section section-gray p-0"><div class="container-fluid"><div class="row g-0 align-items-stretch">
  <div class="col-lg-6" data-motion>
    <a href="assets/images/room1/Room 1 Dining Area Angle 3.jpg" class="photo-tile photo-tile--amenity" data-photo data-caption="Room 1 · Dining" data-sub="Warm wood, cool tile, ceiling fans" data-alt="Room 1 dining area with a wooden table, TV and ceiling fan" aria-label="Open photo: Room 1 dining area">
      <img src="assets/images/room1/Room 1 Dining Area Angle 3.jpg" alt="" loading="lazy" decoding="async" style="--photo-pos:center 55%">
      <span class="photo-tile__shade" aria-hidden="true"></span>
      <span class="photo-tile__tag" aria-hidden="true"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 3H3v6M15 3h6v6M21 15v6h-6M3 15v6h6"/></svg></span>
      <span class="photo-tile__caption"><b>Room 1 · Dining</b><small>Warm wood, cool tile, ceiling fans</small></span>
    </a>
  </div>
  <div class="col-lg-6 amenities-copy" data-motion>
    <span class="kicker">What's included</span>
    <h2 class="serif">What We Offer</h2>
    <p class="section-lead">Every unit includes the essentials for a fuss-free island stay.</p>
    <div class="row g-3 mt-4 amenity-grid">
      <div class="col-6 col-md-4"><div class="amenity"><div class="ic">❄️</div><b>Air Conditioning</b><br><small>Every unit</small></div></div>
      <div class="col-6 col-md-4"><div class="amenity"><div class="ic">📺</div><b>Flat-screen TV</b><br><small>Every unit</small></div></div>
      <div class="col-6 col-md-4"><div class="amenity"><div class="ic">💧</div><b>Hot/Cold Dispenser</b><br><small>Every unit</small></div></div>
      <div class="col-6 col-md-4"><div class="amenity"><div class="ic">🍽️</div><b>Private Dining</b><br><small>Wood table</small></div></div>
      <div class="col-6 col-md-4"><div class="amenity"><div class="ic">📶</div><b>Free Wi-Fi</b><br><small>Throughout</small></div></div>
      <div class="col-6 col-md-4"><div class="amenity"><div class="ic">🌊</div><b>Oceanfront Lawn</b><br><small>Shared</small></div></div>
    </div>
    <?php if($scooterRoom): ?>
    <p class="perk-note"><span>🛵</span><span><b><?php echo esc(explode(' - ',$scooterRoom['room_name'])[0]); ?></b> includes a free 1-day scooter rental.</span></p>
    <?php endif; ?>
  </div>
</div></div></section>

<!-- ACHIEVEMENTS -->
<section class="section">
  <div class="container">
    <div class="section-head section-head--center" data-motion>
      <span class="kicker">By the numbers</span>
      <h2 class="serif">Our Place in Numbers</h2>
      <p class="section-lead">Small, family-run, guest-focused.</p>
    </div>
    <div class="kpi-grid" data-motion-stagger>
      <article class="kpi-card" data-motion>
        <span class="kpi-card__icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M9.5 21v-6h5v6"/></svg>
        </span>
        <div class="kpi-card__body">
          <div class="kpi-card__value" data-count-to="<?php echo (int)$nRooms; ?>"><?php echo $nRooms; ?></div>
          <div class="kpi-card__label">Cozy Units</div>
        </div>
      </article>
      <article class="kpi-card" data-motion>
        <span class="kpi-card__icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8Z"/><circle cx="7.5" cy="7.5" r="1.5"/></svg>
        </span>
        <div class="kpi-card__body">
          <div class="kpi-card__value"<?php if($minPrice): ?> data-count-to="<?php echo $priceCount; ?>" data-count-prefix="₱"<?php echo $minPrice >= 1000 ? ' data-count-suffix="k"' : ''; ?><?php endif; ?>><?php echo $minPrice ? peso_compact($minPrice) : '—'; ?></div>
          <div class="kpi-card__label">Per Night</div>
        </div>
      </article>
      <article class="kpi-card" data-motion>
        <span class="kpi-card__icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
        </span>
        <div class="kpi-card__body">
          <div class="kpi-card__value" data-count-to="<?php echo (int)$totalCap; ?>"><?php echo $totalCap; ?></div>
          <div class="kpi-card__label">Guests Capacity</div>
        </div>
      </article>
      <article class="kpi-card" data-motion>
        <span class="kpi-card__icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4.5" width="18" height="17" rx="2"/><path d="M16 2.5v4M8 2.5v4M3 9.5h18"/><path d="m9 14.5 2 2 4-4"/></svg>
        </span>
        <div class="kpi-card__body">
          <div class="kpi-card__value" data-count-to="100" data-count-suffix="%">100%</div>
          <div class="kpi-card__label">Direct Booking</div>
        </div>
      </article>
    </div>
  </div>
</section>

<!-- ROOMS -->
<section id="our-rooms" class="section section-gray">
  <div class="container">
    <div class="section-head section-head--split" data-motion>
      <div>
        <span class="kicker">Sleep</span>
        <h2 class="serif">Explore Our Rooms</h2>
        <p class="section-lead">Each unit includes air-conditioning, a flat-screen TV, Wi-Fi and a private dining table. Choose the one that fits your group.</p>
      </div>
      <a href="rooms.php" class="btn btn-outline-ink btn-pill btn-arrow btn-sm"><span>View All Rooms</span></a>
    </div>
    <div class="row g-4" data-motion-stagger>
      <?php foreach($siteRooms as $sr):
        $cover = room_cover($sr) ?: 'assets/images/room2/Room 2 Front View .png';
        $perk = trim((string)($sr['perk_note'] ?? ''));
        $isScooter = $perk !== '' && stripos($perk, 'scooter') !== false;
        $amen = room_amenities($sr);
        $shown = array_slice($amen, 0, 3);
        $more = count($amen) - count($shown);
        if(!$shown) $shown = ['Free Wi-Fi'];
      ?>
      <div class="col-md-6" data-motion>
        <article class="room-card room-card--stay">
          <a href="room-details.php?id=<?php echo (int)$sr['id']; ?>" class="room-card__media" aria-label="<?php echo esc('View '.$sr['room_name'].' details — '.peso($sr['price_per_night']).' per night'); ?>">
            <img src="<?php echo esc($cover); ?>" alt="<?php echo esc($sr['room_name'].' cover photo'); ?>" loading="lazy" decoding="async">
            <?php if($perk): ?><span class="room-badge"><?php echo $isScooter ? '🛵 Free scooter' : 'Extra perk'; ?></span><?php endif; ?>
            <span class="room-price"><?php echo peso($sr['price_per_night']); ?> <small>/ night</small></span>
          </a>
          <div class="room-card__body">
            <div class="d-flex justify-content-between align-items-start gap-2">
              <h3 class="serif mb-1"><?php echo esc($sr['room_name']); ?></h3>
              <span class="room-cap">Up to <?php echo (int)$sr['capacity']; ?> guests</span>
            </div>
            <p class="room-bed"><?php echo esc(room_bed_label($sr)); ?></p>
            <div class="room-chips">
              <?php foreach($shown as $a): ?><span><?php echo room_amenity_icon($a); ?> <?php echo esc($a); ?></span><?php endforeach; ?>
              <?php if($more>0): ?><span>+<?php echo $more; ?> more</span><?php endif; ?>
            </div>
            <div class="room-actions">
              <a href="room-details.php?id=<?php echo (int)$sr['id']; ?>" class="btn btn-outline-ink btn-pill btn-sm">Details</a>
              <a href="booking.php?room_id=<?php echo (int)$sr['id']; ?>" class="btn btn-ocean btn-pill btn-sm btn-arrow"><span>Book</span></a>
            </div>
          </div>
        </article>
      </div>
      <?php endforeach; ?>
      <?php if(!$siteRooms): ?><p class="text-muted">Rooms opening soon — contact us to book.</p><?php endif; ?>
    </div>
  </div>
</section>

<!-- BOOKING -->
<section id="booking-wrap" class="section">
  <div class="container">
    <div class="booking-cta" data-motion>
      <div class="section-head section-head--center">
        <span class="kicker">Check your dates</span>
        <h2 class="serif">Plan your stay</h2>
        <p class="section-lead">No account needed. Your dates are held for <?php echo policy_hold_hours(); ?> hours while we verify the payment.</p>
      </div>
      <form action="booking.php" method="get" class="booking-bar booking-bar--grid" aria-label="Check room availability">
        <div class="booking-field"><label>Arrival</label><input type="date" name="check_in" class="form-control" required min="<?php echo date('Y-m-d'); ?>"></div>
        <div class="booking-field"><label>Departure</label><input type="date" name="check_out" class="form-control" required></div>
        <div class="booking-field"><label>Room</label><select name="room_id" class="form-select"><?php foreach($siteRooms as $sr): ?><option value="<?php echo $sr['id']; ?>"><?php echo esc($sr['room_name']); ?></option><?php endforeach; ?></select></div>
        <div class="booking-field"><label>Guests</label><input type="number" name="guests" value="2" min="1" max="10" class="form-control"></div>
        <button class="btn btn-dark btn-pill btn-arrow booking-submit"><span>Check availability</span></button>
      </form>
      <p class="booking-note">Direct booking • <?php echo policy_hold_hours(); ?>-hour date hold • ₱<?php echo number_format(policy_fee(),0); ?> reservation fee</p>
    </div>
  </div>
</section>

<!-- CONTACT -->
<section id="contact" class="stay-contact">
  <img class="stay-contact__bg" src="assets/images/outside/Eavs Homestay Outside View angle 2.jpg" alt="" loading="lazy" decoding="async">
  <div class="stay-contact__overlay"></div>
  <div class="container stay-contact__inner">
    <div class="stay-contact__card" data-motion>
      <span class="kicker">Plan your stay</span>
      <h2 class="serif">Get In Touch</h2>
      <p>Message us for direct bookings and island tips.</p>
      <div class="contact-rows">
        <div><span>Address</span><b><?php echo esc(site_info('address')); ?></b></div>
        <?php $ciPhone = site_info('phone'); if($ciPhone): ?><div><span>Phone</span><a href="tel:<?php echo esc(phone_href($ciPhone)); ?>"><?php echo esc($ciPhone); ?></a></div><?php endif; ?>
        <?php $ciEmail = site_info('email'); if($ciEmail): ?><div><span>Email</span><a href="mailto:<?php echo esc($ciEmail); ?>"><?php echo esc($ciEmail); ?></a></div><?php endif; ?>
        <?php $ciFb = site_info('facebook'); if($ciFb): ?><div><span>Facebook</span><a href="<?php echo esc($ciFb); ?>" target="_blank" rel="noopener">Visit our page</a></div><?php endif; ?>
      </div>
      <a href="booking.php" class="btn btn-dark btn-pill btn-arrow"><span>Book Direct</span></a>
    </div>
  </div>
</section>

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
