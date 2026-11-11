<?php
require_once __DIR__ . '/php/bootstrap.php';

no_cache_headers();
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
}
session_destroy();   // Log-out destroys the session (protection 6)
redirect(isset($_GET['timeout']) ? 'login.php?timeout=1' : 'login.php');