<?php
/**
 * auth.php - progressive lockout, IP blocking and alert emails
 * (handout sections 8 and 9, protections 4 and 5).
 */
require_once __DIR__ . '/mailer.php';

const IP_WINDOW_SECONDS = 600;   // count failures in the last 10 minutes
const IP_BLOCK_SECONDS  = 600;   // block the IP for 10 minutes

/** The lockout is keyed by the username TYPED, so it exists even for usernames that do not exist. */
function lock_key(string $username): string
{
    return substr(strtolower(trim($username)), 0, 100);
}

/** Seconds of lockout for this failure count (3, 6, then 9 and every 3 after). */
function lock_seconds_for(int $failed): int
{
    $s = seed();
    if ($failed === 3) {
        return $s['lock_tier1'];
    }
    if ($failed === 6) {
        return $s['lock_tier2'];
    }
    if ($failed >= 9 && $failed % 3 === 0) {
        return $s['lock_tier3'];
    }
    return 0;
}

function lock_tier_for(int $failed): int
{
    if ($failed === 3) {
        return 1;
    }
    if ($failed === 6) {
        return 2;
    }
    return ($failed >= 9 && $failed % 3 === 0) ? 3 : 0;
}

/** ['failed' => consecutive failures, 'remaining' => seconds still locked]. */
function lock_state(string $username): array
{
    $st = db()->prepare('SELECT failed_attempts, locked_until FROM login_lockouts WHERE username_key = ?');
    $st->execute([lock_key($username)]);
    $r = $st->fetch();
    $until = ($r && $r['locked_until']) ? strtotime($r['locked_until']) : 0;
    return [
        'failed'    => $r ? (int)$r['failed_attempts'] : 0,
        'remaining' => max(0, $until - time()),
    ];
}

/** Adds one failure, atomically, and sets the lock if a tier was reached. */
function lock_record_failure(string $username): array
{
    $pdo = db();
    $key = lock_key($username);

    $pdo->beginTransaction();
    $pdo->prepare('INSERT INTO login_lockouts (username_key, failed_attempts, locked_until, updated_at)
                   VALUES (?, 1, NULL, ?)
                   ON DUPLICATE KEY UPDATE failed_attempts = failed_attempts + 1, updated_at = VALUES(updated_at)')
        ->execute([$key, date('Y-m-d H:i:s')]);

    $st = $pdo->prepare('SELECT failed_attempts FROM login_lockouts WHERE username_key = ? FOR UPDATE');
    $st->execute([$key]);
    $failed  = (int)$st->fetchColumn();
    $seconds = lock_seconds_for($failed);

    if ($seconds > 0) {
        $pdo->prepare('UPDATE login_lockouts SET locked_until = ? WHERE username_key = ?')
            ->execute([date('Y-m-d H:i:s', time() + $seconds), $key]);
    }
    $pdo->commit();

    return ['failed' => $failed, 'seconds' => $seconds, 'tier' => lock_tier_for($failed)];
}

/** A successful log-in resets the failure counter. */
function lock_reset(string $username): void
{
    db()->prepare('DELETE FROM login_lockouts WHERE username_key = ?')->execute([lock_key($username)]);
}

/* ---------------- IP blocking (protection 5) ---------------- */

function ip_block_remaining(): int
{
    $st = db()->prepare('SELECT MAX(blocked_until) FROM ip_blocks WHERE ip_address = ? AND blocked_until > ?');
    $st->execute([client_ip(), date('Y-m-d H:i:s')]);
    $until = $st->fetchColumn();
    return $until ? max(0, strtotime($until) - time()) : 0;
}

/**
 * Call right after a LOGIN_FAILED row was logged. If this IP passed the seeded
 * threshold in the last 10 minutes (across ANY usernames), block it for 10 minutes.
 */
function ip_register_failure(): void
{
    $ip  = client_ip();
    $pdo = db();

    $st = $pdo->prepare('SELECT MAX(created_at) FROM ip_blocks WHERE ip_address = ?');
    $st->execute([$ip]);
    $lastBlock = $st->fetchColumn();

    $since = time() - IP_WINDOW_SECONDS;
    if ($lastBlock) {
        $since = max($since, strtotime($lastBlock));   // failures before the last block do not count again
    }

    $st = $pdo->prepare("SELECT COUNT(*) FROM activity_log WHERE event_type = 'LOGIN_FAILED' AND ip_address = ? AND created_at >= ?");
    $st->execute([$ip, date('Y-m-d H:i:s', $since)]);
    $count = (int)$st->fetchColumn();

    if ($count >= seed()['ip_block_threshold'] && ip_block_remaining() === 0) {
        $pdo->prepare('INSERT INTO ip_blocks (ip_address, blocked_until, created_at) VALUES (?, ?, ?)')
            ->execute([$ip, date('Y-m-d H:i:s', time() + IP_BLOCK_SECONDS), date('Y-m-d H:i:s')]);
        log_event('IP_BLOCKED', null, null, "$count failures in 10 minutes");
    }
}

/* ---------------- Alert email to the real owner (section 9) ---------------- */

function send_lockout_alert(array $user, int $failed, int $tier): void
{
    $app  = config()['app_name'];
    $when = date('F j, Y, h:i A') . ' (Philippine time)';
    $link = rtrim(config()['site_url'] ?? 'http://localhost', '/') . url('forgot_password.php');
    $ip   = client_ip();
    $ua   = user_agent();

    $html = '<div style="font-family:Arial,sans-serif;max-width:480px">'
          . '<h2>' . h($app) . '</h2>'
          . '<p><strong>Failed sign-in attempts on your account</strong></p>'
          . '<p>Failed attempts: ' . (int)$failed . '<br>'
          . 'Time: ' . h($when) . '<br>'
          . 'IP address: ' . h($ip) . '<br>'
          . 'Browser / device: ' . h($ua) . '</p>'
          . '<p>If this was not you, reset your password now: <a href="' . h($link) . '">Forgot Password</a></p>'
          . '</div>';
    $text = "$app - Failed sign-in attempts on your account\n\n"
          . "Failed attempts: $failed\nTime: $when\nIP address: $ip\nBrowser / device: $ua\n\n"
          . "If this was not you, reset your password now: $link";

    if (send_mail($user['email'], $app . ' - Failed sign-in attempts on your account', $html, $text)) {
        log_event('ALERT_EMAIL_SENT', $user['username'], $user['id_number'], "lockout tier $tier");
    }
}

/** "Your password was changed" email (handout 9.1). Never contains any password. */
function send_password_changed_email(array $user): void
{
    $app  = config()['app_name'];
    $when = date('F j, Y, h:i A') . ' (Philippine time)';
    $link = rtrim(config()['site_url'] ?? 'http://localhost', '/') . url('forgot_password.php');
    $ip   = client_ip();
    $ua   = user_agent();

    $html = '<div style="font-family:Arial,sans-serif;max-width:480px">'
          . '<h2>' . h($app) . '</h2>'
          . '<p><strong>Your password was changed</strong></p>'
          . '<p>Time: ' . h($when) . '<br>IP address: ' . h($ip) . '<br>Browser / device: ' . h($ua) . '</p>'
          . '<p>If this was not you, reset your password now: <a href="' . h($link) . '">Forgot Password</a></p>'
          . '</div>';
    $text = "$app - Your password was changed\n\nTime: $when\nIP address: $ip\nBrowser / device: $ua\n\n"
          . "If this was not you, reset your password now: $link";

    if (send_mail($user['email'], $app . ' - Your password was changed', $html, $text)) {
        log_event('ALERT_EMAIL_SENT', $user['username'], $user['id_number'], 'password changed');
    }
}