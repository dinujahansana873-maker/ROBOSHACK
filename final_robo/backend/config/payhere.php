<?php
/**
 * PayHere configuration for RoboShack.lk
 *
 * IMPORTANT:
 * - Merchant ID: 1238385
 * - Put your PayHere Merchant Secret below.
 * - For local XAMPP testing, return/cancel URLs can use localhost.
 * - PayHere notify_url MUST be publicly accessible (not localhost).
 */
define('PAYHERE_MERCHANT_ID', '1238385');

/*
 * Get this from PayHere:
 * Dashboard -> Integrations -> Add Domain/App -> Merchant Secret
 */
define('PAYHERE_MERCHANT_SECRET', 'MjAxMzQzMDI5MjM0OTc2NDM1MzYyMDYyNjc5MTI0MTUyNzEwNDEyOA==');

/*
 * Use sandbox while testing.
 * Change to false when your PayHere account/site is ready for live payments.
 */
define('PAYHERE_SANDBOX', true);

define(
    'PAYHERE_CHECKOUT_URL',
    PAYHERE_SANDBOX
        ? 'https://sandbox.payhere.lk/pay/checkout'
        : 'https://www.payhere.lk/pay/checkout'
);

/*
 * IMPORTANT:
 * PayHere cannot send notify callbacks to localhost.
 * Replace this with your public HTTPS URL, for example:
 * https://yourdomain.com/RoboShack_Advanced/backend/payhere/notify.php
 *
 * For temporary local testing you can expose XAMPP with a tunnel such as ngrok
 * and put the HTTPS tunnel URL here.
 */
function payhere_notify_url(): string {
    return payhere_base_url() . '/backend/payhere/notify.php';
}

function payhere_base_url(): string {
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $scheme = $https ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return $scheme . '://' . $host . '/RoboShack_Advanced';
}

function payhere_hash(string $orderId, float $amount, string $currency = 'LKR'): string {
    return strtoupper(md5(
        PAYHERE_MERCHANT_ID .
        $orderId .
        number_format($amount, 2, '.', '') .
        $currency .
        strtoupper(md5(PAYHERE_MERCHANT_SECRET))
    ));
}
