<?php
require_once __DIR__ . '/php/bootstrap.php';
require_once __DIR__ . '/php/layout.php';
require_once __DIR__ . '/php/validation.php';
require_once __DIR__ . '/php/captcha.php';
require_once __DIR__ . '/php/auth.php';

if (!empty($_SESSION['user_id'])) {
    redirect('dashboard.php');
}

$generic   = 'Invalid username or password.';   // the SAME text for every kind of failure (protection 4)
$errors    = [];
$formError = '';
$username  = '';
$success   = (string)($_SESSION['flash_success'] ?? '');
unset($_SESSION['flash_success']);
$timedOut  = isset($_GET['timeout']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $_SESSION['last_login_user'] = substr($username, 0, 100);

    if (ip_block_remaining() > 0) {
        $formError = 'Too many failed attempts from your network. Please try again later.';
    } elseif (lock_state($username)['remaining'] > 0) {
        $formError = 'Too many failed attempts. Please wait for the countdown to finish.';
    } else {
        if ($username === '') {
            $errors['username'] = 'Username is required.';
        }
        if ($password === '') {
            $errors['password'] = 'Password is required.';
        }

        // CAPTCHA is checked FIRST, on the server. A failed CAPTCHA is logged but does NOT count
        // as a failed log-in: no password was guessed, and without a valid CAPTCHA the
        // password is never even checked.
        if (!captcha_verify((string)($_POST['captcha'] ?? ''), $username !== '' ? $username : null)) {
            $errors['captcha'] = 'The security code is incorrect. Please try again.';
        }

        if (!$errors) {
            $user = null;
            // Apply the seeded length and character rules before touching the database.
            if (v_username($username) === null
                && strlen($password) >= seed()['password_min']
                && strlen($password) <= seed()['password_max']) {
                $st = db()->prepare('SELECT id_number, first_name, username, email, password_hash, role, is_verified
                                     FROM users WHERE username = ? LIMIT 1');
                $st->execute([$username]);
                $user = $st->fetch() ?: null;
            }

            if ($user) {
                $ok = password_verify($password, $user['password_hash']);
            } else {
                password_hash($password, PASSWORD_DEFAULT);   // same cost as a real check, so timing reveals nothing
                $ok = false;
            }

            if ($ok) {
                session_regenerate_id(true);
                if ((int)$user['is_verified'] !== 1) {
                    // Correct password but the account was never verified: finish registration first.
                    $_SESSION['pending_otp'] = ['user_id' => $user['id_number'], 'purpose' => 'register'];
                } else {
                    // Password correct. NO session yet - only after the OTP is correct.
                    $_SESSION['pending_otp'] = ['user_id' => $user['id_number'], 'purpose' => 'login'];
                }
                redirect('verify_otp.php');
            }

            // Wrong username or password: log it, count it, maybe lock, maybe warn the owner.
            log_event('LOGIN_FAILED', $username, $user['id_number'] ?? null, 'bad credentials');
            $res = lock_record_failure($username);
            if ($res['tier'] > 0) {
                log_event('LOCKOUT_TIER_' . $res['tier'], $username, $user['id_number'] ?? null,
                          "failures={$res['failed']}, locked {$res['seconds']}s");
                // Only a real account gets an alert, once per tier. The attacker sees nothing different.
                if ($user && in_array($res['failed'], [3, 6, 9], true)) {
                    send_lockout_alert($user, $res['failed'], $res['tier']);
                }
            }
            ip_register_failure();
            $formError = $generic;
        }
    }
}

// What the screen shows: lock countdown and the Forgot Password link.
$ref   = $username !== '' ? $username : (string)($_SESSION['last_login_user'] ?? '');
$state = $ref !== '' ? lock_state($ref) : ['failed' => 0, 'remaining' => 0];
$ipLeft    = ip_block_remaining();
$remaining = max($state['remaining'], $ipLeft);
$locked    = $remaining > 0;
$showForgot = $state['failed'] >= seed()['forgot_after'];

page_header('Log-in', 'login', 'auth');
?>
<div class="auth-card">
    <div class="hero-section">
        <div>
            <div class="brand-title">FORGE<span>.</span></div>
            <div class="brand-subtitle">Fitness &amp; Strength Club</div>
        </div>
        <div>
            <div class="big-stat">24/7</div>
            <p class="hero-desc">Access to every location, every class, every machine.</p>
        </div>
    </div>

    <div class="form-section">
        <div class="inner-form-box">
            <span class="badge">Member Portal</span>
            <h1>PUMP &amp; PROGRESS</h1>
            <p class="sub">Enter your credentials to access your membership profile.</p>

            <?php if ($success): ?><div class="alert alert-success"><?= h($success) ?></div><?php endif; ?>
            <?php if ($timedOut): ?><div class="alert alert-info">You were logged out because of inactivity.</div><?php endif; ?>
            <?php if ($formError): ?><div class="alert alert-error"><?= h($formError) ?></div><?php endif; ?>

            <?php if ($locked): ?>
                <div class="lock-box">
                    <div class="hint">Log-in is temporarily locked.</div>
                    <div class="countdown" id="lock-countdown" data-seconds="<?= (int)$remaining ?>"></div>
                </div>
            <?php endif; ?>

            <form method="POST" action="<?= h(url('login.php')) ?>" novalidate>
                <?= csrf_field() ?>
                <?php form_field('username', 'Username', ['value' => $username, 'maxlength' => seed()['username_max'], 'autocomplete' => 'username', 'error' => $errors['username'] ?? '']); ?>

                <div class="field">
                    <label for="password">Password<span class="req">*</span></label>
                    <div class="pw-wrap">
                        <input type="password" id="password" name="password" maxlength="<?= (int)seed()['password_max'] ?>" autocomplete="current-password">
                        <button type="button" class="toggle-pw" id="toggle-pw">SHOW</button>
                    </div>
                    <p class="error" id="err-password" data-error-for="password"><?= h($errors['password'] ?? '') ?></p>
                </div>

                <?php captcha_field($errors['captcha'] ?? ''); ?>

                <?php if ($showForgot): ?>
                    <p class="hint"><a href="<?= h(url('forgot_password.php')) ?>">Forgot Password? Reset Here</a></p>
                <?php endif; ?>

                <button type="submit" class="btn" id="login-btn"<?= $locked ? ' disabled' : '' ?>>Log in</button>
            </form>

            <p class="footer-note">Not a member yet?
                <a href="<?= h(url('register.php')) ?>" id="register-link"<?= $locked ? ' class="link-disabled" aria-disabled="true" tabindex="-1"' : '' ?>>Please register here</a>
            </p>
        </div>
    </div>
</div>
<?php page_footer(['js/captcha.js', 'js/login.js']); ?>