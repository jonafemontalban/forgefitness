<?php
require_once __DIR__ . '/php/bootstrap.php';
require_once __DIR__ . '/php/layout.php';
require_once __DIR__ . '/php/validation.php';
require_once __DIR__ . '/php/captcha.php';
require_once __DIR__ . '/php/auth.php';

if (!empty($_SESSION['user_id'])) {
    redirect('dashboard.php');
}

$bank    = auth_question_bank();
$generic = 'The information you entered is incorrect.';

/**
 * The 3 questions this username will see (protection 4: no username enumeration).
 * A real, verified account shows the 3 questions its owner picked. Any other username
 * (unknown or unverified) shows 3 questions picked from a KEYED hash of the name, so the
 * same name always gets the same questions and nothing tells a real account from a fake one.
 * Both kinds of list are sorted the same way.
 */
function questions_for_reset(string $username, ?string $userId, bool $usable): array
{
    if ($userId !== null && $usable) {
        $st = db()->prepare('SELECT question_no FROM auth_answers WHERE user_id = ? ORDER BY question_no');
        $st->execute([$userId]);
        $real = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
        if (count($real) === 3) {
            return $real;
        }
    }
    $keys   = array_keys(auth_question_bank());
    $digest = hash_hmac('sha256', strtolower($username), enc_key(), true);
    $picked = [];
    for ($i = 0; $i < strlen($digest) && count($picked) < 3; $i++) {
        $n = $keys[ord($digest[$i]) % count($keys)];
        if (!in_array($n, $picked, true)) {
            $picked[] = $n;
        }
    }
    foreach ($keys as $n) {                       // safety net, practically never needed
        if (count($picked) >= 3) {
            break;
        }
        if (!in_array($n, $picked, true)) {
            $picked[] = $n;
        }
    }
    sort($picked);
    return $picked;
}

