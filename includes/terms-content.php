<?php
// Shared Terms & Conditions body — SINGLE SOURCE OF TRUTH.
// Included by:
//   terms.php            (standalone / printable page)
//   booking.php          (Terms modal, so the guest never leaves the form)
//   booking-success.php  (optional)
// Keep the wording here only; edit this file to change the terms everywhere.
// Guard: only load helpers when this partial is reached without them, so a page
// that already did `require 'config/helpers.php'` never redeclares functions.
if (!defined('CHECK_IN_TIME')) { require_once __DIR__ . '/../config/db.php'; require_once __DIR__ . '/../config/helpers.php'; }
$tcIn = policy_check_in(); $tcOut = policy_check_out(); $tcHold = policy_hold_hours(); $tcFee = policy_fee();
?>
<div class="alert alert-warning small">
  <strong>Check-in <?php echo $tcIn; ?> · Check-out by <?php echo $tcOut; ?>.</strong>
  Please read these terms before booking. Submitting the form reserves your dates for <?php echo $tcHold; ?> hours while we verify your payment.
</div>

<h3 class="serif">1. Booking &amp; Confirmation</h3>
<p>Submitting the booking form reserves your dates for <strong><?php echo $tcHold; ?> hours</strong>. During that window the homestay contacts you and verifies your payment. Once verified, your booking stays confirmed and no other guest can book the same room for overlapping dates.</p>
<p><strong>If no payment is verified within <?php echo $tcHold; ?> hours, the hold expires automatically and the dates are released</strong> for other guests. If you still want the room after that, simply book again.</p>

<h3 class="serif">2. Payment</h3>
<ul>
  <li>Room rate is <strong>₱3,000 per night</strong>, per unit.</li>
  <li>A <strong>non-refundable reservation fee of ₱<?php echo number_format($tcFee, 0); ?></strong> secures your booking and is part of the total (not an extra charge).</li>
  <li>To keep your dates, pay the <strong>reservation fee</strong> (Advance) or the <strong>full amount</strong> (Full) and have it verified by staff within <?php echo $tcHold; ?> hours.</li>
  <li><strong>GCash, Maya and Bank Transfer:</strong> upload a photo or screenshot of the payment when you book (jpg/png/webp, up to 50MB).</li>
  <li><strong>Cash:</strong> pay at the homestay within the <?php echo $tcHold; ?>-hour window. Staff record the payment and upload the proof for you — no upload is needed from you.</li>
  <li>The remaining balance is payable on arrival in <strong>Cash</strong>, or by <strong>GCash</strong> or <strong>Maya</strong>.</li>
  <li>Every payment is verified by staff and recorded in the booking history. Your booking is treated as settled once the homestay has verified payment in full.</li>
  <li>If you are already at the homestay and cannot upload anything, staff can create the booking on your behalf and attach the proof for you. Just ask.</li>
</ul>

<h3 class="serif">3. Cancellation &amp; Refund</h3>
<p>The <strong>₱<?php echo number_format($tcFee, 0); ?> reservation fee is non-refundable</strong> once paid. Only amounts paid <em>above</em> the reservation fee are refundable when you cancel:</p>
<div class="table-responsive">
  <table class="table table-sm spec-table">
    <thead><tr><th>Amount you paid</th><th>Refundable on cancellation</th></tr></thead>
    <tbody>
      <tr><td>₱<?php echo number_format($tcFee, 0); ?> (reservation only)</td><td><strong>₱0</strong> — the fee itself</td></tr>
      <tr><td>Full amount (e.g. ₱6,000 for 2 nights)</td><td><strong>₱<?php echo number_format(max(0, 6000 - $tcFee), 0); ?></strong> — everything above the fee</td></tr>
    </tbody>
  </table>
</div>
<p class="text-muted small">Refunds are returned to the same payment method used, within 7 days of the cancellation being approved. Every refund is recorded in the booking history with a reference number and a note, so both you and the owner can see exactly what was returned.</p>

<h3 class="serif">4. Check-in &amp; Check-out</h3>
<ul>
  <li><strong>Check-in: from <?php echo $tcIn; ?></strong></li>
  <li><strong>Check-out: by <?php echo $tcOut; ?></strong></li>
  <li>Your checkout day is not charged as an extra night.</li>
  <li>Arriving before <?php echo $tcIn; ?> or leaving after <?php echo $tcOut; ?> is subject to availability and is not guaranteed.</li>
</ul>

<h3 class="serif">5. House Rules</h3>
<ul>
  <li>Maximum <strong>6 guests per unit</strong>. Additional or unregistered guests are not permitted.</li>
  <li>The unit is <strong>strictly non-smoking</strong>.</li>
  <li>No parties or events.</li>
  <li><strong>Free Wi-Fi</strong> is provided throughout the homestay. Network details are given to you at check-in.</li>
  <li>Guests are responsible for any damage they cause. Damaged items will be assessed and the repair or replacement cost <strong>discussed between the guest and the owner</strong> and settled directly.</li>
  <li>Please leave the unit reasonably tidy; kitchen and dining areas must be left clean.</li>
  <li>Rooms may be inspected on check-out.</li>
</ul>

<h3 class="serif">6. Included in Your Stay</h3>
<p><strong>Select rooms</strong> include a <strong>free 1-day scooter rental</strong> as part of their package — look for the note on the room page. Licence requirements, fuel, return time and damage terms are confirmed with the homestay at booking.</p>

<h3 class="serif">7. If the Homestay Cancels</h3>
<p>If the homestay cancels your booking for any reason, <strong>any amount you have paid is refunded in full</strong>.</p>

<h3 class="serif">8. Privacy</h3>
<p>To administer your stay we collect only what is required: <strong>your name, mobile number, number of guests, selected room and dates, and any payment screenshot you upload.</strong> We do <strong>not</strong> collect or store your email address. Your information is used solely to process and administer your booking and is not shared with third parties, except where required by law.</p>

<h3 class="serif">9. Liability</h3>
<p>The homestay is not liable for loss of personal property, or for interruptions to utilities or services beyond our reasonable control.</p>

<h3 class="serif">10. Contact</h3>
<p><?php echo esc(site_info('name')); ?> · <?php echo esc(site_info('address')); ?> · <a href="tel:<?php echo esc(phone_href(site_info('phone'))); ?>"><?php echo esc(site_info('phone')); ?></a></p>