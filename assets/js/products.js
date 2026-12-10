/* =====================================================================
   ShopVerse - assets/js/products.js
   AJAX filtering / sorting / pagination for products.php, category.php
   and search-results.php. The same page answers ?ajax=1 with JSON.
   ===================================================================== */
(function () {
  'use strict';
  var A = window.SVApp;
  if (!A) return;

  document.addEventListener('DOMContentLoaded', function () {
    var form = A.$('#filterForm'), grid = A.$('#productGrid'), pagWrap = A.$('#paginationWrap'),
        countEl = A.$('#resultCount'), main = A.$('.listing-main'), sort = A.$('#sortSelect');
    if (!form || !grid) return;

    var lo = parseInt(form.dataset.lo, 10) || 0, hi = parseInt(form.dataset.hi, 10) || 0;
    var minR = A.$('#prMin'), maxR = A.$('#prMax'), minL = A.$('#prMinLabel'), maxL = A.$('#prMaxLabel'), track = A.$('#prTrack');
    var ctl = null;

    /* ---------- dual price slider ---------- */
    function paintSlider() {
      if (!minR) return;
      var a = parseInt(minR.value, 10), b = parseInt(maxR.value, 10);
      if (a > b) { if (document.activeElement === minR) { a = b; minR.value = a; } else { b = a; maxR.value = b; } }
      minL.textContent = A.formatNaira(a); maxL.textContent = A.formatNaira(b);
      var span = (hi - lo) || 1;
      track.style.setProperty('--l', ((a - lo) / span * 100) + '%');
      track.style.setProperty('--r', (100 - (b - lo) / span * 100) + '%');
    }
    if (minR) {
      paintSlider();
      [minR, maxR].forEach(function (r) {
        r.addEventListener('input', paintSlider);
        r.addEventListener('change', onChange);
      });
    }

    /* ---------- build the query string from the form ---------- */
    function queryString(page) {
      var params = new URLSearchParams();
      new FormData(form).forEach(function (v, k) {
        if (v === '' || v === null) return;
        if (k === 'min' && parseInt(v, 10) <= lo) return;      // keep URLs clean
        if (k === 'max' && parseInt(v, 10) >= hi) return;
        if (k === 'rating' && v === '0') return;
        if (k === 'sort' && v === 'relevance') return;
        params.append(k, v);
      });
      if (page && page > 1) params.set('page', page);
      return params.toString();
    }

    /* ---------- fetch + swap ---------- */
    function load(qs, push) {
      if (ctl) ctl.abort();
      ctl = window.AbortController ? new AbortController() : null;
      main.classList.add('is-loading');
      fetch(form.action + (qs ? '?' + qs + '&' : '?') + 'ajax=1', {
        credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' }, signal: ctl ? ctl.signal : undefined
      })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (!d.success) throw new Error('bad response');
          grid.innerHTML = d.html; pagWrap.innerHTML = d.pagination; countEl.textContent = d.count;
          if (A.initImages) A.initImages(grid);
          if (push !== false) history.pushState({ qs: qs }, '', form.action + (qs ? '?' + qs : ''));
          var top = grid.getBoundingClientRect().top + window.scrollY - 140;
          if (window.scrollY > top) window.scrollTo({ top: Math.max(0, top), behavior: 'smooth' });
        })
        .catch(function (err) {
          if (err && err.name === 'AbortError') return;
          A.toast('Could not update results. Reloading...', 'error');
          window.location = form.action + (qs ? '?' + qs : '');
        })
        .then(function () { main.classList.remove('is-loading'); });
    }

    function onChange() { load(queryString(1)); }
    var onChangeDebounced = A.debounce(onChange, 250);

    // desktop: apply instantly on change. mobile drawer: wait for "Show results".
    var isDrawer = function () { return window.matchMedia('(max-width: 900px)').matches; };
    form.addEventListener('change', function (e) {
      if (e.target === minR || e.target === maxR) return;      // handled above
      if (!isDrawer()) onChangeDebounced();
    });
    form.addEventListener('submit', function (e) { e.preventDefault(); onChange(); });
    if (sort) sort.addEventListener('change', onChange);

    var apply = A.$('#applyFilters');
    if (apply) apply.addEventListener('click', function () { onChange(); closeDrawer(); });

    var clear = A.$('#clearFilters');
    if (clear) clear.addEventListener('click', function (e) {
      e.preventDefault();
      form.reset();
      A.$$('input[type=checkbox]', form).forEach(function (c) { c.checked = false; });
      A.$$('input[type=radio][value=""]', form).forEach(function (r) { r.checked = true; });
      var r0 = A.$('input[name=rating][value="0"]', form); if (r0) r0.checked = true;
      if (minR) { minR.value = lo; maxR.value = hi; paintSlider(); }
      if (sort) sort.value = 'relevance';
      onChange(); closeDrawer();
    });

    /* ---------- pagination links (delegated) ---------- */
    pagWrap.addEventListener('click', function (e) {
      var a = e.target.closest('a[href]'); if (!a) return;
      e.preventDefault();
      var u = new URL(a.href, window.location.href);
      load(u.search.replace(/^\?/, ''));
    });

    /* ---------- back/forward buttons ---------- */
    window.addEventListener('popstate', function () { load(window.location.search.replace(/^\?/, ''), false); });

    /* ---------- mobile filter drawer ---------- */
    var panel = A.$('#filters'), overlay = A.$('#filtersOverlay');
    function openDrawer() { panel.classList.add('open'); overlay.hidden = false; document.body.style.overflow = 'hidden'; }
    function closeDrawer() { panel.classList.remove('open'); overlay.hidden = true; document.body.style.overflow = ''; }
    var openBtn = A.$('#openFilters'), closeBtn = A.$('#closeFilters');
    if (openBtn) openBtn.addEventListener('click', openDrawer);
    if (closeBtn) closeBtn.addEventListener('click', closeDrawer);
    if (overlay) overlay.addEventListener('click', closeDrawer);
  });
})();
