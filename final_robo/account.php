<?php
session_start();
require_once 'backend/config/database.php';
require_once 'backend/helpers/auth.php';
require_login();
$pageTitle = 'My Account';
$base = '';
$uid = (int)$_SESSION['user_id'];
$email = $_SESSION['user_email'];
$name = $_SESSION['user_name'];
$tab = $_GET['tab'] ?? 'dashboard';

$st = $conn->prepare(
    'SELECT o.id,o.customer_name,o.phone,o.address,o.city,o.total_amount,o.status,o.created_at,
            p.payment_method,p.status payment_status,p.transaction_id,p.card_brand,p.card_last4
     FROM orders o
     LEFT JOIN payments p ON p.order_id = o.id
     WHERE o.user_id=? OR (o.user_id IS NULL AND o.email=?)
     ORDER BY o.created_at DESC'
);
$st->bind_param('is', $uid, $email);
$st->execute();
$orders = $st->get_result()->fetch_all(MYSQLI_ASSOC);

$items = [];
if ($orders) {
    $q = $conn->prepare('SELECT order_id,product_name,quantity,price,subtotal FROM order_items WHERE order_id=? ORDER BY id');
    foreach ($orders as $o) {
        $oid = (int)$o['id'];
        $q->bind_param('i', $oid);
        $q->execute();
        $items[$oid] = $q->get_result()->fetch_all(MYSQLI_ASSOC);
    }
}
function status_class($s) { return strtolower(preg_replace('/[^a-z]/', '', $s)); }
include 'includes/header.php';
?>
<div class="container section">
  <h1>My Account</h1>
  <div class="account-layout" style="display:grid;grid-template-columns:260px 1fr;gap:35px">
    <aside>
      <div class="form-box">
        <div style="font-size:40px">👤</div>
        <h3><?=e($name)?></h3>
        <p class="muted"><?=e($email)?></p>
        <hr>
        <a href="account.php?tab=dashboard">Dashboard</a><br><br>
        <a href="account.php?tab=orders">Orders <span class="mini">(<?=count($orders)?>)</span></a><br><br>
        <a href="account.php?tab=details">Account Details</a><br><br>
        <a href="logout.php">Log out</a>
      </div>
    </aside>
    <main>
      <?php if ($tab === 'dashboard'): ?>
        <div class="form-box">
          <h2>Hello, <?=e($name)?> 👋</h2>
          <p class="muted">Your account is connected to live order data. When the admin updates an order, the new status appears here automatically.</p>
          <a class="btn" href="account.php?tab=orders">View My Orders (<?=count($orders)?>)</a>
        </div>
      <?php elseif ($tab === 'orders'): ?>
        <h2>My Orders</h2>
        <?php if (!$orders): ?>
          <div class="empty"><h3>No Orders Yet</h3><p>Orders placed with this account will appear here.</p><a class="btn" href="shop.php">Shop Now</a></div>
        <?php else: ?>
          <?php foreach ($orders as $o): ?>
            <div class="order-box">
              <div class="order-header">
                <div><strong>Order #<?=$o['id']?></strong><div class="mini">Placed <?=date('d M Y, h:i A', strtotime($o['created_at']))?></div></div>
                <span class="status <?=e(status_class($o['status']))?>"><?=e($o['status'])?></span>
              </div>
              <div class="order-body">
                <p><strong>Delivery:</strong> <?=e($o['address'])?>, <?=e($o['city'])?><br><strong>Phone:</strong> <?=e($o['phone'])?></p>
                <p class="mini">
                  Payment: <strong><?=e(($o['payment_method'] ?? '') === 'Online' ? 'PayHere Online' : ($o['payment_method'] ?? 'Cash on Delivery'))?></strong>
                  <span class="status <?=strtolower($o['payment_status'] ?? '')==='paid'?'delivered':'pending'?>"><?=e($o['payment_status'] ?? 'Pending')?></span>
                  <?php if (($o['payment_method'] ?? '') === 'Card'): ?>
                    · card ending <?=e($o['card_last4'])?> · Txn <?=e($o['transaction_id'])?>
                  <?php elseif (($o['payment_method'] ?? '') === 'Online'): ?>
                    · Payment ID <?=e($o['transaction_id'])?>
                  <?php endif; ?>
                </p>
                <?php foreach (($items[$o['id']] ?? []) as $it): ?>
                  <div style="display:flex;justify-content:space-between;padding:12px 0;border-top:1px solid #eee"><span><?=e($it['product_name'])?> × <?=intval($it['quantity'])?></span><strong>Rs. <?=number_format($it['subtotal'], 2)?></strong></div>
                <?php endforeach; ?>
                <div style="display:flex;justify-content:space-between;border-top:1px solid #ddd;padding-top:16px"><strong>Order Total</strong><strong style="color:#ff6500">Rs. <?=number_format($o['total_amount'], 2)?></strong></div>
              </div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      <?php elseif ($tab === 'details'): ?>
        <div class="form-box">
          <h2>Account Details</h2>
          <p><strong>Name:</strong> <?=e($name)?></p>
          <p><strong>Email:</strong> <?=e($email)?></p>
          <p><strong>Role:</strong> <?=e($_SESSION['user_role'] ?? 'user')?></p>
        </div>
      <?php endif; ?>
    </main>
  </div>
</div>
<?php include 'includes/footer.php'; ?>
