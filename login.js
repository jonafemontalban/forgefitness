document.addEventListener('DOMContentLoaded', function () {
    // Show / Hide password
    var toggle = document.getElementById('toggle-pw');
    var pw = document.getElementById('password');
    if (toggle && pw) {
        toggle.addEventListener('click', function () {
            var show = pw.type === 'password';
            pw.type = show ? 'text' : 'password';
            toggle.textContent = show ? 'HIDE' : 'SHOW';
        });
    }

    // Lock countdown. This is only the VISIBLE part: the server refuses log-in
    // attempts while locked, even if this button is re-enabled with browser tools.
    var box = document.getElementById('lock-countdown');
    if (!box) { return; }
    var left = parseInt(box.getAttribute('data-seconds'), 10) || 0;
    var btn = document.getElementById('login-btn');
    var reg = document.getElementById('register-link');

    function tick() {
        if (left > 0) {
            box.textContent = left + 's';
            left--;
            setTimeout(tick, 1000);
        } else {
            box.textContent = '';
            if (btn) { btn.disabled = false; }
            if (reg) {
                reg.classList.remove('link-disabled');
                reg.removeAttribute('aria-disabled');
                reg.removeAttribute('tabindex');
            }
        }
    }
    tick();
});