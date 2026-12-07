<?php require 'config/session.php'; require 'config/db.php'; require 'config/helpers.php'; require 'config/money.php';
money_expire_stale_holds($conn);
$today=date('Y-m-d');
$rooms = $conn->query("SELECT * FROM rooms WHERE status='active'")->fetch_all(MYSQLI_ASSOC);
$errors=[];
$pref=['room_id'=>(int)($_GET['room_id']??1),'check_in'=>trim((string)($_GET['check_in']??'')),'check_out'=>trim((string)($_GET['check_out']??'')),
       'guest_name'=>'','phone'=>'','email'=>'','num_guests'=>2,
       'payment_type'=>'Advance','payment_method'=>'GCash','agree'=>''];
$createdId=0;
if($_SERVER['REQUEST_METHOD']==='POST'){
  // Keep every submitted value so a validation failure never wipes the form.
  $pref = array_merge($pref, [
    'room_id'=>(int)($_POST['room_id']??1),
    'check_in'=>trim((string)($_POST['check_in']??'')),
    'check_out'=>trim((string)($_POST['check_out']??'')),
    'guest_name'=>trim((string)($_POST['guest_name']??'')),
    'phone'=>trim((string)($_POST['phone']??'')),
    'email'=>trim((string)($_POST['email']??'')),
    'num_guests'=>(int)($_POST['num_guests']??2),
    'payment_type'=>'Advance',
    'payment_method'=>(string)($_POST['payment_method']??'GCash'),
    'agree'=>!empty($_POST['agree_terms'])?'1':'',
  ]);
  $room_id=(int)$pref['room_id']; $name=$pref['guest_name']; $phone=$pref['phone'];
  $email=$pref['email']; $guests=$pref['num_guests']; $ci=$pref['check_in']; $co=$pref['check_out'];
  $ptype='Advance'; $pmethod=$pref['payment_method'];

  $st=$conn->prepare("SELECT * FROM rooms WHERE id=?");$st->bind_param('i',$room_id);$st->execute();
  $room=$st->get_result()->fetch_assoc(); if(!$room||($room['status']??'active')!=='active')$errors[]='Room not available.';
  $roomCap = $room ? max(1,(int)$room['capacity']) : 1;

  if(strlen($name)<2)$errors[]='Enter full name.';
  $phoneNorm = ph_phone($phone);
  if($phoneNorm === null)$errors[]='Enter a valid PH mobile number (11 digits, e.g. 0917 123 4567).';
  else $phone = $phoneNorm; // stored once, as +63 9XX XXX XXXX
  if(!filter_var($email, FILTER_VALIDATE_EMAIL))$errors[]='Enter a valid email address — your receipt is sent there.';
  if($ci===''||$co==='')$errors[]='Select your check-in and check-out dates.';
  elseif(!valid_ymd($ci)||!valid_ymd($co))$errors[]='Enter valid check-in and check-out dates.';
  elseif($ci<$today)$errors[]='Check-in date cannot be in the past.';
  elseif($ci>=$co)$errors[]='Check-out must be after check-in.';
  if($guests<1||$guests>$roomCap)$errors[]='Number of guests must be between 1 and '.$roomCap.'.';
  if(!in_array($pmethod,['GCash','Bank']))$errors[]='Invalid payment method.';
  // Terms gate is enforced SERVER-SIDE; the checkbox attribute alone is bypassable.
  if(empty($pref['agree']))$errors[]='You must agree to the Terms & Conditions to continue.';

  // Every guest booking pays online, so the payment proof is always required.
  $proof=null;
  if(!$errors){
    if(empty($_FILES['proof']['name'])) $errors[]='Upload a photo or screenshot of your GCash or bank transfer payment.';
    if(!empty($_FILES['proof']['name'])){
      $proofErr='';
      $proof=money_store_proof($_FILES['proof'],$proofErr,'guest');
      if($proofErr) $errors[]=$proofErr;
    }
  }

  if(!$errors){
    $nights=nights_between($ci,$co); $total=$nights*(float)$room['price_per_night'];
    // Booking reserves dates, not money: amount_paid stays 0 until staff verify a
    // payment. Guests always pay the reservation fee only (Advance).
    $fee=policy_fee();      // bind_param needs a variable, not a constant
    $hold=policy_hold_hours();

    // Serialised check-then-insert: prevents two guests claiming the same night.
    $conn->begin_transaction();
    $lock=$conn->prepare('SELECT id FROM rooms WHERE id=? FOR UPDATE');
    $lock->bind_param('i',$room_id); $lock->execute(); $lock->get_result()->fetch_assoc();

    if(!is_room_available($conn,$room_id,$ci,$co)){
      $conn->rollback();
      $errors[]='Sorry, those dates were just taken. Please pick different dates.';
    } else {
      $ins=$conn->prepare("INSERT INTO bookings (room_id,guest_name,phone,email,num_guests,check_in,check_out,total_amount,reservation_fee,amount_paid,payment_type,payment_method,payment_status,proof_image,booking_status,hold_expires_at) VALUES (?,?,?,?,?,?,?,?,?,0,?,?,'Unpaid',?,'Confirmed',DATE_ADD(NOW(), INTERVAL ? HOUR))");
      $ins->bind_param('isssissddsssi',$room_id,$name,$phone,$email,$guests,$ci,$co,$total,$fee,$ptype,$pmethod,$proof,$hold);
      if(!$ins->execute()){ $conn->rollback(); $errors[]='Could not save your booking. Please try again.'; }
      else {
        $bid=$ins->insert_id;
        money_event($conn,$bid,'created',0,$pmethod,null,$proof,'Booking created at the website. Intended: '.$ptype.' via '.$pmethod.'. Awaiting staff verification.','guest');
        // Only the browser that created the booking may open its receipt.
        if (!isset($_SESSION['booking_receipts']) || !is_array($_SESSION['booking_receipts'])) $_SESSION['booking_receipts'] = [];
        $_SESSION['booking_receipts'][$bid] = time();
        if (count($_SESSION['booking_receipts']) > 10) $_SESSION['booking_receipts'] = array_slice($_SESSION['booking_receipts'], -10, null, true);
        $receiptBooking = $conn->query("SELECT * FROM bookings WHERE id=$bid")->fetch_assoc();
        $receiptBooking['room_name'] = $room['room_name'];
        $conn->commit();
        $_SESSION['booking_mail_sent'][$bid] = booking_receipt_mail($receiptBooking) ? 'sent' : 'failed';
        alert_new_booking($conn, $bid, 'guest');
        header("Location: booking-success.php?id=".$bid); exit;
      }
    }
  }
}
$selId=(int)($pref['room_id']??1);
$preloadImage = 'assets/images/outside/Eavs Homestay Outside View angle 2.jpg';
require 'includes/header.php';
$roomMap=[]; foreach($rooms as $r){$roomMap[(int)$r['id']]=$r;}
$sel=$roomMap[$selId]??($rooms[0]??null);
$selId = $sel ? (int)$sel['id'] : 0;
$selPrice = $sel ? (float)$sel['price_per_night'] : 0;
$roomPayload=[];
foreach($rooms as $r){
  $roomPayload[]=[
    'id'=>(int)$r['id'],'name'=>$r['room_name'],'price'=>(float)$r['price_per_night'],
    'price_fmt'=>peso($r['price_per_night']),'desc'=>$r['description'],'img'=>room_cover($r),
    'bed'=>room_bed_label($r),'cap'=>(int)$r['capacity'],
    'amenities'=>array_map(fn($a)=>['label'=>$a['label'],'svg'=>room_amenity_icon($a['label'],$a['icon'])],room_amenity_entries($r)),'perk'=>trim((string)($r['perk_note']??'')),
    'gallery'=>array_values(room_photos($conn,$r)),
  ];
}
// Server-rendered summary fallback (JS keeps it live after interaction).
$ciObj = DateTime::createFromFormat('Y-m-d', $pref['check_in']);
$coObj = DateTime::createFromFormat('Y-m-d', $pref['check_out']);
$datesOk = $ciObj && $coObj
  && $ciObj->format('Y-m-d') === $pref['check_in']
  && $coObj->format('Y-m-d') === $pref['check_out']
  && $pref['check_out'] > $pref['check_in'];
