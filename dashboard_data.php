<?php
/**
 * dashboard_data.php - READ-ONLY queries for the monitoring dashboard (handout 13).
 * Only SELECT is used here. Nothing in this project ever runs UPDATE or DELETE
 * on activity_log: rows are only ever added.
 */

/** The only event types the filter accepts. Anything else is ignored. */
function dash_event_types(): array
{
    return [
        'REGISTERED', 'ACCOUNT_VERIFIED', 'LOGIN_SUCCESS', 'LOGIN_FAILED', 'OTP_SENT', 'OTP_FAILED',
        'OTP_SEND_FAILED', 'LOCKOUT_TIER_1', 'LOCKOUT_TIER_2', 'LOCKOUT_TIER_3', 'IP_BLOCKED',
        'ALERT_EMAIL_SENT', 'RESET_REQUESTED', 'PASSWORD_CHANGED', 'CAPTCHA_FAILED', 'CSRF_REJECTED',
        'HONEYPOT_TRIGGERED', 'ADMIN_VIEWED_DASHBOARD', 'ADMIN_ACCESS_DENIED',
    ];
}

function dash_valid_date(string $d): bool
{
    $dt = DateTime::createFromFormat('!Y-m-d', $d);
    return $dt !== false && $dt->format('Y-m-d') === $d;
}

/** Element 1: today's summary cards. */
function dash_summary(): array
{
    $pdo   = db();
    $start = date('Y-m-d 00:00:00');
    $now   = date('Y-m-d H:i:s');

    $st = $pdo->prepare('SELECT event_type, COUNT(*) FROM activity_log WHERE created_at >= ? GROUP BY event_type');
    $st->execute([$start]);
    $c = $st->fetchAll(PDO::FETCH_KEY_PAIR);

    $locked = $pdo->prepare('SELECT COUNT(*) FROM login_lockouts WHERE locked_until > ?');
    $locked->execute([$now]);
    $blocked = $pdo->prepare('SELECT COUNT(DISTINCT ip_address) FROM ip_blocks WHERE blocked_until > ?');
    $blocked->execute([$now]);

    return [
        'logins_ok'     => (int)($c['LOGIN_SUCCESS'] ?? 0),
        'logins_failed' => (int)($c['LOGIN_FAILED'] ?? 0),
        'locked_now'    => (int)$locked->fetchColumn(),
        'ips_blocked'   => (int)$blocked->fetchColumn(),
        'otp_sent'      => (int)($c['OTP_SENT'] ?? 0),
        'otp_failed'    => (int)($c['OTP_FAILED'] ?? 0),
        'alerts_sent'   => (int)($c['ALERT_EMAIL_SENT'] ?? 0),
    ];
}

/** Element 2: failed log-ins per hour, last 24 hours (empty hours are filled with 0). */
function dash_hourly(): array
{
    $first = strtotime(date('Y-m-d H:00:00')) - 23 * 3600;
    $st = db()->prepare("SELECT DATE_FORMAT(created_at, '%Y-%m-%d %H:00:00') AS hr, COUNT(*)
                         FROM activity_log
                         WHERE event_type = 'LOGIN_FAILED' AND created_at >= ?
                         GROUP BY hr");
    $st->execute([date('Y-m-d H:i:s', $first)]);
    $counts = $st->fetchAll(PDO::FETCH_KEY_PAIR);

    $out = [];
    for ($i = 0; $i < 24; $i++) {
        $t     = $first + $i * 3600;
        $out[] = ['label' => date('gA', $t), 'count' => (int)($counts[date('Y-m-d H:00:00', $t)] ?? 0)];
    }
    return $out;
}

/** Element 3: the five IPs with the most failures in 24 hours, and whether each is blocked now. */
function dash_top_ips(): array
{
    $pdo = db();
    $st  = $pdo->prepare("SELECT ip_address, COUNT(*) AS failures FROM activity_log
                          WHERE event_type = 'LOGIN_FAILED' AND created_at >= ?
                          GROUP BY ip_address ORDER BY failures DESC LIMIT 5");
    $st->execute([date('Y-m-d H:i:s', time() - 86400)]);

    $chk = $pdo->prepare('SELECT 1 FROM ip_blocks WHERE ip_address = ? AND blocked_until > ? LIMIT 1');
    $out = [];
    foreach ($st->fetchAll() as $r) {
        $chk->execute([$r['ip_address'], date('Y-m-d H:i:s')]);
        $out[] = [
            'ip'       => $r['ip_address'],
            'failures' => (int)$r['failures'],
            'blocked'  => (bool)$chk->fetchColumn(),
        ];
    }
    return $out;
}

/** Element 4: findings written by scripts/monitor.php. */
function dash_flags(): array
{
    return db()->query(
        "SELECT pattern, target, severity, details, flag_date FROM security_flags
         ORDER BY flag_date DESC, FIELD(severity, 'HIGH', 'MED', 'LOW'), id DESC LIMIT 20"
    )->fetchAll();
}

/** Element 5: the latest 50 events, with filters. Every filter value goes in as a parameter. */
function dash_events(array $f): array
{
    $where = [];
    $args  = [];

    $from = substr((string)($f['from'] ?? ''), 0, 10);
    $to   = substr((string)($f['to'] ?? ''), 0, 10);
    if (dash_valid_date($from)) {
        $where[] = 'created_at >= ?';
        $args[]  = $from . ' 00:00:00';
    }
    if (dash_valid_date($to)) {
        $where[] = 'created_at < ?';
        $args[]  = date('Y-m-d', strtotime($to . ' +1 day')) . ' 00:00:00';
    }

    $type = (string)($f['type'] ?? '');
    if (in_array($type, dash_event_types(), true)) {
        $where[] = 'event_type = ?';
        $args[]  = $type;
    }

    $user = substr(trim((string)($f['user'] ?? '')), 0, 100);
    if ($user !== '') {
        $where[] = 'username_typed LIKE ?';
        $args[]  = '%' . addcslashes($user, '\\%_') . '%';
    }

    $ip = substr(trim((string)($f['ip'] ?? '')), 0, 45);
    if ($ip !== '') {
        $where[] = 'ip_address LIKE ?';
        $args[]  = addcslashes($ip, '\\%_') . '%';
    }

    $sql = 'SELECT id, event_type, username_typed, user_id, ip_address, details, created_at FROM activity_log'
         . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
         . ' ORDER BY id DESC LIMIT 50';
    $st = db()->prepare($sql);
    $st->execute($args);
    return $st->fetchAll();
}

function dash_all(array $filters): array
{
    return [
        'generated_at' => date('h:i:s A'),
        'summary'      => dash_summary(),
        'hourly'       => dash_hourly(),
        'top_ips'      => dash_top_ips(),
        'flags'        => dash_flags(),
        'events'       => dash_events($filters),
    ];
}