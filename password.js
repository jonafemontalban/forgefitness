document.addEventListener('DOMContentLoaded', function () {
    // Show / Hide for every password field that has a toggle button
    var toggles = document.querySelectorAll('.toggle-pw[data-target]');
    toggles.forEach(function (btn) {
        btn.addEventListener('click', function () {
            var input = document.getElementById(btn.getAttribute('data-target'));
            if (!input) { return; }
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.textContent = show ? 'HIDE' : 'SHOW';
        });
    });

    // Weak / Medium / Strong meter. Same rules as the server (php/validation.php).
    // The server still decides: this is only for the person typing.
    var rules = document.getElementById('pw-rules');
    var pw = document.getElementById('password');
    var bar = document.getElementById('meter-bar');
    var label = document.getElementById('meter-label');
    if (!rules || !pw || !bar || !label) { return; }
    var min = parseInt(rules.getAttribute('data-min'), 10) || 8;

    pw.addEventListener('input', function () {
        var p = pw.value;
        if (p === '') {
            bar.className = 'meter-bar';
            label.textContent = '';
            return;
        }
        var types = (/[a-z]/.test(p) ? 1 : 0) + (/[A-Z]/.test(p) ? 1 : 0) +
                    (/\d/.test(p) ? 1 : 0) + (/[^A-Za-z0-9]/.test(p) ? 1 : 0);
        var level = 'weak';
        if (p.length >= min + 3 && types === 4) { level = 'strong'; }
        else if (p.length >= min && types >= 3) { level = 'medium'; }
        bar.className = 'meter-bar ' + level;
        label.textContent = level.charAt(0).toUpperCase() + level.slice(1);
    });
});