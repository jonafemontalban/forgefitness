<?php
/**
 * create_admin.php - creates the admin account straight in the database.
 * Command line only (handout 13.1: never through the registration form).
 *
 * Usage:
 *   php scripts/create_admin.php ID_NUMBER USERNAME EMAIL PASSWORD
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit('Page Not Found');
}

require_once __DIR__ . '/../php/bootstrap.php';
require_once __DIR__ . '/../php/validation.php';

[$self, $id, $username, $email, $password] = array_pad($argv, 5, '');

$problems = array_filter([
    v_id_number($id),
    v_username($username),
    v_email($email),
    v_password($password),
]);
if ($id === '' || $problems) {
    echo "Usage: php scripts/create_admin.php ID_NUMBER USERNAME EMAIL PASSWORD\n";
    foreach ($problems as $p) {
        echo " - $p\n";
    }
    exit(1);
}

$pdo = db();
$st = $pdo->prepare('SELECT 1 FROM users WHERE id_number = ? OR username = ? OR email = ?');
$st->execute([$id, $username, $email]);
if ($st->fetchColumn()) {
    echo "That ID number, username or email already exists.\n";
    exit(1);
}

$hash = password_hash($password, PASSWORD_DEFAULT);
$pdo->beginTransaction();
$pdo->prepare(
    'INSERT INTO users (id_number, first_name, middle_name, family_name, name_ext, birthdate,
        purok_street, barangay, municipality, province, country, zip_code, email, username,
        password_hash, emergency_contact_enc, fitness_goal, start_date, medical_notes_enc,
        role, is_verified, consent_at)
     VALUES (?,?,NULL,?,NULL,?,?,?,?,?,?,?,?,?,?,?,?,?,NULL,?,?,NOW())'
)->execute([
    $id, 'Site', 'Admin', '1990-01-01',
    'Admin Office', 'Poblacion', 'Cabadbaran', 'Agusan del Norte', 'Philippines', '8605',
    $email, $username, $hash,
    encrypt_field('09000000000'),
    'General Fitness', date('Y-m-d'),
    'admin', 1,
]);

// The admin can use Forgot Password too, so the three seeded questions get a known answer.
$ins = $pdo->prepare('INSERT INTO auth_answers (user_id, question_no, answer_hash) VALUES (?,?,?)');
foreach (seed()['auth_questions'] as $qn) {
    $ins->execute([$id, $qn, password_hash('admin', PASSWORD_DEFAULT)]);
}
$pdo->prepare('INSERT INTO password_history (user_id, password_hash, created_at) VALUES (?,?,NOW())')
    ->execute([$id, $hash]);
$pdo->commit();

echo "Admin created.\nUsername: $username\nSecurity answer for all 3 questions: admin\n";
