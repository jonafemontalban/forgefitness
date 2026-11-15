<?php
/**
 * bootstrap.php - require this FIRST in every page:
 *     require_once __DIR__ . '/php/bootstrap.php';
 */
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/seed.php';

date_default_timezone_set('Asia/Manila');

/* ---- Protection 10: users never see PHP or SQL errors ---- */
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', config()['log_file']);
error_reporting(E_ALL);

set_exception_handler(function (Throwable $e): void {
    error_log('Uncaught: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
    }
    echo 'Something went wrong. Please try again later.';
});

/* ---- Protection 12: security headers on every page ---- */
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

/* ---- Protection 6: session hardening ---- */
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => !empty($_SERVER['HTTPS']),
    'httponly' => true,
    'samesite' => 'Lax',
]);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* Idle timeout (seeded). Polling pages define('NO_ACTIVITY_TOUCH', true) first. */
if (!empty($_SESSION['user_id'])) {
        // quiet time + countdown + 5 seconds of slack for the browser's last ping
    $limit = seed()['idle_seconds'] + seed()['idle_grace_seconds'] + 5;
    $last  = $_SESSION['last_activity'] ?? time();
    if (time() - $last > $limit) {
        $_SESSION = [];
        session_destroy();
        session_start();
        session_regenerate_id(true);
        redirect('login.php?timeout=1');
    }
    if (!defined('NO_ACTIVITY_TOUCH')) {
        $_SESSION['last_activity'] = time();
    }
}