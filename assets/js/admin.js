/* =====================================================================
   ShopVerse - assets/js/admin.js
   Admin panel: mobile sidebar, confirm dialogs, subcategory filtering,
   image previews, discount hint, flash-sale field toggle.
   ===================================================================== */
(function () {
  'use strict';
  document.addEventListener('DOMContentLoaded', function () {
    var $ = function (s, c) { return (c || document).querySelector(s); };
    var $$ = function (s, c) { return Array.prototype.slice.call((c || document).querySelectorAll(s)); };

    /* ---------- mobile sidebar ---------- */
    var side = $('#admSide'), overlay = $('#admOverlay'), menu = $('#admMenu');
    function setSide(open) { side.classList.toggle('open', open); overlay.hidden = !open; document.body.style.overflow = open ? 'hidden' : ''; }
    if (menu) menu.addEventListener('click', function () { setSide(true); });
    if (overlay) overlay.addEventListener('click', function () { setSide(false); });

    /* ---------- confirm before destructive actions ---------- */
    $$('form[data-confirm]').forEach(function (f) {
      f.addEventListener('submit', function (e) { if (!window.confirm(f.getAttribute('data-confirm'))) e.preventDefault(); });
    });
    $$('button[data-confirm]').forEach(function (b) {
      b.addEventListener('click', function (e) { if (!window.confirm(b.getAttribute('data-confirm'))) e.preventDefault(); });
    });

    /* ---------- product form ---------- */
    var cat = $('#category_id'), sub = $('#subcategory_id');
    function filterSubs() {
      if (!cat || !sub) return;
      var parent = cat.value, keep = false;
      $$('option', sub).forEach(function (o) {
        if (!o.value) return;
        var show = o.getAttribute('data-parent') === parent;
        o.hidden = !show; o.disabled = !show;
        if (show && o.selected) keep = true;
      });
      if (!keep) sub.value = '';
    }
    if (cat && sub) { cat.addEventListener('change', filterSubs); filterSubs(); }

    var price = $('#price'), old = $('#old_price'), hint = $('#discountHint');
    function discount() {
      if (!price || !old || !hint) return;
      var p = parseFloat(price.value), o = parseFloat(old.value);
      hint.textContent = (p > 0 && o > p) ? 'Badge will show -' + Math.round((o - p) / o * 100) + '%' : 'The discount badge is calculated automatically.';
    }
    if (price && old) { price.addEventListener('input', discount); old.addEventListener('input', discount); discount(); }

    var flash = $('#is_flash_sale'), ends = $('#flash_sale_ends');
    function flashToggle() { if (flash && ends) ends.disabled = !flash.checked; }
    if (flash) { flash.addEventListener('change', flashToggle); flashToggle(); }

    var files = $('#images'), previews = $('#imgPreviews');
    if (files && previews) files.addEventListener('change', function () {
      previews.innerHTML = '';
      Array.prototype.slice.call(files.files).slice(0, 8).forEach(function (f) {
        if (!/^image\//.test(f.type)) return;
        var img = document.createElement('img'); img.alt = ''; img.src = URL.createObjectURL(f);
        img.onload = function () { URL.revokeObjectURL(img.src); };
        previews.appendChild(img);
      });
    });
  });
})();
