<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
function is_logged_in(): bool { return !empty($_SESSION['user_id']); }
function require_login(): void { if (!is_logged_in()) { header('Location: login.php'); exit; } }
function is_admin(): bool { return ($_SESSION['user_role'] ?? '') === 'admin'; }
function require_admin(): void { if (!is_logged_in() || !is_admin()) { header('Location: ../login.php'); exit; } }
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function csrf_token(): string { if (empty($_SESSION['csrf'])) $_SESSION['csrf']=bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function verify_csrf(): void { if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) { http_response_code(419); exit('Invalid request token. Please go back and try again.'); } }
function flash($key, $message): void { $_SESSION['flash'][$key]=$message; }
function get_flash($key): string { $m=$_SESSION['flash'][$key]??''; unset($_SESSION['flash'][$key]); return $m; }
