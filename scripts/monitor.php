<?php
/**
 * monitor.php - scans the last 24 hours of activity_log and writes flags (handout 14).
 * Run from the command line:   php scripts/monitor.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit('Page Not Found');   // never reachable from the browser
}

require_once __DIR__ . '/../php/bootstrap.php';

$pdo      = db();
$since    = date('Y-m-d H:i:s', time() - 86400);
$today    = date('Y-m-d');
$findings = [];   // keyed by "pattern|target" so one finding is listed once

/** Log data comes from attackers: strip control characters before printing to the console. */
function clean(string $s): string
{
    return preg_replace('/[\x00-\x1F\x7F]/', '?', $s);
}

function add_finding(array &$findings, string $severity, string $pattern, string $target, string $details): void
{
    $findings[$pattern . '|' . $target] = [
        'severity' => $severity,
        'pattern'  => $pattern,
        'target'   => $target,
        'details'  => $details,
    ];
}

$st = $pdo->prepare('SELECT COUNT(*) FROM activity_log WHERE created_at >= ?');
$st->execute([$since]);
$scanned = (int)$st->fetchColumn();

/* 1. IP over threshold: failures at or above the seeded IP block threshold, across any usernames. */
$st = $pdo->prepare("SELECT ip_address, COUNT(*) AS failures, COUNT(DISTINCT username_typed) AS names
                     FROM activity_log
                     WHERE event_type = 'LOGIN_FAILED' AND created_at >= ?
                     GROUP BY ip_address
                     HAVING COUNT(*) >= ?
                     ORDER BY failures DESC");
$st->execute([$since, seed()['ip_block_threshold']]);
foreach ($st->fetchAll() as $r) {
    add_finding($findings, 'HIGH', 'IP over threshold', $r['ip_address'],
        "{$r['failures']} failures, {$r['names']} usernames");
}

/* 2. Account targeted: one username with failures from 3 or more different IPs. */
$st = $pdo->prepare("SELECT LOWER(username_typed) AS who, COUNT(*) AS failures, COUNT(DISTINCT ip_address) AS ips
                     FROM activity_log
                     WHERE event_type = 'LOGIN_FAILED' AND created_at >= ?
                       AND username_typed IS NOT NULL AND username_typed <> ''
                     GROUP BY who
                     HAVING COUNT(DISTINCT ip_address) >= 3");
$st->execute([$since]);
foreach ($st->fetchAll() as $r) {
    add_finding($findings, 'MED', 'Account targeted', $r['who'], "failures from {$r['ips']} IPs");
}

/* 3. OTP guessing: 5 or more OTP_FAILED for one account within 10 minutes (sliding window). */
$st = $pdo->prepare("SELECT user_id, username_typed, created_at FROM activity_log
                     WHERE event_type = 'OTP_FAILED' AND created_at >= ?
                     ORDER BY created_at, id");
$st->execute([$since]);
$byAccount = [];
foreach ($st->fetchAll() as $r) {
    $key = $r['user_id'] ?: ($r['username_typed'] ?: 'unknown');
    $byAccount[$key]['name']    = $r['username_typed'] ?: $key;
    $byAccount[$key]['times'][] = strtotime($r['created_at']);
}
foreach ($byAccount as $acct) {
    $t = $acct['times'];
    $best = 0;
    for ($i = 0, $j = 0; $i < count($t); $i++) {
        while ($t[$i] - $t[$j] > 600) {
            $j++;
        }
        $best = max($best, $i - $j + 1);
    }
    if ($best >= 5) {
        add_finding($findings, 'MED', 'OTP guessing', $acct['name'], "$best wrong OTPs in 10 min");
    }
}

/* 4. Off-hours log-in: a LOGIN_SUCCESS between 12:00 AM and 5:00 AM Philippine time. */
$st = $pdo->prepare("SELECT username_typed, created_at FROM activity_log
                     WHERE event_type = 'LOGIN_SUCCESS' AND created_at >= ?");
$st->execute([$since]);
foreach ($st->fetchAll() as $r) {
    $when = strtotime($r['created_at']);
    if ((int)date('G', $when) < 5) {
        add_finding($findings, 'LOW', 'Off-hours log-in', (string)$r['username_typed'], 'log-in at ' . date('h:i A', $when));
    }
}

/* Write the flags. The UNIQUE key (pattern, target, flag_date) stops a second copy on the same day. */
$ins = $pdo->prepare('INSERT INTO security_flags (pattern, target, severity, details, flag_date, created_at)
                      VALUES (?, ?, ?, ?, ?, ?)
                      ON DUPLICATE KEY UPDATE id = id');
$new = 0;
$already = 0;
foreach ($findings as $f) {
    $ins->execute([$f['pattern'], substr($f['target'], 0, 255), $f['severity'], substr($f['details'], 0, 255),
                   $today, date('Y-m-d H:i:s')]);
    if ($ins->rowCount() > 0) {
        $new++;
    } else {
        $already++;
    }
}

/* Console report */
echo 'IT 107 Monitoring Report  -  ' . date('Y-m-d H:i') . " PHT\n";
echo 'Scanned: ' . number_format($scanned) . " events (last 24 hours)\n\n";
if (!$findings) {
    echo "No suspicious patterns found.\n";
}
foreach ($findings as $f) {
    echo '[' . str_pad($f['severity'], 4) . '] ' . str_pad($f['pattern'], 18) . ' '
       . str_pad(clean($f['target']), 16) . ' ' . clean($f['details']) . "\n";
}
echo "\nNew flags written: $new      Already flagged today: $already\n";