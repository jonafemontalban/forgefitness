document.addEventListener('DOMContentLoaded', function () {
    var btn = document.getElementById('resend-btn');
    if (!btn) { return; }
    var left = parseInt(btn.getAttribute('data-cooldown'), 10) || 0;
    var label = btn.getAttribute('data-label') || 'Resend OTP';
    var locked = btn.getAttribute('data-locked') === '1';

    function tick() {
        if (left > 0) {
            btn.disabled = true;
            btn.textContent = label + ' (' + left + 's)';
            left--;
            setTimeout(tick, 1000);
        } else if (!locked) {
            btn.disabled = false;
            btn.textContent = label;
        }
    }
    tick();
});