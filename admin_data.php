<?php
// Polling must not keep the session alive forever, so the idle timer is NOT refreshed here.
define('NO_ACTIVITY_TOUCH', true);

require_once __DIR__ . '/php/bootstrap.php';
require_once __DIR__ . '/php/dashboard_data.php';

header('Cache-Control: no-store');

// Not an admin (or not logged in): return nothing at all.
if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    if (!empty($_SESSION['user_id'])) {
        log_event('ADMIN_ACCESS_DENIED', $_SESSION['username'] ?? null, $_SESSION['user_id'], 'data endpoint');
    }
    http_response_code(403);
    exit;
}

header('Content-Type: application/json; charset=utf-8');
echo json_encode(dash_all($_GET), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);