<?php
require_once __DIR__ . '/php/bootstrap.php';
require_once __DIR__ . '/php/layout.php';
require_once __DIR__ . '/php/otp.php';

// The OTP step cannot be skipped: without a pending registration, go back (handout 6.2).
$pending = $_SESSION['pending_otp'] ?? null;
if (!is_array($pending) || ($pending['purpose'] ?? '') !== 'register' || empty($pending['user_id'])) {
    redirect('register.php');
}
$userId = (string)$pending['user_id'];

$st = db()->prepare('SELECT email, username, is_verified FROM users WHERE id_number = ?');
$st->execute([$userId]);
$user = $st->fetch();
if (!$user) {
    unset($_SESSION['pending_otp']);
    redirect('register.php');
}
if ((int)$user['is_verified'] === 1) {
    unset($_SESSION['pending_otp']);
    redirect('login.php');
}

$message   = '';
$error     = '';
$codeError = '';

// Send the first code once, right after the registration form was saved.
if (empty($pending['sent'])) {
    $_SESSION['pending_otp']['sent'] = true;
    $r = otp_issue($userId, 'register', $user['email'], $user['username']);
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
        $r = otp_issue($userId, 'register', $user['email'], $user['username']);
        if ($r['ok']) {
            $message = 'A new code was sent to ' . mask_email($user['email']) . '. The previous code no longer works.';
        } else {
            $error = $r['error'];
        }
    } elseif ($action === 'verify') {
        $res = otp_verify($userId, 'register', (string)($_POST['otp'] ?? ''), $user['username']);
        if ($res['ok']) {
            db()->prepare('UPDATE users SET is_verified = 1 WHERE id_number = ?')->execute([$userId]);
            log_event('ACCOUNT_VERIFIED', $user['username'], $userId);
            unset($_SESSION['pending_otp']);
            $_SESSION['flash_success'] = 'Your account is verified. You can now log in.';
            redirect('login.php');
        }
        $codeError = $res['message'];
    }
}

$state  = otp_state($userId, 'register');
$locked = $state['resends_left'] === 0 && $state['cooldown'] === 0;

page_header('Verify your account', 'verify');
?>
<div class="card">
    <h1>Verify your account</h1>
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