$sumNights = $datesOk ? nights_between($pref['check_in'], $pref['check_out']) : 0;
$sumTotal = $sel ? $sumNights * (float)$sel['price_per_night'] : 0;
$sumFee = $sumTotal > 0 ? min(policy_fee(), $sumTotal) : 0;
$sumBalance = max(0, $sumTotal - $sumFee);
$sumGuests = min($sel ? max(1, (int)$sel['capacity']) : 12, max(1, (int)$pref['num_guests']));
$selPriceFmt = $sel ? peso($sel['price_per_night']) : '—';
$selCap = $sel ? (int)$sel['capacity'] : 0;
$selBed = $sel ? room_bed_label($sel) : '—';
$selPerk = $sel ? trim((string)($sel['perk_note'] ?? '')) : '';
$selAmen = $sel ? room_amenity_entries($sel) : [];
$sumDates = $sumNights ? date('M j', strtotime($pref['check_in'])).' → '.date('M j', strtotime($pref['check_out'])) : 'Select dates';
$sumNightsText = $sumNights ? $sumNights.' night'.($sumNights===1?'':'s') : '—';
$sumGuestsText = $sumGuests.' guest'.($sumGuests===1?'':'s');
$sumRate = $sel ? ($sumNights ? $selPriceFmt.' × '.$sumNights : $selPriceFmt.' / night') : '—';
$sumTotalFmt = $sumNights ? peso($sumTotal) : '—';
$sumFeeFmt = $sumNights ? peso($sumFee) : '—';
$sumBalanceFmt = $sumNights ? peso($sumBalance) : '—';
$sumRoomMeta = $sel ? 'Up to '.$selCap.' guests · '.$selBed : 'Choose a room';
$sumPay = 'Advance · '.$pref['payment_method']
  .($sumNights ? ' · '.$sumFeeFmt.' now' : '');
