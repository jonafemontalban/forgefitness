<?php
/**
 * captcha.php - server-side CAPTCHA check and the form widget.
 */

/**
 * Checks what the user typed against the answer kept in the session.
 * The answer is ALWAYS removed after one try, so a new image is needed
 * for every attempt. A missing or empty CAPTCHA field fails too.
 */
function captcha_verify(string $input, ?string $usernameTyped = null): bool
{
    $expected = (string)($_SESSION['captcha'] ?? '');
    unset($_SESSION['captcha']);

    $input = strtoupper(trim($input));
    $ok = $expected !== '' && $input !== '' && hash_equals($expected, $input);

    if (!$ok) {
        log_event('CAPTCHA_FAILED', $usernameTyped, null, substr($_SERVER['REQUEST_URI'] ?? '', 0, 200));
    }
    return $ok;
}

/** Prints the CAPTCHA image, a refresh button and the input with its own error line. */
function captcha_field(string $error = ''): void
{
    $src = url('captcha_image.php');
    ?>
<div class="field">
    <label for="captcha">Security Code<span class="req">*</span></label>
    <div class="captcha-row">
        <img id="captcha-img" src="<?= h($src) ?>" data-src="<?= h($src) ?>" width="200" height="60" alt="CAPTCHA code">
        <button type="button" id="captcha-refresh" class="captcha-refresh">Refresh</button>
    </div>
    <input type="text" id="captcha" name="captcha" autocomplete="off" maxlength="6" placeholder="Type the code above">
    <p class="error" id="err-captcha" data-error-for="captcha"><?= h($error) ?></p>
</div>
<?php
}