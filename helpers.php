<?php
/**
 * helpers.php - small functions used by every page.
 */

/** Load the private config from OUTSIDE the web root (protection 11). */
function config(): array
{
    static $c = null;
    if ($c === null) {
        // C:\xampp\htdocs\forgefitness\php  ->  C:\xampp\forge_private\config.php
        $file = dirname(__DIR__, 3) . '/forge_private/config.php';
        if (!is_file($file)) {
            error_log('config.php not found at ' . $file);
            http_response_code(500);
            exit('Service temporarily unavailable.');
        }
        $c = require $file;
    }
    return $c;
}

/** Database connection. Every query must be a prepared statement (protection 1). */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $d = config()['db'];
        $pdo = new PDO(
            "mysql:host={$d['host']};dbname={$d['name']};charset=utf8mb4",
            $d['user'],
            $d['pass'],
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]
        );
        $pdo->exec("SET time_zone = '+08:00'");
    }
    return $pdo;
}

/** Escape for HTML output (protection 2). Use on EVERYTHING you print. */
function h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function url(string $path): string
{
    return rtrim(config()['base_url'], '/') . '/' . ltrim($path, '/');
}

function redirect(string $path): void
{
    header('Location: ' . url($path), true, 303);
    exit;
}

/** Trust REMOTE_ADDR only: X-Forwarded-For can be faked by the attacker. */
function client_ip(): string
{
    return substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45);
}

function user_agent(): string
{
    return substr($_SERVER['HTTP_USER_AGENT'] ?? 'unknown', 0, 255);
}

/** Append one row to the activity log (protection 9). INSERT only, never UPDATE/DELETE. */
function log_event(string $type, ?string $usernameTyped = null, ?string $userId = null, string $details = ''): void
{
    try {
        $stmt = db()->prepare(
            'INSERT INTO activity_log (event_type, username_typed, user_id, ip_address, user_agent, details, created_at)
             VALUES (?, ?, ?, ?, ?, ?, NOW())'
        );
        $stmt->execute([
            $type,
            $usernameTyped === null ? null : substr($usernameTyped, 0, 255),
            $userId,
            client_ip(),
            user_agent(),
            substr($details, 0, 500),
        ]);
    } catch (Throwable $e) {
        error_log('log_event failed: ' . $e->getMessage());
    }
}

/* ---------------- CSRF (protection 3) ---------------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

/** Put this inside every POST form. */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

/** Call at the top of every POST handler. */
function csrf_verify(): void
{
    $sent = $_POST['csrf'] ?? '';
    if (empty($_SESSION['csrf']) || !is_string($sent) || !hash_equals($_SESSION['csrf'], $sent)) {
        log_event('CSRF_REJECTED', null, $_SESSION['user_id'] ?? null, substr($_SERVER['REQUEST_URI'] ?? '', 0, 200));
        http_response_code(403);
        exit('Invalid request. Please go back and try again.');
    }
}

/* ---------------- Encryption at rest (protection 13) ---------------- */

function enc_key(): string
{
    $key = base64_decode(config()['encryption_key'], true);
    if ($key === false || strlen($key) !== 32) {
        throw new RuntimeException('encryption_key must be base64 of 32 bytes');
    }
    return $key;
}

/** AES-256-GCM, fresh random IV every time. Output: base64(iv + tag + ciphertext). */
function encrypt_field(string $plain): string
{
    $iv  = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', enc_key(), OPENSSL_RAW_DATA, $iv, $tag);
    if ($cipher === false) {
        throw new RuntimeException('Encryption failed');
    }
    return base64_encode($iv . $tag . $cipher);
}

/** Only call this to show a value to its OWNER. */
function decrypt_field(string $stored): ?string
{
    $raw = base64_decode($stored, true);
    if ($raw === false || strlen($raw) < 28) {
        return null;
    }
    $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', enc_key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    return $plain === false ? null : $plain;
}

/* ---------------- Page guards ---------------- */

/** Stop the browser caching protected pages (Back after logout shows nothing). */
function no_cache_headers(): void
{
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
}

/** Put at the top of every logged-in page. */
function require_login(): void
{
    no_cache_headers();
    if (empty($_SESSION['user_id'])) {
        redirect('login.php');
    }
}

/** Put at the top of the dashboard page and its JSON endpoint. */
function require_admin(): void
{
    no_cache_headers();
    if (empty($_SESSION['user_id'])) {
        redirect('login.php');
    }
    if (($_SESSION['role'] ?? '') !== 'admin') {
        log_event('ADMIN_ACCESS_DENIED', $_SESSION['username'] ?? null, $_SESSION['user_id']);
        http_response_code(403);
        exit('Access denied');
    }
}