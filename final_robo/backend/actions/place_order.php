<?php
session_start();
require_once '../config/database.php';
require_once '../config/payhere.php';
require_once '../helpers/auth.php';
require_once '../helpers/orders.php';
require_login();
verify_csrf();

$cart = $_SESSION['cart'] ?? [];
if (!$cart) { header('Location: ../../cart.php'); exit; }

$name = trim($_POST['customer_name'] ?? '');
$phone = trim($_POST['phone'] ?? '');
$email = trim($_POST['email'] ?? '');
$address = trim($_POST['address'] ?? '');
$city = trim($_POST['city'] ?? '');
$paymentMethod = ($_POST['payment_method'] ?? 'cod') === 'payhere' ? 'payhere' : 'cod';

if (!$name || !$phone || !filter_var($email, FILTER_VALIDATE_EMAIL) || !$address || !$city) {
    flash('error', 'Please complete all checkout fields.');
    header('Location: ../../checkout.php');
    exit;
}

$uid = (int)$_SESSION['user_id'];

/*
 * PayHere:
 * Create a Pending order first because PayHere requires a merchant-generated
 * order_id. Stock is reserved immediately; the verified notify callback
 * later changes the payment to Paid or restores stock on failure/cancel.
 */
if ($paymentMethod === 'payhere') {
    try {
        $result = create_pending_payhere_order(
            $conn, $uid, $name, $phone, $email, $address, $city, $cart
        );

        $_SESSION['payhere_order_id'] = $result['order_id'];

        // Keep the cart until PayHere confirms payment.
        // If the payment succeeds, notify.php/return.php clears it.
        header('Location: ../../payhere/checkout.php?order_id=' . $result['order_id']);
        exit;
    } catch (Throwable $e) {
        flash('error', $e->getMessage());
        header('Location: ../../checkout.php');
        exit;
    }
}

/* Cash on Delivery */
try {
    $result = finalize_order(
        $conn, $uid, $name, $phone, $email, $address, $city,
        $cart, 'Cash on Delivery', 'Pending'
    );
    $_SESSION['cart'] = [];
    unset($_SESSION['pending_checkout']);
    header('Location: ../../order-success.php?order_id=' . $result['order_id']);
    exit;
} catch (Throwable $e) {
    flash('error', $e->getMessage());
    header('Location: ../../checkout.php');
    exit;
}


/**
 * Creates a real merchant order before redirecting to PayHere.
 *
 * Stock is reserved in the same DB transaction so the amount sent to
 * PayHere cannot be based on stale cart prices/stock.
 */
function create_pending_payhere_order(
    mysqli $conn,
    int $uid,
    string $name,
    string $phone,
    string $email,
    string $address,
    string $city,
    array $cart
): array {
    $conn->begin_transaction();

    try {
        $products = [];
        $total = 0.0;

        foreach ($cart as $id => $qty) {
            $id = (int)$id;
            $qty = (int)$qty;

            $st = $conn->prepare(
                'SELECT id,name,price,stock FROM products WHERE id=? FOR UPDATE'
            );
            $st->bind_param('i', $id);
            $st->execute();
            $p = $st->get_result()->fetch_assoc();

            if (!$p || $qty < 1 || $qty > (int)$p['stock']) {
                throw new Exception('Stock changed. Please review your cart.');
            }

            $p['qty'] = $qty;
            $p['subtotal'] = $qty * (float)$p['price'];
            $products[] = $p;
            $total += $p['subtotal'];
        }

        $st = $conn->prepare(
            "INSERT INTO orders
             (user_id,customer_name,phone,email,address,city,total_amount,status)
             VALUES(?,?,?,?,?,?,?,'Pending')"
        );
        $st->bind_param(
            'isssssd',
            $uid, $name, $phone, $email, $address, $city, $total
        );
        $st->execute();
        $orderId = (int)$conn->insert_id;

        foreach ($products as $p) {
            $st = $conn->prepare(
                'INSERT INTO order_items
                 (order_id,product_id,product_name,quantity,price,subtotal)
                 VALUES(?,?,?,?,?,?)'
            );
            $st->bind_param(
                'iisidd',
                $orderId, $p['id'], $p['name'], $p['qty'], $p['price'], $p['subtotal']
            );
            $st->execute();

            // Reserve stock while the customer is on the PayHere page.
            $st = $conn->prepare('UPDATE products SET stock=stock-? WHERE id=?');
            $st->bind_param('ii', $p['qty'], $p['id']);
            $st->execute();
        }

        $paymentMethod = 'Online';
        $paymentStatus = 'Pending';
        $transactionId = null;
        $cardBrand = 'PayHere';
        $cardLast4 = null;

        $st = $conn->prepare(
            'INSERT INTO payments
             (order_id,payment_method,transaction_id,card_brand,card_last4,amount,status,paid_at)
             VALUES(?,?,?,?,?,?,?,NULL)'
        );
        $st->bind_param(
            'issssds',
            $orderId, $paymentMethod, $transactionId, $cardBrand,
            $cardLast4, $total, $paymentStatus
        );
        $st->execute();

        $conn->commit();

        return ['order_id' => $orderId, 'total' => $total];
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
}
