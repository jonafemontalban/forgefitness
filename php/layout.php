<?php
/**
 * layout.php - the layout every page uses (handout section 3).
 * Usage in a page:
 *     page_header('Register', 'register');
 *     ... your content ...
 *     page_footer(['js/register.js']);
 */

/** Header links (handout 3.2). Log-out only appears when logged in. */
function nav_links(string $page, bool $loggedIn): array
{
    if ($loggedIn) {
        return [['Home', 'index.php'], ['Log-out', 'logout.php']];
    }
    $links = [['Home', 'index.php']];
    if ($page !== 'register') {
        $links[] = ['Register', 'register.php'];
    }
    if ($page !== 'login') {
        $links[] = ['Log-in', 'login.php'];
    }
    return $links;
}

  function page_header(string $title, string $page = 'other', string $mainClass = ''): void
{
    $app      = config()['app_name'];
    $loggedIn = !empty($_SESSION['user_id']);
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= h($title) ?> | <?= h($app) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Teko:wght@600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= h(url('css/style.css')) ?>">
</head>
<body>
<div class="brand-bar"><?= h($app) ?></div>
<header class="site-header">
    <nav class="nav" aria-label="Main">
        <?php foreach (nav_links($page, $loggedIn) as [$text, $href]): ?>
            <a href="<?= h(url($href)) ?>"><?= h($text) ?></a>
        <?php endforeach; ?>
    </nav>
</header>
  <main class="container<?= $mainClass !== '' ? ' ' . h($mainClass) : '' ?>">
<?php
}

/** Closes the page. $scripts = list of files inside js/ (no inline scripts allowed). */
function page_footer(array $scripts = []): void
{
    $owner    = config()['owner_name'] ?? 'Your Name';
    $loggedIn = !empty($_SESSION['user_id']);
    ?>
</main>
<footer class="site-footer">
    &copy; <?= h(date('Y')) ?> <?= h($owner) ?>. All rights reserved.
</footer>
<?php if ($loggedIn): ?>
<div id="idle-config"
     data-seconds="<?= (int)(seed()['idle_minutes'] * 60) ?>"
     data-ping-url="<?= h(url('ping.php')) ?>"
     data-logout-url="<?= h(url('logout.php?timeout=1')) ?>"></div>
<div id="idle-warning" class="idle-warning is-hidden" role="alertdialog" aria-live="assertive">
    <p>You will be logged out in <strong id="idle-left">60</strong> seconds because of inactivity.</p>
    <button type="button" id="idle-stay" class="btn">Stay logged in</button>
</div>
<?php endif; ?>
<?php foreach ($scripts as $src): ?>
<script src="<?= h(url($src)) ?>"></script>
<?php endforeach; ?>
<?php if ($loggedIn): ?>
<script src="<?= h(url('js/idle.js')) ?>"></script>
<?php endif; ?>
</body>
</html>
<?php
}