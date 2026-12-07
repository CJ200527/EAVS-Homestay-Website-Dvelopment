<?php require 'config/db.php'; require 'config/helpers.php';
$preloadImage = 'assets/images/outside/Eavs Homestay Outside View angle 1.jpg';
require 'includes/header.php';
$siteRooms = [];
try { $siteRooms = $conn->query("SELECT * FROM rooms WHERE status='active' ORDER BY id")->fetch_all(MYSQLI_ASSOC); } catch (Exception $e) { $siteRooms = []; }
$nRooms = count($siteRooms);
$minPrice = $siteRooms ? min(array_map(fn($r)=>(float)$r['price_per_night'], $siteRooms)) : 0;
$totalCap = array_sum(array_map(fn($r)=>(int)$r['capacity'], $siteRooms));
$priceCount = $minPrice ? ($minPrice >= 1000 ? round($minPrice / 1000, 1) : round($minPrice)) : 0;
$roomMedia = [];
foreach ($siteRooms as $sr) $roomMedia[(int)$sr['id']] = room_media_groups($conn, $sr);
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
      <a href="#room-galleries" class="btn btn-outline-ink btn-pill btn-arrow"><span>Browse room galleries</span></a>
    </div>
    <div class="property-gallery" data-motion>
      <a href="assets/images/outside/Eavs Homestay Outside View angle 1.jpg" data-photo data-gallery="property" data-caption="Around the homestay" data-sub="Shared grounds · Catohugan, Camiguin"><img src="assets/images/outside/Eavs Homestay Outside View angle 1.jpg" alt="Shared homestay grounds and oceanfront lawn" loading="lazy"></a>
      <div><span class="kicker">Around the homestay</span><h3 class="serif">A little closer to the sea.</h3><p>Explore the shared grounds, then take a look inside each available unit below.</p></div>
    </div>
    <div id="room-galleries">
      <?php foreach($siteRooms as $sr): $rid=(int)$sr['id']; ?>
      <article class="room-gallery" data-room-gallery="<?php echo $rid; ?>">
        <header class="room-gallery__head" data-motion><div><span class="kicker">Inside your stay</span><h3 class="serif"><?php echo esc($sr['room_name']); ?></h3></div><a class="btn btn-outline-ink btn-pill btn-sm" href="room-details.php?id=<?php echo $rid; ?>">Room details</a></header>
        <?php foreach($roomMedia[$rid] as $area=>$photos): ?>
        <section class="room-gallery__area"><h4 class="serif" data-motion><?php echo esc(room_area_label($area)); ?></h4>
          <?php if($photos): ?><div class="room-gallery__photos" data-motion-stagger>
          <?php foreach($photos as $photo): ?><a data-motion href="<?php echo esc($photo['path']); ?>" data-photo data-gallery="room-<?php echo $rid; ?>" data-caption="<?php echo esc($sr['room_name']); ?>" data-sub="<?php echo esc(room_area_label($area)); ?>"><img src="<?php echo esc($photo['path']); ?>" alt="<?php echo esc($sr['room_name'].' — '.room_area_label($area)); ?>" loading="lazy" decoding="async"></a><?php endforeach; ?>
          </div><?php else: ?><p class="room-gallery__empty">No photos added for this area yet.</p><?php endif; ?>
        </section>
        <?php endforeach; ?>
      </article>
      <?php endforeach; ?>
      <?php if(!$siteRooms): ?><p class="room-gallery__empty">Room galleries will appear here when a unit is available.</p><?php endif; ?>
    </div>
    <aside class="gallery-essentials" data-motion>
      <span class="kicker">The essentials</span><h3 class="serif">Know your room before you arrive.</h3>
      <p>Each unit's photos, amenities and package notes are listed separately. Check what's included in your chosen room below.</p>
      <a href="#amenities" class="photo-note__link">See what's included →</a>
    </aside>
  </div>
</section>

