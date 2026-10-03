<?php
session_start();
require_once 'backend/config/database.php';
require_once 'backend/helpers/auth.php';
require_login();

$pending = $_SESSION['pending_checkout'] ?? null;
if (!$pending) { header('Location: cart.php'); exit; }

$pageTitle = 'Secure Payment';
$base = '';
include 'includes/header.php';
?>
<div class="container section">
  <div class="two">
    <div class="form-box">
      <div class="pay-gateway-head">
        <h1>Secure Card Payment</h1>
        <span class="sandbox-badge">🔒 Sandbox Mode</span>
      </div>
      <p class="muted">This is a simulated payment gateway for demo/testing purposes — no real card network is contacted and no real money moves. To go live, connect a licensed processor (e.g. PayHere, Stripe) using its API keys.</p>

      <div class="test-card-hint">
        <strong>Test cards</strong>
        <p><code>4242 4242 4242 4242</code> → payment approved<br>
           <code>4000 0000 0000 0002</code> → payment declined<br>
           Any future expiry date, any 3-digit CVV.</p>
      </div>

      <?php if ($m = get_flash('error')): ?><div class="flash error"><?=e($m)?></div><?php endif; ?>

      <form method="post" action="backend/actions/process_card_payment.php" id="cardForm" autocomplete="off">
        <input type="hidden" name="csrf" value="<?=csrf_token()?>">

        <label>Cardholder Name</label>
        <input name="card_name" required placeholder="Name as shown on card" value="<?=e($pending['customer_name'])?>">

        <label>Card Number</label>
        <div class="card-number-wrap">
          <input name="card_number" id="cardNumber" required inputmode="numeric" maxlength="19" placeholder="1234 5678 9012 3456">
          <span class="card-brand-icon" id="cardBrandIcon">💳</span>
        </div>

        <div class="two compact-two">
          <div><label>Expiry (MM/YY)</label><input name="card_expiry" id="cardExpiry" required maxlength="5" placeholder="MM/YY"></div>
          <div><label>CVV</label><input name="card_cvv" id="cardCvv" required maxlength="4" inputmode="numeric" placeholder="123"></div>
        </div>

        <button class="btn" style="margin-top:18px;width:100%" id="payBtn">Pay Rs. <?=number_format($pending['total'],2)?></button>
        <a class="btn light" style="margin-top:10px;width:100%" href="checkout.php">← Back to Checkout</a>
      </form>
    </div>

    <div>
      <div class="form-box">
        <h2>Order Summary</h2>
        <p style="display:flex;justify-content:space-between"><span>Deliver to</span><strong><?=e($pending['city'])?></strong></p>
        <hr>
        <h2 style="display:flex;justify-content:space-between"><span>Total</span><span>Rs. <?=number_format($pending['total'],2)?></span></h2>
        <p class="mini">Your card details are only used for this simulated transaction and are not stored in full — only the last 4 digits are kept for your order history.</p>
      </div>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var numberInput = document.getElementById('cardNumber');
    var expiryInput = document.getElementById('cardExpiry');
    var brandIcon = document.getElementById('cardBrandIcon');
    var payBtn = document.getElementById('payBtn');
    var form = document.getElementById('cardForm');

    numberInput.addEventListener('input', function () {
        var digits = this.value.replace(/\D/g, '').slice(0, 19);
        this.value = digits.replace(/(.{4})/g, '$1 ').trim();
        if (/^4/.test(digits)) brandIcon.textContent = '💳 Visa';
        else if (/^(5[1-5]|2[2-7])/.test(digits)) brandIcon.textContent = '💳 Mastercard';
        else if (/^3[47]/.test(digits)) brandIcon.textContent = '💳 Amex';
        else brandIcon.textContent = '💳';
    });

    expiryInput.addEventListener('input', function () {
        var digits = this.value.replace(/\D/g, '').slice(0, 4);
        this.value = digits.length > 2 ? digits.slice(0, 2) + '/' + digits.slice(2) : digits;
    });

    form.addEventListener('submit', function () {
        payBtn.disabled = true;
        payBtn.textContent = 'Processing payment…';
    });
});
</script>
<?php include 'includes/footer.php'; ?>
