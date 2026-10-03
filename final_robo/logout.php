<?php
// Central logout endpoint: works from every page in the project.
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

session_destroy();

// Start a fresh session only to carry the logout message.
session_start();
$_SESSION['flash']['success'] = 'You have been logged out successfully.';

header('Location: index.php');
exit;
