<?php
require_once "config.php";
if (empty($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
// Admin dili para dinhi
if (($_SESSION['role'] ?? '') === 'admin') {
    header("Location: admin.php");
    exit;
}

$displayName = trim($_SESSION['first_name'] ?? $_SESSION['user_name'] ?? 'Member');
if ($displayName === '') { $displayName = 'Member'; }
$nameParts = preg_split('/\s+/', $displayName);
$firstName = $nameParts[0] ?: 'Member';
$initials = '';
foreach (array_slice($nameParts, 0, 2) as $part) {
    $initials .= strtoupper(substr($part, 0, 1));
}
$initials = $initials ?: 'M';
$today = date('l, F j, Y');

// Basaha ang membership ug bayad sa database
$uid = (int)$_SESSION['user_id'];
$stmt = $pdo->prepare("SELECT plan_name, monthly_fee, next_due_date FROM memberships WHERE user_id = ? LIMIT 1");
$stmt->execute([$uid]);
$membership = $stmt->fetch();

$stmt = $pdo->prepare("SELECT amount, paid_at FROM payments WHERE user_id = ? ORDER BY paid_at DESC, id DESC LIMIT 10");
$stmt->execute([$uid]);
$payments = $stmt->fetchAll();

function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

$planName = $membership ? $membership['plan_name'] : 'Not assigned';
$feeText  = $membership ? '₱ ' . number_format($membership['monthly_fee'], 2) : '₱ —';
$dueText  = $membership ? date('M j, Y', strtotime($membership['next_due_date'])) : 'Not scheduled';
$overdue  = $membership && strtotime($membership['next_due_date']) < strtotime('today');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#10120f">
    <title>Dashboard | Forge Fitness</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Space+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root { color-scheme: dark; --bg:#10120f; --sidebar:#151713; --surface:#1a1d18; --border:#2b3027; --text:#f3f4ed; --muted:#92988a; --lime:#c7f36b; --amber:#e4bb71; --radius:18px; }
        * { box-sizing: border-box; }
        html { scroll-behavior: smooth; }
        body { margin: 0; min-height: 100vh; background: var(--bg); color: var(--text); font-family: 'DM Sans', sans-serif; -webkit-font-smoothing: antialiased; }
        a { color: inherit; text-decoration: none; }
        .sidebar { position: fixed; inset: 0 auto 0 0; z-index: 5; display: flex; width: 246px; flex-direction: column; padding: 28px 18px 20px; background: var(--sidebar); border-right: 1px solid var(--border); }
        .brand { display: flex; align-items: center; gap: 11px; padding: 1px 10px 36px; }
        .brand-mark { display: grid; width: 36px; height: 36px; place-items: center; border-radius: 11px; background: var(--lime); color: #15190e; }
        .brand-mark svg { width: 21px; height: 21px; }
        .brand-name { font: 700 19px/1 'Space Grotesk', sans-serif; letter-spacing: -.7px; }
        .brand-name span { color: var(--lime); }
        .nav-caption { padding: 0 11px 11px; color: #737a6b; font-size: 10px; font-weight: 700; letter-spacing: 1.5px; text-transform: uppercase; }
        .nav-list { display: grid; gap: 6px; }
        .nav-link { display: flex; min-height: 44px; align-items: center; gap: 12px; padding: 0 12px; border: 1px solid transparent; border-radius: 11px; color: #a6ab9f; font-size: 13px; font-weight: 600; transition: .18s ease; }
        .nav-link svg { width: 18px; height: 18px; color: #848b7c; }
        .nav-link:hover { background: #1d201a; color: var(--text); }
        .nav-link.active { border-color: #353b2d; background: #24291d; color: var(--lime); }
        .nav-link.active svg { color: var(--lime); }
        .sidebar-spacer { flex: 1; }
        .sidebar-note { margin: 0 4px 18px; padding: 15px; border: 1px solid var(--border); border-radius: 13px; background: #191c17; }
        .sidebar-note .note-title { margin: 0 0 6px; color: #e9ebdf; font-size: 12px; font-weight: 700; }
        .sidebar-note p { margin: 0; color: var(--muted); font-size: 11px; line-height: 1.55; }
        .member-mini { display: flex; align-items: center; gap: 10px; padding: 15px 8px 0; border-top: 1px solid var(--border); }
        .avatar { display: grid; flex: 0 0 auto; width: 36px; height: 36px; place-items: center; border: 1px solid #495139; border-radius: 50%; background: #29311e; color: var(--lime); font-size: 12px; font-weight: 700; }
        .member-meta { min-width: 0; flex: 1; }
        .member-name { overflow: hidden; color: #e7e9e0; font-size: 12px; font-weight: 700; text-overflow: ellipsis; white-space: nowrap; }
        .member-label { margin-top: 3px; color: var(--muted); font-size: 10px; }
        .logout-icon { display: grid; width: 32px; height: 32px; place-items: center; border-radius: 9px; color: #8d9484; transition: .18s ease; }
        .logout-icon:hover { background: #2a211e; color: #f09a82; }
        .logout-icon svg { width: 17px; height: 17px; }
        .main { min-height: 100vh; margin-left: 246px; padding: 0 42px 44px; }
        .topbar { display: flex; height: 83px; align-items: center; justify-content: space-between; border-bottom: 1px solid var(--border); }
        .breadcrumb { display: flex; align-items: center; gap: 9px; color: #808779; font-size: 12px; }
        .breadcrumb strong { color: #e5e8dc; font-weight: 600; }
        .topbar-right { display: flex; align-items: center; gap: 16px; }
        .date-label { color: #a5aa9d; font-size: 12px; }
        .top-avatar { display: none; }
        .content { width: min(100%, 1110px); margin: 0 auto; }
        .welcome { display: flex; align-items: flex-end; justify-content: space-between; gap: 20px; padding: 34px 0 25px; }
        .eyebrow { margin-bottom: 9px; color: var(--lime); font-size: 10px; font-weight: 700; letter-spacing: 1.7px; text-transform: uppercase; }
        h1, h2, h3, p { margin-top: 0; }
        h1 { margin-bottom: 7px; font: 600 clamp(25px, 3vw, 34px)/1.15 'Space Grotesk', sans-serif; letter-spacing: -1.3px; }
        .welcome p { margin: 0; color: var(--muted); font-size: 13px; }
        .status-chip { display: inline-flex; align-items: center; gap: 8px; padding: 9px 12px; border: 1px solid #53442c; border-radius: 999px; background: #282319; color: #e5c68d; font-size: 11px; font-weight: 600; white-space: nowrap; }
        .status-dot { width: 7px; height: 7px; border-radius: 50%; background: var(--amber); box-shadow: 0 0 9px #e4bb7170; }
        .status-chip.ok { border-color: #3f5a23; background: #1d2a14; color: var(--lime); }
        .status-chip.ok .status-dot { background: var(--lime); box-shadow: 0 0 9px #c7f36b70; }
        .status-chip.late { border-color: #6b3a2a; background: #2d1c17; color: #f0a58c; }
        .status-chip.late .status-dot { background: #f0a58c; box-shadow: 0 0 9px #f0a58c70; }
        .stats-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; margin-bottom: 20px; }
        .stat-card { position: relative; overflow: hidden; min-height: 132px; padding: 19px 20px; border: 1px solid var(--border); border-radius: var(--radius); background: var(--surface); }
        .stat-top { display: flex; align-items: center; justify-content: space-between; gap: 10px; }
        .stat-label { color: #a3a99a; font-size: 12px; font-weight: 500; }
        .stat-icon { display: grid; width: 32px; height: 32px; place-items: center; border: 1px solid #33392c; border-radius: 10px; color: var(--lime); }
        .stat-icon svg { width: 16px; height: 16px; }
        .stat-value { margin-top: 15px; color: var(--text); font: 600 21px/1 'Space Grotesk', sans-serif; letter-spacing: -.5px; }
        .stat-foot { margin-top: 8px; color: #818779; font-size: 11px; }
        .stat-value.muted { color: #c3c8b9; }
        .panel-grid { display: grid; grid-template-columns: minmax(0, 1.55fr) minmax(250px, .85fr); gap: 15px; align-items: stretch; }
        .panel { border: 1px solid var(--border); border-radius: var(--radius); background: var(--surface); }
        .membership-panel { position: relative; overflow: hidden; min-height: 318px; padding: 23px; }
        .membership-panel::after { position: absolute; top: -108px; right: -60px; width: 280px; height: 280px; border: 1px solid #36402b; border-radius: 50%; box-shadow: 0 0 0 25px #c7f36b05, 0 0 0 55px #c7f36b04; content: ''; pointer-events: none; }
        .panel-heading { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; }
        .section-kicker { margin-bottom: 7px; color: #899080; font-size: 10px; font-weight: 700; letter-spacing: 1.35px; text-transform: uppercase; }
        .panel h2 { margin-bottom: 0; font: 600 18px/1.25 'Space Grotesk', sans-serif; letter-spacing: -.35px; }
        .small-icon { display: grid; width: 34px; height: 34px; flex: 0 0 auto; place-items: center; border: 1px solid #343a2d; border-radius: 10px; color: var(--lime); }
        .small-icon svg { width: 17px; height: 17px; }
        .plan-content { position: relative; z-index: 1; display: grid; min-height: 218px; align-content: center; justify-items: start; padding-top: 12px; }
        .plan-badge { display: inline-flex; align-items: center; gap: 7px; margin-bottom: 14px; padding: 6px 9px; border: 1px solid #3d4433; border-radius: 7px; background: #23281c; color: #c0c7b2; font-size: 10px; font-weight: 600; }
        .plan-badge svg { width: 13px; height: 13px; color: var(--lime); }
        .plan-content h3 { max-width: 480px; margin-bottom: 8px; font: 600 clamp(22px, 2.7vw, 29px)/1.15 'Space Grotesk', sans-serif; letter-spacing: -1px; }
        .plan-content p { max-width: 445px; margin-bottom: 0; color: #a0a697; font-size: 12px; line-height: 1.7; }
        .fee-panel { min-height: 318px; padding: 23px; }
        .fee-amount { margin: 31px 0 5px; font: 600 34px/1 'Space Grotesk', sans-serif; letter-spacing: -1.2px; }
        .fee-period { color: #92998b; font-size: 11px; }
        .fee-divider { height: 1px; margin: 21px 0 17px; background: var(--border); }
        .fee-row { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-top: 13px; color: #a1a798; font-size: 11px; }
        .fee-row strong { color: #dce0d4; font-size: 11px; font-weight: 600; text-align: right; }
        .fee-help { display: flex; align-items: flex-start; gap: 8px; margin-top: 19px; padding: 11px; border: 1px solid #34382e; border-radius: 10px; background: #20231d; color: #a9af9e; font-size: 10px; line-height: 1.55; }
        .fee-help svg { width: 15px; height: 15px; flex: 0 0 auto; color: var(--lime); }
        .payments-panel { margin-top: 15px; overflow: hidden; }
        .payments-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 20px 22px; border-bottom: 1px solid var(--border); }
        .payments-head h2 { font-size: 16px; }
        .history-label { color: #858c7e; font-size: 10px; }
        .empty-state { display: flex; min-height: 121px; align-items: center; gap: 14px; padding: 20px 22px; }
        .empty-icon { display: grid; width: 42px; height: 42px; flex: 0 0 auto; place-items: center; border: 1px solid #33392d; border-radius: 13px; background: #20241b; color: #a9bd82; }
        .empty-icon svg { width: 19px; height: 19px; }
        .empty-title { margin-bottom: 5px; color: #dfe2d8; font-size: 12px; font-weight: 600; }
        .empty-copy { margin: 0; color: #92998b; font-size: 11px; line-height: 1.55; }
        .pay-row { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 15px 22px; border-bottom: 1px solid #22261e; font-size: 13px; }
        .pay-row:last-child { border-bottom: 0; }
        .pay-date { color: #a5aa9d; }
        .pay-amt { color: var(--lime); font: 600 15px/1 'Space Grotesk', sans-serif; }
        .mobile-nav { display: none; }
        @media (min-width: 1450px) { .main { padding-right: 54px; padding-left: 54px; } }
        @media (max-width: 1100px) { .sidebar { width: 218px; } .main { margin-left: 218px; padding-right: 28px; padding-left: 28px; } .panel-grid { grid-template-columns: minmax(0, 1.25fr) minmax(240px, .9fr); } }
        @media (max-width: 820px) {
            .sidebar { width: 72px; align-items: center; padding: 22px 10px 16px; }
            .brand { padding: 0 0 34px; }
            .brand-mark { width: 38px; height: 38px; }
            .brand-name, .nav-caption, .nav-link span, .sidebar-note, .member-meta, .logout-icon { display: none; }
            .nav-list { width: 100%; }
            .nav-link { justify-content: center; padding: 0; }
            .member-mini { width: 100%; justify-content: center; padding: 15px 0 0; }
            .main { margin-left: 72px; padding-right: 22px; padding-left: 22px; }
            .topbar { height: 70px; }
            .panel-grid { grid-template-columns: 1fr; }
            .membership-panel, .fee-panel { min-height: auto; }
            .plan-content { min-height: 186px; }
        }
        @media (max-width: 560px) {
            .sidebar { display: none; }
            .main { margin: 0; padding: 0 17px 86px; }
            .topbar { height: 62px; }
            .topbar-right { gap: 10px; }
            .date-label { font-size: 10px; }
            .top-avatar { display: grid; width: 30px; height: 30px; place-items: center; border-radius: 50%; background: #29311e; color: var(--lime); font-size: 10px; font-weight: 700; }
            .welcome { display: block; padding: 27px 0 20px; }
            .welcome h1 { font-size: 27px; }
            .status-chip { margin-top: 17px; }
            .stats-grid { grid-template-columns: 1fr; gap: 10px; margin-bottom: 13px; }
            .stat-card { min-height: 104px; padding: 15px 16px; }
            .stat-value { margin-top: 10px; font-size: 19px; }
            .stat-foot { margin-top: 5px; }
            .stat-icon { position: absolute; top: 15px; right: 16px; }
            .membership-panel, .fee-panel { padding: 18px; }
            .plan-content { min-height: 184px; }
            .fee-amount { margin-top: 25px; }
            .payments-head { padding: 17px 18px; }
            .empty-state { align-items: flex-start; padding: 18px; }
            .pay-row { padding: 14px 18px; }
            .mobile-nav { position: fixed; z-index: 10; right: 12px; bottom: 12px; left: 12px; display: flex; justify-content: space-around; padding: 8px; border: 1px solid #363b31; border-radius: 15px; background: #1a1d18f5; box-shadow: 0 12px 35px #0008; backdrop-filter: blur(14px); }
            .mobile-nav a { display: grid; min-width: 55px; justify-items: center; gap: 4px; padding: 4px 10px; color: #939a8b; font-size: 9px; }
            .mobile-nav a.active { color: var(--lime); }
            .mobile-nav svg { width: 17px; height: 17px; }
        }
        @media (prefers-reduced-motion: reduce) { *, *::before, *::after { scroll-behavior: auto !important; transition-duration: .01ms !important; } }
    </style>
</head>
<body>
<div class="app-shell">
    <aside class="sidebar" aria-label="Main navigation">
        <a href="#overview" class="brand" aria-label="Forge Fitness dashboard">
            <span class="brand-mark"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 8v8M7 6v12M17 6v12M20 8v8M7 12h10" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg></span>
            <span class="brand-name">FORGE<span>.</span></span>
        </a>
        <div class="nav-caption">Member space</div>
        <nav class="nav-list">
            <a class="nav-link active" href="#overview"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><rect x="3.5" y="3.5" width="7" height="7" rx="1.5" stroke="currentColor" stroke-width="1.7"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.5" stroke="currentColor" stroke-width="1.7"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.5" stroke="currentColor" stroke-width="1.7"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.5" stroke="currentColor" stroke-width="1.7"/></svg><span>Dashboard</span></a>
            <a class="nav-link" href="#membership"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 7.5h16v12H4zM4 10h16M8 15h3" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/><path d="M7 4.5h10" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg><span>My membership</span></a>
            <a class="nav-link" href="#payments"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M5 4.5h14a2 2 0 0 1 2 2v13H3v-13a2 2 0 0 1 2-2Z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><path d="M7 9h10M7 13h6M7 17h4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg><span>Payment history</span></a>
        </nav>
        <div class="sidebar-spacer"></div>
        <div class="sidebar-note"><p class="note-title">Membership support</p><p><?= $membership ? 'Questions about your plan or payments? Please ask the gym team.' : 'Your plan and fee details will show here once your membership is set up.' ?></p></div>
        <div class="member-mini">
            <span class="avatar"><?= h($initials) ?></span>
            <div class="member-meta"><div class="member-name"><?= h($displayName) ?></div><div class="member-label">Gym member</div></div>
            <a class="logout-icon" href="logout.php" aria-label="Log out" title="Log out"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M10 5H5v14h5M14 8l4 4-4 4M8 12h10" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></a>
        </div>
    </aside>

    <main class="main" id="overview">
        <header class="topbar"><div class="breadcrumb"><span>Member space</span><span aria-hidden="true">/</span><strong>Dashboard</strong></div><div class="topbar-right"><span class="date-label"><?= h($today) ?></span><span class="top-avatar" aria-hidden="true"><?= h($initials) ?></span></div></header>
        <div class="content">
            <section class="welcome" aria-labelledby="welcome-title">
                <div><div class="eyebrow">Forge Fitness &amp; Strength Club</div><h1 id="welcome-title">Hey, <?= h($firstName) ?>.</h1><p>Here’s your membership and fee overview.</p></div>
                <?php if (!$membership): ?>
                    <div class="status-chip"><span class="status-dot"></span> Membership setup needed</div>
                <?php elseif ($overdue): ?>
                    <div class="status-chip late"><span class="status-dot"></span> Payment overdue</div>
                <?php else: ?>
                    <div class="status-chip ok"><span class="status-dot"></span> Membership active</div>
                <?php endif; ?>
            </section>
            <section class="stats-grid" aria-label="Membership summary">
                <article class="stat-card"><div class="stat-top"><span class="stat-label">Membership plan</span><span class="stat-icon"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M5 5h14v14H5zM8 9h8M8 13h5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg></span></div><div class="stat-value<?= $membership ? '' : ' muted' ?>"><?= h($planName) ?></div><div class="stat-foot"><?= $membership ? 'Your current plan' : 'Your plan will appear here' ?></div></article>
                <article class="stat-card"><div class="stat-top"><span class="stat-label">Monthly membership fee</span><span class="stat-icon"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 3v18M17 7.5c0-1.7-1.9-3-4.5-3S8 5.8 8 7.5 9.5 10 12.5 10s4.5 1.3 4.5 3-1.9 3.5-4.5 3.5S8 15 8 13.5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg></span></div><div class="stat-value<?= $membership ? '' : ' muted' ?>"><?= h($feeText) ?></div><div class="stat-foot"><?= $membership ? 'Billed every month' : 'Fee not configured yet' ?></div></article>
                <article class="stat-card"><div class="stat-top"><span class="stat-label">Next payment</span><span class="stat-icon"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><rect x="4" y="5.5" width="16" height="15" rx="2" stroke="currentColor" stroke-width="1.7"/><path d="M8 3.5v4M16 3.5v4M4 10h16M8 14h3" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg></span></div><div class="stat-value<?= $membership ? '' : ' muted' ?>"><?= h($dueText) ?></div><div class="stat-foot"><?= $membership ? ($overdue ? 'This payment is past due' : 'Due date') : 'Due date appears when configured' ?></div></article>
            </section>
            <section class="panel-grid" aria-label="Membership and fee details">
                <article class="panel membership-panel" id="membership">
                    <div class="panel-heading"><div><div class="section-kicker">My membership</div><h2>Plan details</h2></div><span class="small-icon"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 8v8M7 6v12M17 6v12M20 8v8M7 12h10" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg></span></div>
                    <div class="plan-content">
                        <?php if ($membership): ?>
                            <span class="plan-badge"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="8.5" stroke="currentColor" stroke-width="1.7"/><path d="M8.5 12.5l2.5 2.5 4.5-5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg> Active plan</span>
                            <h3><?= h($membership['plan_name']) ?></h3>
                            <p>Your monthly fee is <?= h($feeText) ?>. Your next payment is due on <?= h($dueText) ?>. Please pay at the gym front desk, and your record will appear below.</p>
                        <?php else: ?>
                            <span class="plan-badge"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="8.5" stroke="currentColor" stroke-width="1.7"/><path d="M12 8v4l2.5 1.5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg> Waiting for plan setup</span>
                            <h3>Your fitness journey starts here.</h3>
                            <p>Your membership plan, access period, and fee will be displayed once the gym links a plan to your account. Please check with the gym team to get your membership details added.</p>
                        <?php endif; ?>
                    </div>
                </article>
                <article class="panel fee-panel">
                    <div class="panel-heading"><div><div class="section-kicker">Billing overview</div><h2>Membership fee</h2></div><span class="small-icon"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 7.5h16v12H4zM4 10h16M8 15h3" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg></span></div>
                    <div class="fee-amount"><?= h($feeText) ?></div><div class="fee-period"><?= $membership ? 'Monthly fee' : 'Monthly fee · not set' ?></div><div class="fee-divider"></div>
                    <div class="fee-row"><span>Plan price</span><strong><?= $membership ? h($feeText) : 'Not available' ?></strong></div><div class="fee-row"><span>Next due date</span><strong><?= h($dueText) ?></strong></div>
                    <div class="fee-help"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="1.7"/><path d="M12 11v5M12 8h.01" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"/></svg><span><?= $membership ? 'Payments are recorded by the gym team after you pay.' : 'Fee and due-date information will be available here after your membership is configured.' ?></span></div>
                </article>
            </section>
            <section class="panel payments-panel" id="payments" aria-labelledby="payments-title">
                <div class="payments-head"><div><div class="section-kicker">Your records</div><h2 id="payments-title">Recent payments</h2></div><span class="history-label">Payment history</span></div>
                <?php if ($payments): ?>
                    <?php foreach ($payments as $p): ?>
                        <div class="pay-row"><span class="pay-date"><?= h(date('F j, Y', strtotime($p['paid_at']))) ?></span><span class="pay-amt">₱ <?= number_format($p['amount'], 2) ?></span></div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="empty-state"><span class="empty-icon"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M5 4.5h14a2 2 0 0 1 2 2v13H3v-13a2 2 0 0 1 2-2Z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><path d="M7 9h10M7 13h6M7 17h4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg></span><div><div class="empty-title">No payment records yet</div><p class="empty-copy">When your membership fee payments are recorded, your dates and amounts will appear here.</p></div></div>
                <?php endif; ?>
            </section>
        </div>
    </main>
    <nav class="mobile-nav" aria-label="Mobile navigation">
        <a href="#overview" class="active"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><rect x="3.5" y="3.5" width="7" height="7" rx="1.5" stroke="currentColor" stroke-width="1.7"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.5" stroke="currentColor" stroke-width="1.7"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.5" stroke="currentColor" stroke-width="1.7"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.5" stroke="currentColor" stroke-width="1.7"/></svg>Home</a>
        <a href="#membership"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 7.5h16v12H4zM4 10h16M8 15h3" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>Plan</a>
        <a href="#payments"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M5 4.5h14a2 2 0 0 1 2 2v13H3v-13a2 2 0 0 1 2-2Z" stroke="currentColor" stroke-width="1.7"/><path d="M7 9h10M7 13h6" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>Payments</a>
        <a href="logout.php"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M10 5H5v14h5M14 8l4 4-4 4M8 12h10" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>Log out</a>
    </nav>
</div>
</body>
</html>