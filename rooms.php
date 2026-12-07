<?php require 'config/db.php'; require 'config/helpers.php';
$preloadImage = 'assets/images/outside/Eavs Homestay Outside View angle 2.jpg';
require 'includes/header.php';
$rooms = $conn->query("SELECT * FROM rooms WHERE status='active' ORDER BY id")->fetch_all(MYSQLI_ASSOC);
$nRooms = count($rooms);
$minPrice = $rooms ? min(array_map(fn($r)=>(float)$r['price_per_night'], $rooms)) : 0;
?>
<!-- ROOMS HERO -->
<section class="telly-hero rooms-hero">
  <img class="bg" src="assets/images/outside/Eavs Homestay Outside View angle 2.jpg" alt="Oceanfront lawn at EAV's Homestay" fetchpriority="high" decoding="async">
  <div class="overlay"></div>
  <div class="container content">
    <p class="rooms-crumb"><a href="index.php">Home</a><span>/</span>Rooms</p>
    <span class="eyebrow">The stays</span>
    <h1 class="banner-title serif">Rooms &amp; Suites</h1>
    <p class="hero-lead">Pick the space that fits your group — every stay includes air-conditioning, a private dining area, hot and cold water, and free Wi-Fi.</p>
    <div class="hero-meta">
      <span><b><?php echo $nRooms; ?></b> unit<?php echo $nRooms===1?'':'s'; ?></span>
      <span>From <b><?php echo $minPrice ? peso_compact($minPrice) : '—'; ?></b> / night</span>
      <span><b>Free</b> Wi-Fi</span>
    </div>
    <div class="hero-actions">
      <a href="booking.php" class="btn btn-warning btn-pill btn-arrow"><span>Check availability</span></a>
    </div>
  </div>
</section>

<div class="container section rooms-section">
  <div class="rooms-toolbar" data-motion>
    <div class="rooms-filters" role="group" aria-label="Filter rooms">
      <button type="button" class="filter-chip is-active" data-filter="all" aria-pressed="true">All stays</button>
      <button type="button" class="filter-chip" data-filter="groups" aria-pressed="false">Groups</button>
      <button type="button" class="filter-chip" data-filter="scooter" aria-pressed="false">Free scooter</button>
    </div>
    <div class="rooms-tools">
      <span class="rooms-count" id="roomsCount"><?php echo $nRooms; ?> stay<?php echo $nRooms===1?'':'s'; ?></span>
      <label class="visually-hidden" for="roomSort">Sort rooms</label>
      <select id="roomSort" class="form-select form-select-sm">
        <option value="recommended">Recommended</option>
        <option value="price-asc">Price: low to high</option>
        <option value="price-desc">Price: high to low</option>
      </select>
    </div>
  </div>

  <div class="rooms-grid" id="roomsGrid" data-motion-stagger>
    <?php foreach($rooms as $r):
      $gal = room_photos($conn, $r);
      $amen = room_amenity_entries($r);
      $perk = trim((string)($r['perk_note'] ?? ''));
      $isScooter = $perk !== '' && stripos($perk, 'scooter') !== false;
      $desc = trim((string)($r['description'] ?? ''));
      if (strlen($desc) > 150) $desc = substr($desc, 0, 150) . '…';
      $altPhoto = $gal[1] ?? '';
    ?>
    <article class="stay-card<?php echo $altPhoto ? ' has-alt' : ''; ?>" data-motion
             data-price="<?php echo (float)$r['price_per_night']; ?>"
             data-capacity="<?php echo (int)$r['capacity']; ?>"
             data-perk="<?php echo $isScooter ? 'scooter' : ''; ?>">
      <a class="stay-card__media" href="room-details.php?id=<?php echo (int)$r['id']; ?>" aria-label="View <?php echo esc($r['room_name']); ?>">
        <?php if(room_cover($r)): ?><img class="stay-card__img stay-card__img--main" src="<?php echo esc(room_cover($r)); ?>" alt="<?php echo esc($r['room_name']); ?>" loading="lazy" decoding="async"><?php else: ?><span class="room-photo-empty">Photo coming soon</span><?php endif; ?>
        <?php if($altPhoto): ?><img class="stay-card__img stay-card__img--alt" src="<?php echo esc($altPhoto); ?>" alt="" loading="lazy" decoding="async"><?php endif; ?>
        <span class="stay-card__price"><b><?php echo peso($r['price_per_night']); ?></b><small>/night</small></span>
        <?php if($perk): ?><span class="stay-card__badge <?php echo $isScooter?'scooter-perk':''; ?>"><?php echo room_amenity_icon($isScooter ? 'Scooter' : 'Perk'); ?> <?php echo $isScooter ? 'Free scooter' : 'Perk included'; ?></span><?php endif; ?>
      </a>
      <div class="stay-card__body">
        <h3 class="serif"><a href="room-details.php?id=<?php echo (int)$r['id']; ?>"><?php echo esc($r['room_name']); ?></a></h3>
        <div class="stay-card__meta">
          <span>Up to <?php echo (int)$r['capacity']; ?> guests</span>
          <span><?php echo esc(room_bed_label($r)); ?></span>
          <span>Check-in <?php echo esc(policy_check_in()); ?></span>
        </div>
        <?php if($desc): ?><p class="stay-card__desc"><?php echo esc($desc); ?></p><?php endif; ?>
        <?php if($amen): ?>
        <div class="stay-card__chips">
          <?php foreach($amen as $a): ?><span class="stay-card__chip"><?php echo room_amenity_icon($a['label'],$a['icon']); ?> <?php echo esc($a['label']); ?></span><?php endforeach; ?>
        </div>
        <?php endif; ?>
        <?php if($perk): ?><p class="stay-card__perk <?php echo $isScooter?'scooter-perk':''; ?>"><?php echo room_amenity_icon($isScooter ? 'Scooter' : 'Perk'); ?> <?php echo esc($perk); ?></p><?php endif; ?>
        <div class="stay-card__actions">
          <a href="room-details.php?id=<?php echo (int)$r['id']; ?>" class="btn btn-outline-ink btn-pill btn-sm btn-arrow"><span>View details</span></a>
          <a href="booking.php?room_id=<?php echo (int)$r['id']; ?>" class="btn btn-ocean btn-pill btn-sm btn-arrow"><span>Book</span></a>
        </div>
      </div>
    </article>
    <?php endforeach; ?>
  </div>

  <div class="rooms-empty" id="roomsEmpty" hidden>
    <span class="kicker">No matches</span>
    <h3 class="serif">No stays fit that filter.</h3>
    <p>Try another group size, or show every unit again.</p>
    <button type="button" class="btn btn-ocean btn-pill btn-sm" id="roomsReset">Show all stays</button>
  </div>
