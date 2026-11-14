<?php
require_once __DIR__ . '/php/bootstrap.php';
require_once __DIR__ . '/php/layout.php';
require_once __DIR__ . '/php/otp.php';
require_once __DIR__ . '/php/auth.php';

// The OTP step cannot be skipped: without a pending step, go back (handout 6.2).
$pending = $_SESSION['pending_otp'] ?? null;
$purpose = is_array($pending) ? (string)($pending['purpose'] ?? '') : '';
if (!in_array($purpose, ['register', 'login', 'reset'], true) || empty($pending['user_id'])) {
    redirect('login.php');
}
$userId = (string)$pending['user_id'];

$st = db()->prepare('SELECT email, username, first_name, role, is_verified FROM users WHERE id_number = ?');
$st->execute([$userId]);
$user = $st->fetch();
if (!$user
    || ($purpose === 'register' && (int)$user['is_verified'] === 1)
    || ($purpose !== 'register' && (int)$user['is_verified'] !== 1)) {
    unset($_SESSION['pending_otp']);
    redirect('login.php');
}

$message   = '';
$error     = '';
$codeError = '';

// Send the first code once, right after the previous step succeeded.
if (empty($pending['sent'])) {
    $_SESSION['pending_otp']['sent'] = true;
    $r = otp_issue($userId, $purpose, $user['email'], $user['username']);
    if ($r['ok']) {
        $message = 'We sent a 6-digit code to ' . mask_email($user['email']) . '.';
    } else {
        $error = $r['error'];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';

    if ($action === 'resend') {
        $r = otp_issue($userId, $purpose, $user['email'], $user['username']);
        if ($r['ok']) {
            $message = 'A new code was sent to ' . mask_email($user['email']) . '. The previous code no longer works.';
        } else {
            $error = $r['error'];
        }
    } elseif ($action === 'verify') {
        $res = otp_verify($userId, $purpose, (string)($_POST['otp'] ?? ''), $user['username']);
        if ($res['ok']) {
            if ($purpose === 'register') {
                db()->prepare('UPDATE users SET is_verified = 1 WHERE id_number = ?')->execute([$userId]);
                log_event('ACCOUNT_VERIFIED', $user['username'], $userId);
                unset($_SESSION['pending_otp']);
                $_SESSION['flash_success'] = 'Your account is verified. You can now log in.';
                redirect('login.php');
            }

            if ($purpose === 'reset') {
                // The server remembers that every step was completed. Single use, 10 minutes.
                session_regenerate_id(true);
                $_SESSION['reset_ok'] = ['user_id' => $userId, 'expires' => time() + 600];
                unset($_SESSION['pending_otp'], $_SESSION['reset_flow']);
                redirect('change_password.php');
            }

            // Log-in: password AND OTP are correct. Only now does a session exist.
            session_regenerate_id(true);
            $_SESSION['user_id']       = $userId;
            $_SESSION['username']      = $user['username'];
            $_SESSION['first_name']    = $user['first_name'];
            $_SESSION['role']          = $user['role'];
            $_SESSION['last_activity'] = time();
            unset($_SESSION['pending_otp'], $_SESSION['last_login_user']);
            lock_reset($user['username']);
            log_event('LOGIN_SUCCESS', $user['username'], $userId);
            redirect($user['role'] === 'admin' ? 'admin_dashboard.php' : 'dashboard.php');  // admins are sent to their own page in a later step
        }
        $codeError = $res['message'];
    }
}

$state  = otp_state($userId, $purpose);
$locked = $state['resends_left'] === 0 && $state['cooldown'] === 0;
$title  = match ($purpose) {
    'login' => 'Log-in verification',
    'reset' => 'Password reset verification',
    default => 'Verify your account',
};

page_header($title, 'verify');
?>
<div class="card">
    <h1><?= h($title) ?></h1>
    <p class="sub">Enter the 6-digit code sent to <?= h(mask_email($user['email'])) ?>. It expires in <?= (int)seed()['otp_minutes'] ?> minutes.</p>

    <?php if ($message): ?><div class="alert alert-success"><?= h($message) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?= h($error) ?></div><?php endif; ?>

    <form method="POST" action="<?= h(url('verify_otp.php')) ?>" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="verify">
        <?php form_field('otp', '6-digit code', ['maxlength' => 6, 'inputmode' => 'numeric', 'autocomplete' => 'one-time-code', 'placeholder' => '000000', 'error' => $codeError]); ?>
        <button type="submit" class="btn">Verify</button>
    </form>

    <form method="POST" action="<?= h(url('verify_otp.php')) ?>" class="resend-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="resend">
        <button type="submit" id="resend-btn" class="btn secondary"
                data-cooldown="<?= (int)$state['cooldown'] ?>" data-label="Resend OTP"
                data-locked="<?= $locked ? '1' : '0' ?>"<?= ($state['cooldown'] > 0 || $locked) ? ' disabled' : '' ?>>Resend OTP</button>
        <p class="hint">Resends left in this 15-minute period: <?= (int)$state['resends_left'] ?></p>
    </form>
</div>
<?php page_footer(['js/otp.js']); ?>