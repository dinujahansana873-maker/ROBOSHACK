<?php
session_start();
require_once '../backend/config/database.php';
require_once '../backend/helpers/auth.php';
require_login();

$orderId = (int)($_GET['order_id'] ?? 0);
if ($orderId) {
    header('Location: ../order-success.php?order_id=' . $orderId . '&cancelled=1');
} else {
    header('Location: ../checkout.php');
}
exit;
