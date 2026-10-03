<?php
/**
 * Shared order creation logic.
 *
 * Re-validates stock, creates the order + order_items, decrements stock,
 * and writes a matching row into `payments`. Used by both the
 * Cash-on-Delivery flow (place_order.php) and the Card flow
 * (process_card_payment.php) so stock is only ever committed once,
 * at the moment the order is actually confirmed.
 *
 * @throws Exception on validation/stock failure (transaction is rolled back)
 */
function finalize_order(
    mysqli $conn,
    int $uid,
    string $name,
    string $phone,
    string $email,
    string $address,
    string $city,
    array $cart,
    string $paymentMethod,   // 'Cash on Delivery' | 'Card'
    string $paymentStatus,   // 'Pending' | 'Paid'
    ?string $transactionId = null,
    ?string $cardBrand = null,
    ?string $cardLast4 = null
): array {
    $conn->begin_transaction();
    try {
        $products = [];
        $total = 0;
        foreach ($cart as $id => $qty) {
            $id = (int)$id;
            $qty = (int)$qty;
            $st = $conn->prepare('SELECT id,name,price,stock FROM products WHERE id=? FOR UPDATE');
            $st->bind_param('i', $id);
            $st->execute();
            $p = $st->get_result()->fetch_assoc();
            if (!$p || $qty < 1 || $qty > $p['stock']) {
                throw new Exception('Stock changed. Please review your cart.');
            }
            $p['qty'] = $qty;
            $p['subtotal'] = $qty * $p['price'];
            $products[] = $p;
            $total += $p['subtotal'];
        }

        $st = $conn->prepare(
            "INSERT INTO orders(user_id,customer_name,phone,email,address,city,total_amount,status)
             VALUES(?,?,?,?,?,?,?,'Pending')"
        );
        $st->bind_param('isssssd', $uid, $name, $phone, $email, $address, $city, $total);
        $st->execute();
        $oid = $conn->insert_id;

        foreach ($products as $p) {
            $st = $conn->prepare(
                'INSERT INTO order_items(order_id,product_id,product_name,quantity,price,subtotal)
                 VALUES(?,?,?,?,?,?)'
            );
            $st->bind_param('iisidd', $oid, $p['id'], $p['name'], $p['qty'], $p['price'], $p['subtotal']);
            $st->execute();

            $st = $conn->prepare('UPDATE products SET stock=stock-? WHERE id=?');
            $st->bind_param('ii', $p['qty'], $p['id']);
            $st->execute();
        }

        $paidAt = $paymentStatus === 'Paid' ? date('Y-m-d H:i:s') : null;
        $st = $conn->prepare(
            'INSERT INTO payments(order_id,payment_method,transaction_id,card_brand,card_last4,amount,status,paid_at)
             VALUES(?,?,?,?,?,?,?,?)'
        );
        $st->bind_param('issssdss', $oid, $paymentMethod, $transactionId, $cardBrand, $cardLast4, $total, $paymentStatus, $paidAt);
        $st->execute();

        $conn->commit();
        return ['order_id' => $oid, 'total' => $total];
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
}

/** Luhn checksum used to sanity-check a card number, same as real gateways do client- and server-side. */
function luhn_valid(string $digitsOnly): bool {
    $sum = 0;
    $alt = false;
    for ($i = strlen($digitsOnly) - 1; $i >= 0; $i--) {
        $n = (int)$digitsOnly[$i];
        if ($alt) {
            $n *= 2;
            if ($n > 9) $n -= 9;
        }
        $sum += $n;
        $alt = !$alt;
    }
    return $sum % 10 === 0;
}

/** Very small brand sniffer based on the standard IIN/BIN ranges, for display only. */
function detect_card_brand(string $digitsOnly): string {
    if (preg_match('/^4/', $digitsOnly)) return 'Visa';
    if (preg_match('/^(5[1-5]|2[2-7])/', $digitsOnly)) return 'Mastercard';
    if (preg_match('/^3[47]/', $digitsOnly)) return 'Amex';
    if (preg_match('/^6(011|5)/', $digitsOnly)) return 'Discover';
    return 'Card';
}
