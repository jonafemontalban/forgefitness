<?php
require_once __DIR__ . '/php/bootstrap.php';
require_once __DIR__ . '/php/layout.php';
require_once __DIR__ . '/php/validation.php';
require_once __DIR__ . '/php/captcha.php';

if (!empty($_SESSION['user_id'])) {
    redirect('index.php');
}

$fields = ['id_number', 'first_name', 'middle_name', 'family_name', 'name_ext', 'name_ext_other',
           'birthdate', 'purok_street', 'barangay', 'municipality', 'province', 'country', 'zip_code',
           'email', 'username', 'question_1', 'question_2', 'question_3',
           'answer_1', 'answer_2', 'answer_3',
           'emergency_contact', 'fitness_goal', 'start_date', 'medical_notes'];
$old = [];
foreach ($fields as $f) {
    $old[$f] = is_string($_POST[$f] ?? '') ? trim((string)($_POST[$f] ?? '')) : '';
}

$errors    = [];
$formError = '';
$bank      = auth_question_bank();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    if (trim((string)($_POST['website'] ?? '')) !== '') {
        // Honeypot (protection 8): a real person never sees this field.
        log_event('HONEYPOT_TRIGGERED', $old['username'] ?: null, null, 'register');
        $formError = 'Registration could not be completed. Please try again.';
    } else {
        $errors = validate_registration($_POST);

        if (!captcha_verify((string)($_POST['captcha'] ?? ''), $old['username'] ?: null)) {
            $errors['captcha'] = 'The security code is incorrect. Please try again.';
        }

        // Uniqueness checks (need the database)
        if (!$errors) {
            $q = db()->prepare('SELECT id_number, email, username FROM users WHERE id_number = ? OR email = ? OR username = ?');
            $q->execute([$old['id_number'], $old['email'], $old['username']]);
            foreach ($q->fetchAll() as $r) {
                if ($r['id_number'] === $old['id_number']) {
                    $errors['id_number'] = 'This ID Number is already registered.';
                }
                if (strcasecmp($r['email'], $old['email']) === 0) {
                    $errors['email'] = 'This email address is already registered.';
                }
                if (strcasecmp($r['username'], $old['username']) === 0) {
                    $errors['username'] = 'This username is already taken.';
                }
            }
        }

        if (!$errors) {
            $pdo = db();
            try {
                $pdo->beginTransaction();
                $hash = password_hash((string)$_POST['password'], PASSWORD_DEFAULT);

                $pdo->prepare(
                    'INSERT INTO users (id_number, first_name, middle_name, family_name, name_ext, birthdate,
                        purok_street, barangay, municipality, province, country, zip_code, email, username,
                        password_hash, emergency_contact_enc, fitness_goal, start_date, medical_notes_enc,
                        role, is_verified, consent_at)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW())'
                )->execute([
                    $old['id_number'], $old['first_name'], $old['middle_name'] ?: null, $old['family_name'],
                    final_name_ext($_POST), $old['birthdate'],
                    $old['purok_street'], $old['barangay'], $old['municipality'], $old['province'],
                    $old['country'], $old['zip_code'], $old['email'], $old['username'],
                    $hash,
                    encrypt_field($old['emergency_contact']),          // protection 13
                    $old['fitness_goal'], $old['start_date'],
                    $old['medical_notes'] === '' ? null : encrypt_field($old['medical_notes']),
                    'member', 0,
                ]);

                // Security answers: lowercase, then hashed (never stored as plain text)
                $ins = $pdo->prepare('INSERT INTO auth_answers (user_id, question_no, answer_hash) VALUES (?,?,?)');
                for ($i = 1; $i <= 3; $i++) {
                    $ins->execute([$old['id_number'], (int)$old['question_' . $i], password_hash(strtolower($old['answer_' . $i]), PASSWORD_DEFAULT)]);
                }

                // First entry of the password history
                $pdo->prepare('INSERT INTO password_history (user_id, password_hash, created_at) VALUES (?,?,NOW())')
                    ->execute([$old['id_number'], $hash]);

                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Registration failed: ' . $e->getMessage());
                $formError = 'Registration could not be completed. Please try again.';
            }

            if ($formError === '') {
                log_event('REGISTERED', $old['username'], $old['id_number']);
                session_regenerate_id(true);
                $_SESSION['pending_otp'] = ['user_id' => $old['id_number'], 'purpose' => 'register'];
                redirect('verify_otp.php');
            }
        }
    }
}

