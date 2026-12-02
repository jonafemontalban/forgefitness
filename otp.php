<?php
/**
 * otp.php - create, email and verify one-time passwords (handout section 6).
 * OTPs are stored HASHED. Purpose is one of: register, login, reset.
 */
require_once __DIR__ . '/mailer.php';

const OTP_COOLDOWN_SECONDS = 60;    // wait between two sends
const OTP_MAX_WRONG        = 3;     // 3 wrong entries cancel the OTP
const OTP_RESEND_LIMIT     = 3;     // resends allowed ...
const OTP_RESEND_WINDOW    = 900;   // ... per 15 minutes

function otp_subject(string $purpose): string
{
    return match ($purpose) {
        'login' => 'Your log-in code',
        'reset' => 'Password reset code',
        default => 'Verify your account',
    };
}

/** j***@gmail.com - shows the person where the code went without exposing the address. */
function mask_email(string $email): string
{
    [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');
    return substr($name, 0, 1) . str_repeat('*', max(2, strlen($name) - 1)) . '@' . $domain;
}

/** Cooldown and resend counters, taken from the otps table (the server decides, not the browser). */
function otp_state(string $userId, string $purpose): array
{
    $st = db()->prepare('SELECT created_at FROM otps WHERE user_id = ? AND purpose = ? AND created_at >= ? ORDER BY id DESC');
    $st->execute([$userId, $purpose, date('Y-m-d H:i:s', time() - OTP_RESEND_WINDOW)]);
    $rows  = $st->fetchAll(PDO::FETCH_COLUMN);
    $count = count($rows);

    $cooldown = 0;
    if ($count > 0) {
        $cooldown = max(0, OTP_COOLDOWN_SECONDS - (time() - strtotime($rows[0])));
    }
    $resendsLeft = max(0, OTP_RESEND_LIMIT - max(0, $count - 1));   // the first send is not a resend

    return [
        'cooldown'     => $cooldown,
        'resends_left' => $resendsLeft,
        'can_send'     => $count === 0 || ($cooldown === 0 && $resendsLeft > 0),
    ];
}

function otp_send_email(string $to, string $purpose, string $code, int $expiresAt): bool
{
    $app     = config()['app_name'];
    $title   = otp_subject($purpose);
    $when    = date('h:i A', $expiresAt) . ' (Philippine time)';
    $minutes = (int)seed()['otp_minutes'];

    $html = '<div style="font-family:Arial,sans-serif;max-width:480px">'
          . '<h2>' . h($app) . '</h2>'
          . '<p><strong>' . h($title) . '</strong></p>'
          . '<p style="font-size:32px;letter-spacing:6px;font-weight:bold">' . h($code) . '</p>'
          . '<p>This code expires in ' . $minutes . ' minutes, at ' . h($when) . '.</p>'
          . '<p>If you did not request this code, ignore this email and consider changing your password.</p>'
          . '</div>';
    $text = "$app - $title\n\nYour code: $code\nIt expires in $minutes minutes, at $when.\n\n"
          . 'If you did not request this code, ignore this email and consider changing your password.';

    return send_mail($to, $app . ' - ' . $title, $html, $text);
}

/**
 * Creates a new OTP, cancels the previous one, and emails it.
 * Returns ['ok' => bool, 'error' => string].
 */
function otp_issue(string $userId, string $purpose, string $email, ?string $username = null): array
{
    $state = otp_state($userId, $purpose);
    if (!$state['can_send']) {
        $error = $state['cooldown'] > 0
            ? "Please wait {$state['cooldown']} seconds before requesting a new code."
            : 'Too many codes were requested. Please try again in a few minutes.';
        return ['ok' => false, 'error' => $error];
    }

    $pdo       = db();
    $code      = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);   // never rand()
    $expiresAt = time() + seed()['otp_minutes'] * 60;

    $pdo->beginTransaction();
    $pdo->prepare("UPDATE otps SET status = 'cancelled' WHERE user_id = ? AND purpose = ? AND status = 'active'")
        ->execute([$userId, $purpose]);                                            // single use
    $pdo->prepare('INSERT INTO otps (user_id, purpose, otp_hash, expires_at, attempts, status, created_at)
                   VALUES (?, ?, ?, ?, 0, \'active\', ?)')
        ->execute([$userId, $purpose, password_hash($code, PASSWORD_DEFAULT),
                   date('Y-m-d H:i:s', $expiresAt), date('Y-m-d H:i:s')]);
    $otpId = (int)$pdo->lastInsertId();
    $pdo->commit();

    if (!otp_send_email($email, $purpose, $code, $expiresAt)) {
        $pdo->prepare("UPDATE otps SET status = 'cancelled' WHERE id = ?")->execute([$otpId]);
        log_event('OTP_SEND_FAILED', $username, $userId, $purpose);
        return ['ok' => false, 'error' => 'We could not send the email right now. Please try again.'];
    }

    log_event('OTP_SENT', $username, $userId, $purpose);
    return ['ok' => true, 'error' => ''];
}

/**
 * Checks a typed code. Returns ['ok' => bool, 'message' => string].
 * The row is locked (FOR UPDATE) so two requests at the same time cannot both
 * use the same code or dodge the wrong-attempt counter.
 */
function otp_verify(string $userId, string $purpose, string $input, ?string $username = null): array
{
    $input = trim($input);
    if (!preg_match('/^\d{6}$/', $input)) {
        return ['ok' => false, 'message' => 'Enter the 6-digit code.'];
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT * FROM otps WHERE user_id = ? AND purpose = ? AND status = 'active'
                             ORDER BY id DESC LIMIT 1 FOR UPDATE");
        $st->execute([$userId, $purpose]);
        $row = $st->fetch();

        if (!$row) {
            $pdo->commit();
            $result = ['ok' => false, 'message' => 'This code is no longer valid. Please request a new one.', 'log' => 'no active code'];
        } elseif (strtotime($row['expires_at']) < time()) {
            $pdo->prepare("UPDATE otps SET status = 'cancelled' WHERE id = ?")->execute([$row['id']]);
            $pdo->commit();
            $result = ['ok' => false, 'message' => 'This code has expired. Please request a new one.', 'log' => 'expired'];
        } elseif (password_verify($input, $row['otp_hash'])) {
            $pdo->prepare("UPDATE otps SET status = 'used' WHERE id = ?")->execute([$row['id']]);
            $pdo->commit();
            return ['ok' => true, 'message' => ''];
        } else {
            $attempts = (int)$row['attempts'] + 1;
            if ($attempts >= OTP_MAX_WRONG) {
                $pdo->prepare("UPDATE otps SET attempts = ?, status = 'cancelled' WHERE id = ?")->execute([$attempts, $row['id']]);
                $msg = 'Too many wrong codes. This code was cancelled. Please request a new one.';
            } else {
                $pdo->prepare('UPDATE otps SET attempts = ? WHERE id = ?')->execute([$attempts, $row['id']]);
                $left = OTP_MAX_WRONG - $attempts;
                $msg  = 'Incorrect code. You have ' . $left . ' ' . ($left === 1 ? 'try' : 'tries') . ' left.';
            }
            $pdo->commit();
            $result = ['ok' => false, 'message' => $msg, 'log' => 'wrong code, attempt ' . $attempts];
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    log_event('OTP_FAILED', $username, $userId, $purpose . ': ' . $result['log']);
    return ['ok' => false, 'message' => $result['message']];
}