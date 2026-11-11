<?php
require_once __DIR__ . '/php/bootstrap.php';
require_once __DIR__ . '/php/validation.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// Throttle: at most 20 checks per minute per session, so this cannot be used
// to scan the whole user list quickly.
$now    = time();
$recent = array_filter($_SESSION['uname_checks'] ?? [], fn($t) => $t > $now - 60);
if (count($recent) >= 20) {
    http_response_code(429);
    echo json_encode(['error' => 'slow_down']);
    exit;
}
$recent[] = $now;
$_SESSION['uname_checks'] = array_values($recent);

$u = trim((string)($_GET['u'] ?? ''));
if (v_username($u) !== null) {
    echo json_encode(['available' => null]);   // wrong format: nothing to look up
    exit;
}

$st = db()->prepare('SELECT 1 FROM users WHERE username = ? LIMIT 1');
$st->execute([$u]);
echo json_encode(['available' => !$st->fetchColumn()]);