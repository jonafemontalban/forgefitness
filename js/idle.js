document.addEventListener('DOMContentLoaded', function () {
    var cfg = document.getElementById('idle-config');
    var box = document.getElementById('idle-warning');
    var left = document.getElementById('idle-left');
    var stay = document.getElementById('idle-stay');
    if (!cfg || !box || !left || !stay) { return; }

    var total = parseInt(cfg.getAttribute('data-seconds'), 10);
    var pingUrl = cfg.getAttribute('data-ping-url');
    var logoutUrl = cfg.getAttribute('data-logout-url');
    var WARN_AT = Math.min(60, Math.floor(total / 3));  // warn in the last third (5 seconds when total is 15)                                   // warn one minute before
    var deadline = Date.now() + total * 1000;           // when the server will call us idle

    function tick() {
        var secs = Math.ceil((deadline - Date.now()) / 1000);
        if (secs <= 0) {
            window.location.href = logoutUrl;           // automatic log-out
            return;
        }
        if (secs <= WARN_AT) {
            box.classList.remove('is-hidden');
            left.textContent = secs;
        }
        setTimeout(tick, 500);
    }

    stay.addEventListener('click', function () {
        stay.disabled = true;
        fetch(pingUrl, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (r) {
                if (!r.ok || r.redirected) { throw new Error('expired'); }
                return r.json();
            })
            .then(function (d) {
                if (!d.ok) { throw new Error('expired'); }
                deadline = Date.now() + total * 1000;   // the server timer was refreshed too
                box.classList.add('is-hidden');
            })
            .catch(function () { window.location.href = logoutUrl; })
            .then(function () { stay.disabled = false; });
    });

    tick();
});