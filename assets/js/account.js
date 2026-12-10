/* =====================================================================
   ShopVerse - assets/js/account.js
   Account dashboard: section tabs driven by the URL hash (#orders, #addresses ...),
   confirm-before-delete, and the LIVE order tracking bar (polls api/order-status.php).
   Without JavaScript every section is simply shown one after another.
   ===================================================================== */
(function () {
  'use strict';
  var A = window.SVApp;

  document.addEventListener('DOMContentLoaded', function () {
    var layout = document.querySelector('.acc-layout');
    if (!layout) return;
    var $$ = function (s, c) { return Array.prototype.slice.call((c || document).querySelectorAll(s)); };

    /* ---------- tabs by hash ---------- */
    var sections = $$('[data-acc-section]', layout), ids = sections.map(function (s) { return s.id; });
    layout.classList.add('js-tabs');
    var forced = layout.dataset.active && layout.dataset.active !== 'overview' ? layout.dataset.active : null;   // server asked for a section (validation errors)

    function show(id, scroll) {
      if (ids.indexOf(id) === -1) id = 'overview';
      sections.forEach(function (s) { s.classList.toggle('active', s.id === id); });
      $$('.acc-nav [data-acc-link]', layout).forEach(function (a) { a.classList.toggle('active', a.dataset.accLink === id); });
      if (scroll) window.scrollTo({ top: Math.max(0, layout.getBoundingClientRect().top + window.scrollY - 130), behavior: 'smooth' });
    }
    function fromHash() { return (window.location.hash || '').replace('#', ''); }
    show(forced || fromHash() || 'overview', false);
    window.addEventListener('hashchange', function () { show(fromHash() || 'overview', true); });
    $$('[data-acc-link]', layout).forEach(function (a) {
      a.addEventListener('click', function (e) {
        e.preventDefault(); var id = a.dataset.accLink;
        if (history.replaceState) history.replaceState(null, '', '#' + id); show(id, true);
      });
    });

    /* ---------- confirm destructive actions ---------- */
    $$('form[data-confirm]').forEach(function (f) {
      f.addEventListener('submit', function (e) { if (!window.confirm(f.dataset.confirm)) e.preventDefault(); });
    });

    /* ---------- LIVE order tracking ---------- */
    if (!A || layout.dataset.live !== '1') return;
    var STEPS = [['pending', 'Pending', 'fa-clock'], ['processing', 'Processing', 'fa-box-open'], ['shipped', 'Shipped', 'fa-truck-fast'], ['delivered', 'Delivered', 'fa-house-circle-check']];

    function trackerHtml(status, label, times) {
      if (status === 'cancelled' || status === 'abandoned') {
        return '<div class="tracker-off" data-tracker-off><span class="status status-' + status + '" data-status-badge>' + A.escapeHtml(label) + '</span></div>';
      }
      var idx = Math.max(0, STEPS.map(function (s) { return s[0]; }).indexOf(status));
      return '<ol class="tracker" data-tracker aria-label="Order progress">' + STEPS.map(function (s, i) {
        var cls = (i < idx || (status === 'delivered' && i === idx)) ? 'done' : (i === idx ? 'current' : '');
        return '<li class="' + cls + '" data-step="' + s[0] + '"><span class="dot"><i class="fa-solid ' + (cls === 'done' ? 'fa-check' : s[2]) + '"></i></span>' +
               '<strong>' + s[1] + '</strong><small data-step-time>' + A.escapeHtml((times && times[s[0]]) || '') + '</small></li>';
      }).join('') + '</ol>';
    }

    var known = {};
    function poll() {
      if (document.hidden) return;
      fetch(window.SV.baseUrl + '/api/order-status.php', { credentials: 'same-origin' })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (d) {
          if (!d || !d.success) return;
          var anyLive = false;
          d.orders.forEach(function (o) {
            if (['pending', 'processing', 'shipped'].indexOf(o.status) > -1) anyLive = true;
            var sig = o.status + JSON.stringify(o.times);
            if (known[o.number] === sig) return;
            var first = known[o.number] === undefined; known[o.number] = sig;
            $$('[data-order="' + o.number + '"]').forEach(function (card) {
              var cur = card.querySelector('[data-tracker], [data-tracker-off]');
              var badge = card.querySelector('[data-status-badge]');
              var oldStatus = card.dataset.status;
              if (first && oldStatus === undefined) { card.dataset.status = o.status; if (cur && cur.querySelector && !isChanged(cur, o)) return; }
              if (cur) cur.outerHTML = trackerHtml(o.status, o.label, o.times);
              if (badge && !badge.closest('.tracker-off')) { badge.className = 'status status-' + o.status; badge.textContent = o.label; }
              if (oldStatus !== undefined && oldStatus !== o.status) A.toast('Order ' + o.number + ' is now ' + o.label, 'success');
              card.dataset.status = o.status;
            });
          });
          if (!anyLive) clearInterval(timer);
        })
        .catch(function () { /* offline: try again next tick */ });
    }
    // true when the rendered tracker differs from the server state (current step label)
    function isChanged(el, o) {
      var cur = el.querySelector('li.current');
      if (o.status === 'delivered') return !el.querySelector('li[data-step="delivered"].done');
      return !cur || cur.dataset.step !== o.status;
    }
    var timer = setInterval(poll, 30000);
    setTimeout(poll, 1500);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) poll(); });
  });
})();
