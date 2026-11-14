<?php
require_once __DIR__ . '/php/bootstrap.php';
require_once __DIR__ . '/php/layout.php';
require_once __DIR__ . '/php/dashboard_data.php';

require_admin();   // a normal user gets "Access denied" and ADMIN_ACCESS_DENIED is logged

// Watching the logs is itself logged (accountability).
log_event('ADMIN_VIEWED_DASHBOARD', $_SESSION['username'] ?? null, $_SESSION['user_id']);

page_header('Security Dashboard', 'dashboard', 'wide');
?>
<div id="dash-config"
     data-url="<?= h(url('admin_data.php')) ?>"
     data-login-url="<?= h(url('login.php')) ?>"></div>

<div class="card">
    <h1>Security monitoring</h1>
    <p class="sub">Read-only. Refreshes every 60 seconds. <span id="dash-updated"></span></p>
</div>

<div class="cards" id="dash-cards"></div>

<div class="card">
    <h2>Failed log-ins per hour (last 24 hours)</h2>
    <div class="bars" id="dash-bars"></div>
</div>

<div class="card">
    <h2>Top IP addresses (failures in 24 hours)</h2>
    <div class="scroll">
        <table>
            <thead><tr><th>IP address</th><th>Failures</th><th>Blocked now</th></tr></thead>
            <tbody id="dash-ips"></tbody>
        </table>
    </div>
</div>

<div class="card">
    <h2>Flags from the monitoring script</h2>
    <div class="scroll">
        <table>
            <thead><tr><th>Severity</th><th>Pattern</th><th>Target</th><th>Details</th><th>Date</th></tr></thead>
            <tbody id="dash-flags"></tbody>
        </table>
    </div>
</div>

<div class="card">
    <h2>Recent events</h2>
    <form id="dash-filter" class="filter-grid" novalidate>
        <div class="field">
            <label for="f-from">From date</label>
            <input type="date" id="f-from" name="from">
        </div>
        <div class="field">
            <label for="f-to">To date</label>
            <input type="date" id="f-to" name="to">
        </div>
        <div class="field">
            <label for="f-type">Event type</label>
            <select id="f-type" name="type">
                <option value="">All events</option>
                <?php foreach (dash_event_types() as $t): ?>
                    <option value="<?= h($t) ?>"><?= h($t) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="f-user">Username</label>
            <input type="text" id="f-user" name="user" maxlength="100">
        </div>
        <div class="field">
            <label for="f-ip">IP address</label>
            <input type="text" id="f-ip" name="ip" maxlength="45">
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn">Apply</button>
            <button type="button" id="f-reset" class="btn secondary">Reset</button>
        </div>
    </form>
    <div class="scroll">
        <table>
            <thead><tr><th>Time</th><th>Event</th><th>Username (as typed)</th><th>User ID</th><th>IP</th><th>Details</th></tr></thead>
            <tbody id="dash-events"></tbody>
        </table>
    </div>
</div>
<?php page_footer(['js/dashboard.js']); ?>