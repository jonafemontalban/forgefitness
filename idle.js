document.addEventListener('DOMContentLoaded', function () {
    var cfg = document.getElementById('idle-config');
    var box = document.getElementById('idle-warning');
    var left = document.getElementById('idle-left');
    var stay = document.getElementById('idle-stay');
    if (!cfg || !box || !left || !stay) { return; }

    var IDLE = parseInt(cfg.getAttribute('data-seconds'), 10) || 60;   // quiet time before the warning
    var GRACE = parseInt(cfg.getAttribute('data-grace'), 10) || 15;    // countdown after the warning
    var pingUrl = cfg.getAttribute('data-ping-url');
    var logoutUrl = cfg.getAttribute('data-logout-url');
    var PING_EVERY = 5000;                                              // tell the server at most every 5 seconds

    var lastActivity = Date.now();
    var lastPing = 0;
    var warning = false;

    function logout() {
        window.location.href = logoutUrl;
    }

    // Tell the server the person is still here. The SERVER timer is the real one:
    // if this script is blocked or edited, the server still ends the session.
    function ping() {
        lastPing = Date.now();
        return fetch(pingUrl, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (r) {
                if (!r.ok || r.redirected) { throw new Error('expired'); }
                return r.json();
            })
            .then(function (d) {
                if (!d.ok) { throw new Error('expired'); }
            });
    }

    // Any movement restarts the quiet time, until the warning is showing.
    function onActivity() {
        if (warning) { return; }
        lastActivity = Date.now();
        if (lastActivity - lastPing >= PING_EVERY) {
            ping().catch(logout);
        }
    }
    ['mousemove', 'keydown', 'click', 'scroll', 'touchstart'].forEach(function (name) {
        document.addEventListener(name, onActivity, { passive: true });
    });

    function tick() {
        var idleMs = Date.now() - lastActivity;

        if (!warning && idleMs >= IDLE * 1000) {
            warning = true;                                   // 60 quiet seconds passed: show the warning
            box.classList.remove('is-hidden');
        }
        if (warning) {
            var secs = Math.ceil(((IDLE + GRACE) * 1000 - idleMs) / 1000);
            if (secs <= 0) {
                logout();                                      // countdown finished
                return;
            }
            left.textContent = secs;
        }
        setTimeout(tick, 250);
    }

    // Once the warning shows, only this button keeps the session.
    stay.addEventListener('click', function () {
        stay.disabled = true;
        ping()
            .then(function () {
                lastActivity = Date.now();
                warning = false;
                box.classList.add('is-hidden');
            })
            .catch(logout)
            .then(function () { stay.disabled = false; });
    });

    tick();
});