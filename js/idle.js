document.addEventListener('DOMContentLoaded', function () {
    var cfg = document.getElementById('idle-config');
    var box = document.getElementById('idle-warning');
    var left = document.getElementById('idle-left');
    var stay = document.getElementById('idle-stay');
    if (!cfg || !box || !left || !stay) { return; }

    var total = parseInt(cfg.getAttribute('data-seconds'), 10);
    var pingUrl = cfg.getAttribute('data-ping-url');
    var logoutUrl = cfg.getAttribute('data-logout-url');
    var WARN_AT = Math.min(60, Math.floor(total / 3));   // warn in the last third (5 s when total is 15)
    var PING_EVERY = 1000;                               // tell the server at most once a second
    var deadline = Date.now() + total * 1000;
    var lastPing = 0;
    var warning = false;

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
                deadline = Date.now() + total * 1000;
            });
    }

    // Any real movement counts as "not idle", until the warning is showing.
    function onActivity() {
        if (warning) { return; }
        deadline = Date.now() + total * 1000;
        if (Date.now() - lastPing >= PING_EVERY) {
            ping().catch(function () { window.location.href = logoutUrl; });
        }
    }
    ['mousemove', 'keydown', 'click', 'scroll', 'touchstart'].forEach(function (name) {
        document.addEventListener(name, onActivity, { passive: true });
    });

    function tick() {
        var secs = Math.ceil((deadline - Date.now()) / 1000);
        if (secs <= 0) {
            window.location.href = logoutUrl;            // automatic log-out
            return;
        }
        if (secs <= WARN_AT) {
            warning = true;
            box.classList.remove('is-hidden');
            left.textContent = secs;
        }
        setTimeout(tick, 250);
    }

    // Once the warning shows, only this button keeps the session.
    stay.addEventListener('click', function () {
        stay.disabled = true;
        ping()
            .then(function () {
                warning = false;
                box.classList.add('is-hidden');
            })
            .catch(function () { window.location.href = logoutUrl; })
            .then(function () { stay.disabled = false; });
    });

    tick();
});