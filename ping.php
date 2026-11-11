<?php
require_once __DIR__ . '/php/bootstrap.php';   // refreshes the idle timer, or expires the session

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false]);
    exit;
}
echo json_encode(['ok' => true]);