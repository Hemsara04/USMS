/**
 * USMS Authentication pages (login, register, forgot password)
 * Password visibility toggle, strength meter, caps-lock warning and the
 * Athlete / Sports Council President switch on the registration form.
 */
(function () {
    'use strict';

    var EYE = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>';
    var EYE_OFF = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path><line x1="1" y1="1" x2="23" y2="23"></line></svg>';

    /* Password show / hide (kept global for existing inline onclick handlers) */
    window.togglePasswordVisibility = function (inputId, btn) {
        var input = document.getElementById(inputId);
        if (!input) return;
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.innerHTML = show ? EYE_OFF : EYE;
        btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    };

    /* Strength meter: length, mixed case, digits, symbols */
    function scorePassword(pw) {
        if (!pw) return 0;
        var score = 0;
        if (pw.length >= 8) score++;
        if (pw.length >= 12) score++;
        if (/[a-z]/.test(pw) && /[A-Z]/.test(pw)) score++;
        if (/\d/.test(pw) && /[^A-Za-z0-9]/.test(pw)) score++;
        if (pw.length < 8 || !/[A-Za-z]/.test(pw) || !/\d/.test(pw)) score = Math.min(score, 1);
        return Math.max(1, Math.min(4, score));
    }
    var LABELS = ['', 'Too weak — use 8+ characters with letters and numbers', 'Fair', 'Good', 'Strong'];

    document.querySelectorAll('[data-strength-for]').forEach(function (meter) {
        var input = document.getElementById(meter.getAttribute('data-strength-for'));
        var label = document.getElementById(meter.getAttribute('data-strength-label'));
        if (!input) return;
        input.addEventListener('input', function () {
            var s = input.value ? scorePassword(input.value) : 0;
            meter.setAttribute('data-score', String(s));
            if (label) label.textContent = s ? LABELS[s] : '';
        });
    });

    /* Live "passwords match" hint */
    document.querySelectorAll('[data-match-for]').forEach(function (confirm) {
        var original = document.getElementById(confirm.getAttribute('data-match-for'));
        if (!original) return;
        var check = function () {
            confirm.setCustomValidity(confirm.value && confirm.value !== original.value ? 'Passwords do not match.' : '');
        };
        confirm.addEventListener('input', check);
        original.addEventListener('input', check);
    });

    /* Caps-lock warning on password fields */
    document.querySelectorAll('input[type="password"][data-caps-warning]').forEach(function (input) {
        var warn = document.getElementById(input.getAttribute('data-caps-warning'));
        if (!warn) return;
        var update = function (e) {
            if (e.getModifierState) warn.classList.toggle('visible', e.getModifierState('CapsLock'));
        };
        input.addEventListener('keyup', update);
        input.addEventListener('keydown', update);
        input.addEventListener('blur', function () { warn.classList.remove('visible'); });
    });

    /* Registration: show only the fields relevant to the chosen role */
    var roleInputs = document.querySelectorAll('input[name="role"][type="radio"]');
    function applyRole() {
        var checked = document.querySelector('input[name="role"][type="radio"]:checked');
        var role = checked ? checked.value : 'athlete';
        document.querySelectorAll('[data-role-only]').forEach(function (el) {
            var visible = el.getAttribute('data-role-only') === role;
            el.hidden = !visible;
            el.querySelectorAll('input, select, textarea').forEach(function (field) {
                field.disabled = !visible;
            });
        });
        document.querySelectorAll('[data-role-text]').forEach(function (el) {
            var text = el.getAttribute('data-' + role + '-text');
            if (text !== null) el.textContent = text;
        });
        var title = document.querySelector('.auth-sidebar-title');
        if (title && title.dataset[role]) title.innerHTML = title.dataset[role];
    }
    if (roleInputs.length) {
        roleInputs.forEach(function (r) { r.addEventListener('change', applyRole); });
        applyRole();
    }

    /* Login: keep the "Register" link pointing at the matching registration form */
    var loginRole = document.getElementById('role');
    var registerLink = document.getElementById('register-link');
    if (loginRole && registerLink) {
        var syncLink = function () {
            registerLink.href = loginRole.value === 'president' ? 'register.php?role=president' : 'register.php';
        };
        loginRole.addEventListener('change', syncLink);
        syncLink();
    }

    /* Prevent double submission */
    document.querySelectorAll('form[data-once]').forEach(function (form) {
        form.addEventListener('submit', function () {
            var btn = form.querySelector('button[type="submit"]');
            if (btn && form.checkValidity()) {
                setTimeout(function () { btn.disabled = true; btn.textContent = btn.getAttribute('data-busy') || 'Please wait…'; }, 0);
            }
        });
    });
})();
