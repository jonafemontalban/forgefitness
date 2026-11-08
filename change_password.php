<?php
require_once __DIR__ . '/php/bootstrap.php';
require_once __DIR__ . '/php/layout.php';
require_once __DIR__ . '/php/validation.php';
require_once __DIR__ . '/php/auth.php';

// Only reachable right after a correct reset OTP. Opened directly, it sends you away.
$reset = $_SESSION['reset_ok'] ?? null;
if (!is_array($reset) || empty($reset['user_id']) || ($reset['expires'] ?? 0) < time()) {
    unset($_SESSION['reset_ok']);
    redirect('login.php');
}
$userId = (string)$reset['user_id'];

$st = db()->prepare('SELECT id_number, username, email FROM users WHERE id_number = ?');
$st->execute([$userId]);
$user = $st->fetch();
if (!$user) {
    unset($_SESSION['reset_ok']);
    redirect('login.php');
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $p1 = (string)($_POST['password'] ?? '');
    $p2 = (string)($_POST['password2'] ?? '');

    $err = v_password($p1);
    if ($err !== null) {
        $errors['password'] = $err;
    } elseif ($p1 !== $p2) {
        $errors['password2'] = 'Mismatch Password';
    } else {
        // None of the last 3 passwords may be reused (protection 7).
        $h = db()->prepare('SELECT password_hash FROM password_history WHERE user_id = ? ORDER BY id DESC LIMIT 3');
        $h->execute([$userId]);
        foreach ($h->fetchAll(PDO::FETCH_COLUMN) as $old) {
            if (password_verify($p1, $old)) {
                $errors['password'] = 'You cannot reuse a recent password.';
                break;
            }
        }
    }

    if (!$errors) {
        unset($_SESSION['reset_ok']);   // the reset is used up: reload or Back cannot use it again

        $pdo  = db();
        $hash = password_hash($p1, PASSWORD_DEFAULT);
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE users SET password_hash = ? WHERE id_number = ?')->execute([$hash, $userId]);
        $pdo->prepare('INSERT INTO password_history (user_id, password_hash, created_at) VALUES (?, ?, ?)')
            ->execute([$userId, $hash, date('Y-m-d H:i:s')]);
        $pdo->prepare('DELETE FROM password_history WHERE user_id = ? AND id NOT IN
                       (SELECT id FROM (SELECT id FROM password_history WHERE user_id = ? ORDER BY id DESC LIMIT 3) keep_rows)')
            ->execute([$userId, $userId]);
        $pdo->prepare("UPDATE otps SET status = 'cancelled' WHERE user_id = ? AND status = 'active'")->execute([$userId]);
        $pdo->commit();

        lock_reset($user['username']);
        log_event('PASSWORD_CHANGED', $user['username'], $userId);
        send_password_changed_email($user);

        session_regenerate_id(true);
        $_SESSION['flash_success'] = 'Successfully Change Password';
        redirect('login.php');
    }
}

page_header('Change Password', 'change');
?>
<div class="card">
    <h1>Change Password</h1>
    <p class="sub">Choose a new password for <?= h($user['username']) ?>.</p>

    <form method="POST" action="<?= h(url('change_password.php')) ?>" novalidate>
        <?= csrf_field() ?>
        <div id="pw-rules" data-min="<?= (int)seed()['password_min'] ?>"></div>

        <div class="field">
            <label for="password">Enter Password<span class="req">*</span></label>
            <div class="pw-wrap">
                <input type="password" id="password" name="password" maxlength="<?= (int)seed()['password_max'] ?>" autocomplete="new-password">
                <button type="button" class="toggle-pw" data-target="password">SHOW</button>
            </div>
            <div class="meter"><div class="meter-bar" id="meter-bar"></div></div>
            <p class="meter-label" id="meter-label"></p>
            <p class="hint">At least <?= (int)seed()['password_min'] ?> characters with upper and lower case letters, numbers and symbols.</p>
            <p class="error" id="err-password" data-error-for="password"><?= h($errors['password'] ?? '') ?></p>
        </div>

        <div class="field">
            <label for="password2">Re-enter Password<span class="req">*</span></label>
            <div class="pw-wrap">
                <input type="password" id="password2" name="password2" maxlength="<?= (int)seed()['password_max'] ?>" autocomplete="new-password">
                <button type="button" class="toggle-pw" data-target="password2">SHOW</button>
            </div>
            <p class="error" id="err-password2" data-error-for="password2"><?= h($errors['password2'] ?? '') ?></p>
        </div>

        <button type="submit" class="btn">Change Password</button>
    </form>
</div>
<?php page_footer(['js/password.js']); ?>