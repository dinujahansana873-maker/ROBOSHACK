<?php
session_start();
require_once '../backend/config/database.php';
require_once '../backend/config/payhere.php';
require_once '../backend/helpers/auth.php';
require_login();

$orderId = (int)($_GET['order_id'] ?? 0);
if (!$orderId || (int)($_SESSION['payhere_order_id'] ?? 0) !== $orderId) {
    header('Location: ../checkout.php');
    exit;
}

$uid = (int)$_SESSION['user_id'];
$st = $conn->prepare(
    'SELECT o.*, p.status payment_status, p.payment_method
     FROM orders o
     LEFT JOIN payments p ON p.order_id=o.id
     WHERE o.id=? AND o.user_id=?'
);
$st->bind_param('ii', $orderId, $uid);
$st->execute();
$order = $st->get_result()->fetch_assoc();

if (!$order) {
    flash('error', 'Order not found.');
    header('Location: ../checkout.php');
    exit;
}

if (($order['payment_status'] ?? '') === 'Paid') {
    header('Location: ../order-success.php?order_id=' . $orderId);
    exit;
}

$itemsSt = $conn->prepare('SELECT product_name,quantity,subtotal FROM order_items WHERE order_id=? ORDER BY id');
$itemsSt->bind_param('i', $orderId);
$itemsSt->execute();
$items = $itemsSt->get_result()->fetch_all(MYSQLI_ASSOC);

$fullName = trim($order['customer_name']);
$nameParts = preg_split('/\s+/', $fullName, 2);
$firstName = $nameParts[0] ?? 'Customer';
$lastName = $nameParts[1] ?? '';
$itemsText = [];
foreach ($items as $item) $itemsText[] = $item['product_name'] . ' x ' . $item['quantity'];
$itemDescription = implode(', ', $itemsText);

$currency = 'LKR';
$amount = (float)$order['total_amount'];
$hash = payhere_hash((string)$orderId, $amount, $currency);
$returnUrl = payhere_base_url() . '/payhere/return.php?order_id=' . $orderId;
$cancelUrl = payhere_base_url() . '/payhere/cancel.php?order_id=' . $orderId;
$configError = PAYHERE_MERCHANT_SECRET === 'PUT_YOUR_MERCHANT_SECRET_HERE';

$pageTitle = 'PayHere Checkout';
$base = '../';
include '../includes/header.php';
?>

<div class="container section">
    <div class="payhere-checkout">
        <div class="payhere-icon">💳</div>
        <div class="payhere-top-badges">
            <span class="sandbox-badge">PAYHERE SANDBOX</span>
            <span class="secure-badge">🔒 Secure Checkout</span>
        </div>

        <h1>Secure PayHere Checkout</h1>
        <p class="payhere-subtitle">You will be redirected to PayHere Sandbox to complete the test payment.</p>

        <div class="payhere-order">
            <div class="payhere-order-row">
                <span>Order number</span>
                <strong>#<?=e($orderId)?></strong>
            </div>
            <div class="payhere-order-row">
                <span>Customer</span>
                <strong><?=e($order['customer_name'])?></strong>
            </div>
            <div class="payhere-order-row">
                <span>Items</span>
                <strong><?=count($items)?></strong>
            </div>
            <div class="payhere-order-total">
                <span>Total to pay</span>
                <strong>Rs. <?=number_format($amount,2)?></strong>
            </div>
        </div>

        <?php if ($configError): ?>
            <div class="alert alert-danger">
                <strong>PayHere Merchant Secret is missing.</strong><br>
                Open <code>backend/config/payhere.php</code> and add your Merchant Secret.
            </div>
            <a class="btn btn-secondary" href="../checkout.php">← Back to Checkout</a>
        <?php else: ?>
            <div class="payhere-note">
                <strong>Sandbox mode</strong><br>
                This is a test payment. No real money will be charged.
            </div>

            <form method="post" action="<?=e(PAYHERE_CHECKOUT_URL)?>" id="payhereForm">
                <input type="hidden" name="merchant_id" value="<?=e(PAYHERE_MERCHANT_ID)?>">
                <input type="hidden" name="return_url" value="<?=e($returnUrl)?>">
                <input type="hidden" name="cancel_url" value="<?=e($cancelUrl)?>">
                <input type="hidden" name="notify_url" value="<?=e(payhere_notify_url())?>">
                <input type="hidden" name="first_name" value="<?=e($firstName)?>">
                <input type="hidden" name="last_name" value="<?=e($lastName)?>">
                <input type="hidden" name="email" value="<?=e($order['email'])?>">
                <input type="hidden" name="phone" value="<?=e($order['phone'])?>">
                <input type="hidden" name="address" value="<?=e($order['address'])?>">
                <input type="hidden" name="city" value="<?=e($order['city'])?>">
                <input type="hidden" name="country" value="Sri Lanka">
                <input type="hidden" name="order_id" value="<?=e((string)$orderId)?>">
                <input type="hidden" name="items" value="<?=e($itemDescription)?>">
                <input type="hidden" name="currency" value="LKR">
                <input type="hidden" name="amount" value="<?=number_format($amount,2,'.','')?>">
                <input type="hidden" name="hash" value="<?=e($hash)?>">

                <button class="payhere-btn" type="submit" id="payhereContinue">
                    Continue to PayHere
                </button>
            </form>

            <a class="cancel-btn" href="cancel.php?order_id=<?=e($orderId)?>">Cancel Payment</a>
            <p class="payhere-small">Your payment is processed on PayHere. RoboShack does not receive or store your full card number.</p>
        <?php endif; ?>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
