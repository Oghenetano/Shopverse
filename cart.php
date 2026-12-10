<?php
/**
 * ShopVerse - cart.php
 * AJAX quantity update + remove, subtotal, shipping estimate by state, promo code.
 * All numbers shown here are recomputed on the server (see includes/orders.php).
 */
require_once __DIR__ . '/includes/orders.php';

$state  = (string)($_SESSION['ship_state'] ?? '');
$method = (string)($_SESSION['ship_method'] ?? '');
$s      = cart_summary($state !== '' ? $state : null, $method);
$items  = $s['cart']['items'];
$states = get_all_states();

$pageTitle       = 'Shopping cart';
$metaDescription = 'Review the items in your ShopVerse cart.';
$bodyClass       = 'page-cart';
$extraCss        = ['checkout.css'];
$extraJs         = ['cart.js'];
require_once __DIR__ . '/includes/header.php';
?>
<div class="container">
    <ul class="breadcrumb"><li><a href="<?= e(url()) ?>">Home</a></li><li>Cart</li></ul>
    <h1 class="page-title">Shopping cart <small class="muted" id="cartTitleCount"><?= $items ? '(' . (int)$s['count'] . ' ' . ($s['count'] === 1 ? 'item' : 'items') . ')' : '' ?></small></h1>

    <?php if (!$items): ?>
        <div class="card empty-state">
            <i class="fa-solid fa-cart-shopping"></i>
            <h2>Your cart is empty</h2>
            <p>Browse our categories and add something you like.</p>
            <a class="btn btn-primary btn-lg" href="<?= e(url('products.php')) ?>">Continue shopping</a>
        </div>
    <?php else: ?>
    <div class="cart-layout" id="cartLayout">
        <section class="cart-items card" aria-label="Cart items">
            <div class="ship-progress" id="shipProgress">
                <p id="shipProgressText"><?= $s['to_free'] > 0
                    ? '<i class="fa-solid fa-truck-fast"></i> Add <strong>' . e($s['fmt']['to_free']) . '</strong> more to get <strong>FREE delivery</strong>'
                    : '<i class="fa-solid fa-circle-check"></i> You qualify for <strong>FREE delivery</strong>' ?></p>
                <div class="bar"><i id="shipProgressBar" style="width:<?= (int)$s['progress'] ?>%"></i></div>
            </div>

            <?php foreach ($items as $it): $p = $it['product']; ?>
                <article class="cart-row" data-key="<?= e($it['key']) ?>">
                    <a class="cr-img" href="<?= e(url('product-details.php?slug=' . urlencode($p['slug']))) ?>">
                        <img src="<?= e(img_url($p['image'])) ?>" alt="<?= e($p['name']) ?>" width="96" height="96" loading="lazy">
                    </a>
                    <div class="cr-info">
                        <a class="cr-name" href="<?= e(url('product-details.php?slug=' . urlencode($p['slug']))) ?>"><?= e($p['name']) ?></a>
                        <p class="cr-meta">
                            <?= e($p['brand']) ?>
                            <?php if ($it['size']): ?> &middot; <?= e($it['size']) ?><?php endif; ?>
                            <?php if ($it['color']): ?> &middot; <?= e($it['color']) ?><?php endif; ?>
                        </p>
                        <p class="cr-unit"><?= e(naira($it['unit_price'])) ?> <?php if ($p['old_price'] > $p['price']): ?><del><?= e(naira($p['old_price'])) ?></del><?php endif; ?></p>
                        <button type="button" class="cr-remove" data-remove><i class="fa-regular fa-trash-can"></i> Remove</button>
                    </div>
                    <div class="qty">
                        <button type="button" data-qty-step="-1" aria-label="Decrease quantity">&minus;</button>
                        <input type="number" value="<?= (int)$it['qty'] ?>" min="1" max="<?= max(1, min(CART_MAX_QTY, (int)$p['stock'])) ?>" aria-label="Quantity for <?= e($p['name']) ?>" data-qty-input>
                        <button type="button" data-qty-step="1" aria-label="Increase quantity">+</button>
                    </div>
                    <p class="cr-total" data-line-total><?= e(naira($it['line_total'])) ?></p>
                </article>
            <?php endforeach; ?>

            <div class="cart-foot"><a href="<?= e(url('products.php')) ?>"><i class="fa-solid fa-arrow-left"></i> Continue shopping</a></div>
        </section>

        <aside class="summary card" aria-label="Order summary">
            <h2>Order summary</h2>

            <div class="promo-box">
                <label for="promoInput" class="sr-only">Promo code</label>
                <form id="promoForm" class="promo-form" novalidate <?= $s['promo'] !== '' ? 'hidden' : '' ?>>
                    <input class="form-control" id="promoInput" placeholder="Promo code" maxlength="30" autocomplete="off">
                    <button class="btn btn-dark" type="submit">Apply</button>
                </form>
                <p class="promo-applied" id="promoApplied" <?= $s['promo'] === '' ? 'hidden' : '' ?>>
                    <i class="fa-solid fa-tag"></i> <strong id="promoCode"><?= e($s['promo']) ?></strong> applied
                    <button type="button" class="link-btn" id="promoRemove">Remove</button>
                </p>
                <p class="form-msg" id="promoMsg" role="status"></p>
            </div>

            <div class="form-group">
                <label for="cartState">Estimate delivery</label>
                <select id="cartState" class="form-control">
                    <option value="">Select your state</option>
                    <?php foreach ($states as $st): ?>
                        <option value="<?= e($st) ?>" <?= $st === $state ? 'selected' : '' ?>><?= e($st) ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="form-msg" id="deliveryNote"><?= $s['shipping'] ? e($s['shipping']['estimated_text']) : '' ?></p>
            </div>

            <dl class="sum-list">
                <div><dt>Subtotal</dt><dd data-sum="subtotal"><?= e($s['fmt']['subtotal']) ?></dd></div>
                <div id="discountRow" <?= $s['discount'] > 0 ? '' : 'hidden' ?>><dt>Discount</dt><dd class="text-green" data-sum="discount"><?= e($s['fmt']['discount']) ?></dd></div>
                <div><dt>Shipping</dt><dd data-sum="shipping"><?= e($s['fmt']['shipping']) ?></dd></div>
                <div class="sum-total"><dt>Total</dt><dd data-sum="total"><?= e($s['fmt']['total']) ?></dd></div>
            </dl>
            <p class="muted small" id="totalNote"><?= $s['shipping'] ? '' : 'Shipping is calculated by state. Select yours above.' ?></p>

            <a class="btn btn-primary btn-lg btn-block" href="<?= e(url('checkout.php')) ?>">Proceed to checkout</a>
            <p class="secure-note"><i class="fa-solid fa-lock"></i> Secure checkout</p>
        </aside>
    </div>
    <?php endif; ?>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
