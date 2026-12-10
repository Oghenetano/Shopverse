/* =====================================================================
   ShopVerse - assets/js/product.js
   Product details page: gallery + zoom, size/colour selection,
   add to cart / buy now, review form, tab deep links.
   ===================================================================== */
(function () {
  'use strict';
  var A = window.SVApp;
  if (!A) return;

  document.addEventListener('DOMContentLoaded', function () {
    var root = A.$('.pd');
    if (!root) return;

    var pid = root.dataset.product, needSize = root.dataset.needSize === '1', needColor = root.dataset.needColor === '1';
    var size = '', color = '';
    var oneSize = A.$('.opt.selected'); if (oneSize) size = oneSize.dataset.size;

    /* ---------- gallery + hover zoom ---------- */
    var main = A.$('#pdMain'), mainImg = A.$('#pdMainImg');
    A.$$('.pd-thumb').forEach(function (t) {
      t.addEventListener('click', function () {
        A.$$('.pd-thumb').forEach(function (x) { x.classList.remove('active'); });
        t.classList.add('active'); mainImg.src = t.dataset.src;
      });
    });
    if (main && window.matchMedia('(hover: hover)').matches) {
      main.addEventListener('mouseenter', function () { main.classList.add('zooming'); });
      main.addEventListener('mouseleave', function () { main.classList.remove('zooming'); mainImg.style.transformOrigin = 'center'; });
      main.addEventListener('mousemove', function (e) {
        var r = main.getBoundingClientRect();
        mainImg.style.transformOrigin = ((e.clientX - r.left) / r.width * 100) + '% ' + ((e.clientY - r.top) / r.height * 100) + '%';
      });
    }

    /* ---------- option selection ---------- */
    function pick(selector, attr, labelId, setter) {
      A.$$(selector).forEach(function (b) {
        b.addEventListener('click', function () {
          A.$$(selector).forEach(function (x) { x.classList.remove('selected'); });
          b.classList.add('selected'); setter(b.dataset[attr]);
          var l = A.$(labelId); if (l) l.textContent = b.dataset[attr];
          var g = b.closest('.opt-group'); if (g) g.classList.remove('shake');
        });
      });
    }
    pick('.opt', 'size', '#sizeLabel', function (v) { size = v; });
    pick('.swatch', 'color', '#colorLabel', function (v) { color = v; });

    /* ---------- add to cart / buy now ---------- */
    function validate() {
      var missing = null;
      if (needColor && !color) missing = { id: 'colorGroup', msg: 'Please select a colour.' };
      if (needSize && !size) missing = { id: 'sizeGroup', msg: 'Please select a size/option.' };
      if (missing) {
        var g = A.$('#' + missing.id); g.classList.remove('shake'); void g.offsetWidth; g.classList.add('shake');
        g.scrollIntoView({ behavior: 'smooth', block: 'center' });
        A.toast(missing.msg, 'error'); return false;
      }
      return true;
    }
    function addToCart(btn, thenCheckout) {
      if (!validate()) return;
      var qty = parseInt((A.$('#productQty') || {}).value, 10) || 1;
      btn.classList.add('is-loading');
      A.post('api/cart.php', { action: 'add', product_id: pid, qty: qty, size: size, color: color }).then(function (res) {
        btn.classList.remove('is-loading');
        if (!res.data.success) { A.toast(res.data.message || 'Could not add to cart', 'error'); return; }
        A.setCounter('data-cart-count', res.data.cart_count);
        if (thenCheckout) { window.location = window.SV.baseUrl + '/checkout.php'; return; }
        A.toast(res.data.message || 'Added to cart', 'success', { href: window.SV.baseUrl + '/cart.php', text: 'View cart' });
      });
    }
    var add = A.$('[data-pd-add]'), buy = A.$('[data-pd-buy]');
    if (add) add.addEventListener('click', function () { addToCart(add, false); });
    if (buy) buy.addEventListener('click', function () { addToCart(buy, true); });

    var qtyInput = A.$('#productQty');
    if (qtyInput) qtyInput.addEventListener('change', function () {
      var max = parseInt(qtyInput.max, 10) || 10, v = parseInt(qtyInput.value, 10) || 1;
      qtyInput.value = Math.max(1, Math.min(max, v));
    });

    /* ---------- open a tab from a link (e.g. "12 reviews") ---------- */
    A.$$('[data-open-tab]').forEach(function (a) {
      a.addEventListener('click', function (e) {
        e.preventDefault();
        var btn = A.$('.tabs-nav button[data-tab="' + a.dataset.openTab + '"]');
        if (btn) { btn.click(); btn.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
      });
    });
    if (window.location.hash === '#reviews') { var rb = A.$('#reviews'); if (rb) rb.click(); }

    /* ---------- review form ---------- */
    var rf = A.$('#reviewForm');
    if (rf) rf.addEventListener('submit', function (e) {
      e.preventDefault();
      var msg = A.$('#reviewMsg'), fd = new FormData(rf), rating = fd.get('rating'), comment = (fd.get('comment') || '').trim();
      msg.className = 'form-msg';
      if (!rating) { msg.textContent = 'Please choose a star rating.'; msg.classList.add('err'); return; }
      if (comment.length < 10) { msg.textContent = 'Please write at least 10 characters.'; msg.classList.add('err'); return; }
      A.post('api/review.php', { product_id: pid, rating: rating, title: fd.get('title') || '', comment: comment }).then(function (res) {
        msg.textContent = res.data.message || ''; msg.classList.add(res.data.success ? 'ok' : 'err');
        if (res.data.success) setTimeout(function () { window.location.hash = '#reviews'; window.location.reload(); }, 900);
      });
    });
  });
})();