$sumTermsOk = $pref['agree']==='1';
?>
<!-- BOOKING HERO -->
<section class="telly-hero booking-hero">
  <img class="bg" src="assets/images/outside/Eavs Homestay Outside View angle 2.jpg" alt="Booking banner" fetchpriority="high" decoding="async">
  <div class="overlay"></div>
  <div class="container content">
    <p class="rooms-crumb"><a href="index.php">Home</a><span>/</span>Booking</p>
    <span class="eyebrow">Reserve directly</span>
    <h1 class="banner-title serif">Book your stay</h1>
    <p class="hero-lead">Pick your room, choose your dates, and reserve in one step — no account needed.</p>
    <div class="hero-meta">
      <span><b><?php echo policy_hold_hours(); ?>h</b> date hold</span>
      <span><b>Free</b> Wi-Fi</span>
      <span><b>Direct</b> booking</span>
    </div>
  </div>
</section>

<div class="container section booking-section">
<div id="toastWrap" class="toast-wrap" aria-live="polite" aria-atomic="true"></div>
<?php if($errors): ?><script>window.__EAV_TOASTS=<?php echo json_encode(array_map(fn($e)=>['m'=>$e,'t'=>'danger'], $errors), JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;</script><?php endif; ?>
<form method="post" enctype="multipart/form-data" id="bookForm" autocomplete="off">
<input type="hidden" name="agree_terms" value="<?php echo $pref['agree']==='1'?'1':''; ?>">
<div class="booking-layout">
  <div class="booking-main">
    <!-- STEP 1: room -->
    <section class="booking-panel" data-motion>
      <div class="booking-step-head">
        <span class="booking-step-num">1</span>
        <div>
          <h2 class="serif">Choose your stay</h2>
          <p>Pick the room that fits your group. Every rate is per night.</p>
        </div>
      </div>
      <div class="room-picker" role="radiogroup" aria-label="Choose a room">
        <?php foreach($rooms as $r):
          $pickPerk = trim((string)($r['perk_note'] ?? ''));
          $pickScooter = $pickPerk !== '' && stripos($pickPerk, 'scooter') !== false;
        ?>
        <div class="room-pick">
          <input class="room-pick__input" type="radio" name="room_id" id="room-<?php echo (int)$r['id']; ?>" value="<?php echo (int)$r['id']; ?>" <?php echo ((int)$r['id']===$selId)?'checked':''; ?>>
          <label class="room-pick__card" for="room-<?php echo (int)$r['id']; ?>">
            <span class="room-pick__media"><?php if(room_cover($r)): ?><img src="<?php echo esc(room_cover($r)); ?>" alt="<?php echo esc($r['room_name']); ?>" loading="lazy" decoding="async"><?php else: ?><span class="room-photo-empty">Photo coming soon</span><?php endif; ?></span>
            <span class="room-pick__body">
              <span class="room-pick__name"><?php echo esc($r['room_name']); ?></span>
              <span class="room-pick__meta">Up to <?php echo (int)$r['capacity']; ?> guests · <?php echo esc(room_bed_label($r)); ?></span>
              <span class="room-pick__price"><b><?php echo peso($r['price_per_night']); ?></b> /night</span>
              <?php if($pickPerk): ?><span class="room-pick__perk"><?php echo room_amenity_icon($pickScooter ? 'Scooter' : 'Perk'); ?> <?php echo esc($pickPerk); ?></span><?php endif; ?>
            </span>
            <span class="room-pick__check" aria-hidden="true"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5L20 7"/></svg></span>
          </label>
        </div>
        <?php endforeach; ?>
      </div>
      <div class="room-facts" id="roomFacts">
        <?php if($sel): ?>
        <span class="fact-chip">Up to <?php echo $selCap; ?> guests</span>
        <span class="fact-chip"><?php echo esc($selBed); ?></span>
        <?php foreach($selAmen as $a): ?><span class="fact-chip"><?php echo room_amenity_icon($a['label'],$a['icon']); ?> <?php echo esc($a['label']); ?></span><?php endforeach; ?>
        <?php endif; ?>
      </div>
    </section>

    <!-- STEP 2: guest details -->
    <section class="booking-panel" data-motion>
      <div class="booking-step-head">
        <span class="booking-step-num">2</span>
        <div>
          <h2 class="serif">Your details</h2>
          <p>We need your name, phone and email — your receipt is sent to that email.</p>
        </div>
      </div>
      <div class="row g-3">
        <div class="col-md-6">
          <label class="form-label" for="check_in">Check-in</label>
          <input id="check_in" type="date" name="check_in" class="form-control" required value="<?php echo esc($pref['check_in']); ?>" min="<?php echo $today; ?>">
        </div>
        <div class="col-md-6">
          <label class="form-label" for="check_out">Check-out</label>
          <input id="check_out" type="date" name="check_out" class="form-control" required value="<?php echo esc($pref['check_out']); ?>" min="<?php echo $today; ?>">
        </div>
        <div class="col-12">
          <div class="nights-line">
            <span><b id="nightsPill"><?php echo $sumNights ? $sumNightsText : 'Select dates'; ?></b></span>
            <span>Check-in from <?php echo esc(policy_check_in()); ?> · check-out by <?php echo esc(policy_check_out()); ?></span>
          </div>
        </div>
        <div class="col-md-6">
          <label class="form-label" for="guest_name">Full Name</label>
          <input id="guest_name" name="guest_name" class="form-control" autocomplete="off" spellcheck="false" required value="<?php echo esc($pref['guest_name']); ?>">
        </div>
        <div class="col-md-6">
          <label class="form-label" for="phone">Phone</label>
          <input id="phone" name="phone" class="form-control" autocomplete="off" inputmode="numeric" required maxlength="17" data-ph-phone placeholder="0917 123 4567" value="<?php echo esc($pref['phone']); ?>">
          <small class="text-muted">PH mobile only — 11 digits starting with 09.</small>
        </div>
        <div class="col-md-8">
          <label class="form-label" for="email">Email</label>
          <input id="email" type="email" name="email" class="form-control" autocomplete="off" spellcheck="false" required placeholder="you@example.com" value="<?php echo esc($pref['email']); ?>">
          <small class="text-muted">Your booking receipt is emailed here after you submit.</small>
        </div>
        <div class="col-md-4">
          <label class="form-label" for="num_guests">Guests</label>
          <div class="guest-stepper">
            <button type="button" class="step-btn" data-step="-1" aria-label="Fewer guests">−</button>
            <input id="num_guests" type="number" name="num_guests" min="1" max="<?php echo $selCap ?: 12; ?>" class="form-control" required value="<?php echo (int)$pref['num_guests']; ?>">
            <button type="button" class="step-btn" data-step="1" aria-label="More guests">+</button>
          </div>
        </div>
      </div>
      <div id="availMsg" class="booking-avail" role="status" aria-live="polite"></div>
    </section>

    <!-- STEP 3: payment -->
    <section class="booking-panel" data-motion>
      <div class="booking-step-head">
        <span class="booking-step-num">3</span>
        <div>
          <h2 class="serif">Payment</h2>
          <p>Choose how you intend to pay. Staff verify the payment before it counts as paid.</p>
        </div>
      </div>

      <div class="payment-block">
        <span class="mini-label">Payment option</span>
        <div class="advance-lock">
          <span class="advance-lock__icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg></span>
          <span><b>Reservation fee only</b><small>Pay <?php echo peso(policy_fee()); ?> now to lock your dates. The balance is settled on arrival.</small></span>
        </div>
        <input type="hidden" name="payment_type" value="Advance">
      </div>

      <div class="payment-block">
        <span class="mini-label">Pay via</span>
        <div class="pay-grid pay-grid--two" role="radiogroup" aria-label="Payment method">
          <div class="pay-option">
            <input class="pay-input" type="radio" name="payment_method" id="pm-gcash" value="GCash" <?php echo $pref['payment_method']==='GCash'?'checked':''; ?>>
            <label class="pay-card" for="pm-gcash">
              <span class="pay-card__icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="7" y="2" width="10" height="20" rx="2"/><path d="M11 18h2"/></svg></span>
              <b>GCash</b><small>Send proof</small>
            </label>
          </div>
          <div class="pay-option">
            <input class="pay-input" type="radio" name="payment_method" id="pm-bank" value="Bank" <?php echo $pref['payment_method']==='Bank'?'checked':''; ?>>
            <label class="pay-card" for="pm-bank">
              <span class="pay-card__icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21h18M5 21V10M9 21V10M15 21V10M19 21V10M2 10l10-6 10 6"/></svg></span>
              <b>Bank transfer</b><small>Transfer proof</small>
            </label>
          </div>
        </div>
      </div>

      <div class="payment-block">
        <span class="mini-label">Payment proof</span>
        <label class="proof-drop" for="proofInput" id="proofDrop">
          <input class="proof-input" type="file" id="proofInput" name="proof" accept="image/*" required>
          <span class="proof-drop__icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 16V4M7 9l5-5 5 5"/><path d="M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3"/></svg></span>
          <span class="proof-drop__text">
            <b>Upload payment proof</b>
            <small id="proofHint">Required — your GCash or bank transfer receipt (jpg/png/webp, up to 50MB).</small>
          </span>
          <span class="proof-name" id="proofName"></span>
          <img class="proof-preview" id="proofPreview" alt="Payment proof preview" hidden>
          <button type="button" class="proof-remove" id="proofRemove" aria-label="Remove the attached proof" title="Remove the attached proof" hidden><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg></button>
        </label>
        <button type="button" class="proof-enlarge" id="proofEnlarge" hidden>Enlarge selected proof</button>
      </div>

      <div class="terms-box">
        <div class="form-check">
          <input class="form-check-input" type="checkbox" id="agreeChk" value="1" <?php echo $sumTermsOk?'checked':''; ?>>
          <label class="form-check-label" for="agreeChk">
            I have read and agree to the
            <button type="button" class="btn btn-link p-0 align-baseline text-decoration-underline" data-bs-toggle="modal" data-bs-target="#termsModal" id="openTerms">Terms &amp; Conditions</button>.
          </label>
        </div>
        <span class="terms-state<?php echo $sumTermsOk?' is-ok':''; ?>" id="termsState"><?php echo $sumTermsOk?'Accepted':'Required'; ?></span>
      </div>

      <div class="booking-submit-wrap">
        <button type="submit" class="btn btn-warning btn-pill btn-lg btn-arrow" id="bookBtn"><span>Book Now</span></button>
        <p class="booking-submit__note">Your dates are reserved for <?php echo policy_hold_hours(); ?> hours while we verify your payment. The ₱<?php echo number_format(policy_fee(),0); ?> reservation fee is non-refundable once paid.</p>
      </div>
    </section>
  </div>

  <!-- STICKY SUMMARY -->
  <aside class="booking-summary" data-motion aria-label="Booking summary">
    <div class="booking-summary__card">
      <div class="booking-summary__media">
        <img id="summaryRoomImg" <?php echo $sel && room_cover($sel) ? 'src="'.esc(room_cover($sel)).'"' : 'hidden'; ?> alt="<?php echo $sel ? esc($sel['room_name']) : ''; ?>">
        <span id="summaryRoomEmpty" class="room-photo-empty" <?php echo $sel && room_cover($sel) ? 'hidden' : ''; ?>>Photo coming soon</span>
        <span class="booking-summary__badge" id="summaryRoomPerk" <?php echo $selPerk ? '' : 'hidden'; ?>><?php echo esc($selPerk); ?></span>
      </div>
      <div class="booking-summary__body">
        <span class="kicker">Your stay</span>
        <h3 class="serif" id="summaryRoomName"><?php echo $sel ? esc($sel['room_name']) : 'No rooms available'; ?></h3>
        <p class="booking-summary__meta" id="summaryRoomMeta"><?php echo esc($sumRoomMeta); ?></p>
        <dl class="summary-list">
          <div><dt>Dates</dt><dd id="summaryDates"><?php echo esc($sumDates); ?></dd></div>
          <div><dt>Guests</dt><dd id="summaryGuests"><?php echo esc($sumGuestsText); ?></dd></div>
          <div><dt>Nights</dt><dd id="summaryNights"><?php echo esc($sumNightsText); ?></dd></div>
        </dl>
        <div class="summary-total">
          <div class="summary-line summary-line--strong"><span id="summaryRate"><?php echo esc($sumRate); ?></span><b id="summaryTotal"><?php echo esc($sumTotalFmt); ?></b></div>
          <div class="summary-line"><span>Reservation fee</span><span id="summaryFee"><?php echo esc($sumFeeFmt); ?></span></div>
          <div class="summary-line"><span>Balance on arrival</span><span id="summaryBalance"><?php echo esc($sumBalanceFmt); ?></span></div>
        </div>
        <div class="summary-pay" id="summaryPay"><?php echo esc($sumPay); ?></div>
        <div class="summary-terms<?php echo $sumTermsOk?' is-ok':''; ?>" id="summaryTerms"><?php echo $sumTermsOk?'Terms accepted':'Terms required'; ?></div>
      </div>
    </div>
    <p class="booking-summary__note">No account needed. Your dates are held for <?php echo policy_hold_hours(); ?> hours while we verify the payment.</p>
  </aside>
</div>
</form>

<!-- Terms & Conditions modal: opens over the form so nothing typed is lost.
     Placed AFTER </form> to keep it out of the booking form's submit scope. -->
<div class="modal fade" id="termsModal" tabindex="-1" aria-labelledby="termsModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title serif" id="termsModalLabel">Terms &amp; Conditions</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <?php require 'includes/terms-content.php'; ?>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
        <button type="button" class="btn btn-ocean" id="agreeTermsBtn">I Agree &amp; Continue</button>
      </div>
    </div>
  </div>
</div>

<script>
// Offline room data (local, no fetch needed for card swap; availability still uses local PHP endpoint)
const ROOMS = <?php echo json_encode($roomPayload, JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;
const RESFEE = <?php echo (float)policy_fee(); ?>;
const byId = id => document.getElementById(id);
const money = n => '₱' + Number(n).toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2});
function escJS(s){ const d=document.createElement('div'); d.textContent=s||''; return d.innerHTML; }
function checkedValue(name, fallback){
  const el=document.querySelector('input[name="'+name+'"]:checked');
  return el ? el.value : fallback;
}
function parseDate(v){ const p=(v||'').split('-').map(Number); return new Date(p[0], p[1]-1, p[2]); }
function fmtDate(d){ return d.toLocaleDateString('en-PH', {month:'short', day:'numeric'}); }
function selRoom(){
  const id = checkedValue('room_id', ROOMS[0] ? ROOMS[0].id : '');
  return ROOMS.find(r => String(r.id) === String(id)) || ROOMS[0] || null;
}
function nightsBetween(){
  const ci = byId('check_in').value, co = byId('check_out').value;
  if(!ci || !co || ci >= co) return 0;
  return Math.round((parseDate(co) - parseDate(ci)) / 86400000);
}
function paintRoom(){
  const r = selRoom(); if(!r) return;
  const image = byId('summaryRoomImg');
  image.hidden = !r.img;
  if(r.img) image.src = r.img; else image.removeAttribute('src');
  image.alt = r.name;
  byId('summaryRoomEmpty').hidden = !!r.img;
  byId('summaryRoomName').textContent = r.name;
  byId('summaryRoomMeta').textContent = `Up to ${r.cap} guests · ${r.bed}`;
  const perk = byId('summaryRoomPerk');
  if(r.perk){ perk.hidden = false; perk.textContent = r.perk; }
  else { perk.hidden = true; perk.textContent = ''; }
  const facts = byId('roomFacts');
  if(facts){
    const chips = [`Up to ${r.cap} guests`, r.bed];
    facts.innerHTML = chips.map(t => `<span class="fact-chip">${escJS(t)}</span>`).join('')
      + (r.amenities || []).map(a => `<span class="fact-chip">${a.svg} ${escJS(a.label)}</span>`).join('');
  }
  // Guest count can never exceed the selected room's capacity.
  const g = byId('num_guests');
  if(g){
    g.max = r.cap;
    const v = parseInt(g.value || '2', 10) || 2;
    if(v > r.cap) g.value = r.cap;
  }
  paintSummary();
}
function paintSummary(){
  const r = selRoom(); if(!r) return;
  const ci = byId('check_in').value, co = byId('check_out').value;
  const nights = nightsBetween();
  const guests = Math.min(r.cap, Math.max(1, parseInt(byId('num_guests').value || '2', 10) || 2));
  const pt = 'Advance';
  const pm = checkedValue('payment_method', 'GCash');
  const terms = byId('agreeChk').checked;
  byId('summaryGuests').textContent = guests + (guests === 1 ? ' guest' : ' guests');
  byId('summaryNights').textContent = nights ? nights + (nights === 1 ? ' night' : ' nights') : '—';
  if(nights && ci && co){
    byId('summaryDates').textContent = `${fmtDate(parseDate(ci))} → ${fmtDate(parseDate(co))}`;
    byId('nightsPill').textContent = nights + (nights === 1 ? ' night' : ' nights');
    const total = nights * r.price, fee = Math.min(RESFEE, total), bal = Math.max(0, total - fee);
    byId('summaryRate').textContent = `${r.price_fmt} × ${nights}`;
    byId('summaryTotal').textContent = money(total);
    byId('summaryFee').textContent = money(fee);
    byId('summaryBalance').textContent = money(bal);
    byId('summaryPay').textContent = `Advance · ${money(fee)} now · ${pm}`;
  } else {
    byId('summaryDates').textContent = 'Select dates';
    byId('nightsPill').textContent = 'Select dates';
    byId('summaryRate').textContent = `${r.price_fmt} / night`;
    byId('summaryTotal').textContent = '—';
    byId('summaryFee').textContent = '—';
    byId('summaryBalance').textContent = '—';
    byId('summaryPay').textContent = `${pt} · ${pm}`;
  }
  byId('summaryTerms').textContent = terms ? 'Terms accepted' : 'Terms required';
  byId('summaryTerms').classList.toggle('is-ok', terms);
  byId('termsState').textContent = terms ? 'Accepted' : 'Required';
  byId('termsState').classList.toggle('is-ok', terms);
}
function syncProof(){
  const input = byId('proofInput'), hint = byId('proofHint'), drop = byId('proofDrop');
  if(!input) return;
  input.required = true;
  if(hint) hint.textContent = 'Required — your GCash or bank transfer receipt (jpg/png/webp, up to 50MB).';
  if(drop) drop.classList.add('is-required');
}
let proofUrl = '';
function showProof(file){
  const preview = byId('proofPreview'), name = byId('proofName'), drop = byId('proofDrop'), rm = byId('proofRemove');
  if(proofUrl){ URL.revokeObjectURL(proofUrl); proofUrl = ''; }
  if(rm) rm.hidden = !file;
  byId('proofEnlarge').hidden = !file;
  if(!file){ preview.hidden = true; preview.removeAttribute('src'); name.textContent = ''; drop.classList.remove('has-file'); return; }
  name.textContent = file.name + ' · ' + (file.size / 1048576).toFixed(1) + ' MB';
  if(file.type && file.type.indexOf('image/') === 0){
    proofUrl = URL.createObjectURL(file);
    preview.src = proofUrl;
    preview.hidden = false;
  } else {
    preview.hidden = true;
    preview.removeAttribute('src');
  }
  drop.classList.add('has-file');
}
// Live availability hint (uses the local PHP endpoint). Named differently from
// main.js checkAvail so the footer script cannot overwrite it on this page.
function bookingCheckAvail(){
  const r = selRoom();
  const ci = byId('check_in').value, co = byId('check_out').value;
  const box = byId('availMsg'); if(!box) return;
  if(!r || !ci || !co || ci >= co){ box.innerHTML = ''; box.className = 'booking-avail'; return; }
  fetch('check-availability.php?room_id='+encodeURIComponent(r.id)+'&check_in='+encodeURIComponent(ci)+'&check_out='+encodeURIComponent(co))
    .then(x => x.json()).then(d => {
      box.className = 'booking-avail alert alert-' + (d.available ? 'success' : 'warning');
      box.innerHTML = d.available
        ? `<strong>Available.</strong> ${d.nights} night${d.nights===1?'':'s'} · ${d.total_formatted} total`
        : `<strong>Not available.</strong> ${escJS(d.message)}`;
    }).catch(() => {
      box.className = 'booking-avail alert alert-secondary';
      box.innerHTML = 'Could not check availability right now — we will still validate your dates on submit.';
    });
}
// ---- Notifications: centered pop-up toasts -------------------------------
const TOAST_MS = { danger: 8000, info: 4000, success: 4000 };
function showToast(msg, type){
  const wrap = byId('toastWrap');
  if(!wrap) return;
  const kind = type || 'info';
  const t = document.createElement('div');
  t.className = 'eav-toast eav-toast-' + kind;
  t.setAttribute('role', kind === 'danger' ? 'alert' : 'status');
  const body = document.createElement('span');
  body.textContent = msg;
  t.appendChild(body);
  const x = document.createElement('button');
  x.type = 'button'; x.className = 'x'; x.setAttribute('aria-label','Dismiss');
  x.textContent = '\u00D7';
  t.appendChild(x);
  wrap.appendChild(t);
  let gone = false;
  function dismiss(){
    if(gone) return; gone = true;
    t.classList.add('out');
    setTimeout(() => { if(t.parentNode) t.remove(); }, 350);
  }
  x.addEventListener('click', dismiss);
  setTimeout(dismiss, TOAST_MS[kind] || 4000);
}
(window.__EAV_TOASTS || []).forEach(function(t){ showToast(t.m, t.t); });
// Room, dates, guests and payment changes all keep the summary in sync.
document.querySelectorAll('input[name="room_id"]').forEach(el => el.addEventListener('change', () => { paintRoom(); bookingCheckAvail(); }));
['check_in','check_out'].forEach(id => {
  const el = byId(id);
  if(el) el.addEventListener('change', () => { paintSummary(); bookingCheckAvail(); });
});
byId('num_guests').addEventListener('input', paintSummary);
byId('num_guests').addEventListener('change', function(){
  const r = selRoom();
  const cap = r ? r.cap : 12;
  let v = parseInt(this.value || '2', 10) || 2;
  v = Math.min(cap, Math.max(1, v));
  this.value = v;
  paintSummary();
});
document.querySelectorAll('.step-btn').forEach(btn => {
  btn.addEventListener('click', () => {
    const input = byId('num_guests');
    const r = selRoom();
    const cap = r ? r.cap : 12;
    let v = parseInt(input.value || '2', 10) || 2;
    v = Math.min(cap, Math.max(1, v + Number(btn.dataset.step)));
    input.value = v;
    paintSummary();
  });
});
document.querySelectorAll('input[name="payment_method"]').forEach(el => el.addEventListener('change', () => { syncProof(); paintSummary(); }));
byId('proofInput').addEventListener('change', function(){ showProof(this.files[0]); });
byId('proofEnlarge').addEventListener('click', function(){
  if(proofUrl && window.EAVPreview) window.EAVPreview(proofUrl, byId('proofName').textContent, this);
});
byId('proofPreview').addEventListener('click', function(e){
  e.preventDefault(); e.stopPropagation(); byId('proofEnlarge').click();
});
window.addEventListener('pagehide', function(e){ if(!e.persisted && proofUrl) URL.revokeObjectURL(proofUrl); });
byId('proofRemove').addEventListener('click', function(e){
  e.preventDefault(); e.stopPropagation();
  byId('proofInput').value = '';
  showProof(null);
  syncProof();
  byId('proofInput').focus();
});
const proofDrop = byId('proofDrop');
['dragenter','dragover'].forEach(ev => proofDrop.addEventListener(ev, e => { e.preventDefault(); proofDrop.classList.add('is-drag'); }));
['dragleave','drop'].forEach(ev => proofDrop.addEventListener(ev, e => { e.preventDefault(); proofDrop.classList.remove('is-drag'); }));
proofDrop.addEventListener('drop', e => {
  const file = e.dataTransfer && e.dataTransfer.files[0];
  if(!file) return;
  try { const dt = new DataTransfer(); dt.items.add(file); byId('proofInput').files = dt.files; } catch(err) {}
  showProof(file);
  syncProof();
});
// Terms gate: friendly toast reminder, but the server re-checks anyway.
byId('bookForm').addEventListener('submit', function(e){
  const chk = byId('agreeChk');
  if(!chk.checked){
    e.preventDefault();
    chk.classList.add('is-invalid');
    showToast('Please agree to the Terms & Conditions before booking.', 'danger');
    chk.scrollIntoView({behavior:'smooth', block:'center'});
  }
});
// The checkbox has NO name (it is not submitted); the hidden agree_terms input
// is what reaches the server, so both must stay in sync.
function syncAgree(){
  const chk = byId('agreeChk');
  const hidden = document.querySelector('input[name="agree_terms"]');
  if(chk && hidden) hidden.value = chk.checked ? '1' : '';
  if(chk) chk.classList.remove('is-invalid');
  paintSummary();
}
byId('agreeChk').addEventListener('change', syncAgree);
byId('agreeTermsBtn').addEventListener('click', function(){
  const chk = byId('agreeChk');
  chk.checked = true;
  syncAgree();
  const modal = bootstrap.Modal.getInstance(byId('termsModal'));
  if(modal) modal.hide();
  const btn = byId('bookBtn');
  if(btn) btn.scrollIntoView({behavior:'smooth', block:'center'});
});
syncProof();
paintRoom();
paintSummary();
bookingCheckAvail();
</script>
<?php require 'includes/footer.php'; ?>