<!-- AMENITIES -->
<section id="amenities" class="section section-gray" data-offers>
  <div class="container">
    <div class="section-head section-head--split" data-motion><div><span class="kicker">What's included</span><h2 class="serif">What We Offer</h2><p class="section-lead">Your room. Its comforts. Every detail in view.</p></div>
      <div class="offer-controls" data-offer-controls hidden><button type="button" data-room-step="-1" aria-label="Previous room">←</button><span data-room-count></span><button type="button" data-room-step="1" aria-label="Next room">→</button><button type="button" data-offer-play>Pause slideshow</button></div>
    </div>
    <div class="offer-indicators" data-offer-indicators hidden><?php foreach($siteRooms as $i=>$sr): ?><button type="button" data-room-index="<?php echo $i; ?>"><?php echo esc($sr['room_name']); ?></button><?php endforeach; ?></div>
    <?php foreach($siteRooms as $sr): $rid=(int)$sr['id']; $photos=array_merge(...array_values($roomMedia[$rid])); $amen=room_amenity_entries($sr); $perk=trim((string)($sr['perk_note']??'')); ?>
    <article class="offer-slide" data-motion data-offer-slide data-room-id="<?php echo $rid; ?>" aria-label="<?php echo esc($sr['room_name']); ?>">
      <div class="offer-media">
        <div class="offer-photo-list">
        <?php foreach($photos as $photo): ?><a class="offer-photo" data-offer-photo href="<?php echo esc($photo['path']); ?>" data-photo data-gallery="room-<?php echo $rid; ?>" data-caption="<?php echo esc($sr['room_name']); ?>" data-sub="<?php echo esc(room_area_label($photo['area'])); ?>"><img src="<?php echo esc($photo['path']); ?>" alt="<?php echo esc($sr['room_name'].' — '.room_area_label($photo['area'])); ?>" loading="lazy" decoding="async"><span><?php echo esc(room_area_label($photo['area'])); ?> · Enlarge photo</span></a><?php endforeach; ?>
        <?php if(!$photos): ?><p class="room-gallery__empty">Photos for this room have not been added yet.</p><?php endif; ?>
        </div>
        <div class="offer-photo-controls" hidden><button type="button" data-photo-step="-1" aria-label="Previous room photo">←</button><span data-photo-count></span><button type="button" data-photo-step="1" aria-label="Next room photo">→</button></div>
      </div>
      <div class="offer-copy"><span class="kicker">Included in this unit</span><h3 class="serif"><?php echo esc($sr['room_name']); ?></h3>
        <div class="offer-amenities"><?php foreach($amen as $a): ?><div class="amenity"><div class="ic"><?php echo room_amenity_icon($a['label'],$a['icon']); ?></div><b><?php echo esc($a['label']); ?></b></div><?php endforeach; ?></div>
        <?php if(!$amen): ?><p class="text-muted">Amenities have not been listed for this room. Please ask us before booking.</p><?php endif; ?>
        <?php if($perk): ?><p class="perk-note <?php echo stripos($perk,'scooter')!==false?'scooter-perk':''; ?>"><span><?php echo room_amenity_icon($perk); ?></span><span><?php echo esc($perk); ?></span></p><?php endif; ?>
        <a href="room-details.php?id=<?php echo $rid; ?>" class="btn btn-outline-ink btn-pill btn-arrow"><span>Explore this room</span></a>
      </div>
    </article>
    <?php endforeach; ?>
    <?php if(!$siteRooms): ?><p class="room-gallery__empty">Room offerings will appear when a unit is available.</p><?php endif; ?>
    <p class="offer-status" data-offer-status aria-live="polite"></p>
  </div>
</section>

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
        <p class="section-lead">Compare the amenities and package notes of each available unit, then choose the stay that fits your group.</p>
      </div>
      <a href="rooms.php" class="btn btn-outline-ink btn-pill btn-arrow btn-sm"><span>View All Rooms</span></a>
    </div>
    <div class="row g-4" data-motion-stagger>
      <?php foreach($siteRooms as $sr):
        $cover = room_cover($sr);
        $perk = trim((string)($sr['perk_note'] ?? ''));
        $isScooter = $perk !== '' && stripos($perk, 'scooter') !== false;
        $amen = room_amenity_entries($sr);
      ?>
      <div class="col-md-6" data-motion>
        <article class="room-card room-card--stay">
          <a href="room-details.php?id=<?php echo (int)$sr['id']; ?>" class="room-card__media" aria-label="<?php echo esc('View '.$sr['room_name'].' details — '.peso($sr['price_per_night']).' per night'); ?>">
            <?php if($cover): ?><img src="<?php echo esc($cover); ?>" alt="<?php echo esc($sr['room_name'].' cover photo'); ?>" loading="lazy" decoding="async"><?php else: ?><span class="room-gallery__empty">Photo coming soon</span><?php endif; ?>
            <?php if($perk): ?><span class="room-badge <?php echo $isScooter?'scooter-perk':''; ?>"><?php echo room_amenity_icon($isScooter ? 'Scooter' : 'Perk'); ?> <?php echo $isScooter ? 'Free scooter' : 'Extra perk'; ?></span><?php endif; ?>
            <span class="room-price"><?php echo peso($sr['price_per_night']); ?> <small>/ night</small></span>
          </a>
          <div class="room-card__body">
            <div class="d-flex justify-content-between align-items-start gap-2">
              <h3 class="serif mb-1"><?php echo esc($sr['room_name']); ?></h3>
              <span class="room-cap">Up to <?php echo (int)$sr['capacity']; ?> guests</span>
            </div>
            <p class="room-bed"><?php echo esc(room_bed_label($sr)); ?></p>
            <div class="room-chips">
              <?php foreach($amen as $a): ?><span><?php echo room_amenity_icon($a['label'],$a['icon']); ?> <?php echo esc($a['label']); ?></span><?php endforeach; ?>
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
<script src="assets/js/gallery.js?v=20261207j"></script>
<script src="assets/js/offers.js?v=20261207j"></script>
<?php require 'includes/footer.php'; ?>
