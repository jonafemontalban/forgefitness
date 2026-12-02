<?php
/**
 * validation.php - server-side validation (handout sections 4 and 5).
 * Every v_ function returns an error message (string) or null when valid.
 * Browser JavaScript is only for convenience; THIS is the real check.
 */

/** Names and address parts. Rules from handout 4.5 and 4.7. */
function v_words(string $v, string $label, bool $required, int $min, int $max,
                 bool $noTriple = true, ?string $capMsg = null): ?string
{
    if ($v === '') {
        return $required ? "$label is required." : null;
    }
    if (preg_match('/\s{2,}/', $v)) {
        return 'Double space is not allowed.';
    }
    if (preg_match('/\d/', $v)) {
        return "Numbers are not allowed in $label.";
    }
    if (preg_match('/[^\p{L} ]/u', $v)) {
        return "Special characters are not allowed in $label.";
    }
    $len = mb_strlen($v);
    if ($len < $min) {
        return "$label must be at least $min characters.";
    }
    if ($len > $max) {
        return "$label must not exceed $max characters.";
    }
    if ($noTriple && preg_match('/(\p{L})\1\1/iu', $v)) {
        return 'Three consecutive identical letters are not allowed.';
    }
    if (mb_strtoupper($v) === $v && preg_match('/\p{L}{2,}/u', $v)) {
        return 'Do not use all capital letters.';
    }
    foreach (explode(' ', $v) as $word) {
        if (!preg_match('/^\p{Lu}\p{Ll}*$/u', $word)) {
            return $capMsg ?? "First letter of each word in $label must be capital, the rest small.";
        }
    }
    return null;
}

function v_name(string $v, string $label, bool $required): ?string
{
    return v_words($v, $label, $required, 2, seed()['name_max'], true,
                   'First letter of your name must be capital.');
}

function v_id_number(string $v): ?string
{
    return preg_match('/^\d{4}-\d{4}$/', $v) ? null : 'ID Number must follow the format xxxx-xxxx.';
}

function v_email(string $v): ?string
{
    if ($v === '' || strlen($v) > 100 || preg_match('/\s/', $v) || !filter_var($v, FILTER_VALIDATE_EMAIL)) {
        return 'Please enter a valid email address.';
    }
    return null;
}

/** Age in years, or null if the text is not a real date. */
function calc_age(string $ymd): ?int
{
    $d = DateTime::createFromFormat('!Y-m-d', $ymd);
    if (!$d || $d->format('Y-m-d') !== $ymd) {
        return null;
    }
    return $d->diff(new DateTime('today'))->y;
}

function v_birthdate(string $v): ?string
{
    if (calc_age($v) === null) {
        return 'Please enter a valid birthdate.';
    }
    if ($v > date('Y-m-d')) {
        return 'Birthdate cannot be in the future.';
    }
    if (calc_age($v) < 18) {
        return 'You must be at least 18 years old to register.';
    }
    return null;
}

function v_username(string $v): ?string
{
    $s = seed();
    if ($v === '') {
        return 'Username is required.';
    }
    if (!preg_match('/^[A-Za-z]/', $v)) {
        return 'Username must start with a letter.';
    }
    if (!preg_match('/^[A-Za-z0-9]+$/', $v)) {
        return 'Username may contain letters and digits only.';
    }
    if (strlen($v) < $s['username_min'] || strlen($v) > $s['username_max']) {
        return "Username must be {$s['username_min']} to {$s['username_max']} characters.";
    }
    return null;
}

/**
 * Strength rules (explain these in your Design Decisions document):
 *   Strong = at least min+3 characters AND all 4 character types
 *   Medium = at least min characters AND at least 3 character types
 *   Weak   = everything else (cannot be submitted)
 */
function password_strength(string $p): string
{
    $min = seed()['password_min'];
    $types = (preg_match('/[a-z]/', $p) ? 1 : 0) + (preg_match('/[A-Z]/', $p) ? 1 : 0)
           + (preg_match('/\d/', $p) ? 1 : 0)    + (preg_match('/[^A-Za-z0-9]/', $p) ? 1 : 0);
    $len = strlen($p);
    if ($len >= $min + 3 && $types === 4) {
        return 'Strong';
    }
    if ($len >= $min && $types >= 3) {
        return 'Medium';
    }
    return 'Weak';
}

function v_password(string $p): ?string
{
    $s = seed();
    if (strlen($p) < $s['password_min']) {
        return "Password must be at least {$s['password_min']} characters.";
    }
    if (strlen($p) > $s['password_max']) {
        return "Password must not exceed {$s['password_max']} characters.";
    }
    if (password_strength($p) === 'Weak') {
        return 'Password is too weak. Use upper and lower case letters, numbers and symbols.';
    }
    return null;
}

/** Security answers (handout section 5). */
function v_answer(string $v): ?string
{
    if ($v === '') {
        return 'Answer is required.';
    }
    if (preg_match('/\s{2,}/', $v)) {
        return 'Double space is not allowed.';
    }
    if (!preg_match('/^[A-Za-z ]+$/', $v)) {
        return 'Answer may contain letters and spaces only.';
    }
    if (strlen($v) < 2 || strlen($v) > 50) {
        return 'Answer must be 2 to 50 characters.';
    }
    return null;
}

/* ---------- Forge Fitness system fields ---------- */

