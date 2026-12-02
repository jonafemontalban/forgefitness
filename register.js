document.addEventListener('DOMContentLoaded', function () {
    'use strict';

    var form = document.getElementById('register-form');
    var cfg = document.getElementById('reg-config');
    if (!form || !cfg) { return; }

    var NAME_MAX = parseInt(cfg.getAttribute('data-name-max'), 10);
    var USER_MIN = parseInt(cfg.getAttribute('data-username-min'), 10);
    var USER_MAX = parseInt(cfg.getAttribute('data-username-max'), 10);
    var PW_MIN = parseInt(cfg.getAttribute('data-password-min'), 10);
    var PW_MAX = parseInt(cfg.getAttribute('data-password-max'), 10);
    var CHECK_URL = cfg.getAttribute('data-check-url');

    /* ---------- small helpers ---------- */

    function el(name) { return form.elements[name]; }

    function val(name) {
        var e = el(name);
        if (!e) { return ''; }
        return e.type === 'password' ? e.value : e.value.trim();
    }

    function errorBox(name) {
        return form.querySelector('[data-error-for="' + name + '"]');
    }

    function showError(name, msg) {
        var box = errorBox(name);
        if (box) { box.textContent = msg; }
        var e = el(name);
        if (e && e.setAttribute) {
            if (msg) { e.setAttribute('aria-invalid', 'true'); } else { e.removeAttribute('aria-invalid'); }
        }
    }

    function pad(n) { return (n < 10 ? '0' : '') + n; }

    function todayStr() {
        var d = new Date();
        return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
    }

    /* Age in years, or null if the text is not a real date (same idea as calc_age in PHP). */
    function calcAge(ymd) {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(ymd)) { return null; }
        var y = parseInt(ymd.slice(0, 4), 10);
        var m = parseInt(ymd.slice(5, 7), 10);
        var d = parseInt(ymd.slice(8, 10), 10);
        var dt = new Date(y, m - 1, d);
        if (dt.getFullYear() !== y || dt.getMonth() !== m - 1 || dt.getDate() !== d) { return null; }
        var t = new Date();
        var age = t.getFullYear() - y;
        if (t.getMonth() < m - 1 || (t.getMonth() === m - 1 && t.getDate() < d)) { age--; }
        return age;
    }

    /* Names and address parts. Same order and same messages as v_words() in PHP. */
    function words(v, label, required, min, max, noTriple, capMsg) {
        if (v === '') { return required ? label + ' is required.' : ''; }
        if (/\s{2,}/.test(v)) { return 'Double space is not allowed.'; }
        if (/\d/.test(v)) { return 'Numbers are not allowed in ' + label + '.'; }
        if (/[^\p{L} ]/u.test(v)) { return 'Special characters are not allowed in ' + label + '.'; }
        if (v.length < min) { return label + ' must be at least ' + min + ' characters.'; }
        if (v.length > max) { return label + ' must not exceed ' + max + ' characters.'; }
        if (noTriple && /(\p{L})\1\1/iu.test(v)) { return 'Three consecutive identical letters are not allowed.'; }
        if (v.toUpperCase() === v && /\p{L}{2,}/u.test(v)) { return 'Do not use all capital letters.'; }
        var parts = v.split(' ');
        for (var i = 0; i < parts.length; i++) {
            if (!/^\p{Lu}\p{Ll}*$/u.test(parts[i])) {
                return capMsg || 'First letter of each word in ' + label + ' must be capital, the rest small.';
            }
        }
        return '';
    }

    function personName(name, label, required) {
        return words(val(name), label, required, 2, NAME_MAX, true, 'First letter of your name must be capital.');
    }

    function strength(p) {
        var types = (/[a-z]/.test(p) ? 1 : 0) + (/[A-Z]/.test(p) ? 1 : 0) +
                    (/\d/.test(p) ? 1 : 0) + (/[^A-Za-z0-9]/.test(p) ? 1 : 0);
        if (p.length >= PW_MIN + 3 && types === 4) { return 'Strong'; }
        if (p.length >= PW_MIN && types >= 3) { return 'Medium'; }
        return 'Weak';
    }
            /* The three questions must each be chosen, and all different (same rule as validation.php). */
    function question(name) {
        var v = val(name);
        if (v === '') { return 'Please choose a question.'; }
        var same = ['question_1', 'question_2', 'question_3'].filter(function (n) { return val(n) === v; });
        return same.length > 1 ? 'Please choose three different questions.' : '';
    }
    function answer(name) {
        var v = val(name);
        if (v === '') { return 'Answer is required.'; }
        if (/\s{2,}/.test(v)) { return 'Double space is not allowed.'; }
        if (!/^[A-Za-z ]+$/.test(v)) { return 'Answer may contain letters and spaces only.'; }
        if (v.length < 2 || v.length > 50) { return 'Answer must be 2 to 50 characters.'; }
        return '';
    }

    /* ---------- username availability ---------- */

    var uname = { checked: '', taken: false, timer: null };

    function usernameFormat(v) {
        if (v === '') { return 'Username is required.'; }
        if (!/^[A-Za-z]/.test(v)) { return 'Username must start with a letter.'; }
        if (!/^[A-Za-z0-9]+$/.test(v)) { return 'Username may contain letters and digits only.'; }
        if (v.length < USER_MIN || v.length > USER_MAX) {
            return 'Username must be ' + USER_MIN + ' to ' + USER_MAX + ' characters.';
        }
        return '';
    }

    function statusBox() {
        var box = document.getElementById('status-username');
        if (!box) {
            box = document.createElement('p');
            box.id = 'status-username';
            box.className = 'status-ok';
            var err = errorBox('username');
            err.parentNode.insertBefore(box, err);
        }
        return box;
    }

    function checkUsername() {
        var v = val('username');
        var status = statusBox();
        status.textContent = '';
        if (usernameFormat(v) !== '') { return; }
        status.textContent = 'Checking...';
        fetch(CHECK_URL + '?u=' + encodeURIComponent(v), {
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' }
        }).then(function (r) { return r.json(); }).then(function (d) {
            if (val('username') !== v) { return; }   // the person kept typing: ignore this answer
            if (d.available === true) {
                uname.checked = v; uname.taken = false;
                status.textContent = 'Username is available.';
                showError('username', '');
            } else if (d.available === false) {
                uname.checked = v; uname.taken = true;
                status.textContent = '';
                showError('username', 'This username is already taken.');
            } else {
                status.textContent = '';
            }
        }).catch(function () { status.textContent = ''; });   // the server still checks on submit
    }

    /* ---------- one validator per field, in the same order as the form ---------- */

    var V = {
        id_number: function () {
            return /^\d{4}-\d{4}$/.test(val('id_number')) ? '' : 'ID Number must follow the format xxxx-xxxx.';
        },
        first_name: function () { return personName('first_name', 'First Name', true); },
        middle_name: function () { return personName('middle_name', 'Middle Name', false); },
        family_name: function () { return personName('family_name', 'Family Name', true); },
        name_ext_other: function () {
            if (val('name_ext') !== 'Other') { return ''; }
            return /^(I{1,3}|IV|V|VI{1,3}|IX|X)$/.test(val('name_ext_other'))
                ? '' : 'Name Extension must be a Roman numeral from I to X.';
        },
        birthdate: function () {
            var v = val('birthdate');
            var age = calcAge(v);
            if (age === null) { return 'Please enter a valid birthdate.'; }
            if (v > todayStr()) { return 'Birthdate cannot be in the future.'; }
            if (age < 18) { return 'You must be at least 18 years old to register.'; }
            return '';
        },
        purok_street: function () {
            var v = val('purok_street');
            if (v === '') { return 'Purok / Street is required.'; }
            if (/\s{2,}/.test(v)) { return 'Double space is not allowed.'; }
            if (!/^[A-Za-z0-9 ]+$/.test(v)) { return 'Purok / Street may contain letters, digits and spaces only.'; }
            if (v.length < 3 || v.length > 50) { return 'Purok / Street must be 3 to 50 characters.'; }
            return '';
        },
        barangay: function () { return words(val('barangay'), 'Barangay', true, 2, 50, false, null); },
        municipality: function () { return words(val('municipality'), 'Municipality / City', true, 2, 50, false, null); },
        province: function () { return words(val('province'), 'Province', true, 2, 50, false, null); },
        country: function () { return words(val('country'), 'Country', true, 2, 50, false, null); },
        zip_code: function () {
            return /^\d{4}$/.test(val('zip_code')) ? '' : 'ZIP Code must be exactly 4 digits.';
        },
        email: function () {
            var v = val('email');
            if (v === '' || v.length > 100 || /\s/.test(v) || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)) {
                return 'Please enter a valid email address.';
            }
            return '';
        },
        username: function () {
            var v = val('username');
            var base = usernameFormat(v);
            if (base !== '') { return base; }
            if (uname.checked === v && uname.taken) { return 'This username is already taken.'; }
            return '';
        },
        password: function () {
            var p = val('password');
            if (p.length < PW_MIN) { return 'Password must be at least ' + PW_MIN + ' characters.'; }
            if (p.length > PW_MAX) { return 'Password must not exceed ' + PW_MAX + ' characters.'; }
            if (strength(p) === 'Weak') { return 'Password is too weak. Use upper and lower case letters, numbers and symbols.'; }
            return '';
        },
        password2: function () {
            return val('password') === val('password2') ? '' : 'Passwords do not match.';
        },
        question_1: function () { return question('question_1'); },
        question_2: function () { return question('question_2'); },
        question_3: function () { return question('question_3'); },
        answer_1: function () { return answer('answer_1'); },
        answer_2: function () { return answer('answer_2'); },
        answer_3: function () { return answer('answer_3'); },
        emergency_contact: function () {
            return /^09\d{9}$/.test(val('emergency_contact')) ? '' : 'Contact number must be 11 digits and start with 09.';
        },
        fitness_goal: function () {
            return val('fitness_goal') !== '' ? '' : 'Please select a valid fitness goal.';
        },
        start_date: function () {
            var v = val('start_date');
            if (calcAge(v) === null) { return 'Please enter a valid start date.'; }
            var max = new Date();
            max.setFullYear(max.getFullYear() + 1);
            var maxStr = max.getFullYear() + '-' + pad(max.getMonth() + 1) + '-' + pad(max.getDate());
            if (v < todayStr() || v > maxStr) { return 'Start date must be from today up to one year ahead.'; }
            return '';
        },
        medical_notes: function () {
            var v = val('medical_notes');
            if (v === '') { return ''; }
            if (v.length > 100) { return 'Medical notes must not exceed 100 characters.'; }
            if (!/^[A-Za-z, ]+$/.test(v)) { return 'Medical notes may contain letters, commas and spaces only.'; }
            return '';
        },
        captcha: function () {
            return val('captcha') !== '' ? '' : 'Please enter the security code.';
        },
        consent: function () {
            var c = el('consent');
            return c && c.checked ? '' : 'You must agree to the Privacy Notice to register.';
        }
    };

    function validateField(name) {
        if (!V[name]) { return true; }
        var msg = V[name]();
        showError(name, msg);
        return msg === '';
    }

    /* ---------- live helpers ---------- */

    var ageBox = document.getElementById('age_display');
    function updateAge() {
        if (!ageBox) { return; }
        var a = calcAge(val('birthdate'));
        ageBox.value = (a !== null && a >= 0) ? a + ' years old' : '';
    }

    function toggleOther() {
        var other = el('name_ext_other');
        if (!other) { return; }
        var wrap = other.closest('.field');
        var show = val('name_ext') === 'Other';
        if (wrap) { wrap.classList.toggle('is-hidden', !show); }
        if (!show) { other.value = ''; showError('name_ext_other', ''); }
    }

    function hasError(name) {
        var box = errorBox(name);
        return !!(box && box.textContent !== '');
    }

    /* ---------- events ---------- */

    form.addEventListener('input', function (e) {
        var name = e.target.name;
        if (!name) { return; }

                if (name === 'id_number') {
            var raw = e.target.value;
            var d = raw.replace(/\D/g, '').slice(0, 8);
            if (d.length > 4) {
                d = d.slice(0, 4) + '-' + d.slice(4);
            } else if (d.length === 4 && /-$/.test(raw)) {
                d = d + '-';   // keep the dash the person just typed
            }
            e.target.value = d;
        }
        if (name === 'emergency_contact') { e.target.value = e.target.value.replace(/\D/g, '').slice(0, 11); }
        if (name === 'zip_code') { e.target.value = e.target.value.replace(/\D/g, '').slice(0, 4); }
        if (name === 'birthdate') { updateAge(); }

        if (name === 'username') {
            uname.taken = false;
            statusBox().textContent = '';
            clearTimeout(uname.timer);
            uname.timer = setTimeout(checkUsername, 500);
        }

        // Once an error is showing, keep it up to date while the person fixes it.
        if (hasError(name)) { validateField(name); }
        if (name === 'password' && val('password2') !== '') { validateField('password2'); }
    });

    form.addEventListener('change', function (e) {
        var name = e.target.name;
        if (!name) { return; }
        if (name === 'name_ext') { toggleOther(); }
                if (name === 'birthdate') { updateAge(); }
        validateField(name);
        if (name.indexOf('question_') === 0) {
            // changing one question can fix or break the other two
            ['question_1', 'question_2', 'question_3'].forEach(function (n) {
                if (n !== name && val(n) !== '') { validateField(n); }
            });
        }
    });

    form.addEventListener('focusout', function (e) {
        var name = e.target.name;
        if (!name || name === 'website') { return; }
        if (name === 'username') {
            clearTimeout(uname.timer);
            if (usernameFormat(val('username')) === '') { checkUsername(); }
        }
        validateField(name);
        if (name === 'password' && val('password2') !== '') { validateField('password2'); }
    });

    form.addEventListener('submit', function (e) {
        var first = null;
        Object.keys(V).forEach(function (name) {
            if (!validateField(name) && first === null) { first = el(name); }
        });
        if (first) {
            e.preventDefault();
            first.focus();
        }
        // The server checks everything again, so a script that was turned off changes nothing.
    });

    toggleOther();
    updateAge();
});