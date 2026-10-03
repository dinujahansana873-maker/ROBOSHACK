<?php
session_start();
require_once '../backend/config/database.php';
require_once '../backend/helpers/auth.php';
require_login();

$orderId = (int)($_GET['order_id'] ?? 0);
if (!$orderId) {
    header('Location: ../account.php?tab=orders');
    exit;
}

$uid = (int)$_SESSION['user_id'];
$st = $conn->prepare(
    'SELECT p.status payment_status
     FROM orders o
     LEFT JOIN payments p ON p.order_id=o.id
     WHERE o.id=? AND o.user_id=?'
);
$st->bind_param('ii', $orderId, $uid);
$st->execute();
$row = $st->get_result()->fetch_assoc();

if ($row && $row['payment_status'] === 'Paid') {
    $_SESSION['cart'] = [];
    unset($_SESSION['payhere_order_id']);
}

header('Location: ../order-success.php?order_id=' . $orderId);
exit;
