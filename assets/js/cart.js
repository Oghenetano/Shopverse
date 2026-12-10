/* =====================================================================
   ShopVerse - assets/js/cart.js
   Cart page: AJAX quantity update, remove, promo code, delivery estimate.
   The server returns a fresh "summary" after every action; nothing is calculated here.
   ===================================================================== */
(function () {
  'use strict';
  var A = window.SVApp;
  if (!A) return;

  document.addEventListener('DOMContentLoaded', function () {
    var layout = A.$('#cartLayout');
    if (!layout) return;

    function rows() { return A.$$('.cart-row', layout); }
    function rowByKey(key) { return rows().filter(function (r) { return r.dataset.key === key; })[0]; }

    /** Paint a server summary into the page. */
    function paint(s) {
      if (!s) return;
      A.$$('[data-sum]').forEach(function (el) { var v = s.fmt[el.dataset.sum]; if (v !== undefined) el.textContent = v; });
      var dr = A.$('#discountRow'); if (dr) dr.hidden = !s.promo;

      // free-shipping progress
      var txt = A.$('#shipProgressText'), bar = A.$('#shipProgressBar');
      if (txt) txt.innerHTML = s.to_free > 0
        ? '<i class="fa-solid fa-truck-fast"></i> Add <strong>' + A.escapeHtml(s.fmt.to_free) + '</strong> more to get <strong>FREE delivery</strong>'
        : '<i class="fa-solid fa-circle-check"></i> You qualify for <strong>FREE delivery</strong>';
      if (bar) bar.style.width = s.progress + '%';

      // promo state
      var pf = A.$('#promoForm'), pa = A.$('#promoApplied'), pc = A.$('#promoCode');
      if (pf) pf.hidden = !!s.promo; if (pa) pa.hidden = !s.promo; if (pc) pc.textContent = s.promo || '';

      var dn = A.$('#deliveryNote'); if (dn) dn.textContent = s.estimated || '';
      var tn = A.$('#totalNote'); if (tn) tn.textContent = s.has_state ? '' : 'Shipping is calculated by state. Select yours above.';
      var tc = A.$('#cartTitleCount'); if (tc) tc.textContent = '(' + s.count + ' ' + (s.count === 1 ? 'item' : 'items') + ')';

      // per-line totals + server-corrected quantities
      (s.items || []).forEach(function (it) {
        var r = rowByKey(it.key); if (!r) return;
        A.$('[data-line-total]', r).textContent = it.line_total;
        A.$('[data-qty-input]', r).value = it.qty;
      });
      A.setCounter('data-cart-count', s.count);
    }

    function updateRow(row, action, qty) {
      row.classList.add('is-busy');
      return A.post('api/cart.php', { action: action, key: row.dataset.key, qty: qty }).then(function (res) {
        row.classList.remove('is-busy');
        var d = res.data;
        if (!d.success) A.toast(d.message || 'Could not update your cart', 'error');
        if (d.summary) {
          if (action === 'remove' && d.success) {
            row.remove();
            if (d.summary.count === 0) { window.location.reload(); return; }
          }
          paint(d.summary);
        }
      });
    }

    layout.addEventListener('change', function (e) {
      var inp = e.target.closest('[data-qty-input]'); if (!inp) return;
      var max = parseInt(inp.max, 10) || 10, v = Math.max(1, Math.min(max, parseInt(inp.value, 10) || 1));
      inp.value = v; updateRow(inp.closest('.cart-row'), 'update', v);
    });
    layout.addEventListener('click', function (e) {
      var rm = e.target.closest('[data-remove]'); if (!rm) return;
      updateRow(rm.closest('.cart-row'), 'remove', 0);
    });

    /* ---------- promo ---------- */
    var pform = A.$('#promoForm'), pmsg = A.$('#promoMsg');
    if (pform) pform.addEventListener('submit', function (e) {
      e.preventDefault();
      var code = A.$('#promoInput').value.trim(); pmsg.className = 'form-msg';
      if (!code) { pmsg.textContent = 'Enter a promo code.'; pmsg.classList.add('err'); return; }
      A.post('api/promo.php', { action: 'apply', code: code }).then(function (res) {
        pmsg.textContent = res.data.message || ''; pmsg.classList.add(res.data.success ? 'ok' : 'err');
        if (res.data.success) { A.$('#promoInput').value = ''; paint(res.data.summary); }
      });
    });
    var prm = A.$('#promoRemove');
    if (prm) prm.addEventListener('click', function () {
      A.post('api/promo.php', { action: 'remove' }).then(function (res) { pmsg.textContent = ''; if (res.data.success) paint(res.data.summary); });
    });

    /* ---------- delivery estimate by state ---------- */
    var st = A.$('#cartState');
    if (st) st.addEventListener('change', function () {
      var note = A.$('#deliveryNote'); note.className = 'form-msg';
      fetch(window.SV.baseUrl + '/api/shipping.php?state=' + encodeURIComponent(st.value), { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (!d.success) { note.textContent = d.message || 'Could not calculate delivery.'; note.classList.add('err'); return; }
          paint(d.summary);
          if (d.zone) note.textContent = d.zone.text + (d.zone.is_free ? ' (free shipping)' : '');
        })
        .catch(function () { note.textContent = 'Could not calculate delivery. Check your connection.'; note.classList.add('err'); });
    });
  });
})();