</div>

<script>
(function () {
  var grid = document.getElementById('roomsGrid');
  if (!grid) return;
  var cards = Array.prototype.slice.call(grid.querySelectorAll('.stay-card'));
  cards.forEach(function (card, i) { card.dataset.order = i; });
  var chips = Array.prototype.slice.call(document.querySelectorAll('.filter-chip'));
  var sort = document.getElementById('roomSort');
  var count = document.getElementById('roomsCount');
  var empty = document.getElementById('roomsEmpty');
  var reset = document.getElementById('roomsReset');
  var filter = 'all';

  function matches(card) {
    var cap = parseInt(card.dataset.capacity, 10) || 0;
    if (filter === 'groups') return cap >= 3;
    if (filter === 'scooter') return card.dataset.perk === 'scooter';
    return true;
  }

  function arrange() {
    var ordered = cards.slice();
    if (sort.value === 'price-asc') ordered.sort(function (a, b) { return parseFloat(a.dataset.price) - parseFloat(b.dataset.price); });
    else if (sort.value === 'price-desc') ordered.sort(function (a, b) { return parseFloat(b.dataset.price) - parseFloat(a.dataset.price); });
    else ordered.sort(function (a, b) { return parseInt(a.dataset.order, 10) - parseInt(b.dataset.order, 10); });
    ordered.forEach(function (card) { grid.appendChild(card); });
  }

  function apply() {
    var shown = 0;
    cards.forEach(function (card) {
      var ok = matches(card);
      card.hidden = !ok;
      if (ok) shown++;
    });
    empty.hidden = shown > 0;
    count.textContent = shown + (shown === 1 ? ' stay' : ' stays');
    chips.forEach(function (chip) {
      var on = chip.dataset.filter === filter;
      chip.classList.toggle('is-active', on);
      chip.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
    arrange();
  }

  chips.forEach(function (chip) {
    chip.addEventListener('click', function () { filter = chip.dataset.filter; apply(); });
  });
  sort.addEventListener('change', apply);
  if (reset) reset.addEventListener('click', function () { filter = 'all'; sort.value = 'recommended'; apply(); });
  apply();
})();
</script>
<?php require 'includes/footer.php'; ?>
