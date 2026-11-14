<?php
require_once __DIR__ . '/php/bootstrap.php';
require_once __DIR__ . '/php/layout.php';

require_login();  // checks the session BEFORE anything is shown
if (($_SESSION['role'] ?? '') === 'admin') {
    redirect('admin_dashboard.php');
}

$st = db()->prepare('SELECT * FROM users WHERE id_number = ?');
$st->execute([$_SESSION['user_id']]);
$u = $st->fetch();
if (!$u) {
    redirect('logout.php');
}

$ms = db()->prepare('SELECT plan_name, monthly_fee, next_due_date FROM memberships WHERE user_id = ?');
$ms->execute([$u['id_number']]);
$membership = $ms->fetch();

// Decrypt ONLY to show it to its owner (protection 13).
$emergency = decrypt_field($u['emergency_contact_enc']) ?? 'Unavailable';
$medical   = $u['medical_notes_enc'] ? (decrypt_field($u['medical_notes_enc']) ?? 'Unavailable') : 'None';

page_header('My Dashboard', 'dashboard');
?>
<div class="card">
    <h1>Welcome, <?= h($u['first_name']) ?></h1>
    <p class="sub">You are logged in as <?= h($u['username']) ?>.</p>

    <h2>Your details</h2>
    <div class="scroll">
    <table>
        <tr><th>ID Number</th><td><?= h($u['id_number']) ?></td></tr>
        <tr><th>Email</th><td><?= h($u['email']) ?></td></tr>
        <tr><th>Fitness Goal</th><td><?= h($u['fitness_goal']) ?></td></tr>
        <tr><th>Start Date</th><td><?= h($u['start_date']) ?></td></tr>
        <tr><th>Emergency Contact</th><td><?= h($emergency) ?></td></tr>
        <tr><th>Medical Notes</th><td><?= h($medical) ?></td></tr>
    </table>
    </div>
</div>

<div class="card">
    <h2>Membership</h2>
    <?php if ($membership): ?>
        <p><?= h($membership['plan_name']) ?> - PHP <?= h(number_format((float)$membership['monthly_fee'], 2)) ?> per month.
           Next due: <?= h(date('M j, Y', strtotime($membership['next_due_date']))) ?></p>
    <?php else: ?>
        <p class="sub">No plan has been assigned to you yet.</p>
    <?php endif; ?>
</div>
<?php page_footer(); ?>