function fitness_goals(): array
{
    return ['Lose Weight', 'Build Muscle', 'Improve Endurance', 'General Fitness'];
}

function v_emergency_contact(string $v): ?string
{
    return preg_match('/^09\d{9}$/', $v) ? null : 'Contact number must be 11 digits and start with 09.';
}

function v_fitness_goal(string $v): ?string
{
    // The server checks the dropdown value against the allowed list.
    return in_array($v, fitness_goals(), true) ? null : 'Please select a valid fitness goal.';
}

function v_start_date(string $v): ?string
{
    if (calc_age($v) === null) {
        return 'Please enter a valid start date.';
    }
    if ($v < date('Y-m-d') || $v > date('Y-m-d', strtotime('+1 year'))) {
        return 'Start date must be from today up to one year ahead.';
    }
    return null;
}

function v_medical_notes(string $v): ?string
{
    if ($v === '') {
        return null;   // optional
    }
    if (strlen($v) > 100) {
        return 'Medical notes must not exceed 100 characters.';
    }
    if (!preg_match('/^[A-Za-z, ]+$/', $v)) {
        return 'Medical notes may contain letters, commas and spaces only.';
    }
    return null;
}

/** The Name Extension value that is actually saved. */
function final_name_ext(array $in): ?string
{
    $ext = trim((string)($in['name_ext'] ?? ''));
    if ($ext === 'Other') {
        return trim((string)($in['name_ext_other'] ?? ''));   // saved exactly as typed
    }
    return $ext === '' ? null : $ext;
}

/**
 * Validates the whole registration form. Returns [field_name => message].
 * Empty array = valid. Uniqueness checks (ID, email, username) are done
 * in register.php because they need the database.
 */
function validate_registration(array $in): array
{
    $e = [];
    $t = fn(string $k): string => trim((string)($in[$k] ?? ''));

    $set = function (string $field, ?string $msg) use (&$e): void {
        if ($msg !== null) {
            $e[$field] = $msg;
        }
    };

    $set('id_number',   v_id_number($t('id_number')));
    $set('first_name',  v_name($t('first_name'), 'First Name', true));
    $set('middle_name', v_name($t('middle_name'), 'Middle Name', false));
    $set('family_name', v_name($t('family_name'), 'Family Name', true));

    $ext = $t('name_ext');
    if (!in_array($ext, ['', 'Jr.', 'Sr.', 'Other'], true)) {
        $e['name_ext'] = 'Please select a valid name extension.';
    } elseif ($ext === 'Other' && !preg_match('/^(I{1,3}|IV|V|VI{1,3}|IX|X)$/', $t('name_ext_other'))) {
        $e['name_ext_other'] = 'Name Extension must be a Roman numeral from I to X.';
    }

    $set('birthdate', v_birthdate($t('birthdate')));

    // Address (handout 4.7)
    $purok = $t('purok_street');
    if ($purok === '') {
        $e['purok_street'] = 'Purok / Street is required.';
    } elseif (preg_match('/\s{2,}/', $purok)) {
        $e['purok_street'] = 'Double space is not allowed.';
    } elseif (!preg_match('/^[A-Za-z0-9 ]+$/', $purok)) {
        $e['purok_street'] = 'Purok / Street may contain letters, digits and spaces only.';
    } elseif (strlen($purok) < 3 || strlen($purok) > 50) {
        $e['purok_street'] = 'Purok / Street must be 3 to 50 characters.';
    }
    $set('barangay',     v_words($t('barangay'), 'Barangay', true, 2, 50, false));
    $set('municipality', v_words($t('municipality'), 'Municipality / City', true, 2, 50, false));
    $set('province',     v_words($t('province'), 'Province', true, 2, 50, false));
    $set('country',      v_words($t('country'), 'Country', true, 2, 50, false));
    if (!preg_match('/^\d{4}$/', $t('zip_code'))) {
        $e['zip_code'] = 'ZIP Code must be exactly 4 digits.';
    }

    $set('email',    v_email($t('email')));
    $set('username', v_username($t('username')));

    $pw = (string)($in['password'] ?? '');
    $set('password', v_password($pw));
    if (!isset($e['password']) && $pw !== (string)($in['password2'] ?? '')) {
        $e['password2'] = 'Passwords do not match.';
    }

        // Each person picks 3 DIFFERENT questions from the bank, and answers each one.
    $bank   = auth_question_bank();
    $picked = [];
    for ($i = 1; $i <= 3; $i++) {
        $q = $t("question_$i");
        if (!ctype_digit($q) || !isset($bank[(int)$q])) {
            $e["question_$i"] = 'Please choose a question.';
        } elseif (in_array((int)$q, $picked, true)) {
            $e["question_$i"] = 'Please choose three different questions.';
        } else {
            $picked[] = (int)$q;
        }
        $set("answer_$i", v_answer($t("answer_$i")));
    }

    $set('emergency_contact', v_emergency_contact($t('emergency_contact')));
    $set('fitness_goal',      v_fitness_goal($t('fitness_goal')));
    $set('start_date',        v_start_date($t('start_date')));
    $set('medical_notes',     v_medical_notes($t('medical_notes')));

    if (empty($in['consent'])) {
        $e['consent'] = 'You must agree to the Privacy Notice to register.';
    }
    return $e;
}