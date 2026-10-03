<?php
/**
 * PayHere server-to-server payment notification.
 *
 * IMPORTANT: This URL must be publicly reachable by PayHere.
 * Do not echo HTML here. PayHere calls this endpoint in the background.
 */
require_once '../config/database.php';
require_once '../config/payhere.php';

$merchantId = (string)($_POST['merchant_id'] ?? '');
$orderId = (string)($_POST['order_id'] ?? '');
$paymentId = (string)($_POST['payment_id'] ?? '');
$payhereAmount = (string)($_POST['payhere_amount'] ?? '');
$payhereCurrency = (string)($_POST['payhere_currency'] ?? '');
$statusCode = (string)($_POST['status_code'] ?? '');
$md5sig = strtoupper((string)($_POST['md5sig'] ?? ''));
$method = (string)($_POST['method'] ?? '');
$statusMessage = (string)($_POST['status_message'] ?? '');

if (
    $merchantId !== PAYHERE_MERCHANT_ID ||
    !$orderId ||
    !$paymentId ||
    !$payhereAmount ||
    !$payhereCurrency ||
    $md5sig === ''
) {
    http_response_code(400);
    exit;
}

$localMd5sig = strtoupper(md5(
    $merchantId .
    $orderId .
    $payhereAmount .
    $payhereCurrency .
    $statusCode .
    strtoupper(md5(PAYHERE_MERCHANT_SECRET))
));

if (!hash_equals($localMd5sig, $md5sig)) {
    http_response_code(403);
    exit;
}

$orderIdInt = (int)$orderId;

$conn->begin_transaction();

try {
    $st = $conn->prepare(
        'SELECT o.id,o.total_amount,o.status,p.status payment_status
         FROM orders o
         INNER JOIN payments p ON p.order_id=o.id
         WHERE o.id=? FOR UPDATE'
    );
    $st->bind_param('i', $orderIdInt);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();

    if (!$row) {
        throw new Exception('Order not found.');
    }

    // Ignore duplicate callbacks after the order has already been finalized.
    if ($row['payment_status'] === 'Paid' || $row['payment_status'] === 'Failed') {
        $conn->commit();
        http_response_code(200);
        exit;
    }

    // Verify the amount/currency against the order stored in our database.
    $dbAmount = number_format((float)$row['total_amount'], 2, '.', '');
    $gatewayAmount = number_format((float)$payhereAmount, 2, '.', '');

    if ($payhereCurrency !== 'LKR' || $dbAmount !== $gatewayAmount) {
        throw new Exception('Amount or currency mismatch.');
    }

    if ($statusCode === '2') {
        // Payment successful.
        $paymentStatus = 'Paid';
        $transactionId = $paymentId;

        $st = $conn->prepare(
            "UPDATE payments
             SET status='Paid', transaction_id=?, card_brand=?, paid_at=NOW()
             WHERE order_id=? AND status='Pending'"
        );
        $brand = $method ?: 'PayHere';
        $st->bind_param('ssi', $transactionId, $brand, $orderIdInt);
        $st->execute();

        $st = $conn->prepare(
            "UPDATE orders SET status='Processing' WHERE id=? AND status='Pending'"
        );
        $st->bind_param('i', $orderIdInt);
        $st->execute();

        $conn->commit();
        http_response_code(200);
        exit;
    }

    /*
     * -1 cancelled, -2 failed, -3 charged back.
     * The order reserved stock when it was created, so return that stock now.
     * This happens only once because the payment row changes from Pending.
     */
    if (in_array($statusCode, ['-1','-2','-3'], true)) {
        $st = $conn->prepare(
            "UPDATE payments
             SET status='Failed', transaction_id=?
             WHERE order_id=? AND status='Pending'"
        );
        $st->bind_param('si', $paymentId, $orderIdInt);
        $st->execute();

        if ($st->affected_rows === 1) {
            $itemsSt = $conn->prepare(
                'SELECT product_id, quantity
                 FROM order_items
                 WHERE order_id=? AND product_id IS NOT NULL'
            );
            $itemsSt->bind_param('i', $orderIdInt);
            $itemsSt->execute();
            $items = $itemsSt->get_result();

            while ($item = $items->fetch_assoc()) {
                $up = $conn->prepare('UPDATE products SET stock=stock+? WHERE id=?');
                $up->bind_param('ii', $item['quantity'], $item['product_id']);
                $up->execute();
            }

            $st2 = $conn->prepare(
                "UPDATE orders SET status='Cancelled' WHERE id=? AND status='Pending'"
            );
            $st2->bind_param('i', $orderIdInt);
            $st2->execute();
        }

        $conn->commit();
        http_response_code(200);
        exit;
    }

    // 0 = pending. Leave the order/payment pending.
    $conn->commit();
    http_response_code(200);
} catch (Throwable $e) {
    $conn->rollback();
    http_response_code(500);
}
