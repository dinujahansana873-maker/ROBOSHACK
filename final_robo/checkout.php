<?php
session_start();
require_once 'backend/config/database.php';
require_once 'backend/helpers/auth.php';
require_login();

$cart = $_SESSION['cart'] ?? [];
if (!$cart) { header('Location: cart.php'); exit; }

$ids = implode(',', array_map('intval', array_keys($cart)));
$r = $conn->query("SELECT * FROM products WHERE id IN ($ids) AND status='active'");
$items = [];
$total = 0.0;
while ($p = $r->fetch_assoc()) {
    $q = (int)($cart[$p['id']] ?? 0);
    if ($q < 1) continue;
    $p['qty'] = $q;
    $p['subtotal'] = $q * (float)$p['price'];
    $items[] = $p;
    $total += $p['subtotal'];
}

if (!$items) {
    $_SESSION['cart'] = [];
    header('Location: cart.php');
    exit;
}

$pageTitle = 'Checkout';
$base = '';
include 'includes/header.php';
?>
<div class="container section">
    <div class="two">
        <div class="form-box">
            <div class="checkout-title-row">
                <div>
                    <p class="mini" style="margin:0;text-transform:uppercase;letter-spacing:.08em">Secure Checkout</p>
                    <h1 style="margin:3px 0 0">Complete Your Order</h1>
                </div>
                <span class="checkout-lock">🔒 Secure</span>
            </div>

            <form method="post" action="backend/actions/place_order.php" id="checkoutForm">
                <input type="hidden" name="csrf" value="<?=csrf_token()?>">

                <label>Customer Name</label>
                <input name="customer_name" value="<?=e($_SESSION['user_name'])?>" required>

                <label>Phone</label>
                <input name="phone" type="tel" required placeholder="07XXXXXXXX">

                <label>Email</label>
                <input type="email" name="email" value="<?=e($_SESSION['user_email'])?>" required>

                <label>Address</label>
                <textarea name="address" required placeholder="House number, street, area"></textarea>

                <label>City</label>
                <input name="city" required placeholder="City">

                <label>Payment Method</label>
                <div class="pay-options">
                    <label class="pay-option selected">
                        <input type="radio" name="payment_method" value="cod" checked>
                        <span class="pay-option-icon">💵</span>
                        <span class="pay-option-text">
                            <strong>Cash on Delivery</strong>
                            <small>Pay the delivery rider when your order arrives.</small>
                        </span>
                    </label>

                    <label class="pay-option payhere-option">
                        <input type="radio" name="payment_method" value="payhere">
                        <span class="pay-option-icon">💳</span>
                        <span class="pay-option-text">
                            <strong>PayHere Online Payment</strong>
                            <small>Pay securely through PayHere Sandbox. No real money during testing.</small>
                        </span>
                        <span class="payhere-mini-badge">PAYHERE</span>
                    </label>
                </div>

                <button class="btn checkout-submit" type="submit" id="placeOrderBtn">
                    Place Order — Rs. <?=number_format($total,2)?>
                </button>
            </form>
        </div>

        <aside>
            <div class="form-box checkout-summary">
                <div class="summary-heading">
                    <h2>Order Summary</h2>
                    <span><?=count($items)?> item<?=count($items) === 1 ? '' : 's'?></span>
                </div>

                <?php foreach ($items as $p): ?>
                    <div class="summary-item">
                        <div>
                            <strong><?=e($p['name'])?></strong>
                            <small>Qty: <?=$p['qty']?></small>
                        </div>
                        <strong>Rs. <?=number_format($p['subtotal'],2)?></strong>
                    </div>
                <?php endforeach; ?>

                <div class="summary-total">
                    <span>Total</span>
                    <strong>Rs. <?=number_format($total,2)?></strong>
                </div>

                <div class="checkout-security">
                    <span>🔐</span>
                    <div>
                        <strong>Secure payment</strong>
                        <p>PayHere handles the online payment page. RoboShack does not store your full card details.</p>
                    </div>
                </div>
            </div>
        </aside>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const options = document.querySelectorAll('.pay-option');
    const button = document.getElementById('placeOrderBtn');
    const total = <?=json_encode(number_format($total, 2))?>;

    function refreshPaymentUI() {
        const checked = document.querySelector('input[name="payment_method"]:checked');
        options.forEach(function (option) {
            option.classList.toggle('selected', option.querySelector('input').checked);
        });
        if (checked && checked.value === 'payhere') {
            button.textContent = 'Continue to PayHere — Rs. ' + total;
        } else {
            button.textContent = 'Place Order — Rs. ' + total;
        }
    }

    options.forEach(function (option) {
        option.addEventListener('click', function () {
            const input = option.querySelector('input');
            input.checked = true;
            refreshPaymentUI();
        });
    });
    refreshPaymentUI();
});
</script>
<?php include 'includes/footer.php'; ?>
