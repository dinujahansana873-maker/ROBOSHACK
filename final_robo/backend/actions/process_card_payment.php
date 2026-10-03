<?php
session_start();
require_once '../config/database.php';
require_once '../helpers/auth.php';
require_once '../helpers/orders.php';
require_login();
verify_csrf();

$pending = $_SESSION['pending_checkout'] ?? null;
if (!$pending) { header('Location: ../../cart.php'); exit; }

$cardName = trim($_POST['card_name'] ?? '');
$cardNumberRaw = $_POST['card_number'] ?? '';
$cardExpiry = trim($_POST['card_expiry'] ?? '');
$cardCvv = trim($_POST['card_cvv'] ?? '');

$digits = preg_replace('/\D/', '', $cardNumberRaw);

// --- Field-level validation (same checks a real gateway's client SDK does) ---
$error = null;
if ($cardName === '') {
    $error = 'Please enter the cardholder name.';
} elseif (strlen($digits) < 13 || strlen($digits) > 19) {
    $error = 'Please enter a valid card number.';
} elseif (!luhn_valid($digits)) {
    $error = 'That card number looks invalid. Please check and try again.';
} elseif (!preg_match('/^(0[1-9]|1[0-2])\/?([0-9]{2})$/', $cardExpiry, $m)) {
    $error = 'Please enter the expiry as MM/YY.';
} elseif (!preg_match('/^\d{3,4}$/', $cardCvv)) {
    $error = 'Please enter a valid CVV.';
}

if (!$error && isset($m)) {
    $expMonth = (int)$m[1];
    $expYear = 2000 + (int)$m[2];
    $lastDayOfExpiryMonth = (int)date('t', mktime(0, 0, 0, $expMonth, 1, $expYear));
    $expiresAt = mktime(23, 59, 59, $expMonth, $lastDayOfExpiryMonth, $expYear);
    if ($expiresAt < time()) {
        $error = 'This card has expired.';
    }
}

if ($error) {
    flash('error', $error);
    header('Location: ../../card-payment.php');
    exit;
}

// --- Simulated gateway decision (sandbox mode — no real network call). ---
// Mirrors the well-known Stripe test-card convention so it's easy to demo:
// 4242 4242 4242 4242 -> approved, 4000 0000 0000 0002 -> declined.
$declined = ($digits === '4000000000000002');

if ($declined) {
    flash('error', 'Your card was declined by the bank. Please try a different card.');
    header('Location: ../../card-payment.php');
    exit;
}

$brand = detect_card_brand($digits);
$last4 = substr($digits, -4);
$transactionId = 'TXN' . strtoupper(bin2hex(random_bytes(6)));

try {
    $uid = (int)$_SESSION['user_id'];
    $result = finalize_order(
        $conn, $uid,
        $pending['customer_name'], $pending['phone'], $pending['email'], $pending['address'], $pending['city'],
        $pending['cart'],
        'Card', 'Paid', $transactionId, $brand, $last4
    );
    $_SESSION['cart'] = [];
    unset($_SESSION['pending_checkout']);
    header('Location: ../../order-success.php?order_id=' . $result['order_id']);
    exit;
} catch (Throwable $e) {
    flash('error', $e->getMessage() . ' Your card was not charged.');
    header('Location: ../../checkout.php');
    exit;
}
