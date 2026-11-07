<?php
require_once "config.php";

// Admin ra ang makasulod
if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: login.php");
    exit;
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
        $err = "Invalid request. Please try again.";
    } else {
        $action = $_POST['action'] ?? '';
        $uid = (int)($_POST['user_id'] ?? 0);

        $chk = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'member'");
        $chk->execute([$uid]);
        if (!$chk->fetch()) {
            $err = "Please choose a valid member.";
        } elseif ($action === 'assign') {
            $plan = trim($_POST['plan_name'] ?? '');
            $fee  = (float)($_POST['monthly_fee'] ?? 0);
            $due  = $_POST['next_due_date'] ?? '';
            $okDate = DateTime::createFromFormat('Y-m-d', $due);
            if ($plan === '' || $fee <= 0 || !$okDate) {
                $err = "Fill in plan name, fee (more than 0), and due date.";
            } else {
                $ex = $pdo->prepare("SELECT id FROM memberships WHERE user_id = ?");
                $ex->execute([$uid]);
                if ($ex->fetch()) {
                    $pdo->prepare("UPDATE memberships SET plan_name=?, monthly_fee=?, next_due_date=? WHERE user_id=?")
                        ->execute([$plan, $fee, $due, $uid]);
                } else {
                    $pdo->prepare("INSERT INTO memberships (user_id, plan_name, monthly_fee, next_due_date) VALUES (?,?,?,?)")
                        ->execute([$uid, $plan, $fee, $due]);
                }
                $msg = "Plan saved.";
            }
        } elseif ($action === 'payment') {
            $amount = (float)($_POST['amount'] ?? 0);
            $paid   = $_POST['paid_at'] ?? '';
            $okDate = DateTime::createFromFormat('Y-m-d', $paid);
            if ($amount <= 0 || !$okDate) {
                $err = "Enter a valid amount and payment date.";
            } else {
                $pdo->prepare("INSERT INTO payments (user_id, amount, paid_at) VALUES (?,?,?)")
                    ->execute([$uid, $amount, $paid]);
                // Ipasulong ang next due date og 1 ka bulan
                $pdo->prepare("UPDATE memberships SET next_due_date = DATE_ADD(next_due_date, INTERVAL 1 MONTH) WHERE user_id = ?")
                    ->execute([$uid]);
                $msg = "Payment recorded. Next due date moved forward by 1 month.";
            }
        }
    }
}

$members = $pdo->query(
    "SELECT u.id, u.first_name, u.last_name, u.email, m.plan_name, m.monthly_fee, m.next_due_date
     FROM users u LEFT JOIN memberships m ON m.user_id = u.id
     WHERE u.role = 'member' ORDER BY u.first_name"
)->fetchAll();

