/* =====================================================================
   ShopVerse - assets/js/main.js
   Global behaviour used on every page. Vanilla JS, no dependencies.

   API contract (built in later phases, all return JSON {success, message, ...}):
     GET  api/search.php?q=term           -> {results:[{name,slug,price,image,category}]}
     POST api/cart.php      action=add|update|remove ...  -> {cart_count, ...}
     POST api/wishlist.php  product_id    -> {added, wishlist_count}
     POST api/newsletter.php email        -> {message}
   ===================================================================== */
(function () {
  'use strict';

  /* ---------------- tiny helpers ---------------- */
  var $ = function (s, c) { return (c || document).querySelector(s); };
  var $$ = function (s, c) { return Array.prototype.slice.call((c || document).querySelectorAll(s)); };
  var SV = window.SV || { baseUrl: '', loggedIn: false, currency: '₦' };
  var csrf = function () { var m = $('meta[name="csrf-token"]'); return m ? m.content : ''; };

  function escapeHtml(str) {
    return String(str).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function formatNaira(n) { return SV.currency + Number(n).toLocaleString('en-NG', { maximumFractionDigits: 0 }); }
  function debounce(fn, wait) {
    var t; return function () { var a = arguments, ctx = this; clearTimeout(t); t = setTimeout(function () { fn.apply(ctx, a); }, wait); };
  }

  /** POST helper: sends form-encoded data + CSRF header. Resolves with {status, data}. */
  function post(path, data) {
    var body = new URLSearchParams();
    Object.keys(data || {}).forEach(function (k) { if (data[k] !== undefined && data[k] !== null) body.append(k, data[k]); });
    body.append('csrf_token', csrf());
    return fetch(SV.baseUrl + '/' + path, {
      method: 'POST', credentials: 'same-origin',
      headers: { 'X-CSRF-Token': csrf(), 'X-Requested-With': 'XMLHttpRequest' }, body: body
    }).then(function (r) {
      return r.json().catch(function () { return { success: false, message: 'Unexpected server response.' }; })
        .then(function (data) { return { status: r.status, data: data }; });
    }).catch(function () { return { status: 0, data: { success: false, message: 'Network error. Check your connection.' } }; });
  }

  function toast(message, type, link) {
    var wrap = $('#toastWrap'); if (!wrap) return;
    var el = document.createElement('div');
    el.className = 'toast ' + (type || 'success');
    var icon = type === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check';
    el.innerHTML = '<i class="fa-solid ' + icon + '"></i><span>' + escapeHtml(message) +
      (link ? ' <a href="' + escapeHtml(link.href) + '">' + escapeHtml(link.text) + '</a>' : '') + '</span>';
    wrap.appendChild(el);
    setTimeout(function () { el.style.opacity = '0'; el.style.transition = 'opacity .3s'; setTimeout(function () { el.remove(); }, 300); }, 4000);
  }

  function setCounter(attr, n) {
    $$('[' + attr + ']').forEach(function (el) {
      el.textContent = n; el.hidden = !n;
      el.classList.remove('bump'); void el.offsetWidth; el.classList.add('bump');
    });
  }

  // expose for page scripts (product.js, cart.js, checkout.js ...)
  window.SVApp = { $: $, $$: $$, post: post, toast: toast, formatNaira: formatNaira, escapeHtml: escapeHtml, debounce: debounce, setCounter: setCounter, csrf: csrf };

  document.addEventListener('DOMContentLoaded', function () {

    /* ---------------- sticky header shadow + back-to-top ---------------- */
    var header = $('#siteHeader'), toTop = $('#toTop');
    function onScroll() {
      var y = window.scrollY;
      if (header) header.classList.toggle('is-stuck', y > 40);
      if (toTop) toTop.hidden = y < 600;
    }
    window.addEventListener('scroll', onScroll, { passive: true }); onScroll();
    if (toTop) toTop.addEventListener('click', function () { window.scrollTo({ top: 0, behavior: 'smooth' }); });

    /* ---------------- dropdowns (account) ---------------- */
    $$('[data-dropdown-toggle]').forEach(function (btn) {
      btn.addEventListener('click', function (ev) {
        ev.stopPropagation();
        var dd = btn.closest('.dropdown'), open = !dd.classList.contains('open');
        $$('.dropdown.open').forEach(function (d) { d.classList.remove('open'); });
        dd.classList.toggle('open', open); btn.setAttribute('aria-expanded', open);
      });
    });
    document.addEventListener('click', function () { $$('.dropdown.open').forEach(function (d) { d.classList.remove('open'); }); });

    /* ---------------- mobile drawer ---------------- */
    var drawer = $('#mobileDrawer'), overlay = $('#drawerOverlay'), navToggle = $('#navToggle');
    function drawerState(open) {
      if (!drawer) return;
      drawer.classList.toggle('open', open); drawer.setAttribute('aria-hidden', !open);
      overlay.hidden = !open; document.body.style.overflow = open ? 'hidden' : '';
      if (navToggle) navToggle.setAttribute('aria-expanded', open);
    }
    if (navToggle) navToggle.addEventListener('click', function () { drawerState(true); });
    if ($('#drawerClose')) $('#drawerClose').addEventListener('click', function () { drawerState(false); });
    if (overlay) overlay.addEventListener('click', function () { drawerState(false); });
    $$('.drawer-acc').forEach(function (b) {
      b.addEventListener('click', function () {
        var g = b.closest('.drawer-group'), open = !g.classList.contains('open');
        g.classList.toggle('open', open); b.setAttribute('aria-expanded', open);
      });
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { drawerState(false); closeSuggest(); } });

    /* ---------------- live search autocomplete ---------------- */
    var sInput = $('#searchInput'), sBox = $('#searchSuggest'), sIdx = -1, sCtl = null;
    function closeSuggest() { if (sBox) { sBox.hidden = true; sBox.innerHTML = ''; sIdx = -1; } }
    function renderSuggest(items, q) {
      if (!items.length) { sBox.innerHTML = '<p class="ss-empty">No matches for "' + escapeHtml(q) + '"</p>'; sBox.hidden = false; return; }
      var html = items.map(function (it) {
        return '<a class="ss-item" role="option" href="' + escapeHtml(SV.baseUrl + '/product-details.php?slug=' + encodeURIComponent(it.slug)) + '">' +
          '<img src="' + escapeHtml(it.image) + '" alt="" width="44" height="44" loading="lazy">' +
          '<span><span class="ss-name">' + escapeHtml(it.name) + '</span><br><span class="ss-meta">' + escapeHtml(it.category) + '</span></span>' +
          '<span class="ss-price">' + formatNaira(it.price) + '</span></a>';
      }).join('');
      html += '<a class="ss-all" href="' + escapeHtml(SV.baseUrl + '/search-results.php?q=' + encodeURIComponent(q)) + '">See all results for "' + escapeHtml(q) + '"</a>';
      sBox.innerHTML = html; sBox.hidden = false; sIdx = -1;
    }
    if (sInput && sBox) {
      sInput.addEventListener('input', debounce(function () {
        var q = sInput.value.trim();
        if (q.length < 2) { closeSuggest(); return; }
        if (sCtl) sCtl.abort();
        sCtl = window.AbortController ? new AbortController() : null;
        fetch(SV.baseUrl + '/api/search.php?q=' + encodeURIComponent(q), { credentials: 'same-origin', signal: sCtl ? sCtl.signal : undefined })
          .then(function (r) { return r.json(); })
          .then(function (d) { if (d && d.success) renderSuggest(d.results || [], q); })
          .catch(function () { /* aborted or offline: ignore */ });
      }, 250));
      sInput.addEventListener('keydown', function (e) {
        var items = $$('.ss-item', sBox); if (!items.length) return;
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
          e.preventDefault(); sIdx = (sIdx + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
          items.forEach(function (el, i) { el.classList.toggle('is-active', i === sIdx); });
        } else if (e.key === 'Enter' && sIdx > -1) { e.preventDefault(); items[sIdx].click(); window.location = items[sIdx].href; }
      });
      document.addEventListener('click', function (e) { if (!e.target.closest('.search')) closeSuggest(); });
    }

    /* ---------------- add to cart (product cards + product page) ---------------- */
    document.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-add-to-cart]'); if (!btn) return;
      e.preventDefault();
      // Items with sizes/colours must be chosen on the product page
      if (btn.dataset.hasOptions === '1' && btn.dataset.href && !btn.dataset.size) { window.location = btn.dataset.href; return; }
      var qtyEl = $('#productQty'), qty = btn.dataset.qty || (qtyEl ? qtyEl.value : 1);
      btn.classList.add('is-loading');
      post('api/cart.php', { action: 'add', product_id: btn.dataset.addToCart, qty: qty, size: btn.dataset.size || '', color: btn.dataset.color || '' })
        .then(function (res) {
          btn.classList.remove('is-loading');
          if (res.data.success) {
            setCounter('data-cart-count', res.data.cart_count);
            toast(res.data.message || 'Added to cart', 'success', { href: SV.baseUrl + '/cart.php', text: 'View cart' });
          } else { toast(res.data.message || 'Could not add to cart', 'error'); }
        });
    });

    /* ---------------- wishlist heart ---------------- */
    document.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-wishlist]'); if (!btn) return;
      e.preventDefault();
      if (!SV.loggedIn) {
        toast('Log in to save items to your wishlist', 'error', { href: SV.baseUrl + '/login.php', text: 'Log in' }); return;
      }
      post('api/wishlist.php', { product_id: btn.dataset.wishlist }).then(function (res) {
        if (!res.data.success) { toast(res.data.message || 'Could not update wishlist', 'error'); return; }
        $$('[data-wishlist="' + btn.dataset.wishlist + '"]').forEach(function (b) {
          b.classList.toggle('active', res.data.added); b.setAttribute('aria-pressed', res.data.added);
          var i = $('i', b); if (i) { i.classList.toggle('fa-solid', res.data.added); i.classList.toggle('fa-regular', !res.data.added); }
        });
        setCounter('data-wishlist-count', res.data.wishlist_count);
        toast(res.data.added ? 'Saved to wishlist' : 'Removed from wishlist', 'success');
        // on wishlist.php, remove the card when un-hearted
        if (!res.data.added && document.body.classList.contains('page-wishlist')) {
          var card = btn.closest('.product-card'); if (card) card.remove();
        }
      });
    });

    /* ---------------- quantity stepper: <div class="qty"><button data-qty-step="-1">... ---------------- */
    document.addEventListener('click', function (e) {
      var b = e.target.closest('[data-qty-step]'); if (!b) return;
      var input = $('input', b.closest('.qty')), max = parseInt(input.max || '10', 10), min = parseInt(input.min || '1', 10);
      var v = Math.max(min, Math.min(max, (parseInt(input.value, 10) || 1) + parseInt(b.dataset.qtyStep, 10)));
      input.value = v; input.dispatchEvent(new Event('change', { bubbles: true }));
    });

    /* ---------------- image skeletons + broken-image fallback ---------------- */
    var placeholder = SV.baseUrl + '/assets/images/placeholder.svg';
    function initImages(root) {
      $$('.skeleton img', root).forEach(function (img) {
        if (img.dataset.skInit) return; img.dataset.skInit = '1';
        var done = function () { img.parentNode.classList.add('loaded'); };
        img.addEventListener('error', function () { if (img.src !== placeholder) { img.src = placeholder; } done(); });
        if (img.complete) done(); else img.addEventListener('load', done);
      });
    }
    initImages(document);
    window.SVApp.initImages = initImages;   // products.js calls this after AJAX swaps

    /* ---------------- countdown: <span data-countdown="UNIX_SECONDS"> ---------------- */
    function pad(n) { return String(n).padStart(2, '0'); }
    function tick() {
      var now = Math.floor(Date.now() / 1000);
      $$('[data-countdown]').forEach(function (el) {   // re-query so AJAX-added cards tick too
        var left = parseInt(el.dataset.countdown, 10) - now;
        if (left <= 0) { el.textContent = 'Ended'; return; }
        var d = Math.floor(left / 86400), h = Math.floor(left % 86400 / 3600), m = Math.floor(left % 3600 / 60), s = left % 60;
        if (el.hasAttribute('data-countdown-compact')) {
          el.textContent = (d ? d + 'd ' : '') + pad(h) + ':' + pad(m) + ':' + pad(s);
        } else {
          el.innerHTML = [['Days', d], ['Hours', h], ['Mins', m], ['Secs', s]].map(function (p) {
            return '<span class="cd-box"><b>' + pad(p[1]) + '</b><small>' + p[0] + '</small></span>';
          }).join('');
        }
      });
    }
    if ($('[data-countdown]')) { tick(); setInterval(tick, 1000); }

    /* ---------------- hero carousel: <div class="hero" data-carousel> ---------------- */
    $$('[data-carousel]').forEach(function (root) {
      var track = $('.hero-track', root), slides = $$('.hero-slide', root), dotsBox = $('.hero-dots', root), i = 0, timer;
      if (slides.length < 2) return;
      slides.forEach(function (_, n) {
        var d = document.createElement('button'); d.type = 'button'; d.setAttribute('aria-label', 'Go to slide ' + (n + 1));
        d.addEventListener('click', function () { go(n); restart(); }); dotsBox.appendChild(d);
      });
      function go(n) {
        i = (n + slides.length) % slides.length; track.style.transform = 'translateX(-' + (i * 100) + '%)';
        $$('button', dotsBox).forEach(function (d, k) { d.classList.toggle('active', k === i); });
        slides.forEach(function (s, k) { s.setAttribute('aria-hidden', k !== i); });
      }
      function restart() { clearInterval(timer); if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) timer = setInterval(function () { go(i + 1); }, 6000); }
      var prev = $('.hero-arrow.prev', root), next = $('.hero-arrow.next', root);
      if (prev) prev.addEventListener('click', function () { go(i - 1); restart(); });
      if (next) next.addEventListener('click', function () { go(i + 1); restart(); });
      var x0 = null;
      root.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
      root.addEventListener('touchend', function (e) {
        if (x0 === null) return; var dx = e.changedTouches[0].clientX - x0;
        if (Math.abs(dx) > 50) { go(i + (dx < 0 ? 1 : -1)); restart(); } x0 = null;
      });
      root.addEventListener('mouseenter', function () { clearInterval(timer); });
      root.addEventListener('mouseleave', restart);
      go(0); restart();
    });

    /* ---------------- product scroller arrows: <div class="scroller-wrap" data-scroller> ---------------- */
    $$('[data-scroller]').forEach(function (wrap) {
      var sc = $('.scroller', wrap);
      $$('.scroller-btn', wrap).forEach(function (b) {
        b.addEventListener('click', function () { sc.scrollBy({ left: (b.classList.contains('next') ? 1 : -1) * sc.clientWidth * 0.85, behavior: 'smooth' }); });
      });
    });

    /* ---------------- tabs: <div data-tabs> with .tabs-nav button[data-tab] and .tab-panel[id] ---------------- */
    $$('[data-tabs]').forEach(function (root) {
      var btns = $$('.tabs-nav button', root), panels = $$('.tab-panel', root);
      function show(id) {
        btns.forEach(function (b) { b.classList.toggle('active', b.dataset.tab === id); });
        panels.forEach(function (p) { p.classList.toggle('active', p.id === id); });
      }
      btns.forEach(function (b) { b.addEventListener('click', function () { show(b.dataset.tab); }); });
      if (btns.length) show(btns[0].dataset.tab);
    });

    /* ---------------- accordion (FAQ) ---------------- */
    $$('.accordion-btn').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var item = btn.closest('.accordion-item'), open = !item.classList.contains('open');
        item.classList.toggle('open', open); btn.setAttribute('aria-expanded', open);
      });
    });

    /* ---------------- newsletter ---------------- */
    var nl = $('#newsletterForm');
    if (nl) nl.addEventListener('submit', function (e) {
      e.preventDefault();
      var msg = $('#newsletterMsg'), email = $('#nlEmail').value.trim();
      msg.className = 'form-msg';
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) { msg.textContent = 'Enter a valid email address.'; msg.classList.add('err'); return; }
      post('api/newsletter.php', { email: email }).then(function (res) {
        msg.textContent = res.data.message || (res.data.success ? 'Subscribed!' : 'Could not subscribe.');
        msg.classList.add(res.data.success ? 'ok' : 'err'); if (res.data.success) nl.reset();
      });
    });
  });
})();
