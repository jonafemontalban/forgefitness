<?php
require_once __DIR__ . '/php/bootstrap.php';
require_once __DIR__ . '/php/layout.php';

page_header('Home', 'home');
?>
<div class="card">
    <h1>Welcome to Forge Fitness</h1>
    <p class="sub">24/7 access to every location, every class and every machine.</p>
    <?php if (!empty($_SESSION['user_id'])): ?>
        <p>You are logged in.</p>
        <a class="btn" href="<?= h(url('dashboard.php')) ?>">Go to my dashboard</a>
    <?php else: ?>
        <p>Create an account to manage your membership, or log in if you are already a member.</p>
        <a class="btn" href="<?= h(url('register.php')) ?>">Register</a>
    <?php endif; ?>
</div>
<?php page_footer(); ?>