<?php
session_start();
require_once 'backend/config/database.php';
require_once 'backend/helpers/auth.php';
require_login();

$id = (int)($_GET['order_id'] ?? 0);
$cancelled = isset($_GET['cancelled']);

$payment = null;

if ($id) {
    $st = $conn->prepare(
        'SELECT o.status order_status,o.total_amount,
                p.payment_method,p.status,p.transaction_id,p.card_brand,p.card_last4,p.amount
         FROM orders o
         LEFT JOIN payments p ON p.order_id=o.id
         WHERE o.id=? AND (o.user_id=? OR o.email=?)'
    );
    $uid = (int)$_SESSION['user_id'];
    $email = (string)$_SESSION['user_email'];
    $st->bind_param('iis', $id, $uid, $email);
    $st->execute();
    $payment = $st->get_result()->fetch_assoc();
}

if ($payment && $payment['status'] === 'Paid') {
    $_SESSION['cart'] = [];
    unset($_SESSION['payhere_order_id']);
}

$pageTitle = ($payment && $payment['status'] === 'Paid') ? 'Payment Successful' : 'Payment Status';
$base = '';
include 'includes/header.php';
?>
<div class="container section">
  <div class="form-box" style="max-width:700px;margin:50px auto;text-align:center">

    <?php if ($payment && $payment['status'] === 'Paid'): ?>
      <div style="font-size:70px">✅</div>
      <h1>Payment Successful!</h1>
      <p>Your online payment was verified successfully and your order has been received.</p>
    <?php elseif ($payment && $payment['payment_method'] === 'Cash on Delivery' && $payment['status'] === 'Pending'): ?>
      <div style="font-size:70px">✅</div>
      <h1>Order Placed Successfully!</h1>
      <p>Your order has been received. Please pay the rider when your order arrives.</p>
    <?php elseif ($cancelled || ($payment && $payment['status'] === 'Failed')): ?>
      <div style="font-size:70px">⚠️</div>
      <h1>Payment Cancelled / Failed</h1>
      <p>Your PayHere payment was not completed. If the gateway callback has just been sent, your reserved stock will be released automatically.</p>
    <?php elseif ($payment): ?>
      <div style="font-size:70px">⏳</div>
      <h1>Payment Verification Pending</h1>
      <p>PayHere has returned you to RoboShack.lk. We are waiting for the verified server notification from PayHere.</p>
    <?php else: ?>
      <div style="font-size:70px">❓</div>
      <h1>Order Not Found</h1>
      <p>Please check My Account → Orders.</p>
    <?php endif; ?>

    <?php if ($payment && $id): ?>
      <div class="order-box" style="text-align:left;margin-top:25px">
        <div class="order-body">
          <h2>Order #<?=e($id)?></h2>
          <p class="mini">Order status: <strong><?=e($payment['order_status'])?></strong></p>
          <p class="mini">
            Payment:
            <strong><?=e($payment['payment_method'] === 'Online' ? 'PayHere Online' : $payment['payment_method'])?></strong>
            <span class="status <?=strtolower($payment['status'])==='paid'?'delivered':'pending'?>">
              <?=e($payment['status'])?>
            </span>
          </p>
          <?php if ($payment['transaction_id']): ?>
            <p class="mini">PayHere Payment ID / Transaction ID: <?=e($payment['transaction_id'])?></p>
          <?php endif; ?>
          <p class="mini">Amount: Rs. <?=number_format((float)$payment['amount'],2)?></p>
        </div>
      </div>
    <?php endif; ?>

    <a class="btn" href="account.php?tab=orders">My Orders</a>
    <a class="btn light" href="shop.php">Continue Shopping</a>
  </div>
</div>
<?php include 'includes/footer.php'; ?>
