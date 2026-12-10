/* =====================================================================
   ShopVerse - assets/js/checkout.js
   3-step checkout: validation per step, live shipping fee by state (no reload),
   payment-method switching, review summary. The server re-validates everything.
   Without JavaScript all three panels simply show at once and the form still works.
   ===================================================================== */
(function () {
  'use strict';
  var A = window.SVApp;
  if (!A) return;

  document.addEventListener('DOMContentLoaded', function () {
    var form = A.$('#checkoutForm');
    if (!form) return;

    var cfg = window.SV_CHECKOUT || { methods: {}, startStep: 1 };
    var panels = A.$$('.step-panel', form), nav = A.$$('#stepsNav li'), cur = 1;
    form.classList.add('steps-on');

    /* ---------- step navigation ---------- */
    function go(n) {
      cur = n;
      panels.forEach(function (p) { p.classList.toggle('current', parseInt(p.dataset.step, 10) === n); });
      nav.forEach(function (li) {
        var i = parseInt(li.dataset.stepInd, 10);
        li.classList.toggle('active', i === n); li.classList.toggle('done', i < n);
      });
      if (n === 3) fillReview();
      var top = form.getBoundingClientRect().top + window.scrollY - 150; window.scrollTo({ top: Math.max(0, top), behavior: 'smooth' });
    }
    nav.forEach(function (li) { li.addEventListener('click', function () { var i = parseInt(li.dataset.stepInd, 10); if (i < cur) go(i); }); });
    A.$$('[data-next]', form).forEach(function (b) { b.addEventListener('click', function () { if (validateStep(cur)) go(cur + 1); }); });
    A.$$('[data-prev]', form).forEach(function (b) { b.addEventListener('click', function () { go(cur - 1); }); });
    A.$$('[data-goto]', form).forEach(function (b) { b.addEventListener('click', function () { go(parseInt(b.dataset.goto, 10)); }); });

    /* ---------- validation ---------- */
    function setErr(el, msg) {
      var holder = el.closest('.form-group') || el.parentNode;
      A.$$('.js-err', holder).forEach(function (x) { x.remove(); });
      el.classList.toggle('is-invalid', !!msg);
      if (msg) {
        var s = document.createElement('span'); s.className = 'field-error js-err'; s.setAttribute('role', 'alert'); s.textContent = msg;
        var note = A.$('.delivery-note', holder); if (note) holder.insertBefore(s, note); else holder.appendChild(s);
      }
    }
    var rules = {
      full_name: function (v) { return v.trim().length >= 3 && /\s/.test(v.trim()) ? '' : 'Enter your first and last name.'; },
      email: function (v) { return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v.trim()) ? '' : 'Enter a valid email address.'; },
      phone: function (v) { return /^(?:\+?234|0)[789][01]\d{8}$/.test(v.replace(/[\s-]/g, '')) ? '' : 'Enter a valid Nigerian phone number, e.g. 08031234567.'; },
      address: function (v) { return v.trim().length >= 8 ? '' : 'Enter your full delivery address (house number and street).'; },
      city: function (v) { return v.trim().length >= 2 ? '' : 'Enter your city or town.'; },
      state: function (v) { return v ? '' : 'Select your state.'; }
    };
    function validateStep(n) {
      var ok = true, firstBad = null;
      if (n === 1) {
        Object.keys(rules).forEach(function (name) {
          var el = form.elements[name], msg = rules[name](el.value); setErr(el, msg);
          if (msg) { ok = false; firstBad = firstBad || el; }
        });
      } else if (n === 2) {
        if (!A.$('input[name=payment_method]:checked', form)) { A.toast('Please choose a payment method.', 'error'); ok = false; }
      }
      if (firstBad) firstBad.focus();
      return ok;
    }
    Object.keys(rules).forEach(function (name) {
      var el = form.elements[name]; if (!el) return;
      el.addEventListener('blur', function () { if (el.value !== '' || el.classList.contains('is-invalid')) setErr(el, rules[name](el.value)); });
      el.addEventListener('input', function () { if (el.classList.contains('is-invalid')) setErr(el, rules[name](el.value)); });
    });

    /* ---------- saved addresses ---------- */
    var saved = A.$('#savedAddress');
    if (saved) saved.addEventListener('change', function () {
      var o = saved.options[saved.selectedIndex]; if (!o.value) return;
      form.elements.full_name.value = o.dataset.name; form.elements.phone.value = o.dataset.phone;
      form.elements.address.value = o.dataset.address; form.elements.city.value = o.dataset.city;
      form.elements.state.value = o.dataset.state; refreshSummary();
    });

    /* ---------- live shipping fee (AJAX, no reload) ---------- */
    var ctl = null;
    function method() { var m = A.$('input[name=payment_method]:checked', form); return m ? m.value : ''; }
    function refreshSummary() {
      var state = form.elements.state.value, note = A.$('#deliveryNote');
      if (ctl) ctl.abort(); ctl = window.AbortController ? new AbortController() : null;
      fetch(window.SV.baseUrl + '/api/shipping.php?state=' + encodeURIComponent(state) + '&method=' + encodeURIComponent(method()),
            { credentials: 'same-origin', signal: ctl ? ctl.signal : undefined })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (!d.success) { note.textContent = d.message || ''; return; }
          var s = d.summary;
          A.$$('[data-sum]').forEach(function (el) { var v = s.fmt[el.dataset.sum]; if (v !== undefined) el.textContent = v; });
          var cod = A.$('#codRow'); if (cod) cod.hidden = !(method() === 'cod' && s.has_state);
          var tn = A.$('#totalNote'); if (tn) tn.textContent = s.has_state ? '' : 'Select your state to see the delivery fee.';
          note.innerHTML = d.zone ? '<i class="fa-solid fa-truck-fast"></i> ' + A.escapeHtml(d.zone.text) + (d.zone.is_free ? ' &middot; free shipping' : '') : '';
          updatePlaceLabel();
        })
        .catch(function () { /* aborted/offline: totals stay as they were */ });
    }
    form.elements.state.addEventListener('change', refreshSummary);

    /* ---------- payment methods ---------- */
    function updatePlaceLabel() {
      var m = method(), total = (A.$('[data-sum="total"]') || {}).textContent || '';
      A.$('#placeLabel').textContent = (m === 'paystack' || m === 'flutterwave') ? 'Pay ' + total + ' securely' : 'Place order';
    }
    function onMethod() {
      A.$$('.method', form).forEach(function (l) { l.classList.toggle('selected', A.$('input', l).checked); });
      A.$('#bankBox').hidden = method() !== 'bank_transfer';
      refreshSummary(); updatePlaceLabel();
    }
    A.$$('input[name=payment_method]', form).forEach(function (r) { r.addEventListener('change', onMethod); });

    /* ---------- review ---------- */
    function fillReview() {
      var f = form.elements;
      A.$('#rvAddress').textContent = f.full_name.value + '\n' + f.address.value + '\n' + f.city.value + ', ' + f.state.value + '\n' + f.phone.value;
      A.$('#rvDelivery').textContent = (A.$('#deliveryNote').textContent || '').trim();
      A.$('#rvMethod').textContent = cfg.methods[method()] || '';
      updatePlaceLabel();
    }

    /* ---------- submit ---------- */
    form.addEventListener('submit', function (e) {
      if (!validateStep(1)) { e.preventDefault(); go(1); return; }
      if (!validateStep(2)) { e.preventDefault(); go(2); return; }
      var terms = form.elements.terms;
      if (!terms.checked) { e.preventDefault(); A.toast('Please accept the terms to place your order.', 'error'); go(3); return; }
      var btn = A.$('#placeOrder'); btn.classList.add('is-loading'); btn.setAttribute('aria-disabled', 'true');   // block double-submit
      form.addEventListener('submit', function (ev) { ev.preventDefault(); }, { once: true });
    });

    /* ---------- start ---------- */
    go(cfg.startStep || 1);
    onMethod();
    window.scrollTo(0, 0);
  });
})();
