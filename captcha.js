document.addEventListener('DOMContentLoaded', function () {
    var img = document.getElementById('captcha-img');
    var btn = document.getElementById('captcha-refresh');
    if (!img || !btn) { return; }
    btn.addEventListener('click', function () {
        img.src = img.getAttribute('data-src') + '?t=' + Date.now();
    });
});