$err = fn(string $k): string => $errors[$k] ?? '';
$s   = seed();

// Age shown again after the server sends the form back with errors.
$ageText = '';
if ($old['birthdate'] !== '' && ($a = calc_age($old['birthdate'])) !== null && $a >= 0) {
    $ageText = $a . ' years old';
}

page_header('Register', 'register');
?>
<div class="card">
    <h1>Create your account</h1>
    <p class="sub">Fields marked <span class="req">*</span> are required.</p>

    <?php if ($formError): ?><div class="alert alert-error"><?= h($formError) ?></div><?php endif; ?>
    <?php if ($errors): ?><div class="alert alert-error">Please fix the highlighted fields below.</div><?php endif; ?>

    <!-- Seeded limits for the browser script. Plain data, no inline script. -->
    <div id="reg-config"
         data-name-max="<?= (int)$s['name_max'] ?>"
         data-username-min="<?= (int)$s['username_min'] ?>"
         data-username-max="<?= (int)$s['username_max'] ?>"
         data-password-min="<?= (int)$s['password_min'] ?>"
         data-password-max="<?= (int)$s['password_max'] ?>"
         data-check-url="<?= h(url('check_username.php')) ?>"></div>
    <div id="pw-rules" data-min="<?= (int)$s['password_min'] ?>"></div>

    <form method="POST" action="<?= h(url('register.php')) ?>" id="register-form" novalidate>
        <?= csrf_field() ?>

        <h2>Personal information</h2>
        <?php form_field('id_number', 'ID Number', ['value' => $old['id_number'], 'placeholder' => 'xxxx-xxxx', 'maxlength' => 9, 'inputmode' => 'numeric', 'error' => $err('id_number')]); ?>
        <div class="form-grid">
            <?php form_field('first_name', 'First Name', ['value' => $old['first_name'], 'maxlength' => $s['name_max'], 'error' => $err('first_name')]); ?>
            <?php form_field('middle_name', 'Middle Name', ['required' => false, 'value' => $old['middle_name'], 'maxlength' => $s['name_max'], 'error' => $err('middle_name')]); ?>
            <?php form_field('family_name', 'Family Name', ['value' => $old['family_name'], 'maxlength' => $s['name_max'], 'error' => $err('family_name')]); ?>
            <?php form_select('name_ext', 'Name Extension', ['Jr.', 'Sr.', 'Other'], ['required' => false, 'value' => $old['name_ext'], 'placeholder' => 'None', 'error' => $err('name_ext')]); ?>
        </div>
        <?php form_field('name_ext_other', 'Roman numeral (only if Other)', ['required' => false, 'value' => $old['name_ext_other'], 'maxlength' => 4, 'placeholder' => 'I to X', 'error' => $err('name_ext_other')]); ?>
        <?php form_field('birthdate', 'Birthdate', ['type' => 'date', 'value' => $old['birthdate'], 'error' => $err('birthdate')]); ?>
        <div class="field">
            <label for="age_display">Age</label>
            <input type="text" id="age_display" value="<?= h($ageText) ?>" readonly tabindex="-1">
            <p class="hint">Calculated from your birthdate.</p>
        </div>

        <h2>Address</h2>
        <?php form_field('purok_street', 'Purok / Street', ['value' => $old['purok_street'], 'maxlength' => 50, 'error' => $err('purok_street')]); ?>
        <div class="form-grid">
            <?php form_field('barangay', 'Barangay', ['value' => $old['barangay'], 'maxlength' => 50, 'error' => $err('barangay')]); ?>
            <?php form_field('municipality', 'Municipality / City', ['value' => $old['municipality'], 'maxlength' => 50, 'error' => $err('municipality')]); ?>
            <?php form_field('province', 'Province', ['value' => $old['province'], 'maxlength' => 50, 'error' => $err('province')]); ?>
            <?php form_field('country', 'Country', ['value' => $old['country'], 'maxlength' => 50, 'error' => $err('country')]); ?>
        </div>
        <?php form_field('zip_code', 'ZIP Code', ['value' => $old['zip_code'], 'maxlength' => 4, 'inputmode' => 'numeric', 'error' => $err('zip_code')]); ?>

        <h2>Account</h2>
        <?php form_field('email', 'Email Address', ['type' => 'email', 'value' => $old['email'], 'maxlength' => 100, 'autocomplete' => 'email', 'error' => $err('email')]); ?>
        <?php form_field('username', 'Username', ['value' => $old['username'], 'maxlength' => $s['username_max'], 'autocomplete' => 'username', 'error' => $err('username')]); ?>
        <p class="hint">Letters and digits only, starting with a letter. <?= (int)$s['username_min'] ?> to <?= (int)$s['username_max'] ?> characters.</p>

        <div class="field">
            <label for="password">Password<span class="req">*</span></label>
            <div class="pw-wrap">
                <input type="password" id="password" name="password" maxlength="<?= (int)$s['password_max'] ?>" autocomplete="new-password">
                <button type="button" class="toggle-pw" data-target="password">SHOW</button>
            </div>
            <div class="meter"><div class="meter-bar" id="meter-bar"></div></div>
            <p class="meter-label" id="meter-label"></p>
            <p class="hint">At least <?= (int)$s['password_min'] ?> characters with upper and lower case letters, numbers and symbols.</p>
            <p class="error" id="err-password" data-error-for="password"><?= h($err('password')) ?></p>
        </div>

        <div class="field">
            <label for="password2">Confirm Password<span class="req">*</span></label>
            <div class="pw-wrap">
                <input type="password" id="password2" name="password2" maxlength="<?= (int)$s['password_max'] ?>" autocomplete="new-password">
                <button type="button" class="toggle-pw" data-target="password2">SHOW</button>
            </div>
            <p class="error" id="err-password2" data-error-for="password2"><?= h($err('password2')) ?></p>
        </div>

        <h2>Security questions</h2>
        <p class="hint">Choose three different questions. You will need them if you forget your password.</p>
        <?php for ($i = 1; $i <= 3; $i++): ?>
            <div class="field">
                <label for="question_<?= $i ?>">Question <?= $i ?><span class="req">*</span></label>
                <select id="question_<?= $i ?>" name="question_<?= $i ?>">
                    <option value="">Select a question...</option>
                    <?php foreach ($bank as $num => $text): ?>
                        <option value="<?= (int)$num ?>"<?= $old['question_' . $i] === (string)$num ? ' selected' : '' ?>><?= h($text) ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="error" id="err-question_<?= $i ?>" data-error-for="question_<?= $i ?>"><?= h($err('question_' . $i)) ?></p>
            </div>
            <?php form_field('answer_' . $i, 'Answer ' . $i, ['value' => $old['answer_' . $i], 'maxlength' => 50, 'autocomplete' => 'off', 'error' => $err('answer_' . $i)]); ?>
        <?php endfor; ?>

        <h2>Membership details</h2>
        <?php form_field('emergency_contact', 'Emergency Contact Number', ['value' => $old['emergency_contact'], 'maxlength' => 11, 'inputmode' => 'numeric', 'placeholder' => '09xxxxxxxxx', 'error' => $err('emergency_contact')]); ?>
        <?php form_select('fitness_goal', 'Fitness Goal', fitness_goals(), ['value' => $old['fitness_goal'], 'error' => $err('fitness_goal')]); ?>
        <?php form_field('start_date', 'Preferred Start Date', ['type' => 'date', 'value' => $old['start_date'], 'error' => $err('start_date')]); ?>
        <?php form_field('medical_notes', 'Medical Conditions / Injuries', ['required' => false, 'value' => $old['medical_notes'], 'maxlength' => 100, 'error' => $err('medical_notes')]); ?>

        <!-- Honeypot: hidden from real people (protection 8) -->
        <div class="hp" aria-hidden="true">
            <label for="website">Website</label>
            <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
        </div>

        <?php captcha_field($err('captcha')); ?>

        <div class="field">
            <label class="check">
                <input type="checkbox" name="consent" value="1"<?= !empty($_POST['consent']) ? ' checked' : '' ?>>
                <span>I have read and agree to the <a href="<?= h(url('privacy.php')) ?>" target="_blank" rel="noopener">Privacy Notice</a>.<span class="req">*</span></span>
            </label>
            <p class="error" id="err-consent" data-error-for="consent"><?= h($err('consent')) ?></p>
        </div>

        <button type="submit" class="btn">Register</button>
    </form>
    <p class="footer-note">Already a member? <a href="<?= h(url('login.php')) ?>">Log in</a></p>
</div>
<?php page_footer(['js/captcha.js', 'js/password.js', 'js/register.js']); ?>