$recent = $pdo->query(
    "SELECT p.amount, p.paid_at, u.first_name, u.last_name
     FROM payments p JOIN users u ON u.id = p.user_id
     ORDER BY p.paid_at DESC, p.id DESC LIMIT 10"
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin | Forge Fitness</title>
<style>
:root { color-scheme: dark; --bg:#10120f; --surface:#1a1d18; --border:#2b3027; --text:#f3f4ed; --muted:#92988a; --lime:#c7f36b; }
* { box-sizing: border-box; }
body { margin:0; background:var(--bg); color:var(--text); font-family:'Segoe UI',Arial,sans-serif; }
.wrap { max-width:1100px; margin:0 auto; padding:0 20px 50px; }
.top { display:flex; justify-content:space-between; align-items:center; height:70px; border-bottom:1px solid var(--border); }
.brand { font-weight:700; font-size:20px; } .brand span { color:var(--lime); }
.top a { color:var(--muted); text-decoration:none; font-size:13px; } .top a:hover { color:var(--lime); }
h1 { font-size:26px; margin:28px 0 4px; } .sub { color:var(--muted); font-size:13px; margin:0 0 22px; }
.grid { display:grid; grid-template-columns:1fr 1fr; gap:16px; margin-bottom:18px; }
.card { background:var(--surface); border:1px solid var(--border); border-radius:16px; padding:20px; }
.card h2 { font-size:16px; margin:0 0 14px; }
label { display:block; font-size:11px; color:var(--muted); margin:12px 0 5px; text-transform:uppercase; letter-spacing:1px; }
input, select { width:100%; padding:10px 12px; background:#121410; border:1px solid var(--border); border-radius:9px; color:var(--text); font-size:13px; }
input:focus, select:focus { outline:none; border-color:var(--lime); }
button { margin-top:16px; width:100%; padding:11px; background:var(--lime); color:#15190e; border:0; border-radius:9px; font-weight:700; cursor:pointer; }
.ok, .bad { padding:11px 14px; border-radius:10px; font-size:13px; margin-bottom:16px; }
.ok { background:#1f2b15; border:1px solid #3d5a1f; color:#c7f36b; }
.bad { background:#2d1717; border:1px solid #6b2a2a; color:#f5a3a3; }
table { width:100%; border-collapse:collapse; font-size:13px; }
th { text-align:left; color:var(--muted); font-size:11px; text-transform:uppercase; letter-spacing:1px; padding:8px 10px; border-bottom:1px solid var(--border); }
td { padding:11px 10px; border-bottom:1px solid #22261e; }
.none { color:#6f7667; }
.scroll { overflow-x:auto; }
@media (max-width:760px) { .grid { grid-template-columns:1fr; } }
</style>
</head>
<body>
<div class="wrap">
    <div class="top">
        <div class="brand">FORGE<span>.</span> Admin</div>
        <a href="logout.php">Log out</a>
    </div>

    <h1>Admin panel</h1>
    <p class="sub">Assign plans and record payments for your members.</p>

    <?php if ($msg): ?><div class="ok"><?= h($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="bad"><?= h($err) ?></div><?php endif; ?>

    <div class="grid">
        <div class="card">
            <h2>Assign / update plan</h2>
            <form method="POST">
                <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
                <input type="hidden" name="action" value="assign">
                <label>Member</label>
                <select name="user_id" required>
                    <option value="">Choose member…</option>
                    <?php foreach ($members as $m): ?>
                        <option value="<?= (int)$m['id'] ?>"><?= h($m['first_name'].' '.$m['last_name'].' ('.$m['email'].')') ?></option>
                    <?php endforeach; ?>
                </select>
                <label>Plan name</label>
                <input type="text" name="plan_name" placeholder="e.g. Monthly Unlimited" maxlength="100" required>
                <label>Monthly fee (₱)</label>
                <input type="number" name="monthly_fee" step="0.01" min="1" placeholder="1500" required>
                <label>Next due date</label>
                <input type="date" name="next_due_date" required>
                <button type="submit">Save plan</button>
            </form>
        </div>

        <div class="card">
            <h2>Record payment</h2>
            <form method="POST">
                <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
                <input type="hidden" name="action" value="payment">
                <label>Member</label>
                <select name="user_id" required>
                    <option value="">Choose member…</option>
                    <?php foreach ($members as $m): ?>
                        <option value="<?= (int)$m['id'] ?>"><?= h($m['first_name'].' '.$m['last_name'].' ('.$m['email'].')') ?></option>
                    <?php endforeach; ?>
                </select>
                <label>Amount paid (₱)</label>
                <input type="number" name="amount" step="0.01" min="1" required>
                <label>Date paid</label>
                <input type="date" name="paid_at" value="<?= date('Y-m-d') ?>" required>
                <button type="submit">Record payment</button>
            </form>
        </div>
    </div>

    <div class="card" style="margin-bottom:18px">
        <h2>Members</h2>
        <div class="scroll">
        <table>
            <tr><th>Name</th><th>Email</th><th>Plan</th><th>Fee</th><th>Next due</th></tr>
            <?php foreach ($members as $m): ?>
            <tr>
                <td><?= h($m['first_name'].' '.$m['last_name']) ?></td>
                <td><?= h($m['email']) ?></td>
                <td><?= $m['plan_name'] ? h($m['plan_name']) : '<span class="none">Not assigned</span>' ?></td>
                <td><?= $m['monthly_fee'] !== null ? '₱ '.number_format($m['monthly_fee'], 2) : '<span class="none">—</span>' ?></td>
                <td><?= $m['next_due_date'] ? h(date('M j, Y', strtotime($m['next_due_date']))) : '<span class="none">—</span>' ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        </div>
    </div>

    <div class="card">
        <h2>Latest payments</h2>
        <div class="scroll">
        <table>
            <tr><th>Member</th><th>Amount</th><th>Date</th></tr>
            <?php if (!$recent): ?>
                <tr><td colspan="3" class="none">No payments recorded yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($recent as $p): ?>
            <tr>
                <td><?= h($p['first_name'].' '.$p['last_name']) ?></td>
                <td>₱ <?= number_format($p['amount'], 2) ?></td>
                <td><?= h(date('M j, Y', strtotime($p['paid_at']))) ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        </div>
    </div>
</div>
</body>
</html>