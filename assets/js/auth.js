/* =====================================================================
   ShopVerse - assets/js/auth.js
   Login / register / reset pages: show-hide password, strength meter,
   confirm-password check. (The server validates everything again.)
   ===================================================================== */
(function () {
  'use strict';
  document.addEventListener('DOMContentLoaded', function () {
    var $ = function (s, c) { return (c || document).querySelector(s); };

    // show / hide password
    Array.prototype.forEach.call(document.querySelectorAll('[data-toggle-password]'), function (btn) {
      btn.addEventListener('click', function () {
        var input = $('input', btn.parentNode), show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        btn.innerHTML = '<i class="fa-regular ' + (show ? 'fa-eye-slash' : 'fa-eye') + '"></i>';
      });
    });

    // strength meter
    var pw = $('[data-pw-meter]'), meter = $('#pwStrength');
    if (pw && meter) {
      pw.addEventListener('input', function () {
        var v = pw.value, score = 0;
        if (v.length >= 8) score++;
        if (v.length >= 12) score++;
        if (/[a-z]/.test(v) && /[A-Z]/.test(v)) score++;
        if (/\d/.test(v)) score++;
        if (/[^A-Za-z0-9]/.test(v)) score++;
        if (!v) { meter.style.setProperty('--w', '0%'); meter.removeAttribute('data-label'); return; }
        var levels = [['Too weak', '#D92D20', 20], ['Weak', '#D92D20', 35], ['Fair', '#F68B1E', 55], ['Good', '#84A93B', 78], ['Strong', '#1E9E5A', 100], ['Strong', '#1E9E5A', 100]];
        var L = levels[Math.min(score, 5)];
        meter.style.setProperty('--w', L[2] + '%'); meter.style.setProperty('--c', L[1]); meter.setAttribute('data-label', L[0]);
      });
    }

    // confirm password
    var form = pw ? pw.closest('form') : null;
    var confirm = form ? $('input[name=password_confirm]', form) : null;
    if (form && confirm) {
      function check() {
        var bad = confirm.value !== '' && confirm.value !== pw.value;
        confirm.classList.toggle('is-invalid', bad);
        confirm.setCustomValidity(bad ? 'Passwords do not match' : '');
      }
      pw.addEventListener('input', check); confirm.addEventListener('input', check);
    }
  });
})();