$errors    = [];
$formError = '';
$flow      = $_SESSION['reset_flow'] ?? null;
$chosen    = (int)($_POST['question'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';

    if ($action === 'cancel') {
        unset($_SESSION['reset_flow']);
        redirect('login.php');
    }

    if ($action === 'identify') {
        $username = trim((string)($_POST['username'] ?? ''));
        if (ip_block_remaining() > 0) {
            $formError = 'Too many failed attempts from your network. Please try again later.';
        } else {
            if ($username === '') {
                $errors['username'] = 'Username is required.';
            }
            if (!captcha_verify((string)($_POST['captcha'] ?? ''), $username !== '' ? $username : null)) {
                $errors['captcha'] = 'The security code is incorrect. Please try again.';
            }
            if (!$errors) {
                $user = null;
                if (v_username($username) === null) {
                    $st = db()->prepare('SELECT id_number, username, email, is_verified FROM users WHERE username = ? LIMIT 1');
                    $st->execute([$username]);
                    $user = $st->fetch() ?: null;
                }
                // Same next screen whether the username exists or not.
                $usable = $user && (int)$user['is_verified'] === 1;
                $_SESSION['reset_flow'] = [
                    'username'  => $username,
                    'user_id'   => $user['id_number'] ?? null,
                    'usable'    => $usable,
                    'questions' => questions_for_reset($username, $user['id_number'] ?? null, (bool)$usable),
                ];
                log_event('RESET_REQUESTED', $username, $user['id_number'] ?? null, 'identify step');
                redirect('forgot_password.php');
            }
        }
    }

    if ($action === 'answer' && is_array($flow)) {
        $username = (string)$flow['username'];
        if (ip_block_remaining() > 0) {
            $formError = 'Too many failed attempts from your network. Please try again later.';
        } elseif (lock_state($username)['remaining'] > 0) {
            $formError = 'Too many failed attempts. Please wait for the countdown to finish.';
        } else {
            $a1 = trim((string)($_POST['answer'] ?? ''));
            $a2 = trim((string)($_POST['answer2'] ?? ''));

            if (!in_array($chosen, $flow['questions'] ?? [], true)) {
                $errors['question'] = 'Please choose one of the questions.';
            }
            $ansErr = v_answer($a1);
            if ($ansErr !== null) {
                $errors['answer'] = $ansErr;
            } elseif ($a1 !== $a2) {
                $errors['answer2'] = 'Answers do not match.';   // must match before anything is checked
            }

            if (!$errors) {
                $ok  = false;
                $uid = $flow['user_id'];
                if ($uid && $flow['usable']) {
                    $st = db()->prepare('SELECT answer_hash FROM auth_answers WHERE user_id = ? AND question_no = ?');
                    $st->execute([$uid, $chosen]);
                    $hash = $st->fetchColumn();
                    $ok = $hash !== false && password_verify(strtolower($a1), $hash);
                } else {
                    password_hash($a1, PASSWORD_DEFAULT);   // same cost, so timing reveals nothing
                }

                if ($ok) {
                    session_regenerate_id(true);
                    $_SESSION['pending_otp'] = ['user_id' => $uid, 'purpose' => 'reset'];
                    redirect('verify_otp.php');
                }

                // A wrong answer counts toward the SAME lockout as log-in.
                log_event('LOGIN_FAILED', $username, $uid, 'wrong reset answer');
                $res = lock_record_failure($username);
                if ($res['tier'] > 0) {
                    log_event('LOCKOUT_TIER_' . $res['tier'], $username, $uid, "failures={$res['failed']}, locked {$res['seconds']}s");
                    if ($uid && $flow['usable'] && in_array($res['failed'], [3, 6, 9], true)) {
                        $st = db()->prepare('SELECT id_number, username, email FROM users WHERE id_number = ?');
                        $st->execute([$uid]);
                        if ($owner = $st->fetch()) {
                            send_lockout_alert($owner, $res['failed'], $res['tier']);
                        }
                    }
                }
                ip_register_failure();
                $formError = $generic;
            }
        }
    }
}

$flow      = $_SESSION['reset_flow'] ?? null;   // may have just been set
if (is_array($flow) && !isset($flow['questions'])) {
    unset($_SESSION['reset_flow']);              // started before this version: begin again
    $flow = null;
}
$remaining = 0;
if (is_array($flow)) {
    $remaining = max(lock_state((string)$flow['username'])['remaining'], ip_block_remaining());
}
$locked = $remaining > 0;

page_header('Forgot Password', 'forgot', 'auth');
?>
<div class="auth-card">
    <div class="hero-section">
        <div>
            <div class="brand-title">FORGE<span>.</span></div>
            <div class="brand-subtitle">Fitness &amp; Strength Club</div>
        </div>
        <div>
            <div class="big-stat">24/7</div>
            <p class="hero-desc">Recover your account in a few safe steps.</p>
        </div>
    </div>

    <div class="form-section">
        <div class="inner-form-box">
            <span class="badge">Account Recovery</span>
            <h1>FORGOT PASSWORD</h1>

            <?php if ($formError): ?><div class="alert alert-error"><?= h($formError) ?></div><?php endif; ?>

            <?php if (!is_array($flow)): ?>
                <p class="sub">Enter your username to begin.</p>
                <form method="POST" action="<?= h(url('forgot_password.php')) ?>" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="identify">
                    <?php form_field('username', 'Username', ['value' => '', 'maxlength' => seed()['username_max'], 'autocomplete' => 'username', 'error' => $errors['username'] ?? '']); ?>
                    <?php captcha_field($errors['captcha'] ?? ''); ?>
                    <button type="submit" class="btn">Continue</button>
                </form>
            <?php else: ?>
                <p class="sub">Choose the following question and answer it.</p>

                <?php if ($locked): ?>
                    <div class="lock-box">
                        <div class="hint">Temporarily locked.</div>
                        <div class="countdown" id="lock-countdown" data-seconds="<?= (int)$remaining ?>"></div>
                    </div>
                <?php endif; ?>

                <form method="POST" action="<?= h(url('forgot_password.php')) ?>" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="answer">

                    <div class="field">
                        <label>Choose the following question<span class="req">*</span></label>
                        <?php foreach ($flow['questions'] as $qn): ?>
                            <label class="check">
                                <input type="radio" name="question" value="<?= (int)$qn ?>"<?= $chosen === $qn ? ' checked' : '' ?>>
                                <span><?= h($bank[$qn]) ?></span>
                            </label>
                        <?php endforeach; ?>
                        <p class="error" id="err-question" data-error-for="question"><?= h($errors['question'] ?? '') ?></p>
                    </div>

                    <?php form_field('answer', 'Your Answer', ['value' => '', 'maxlength' => 50, 'autocomplete' => 'off', 'error' => $errors['answer'] ?? '']); ?>
                    <?php form_field('answer2', 'Re-enter Answer', ['value' => '', 'maxlength' => 50, 'autocomplete' => 'off', 'error' => $errors['answer2'] ?? '']); ?>

                    <button type="submit" class="btn" id="login-btn"<?= $locked ? ' disabled' : '' ?>>Send reset code</button>
                </form>

                <form method="POST" action="<?= h(url('forgot_password.php')) ?>" class="resend-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="cancel">
                    <button type="submit" class="btn secondary">Start over</button>
                </form>
            <?php endif; ?>

            <p class="footer-note"><a href="<?= h(url('login.php')) ?>">Back to log-in</a></p>
        </div>
    </div>
</div>
<?php page_footer(['js/captcha.js', 'js/login.js']); ?>