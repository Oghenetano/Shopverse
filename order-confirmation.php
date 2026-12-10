<?php
/** ShopVerse - order-confirmation.php?order=SV-2026-XXXXX : shown after checkout/payment. Owner only. */
require_once __DIR__ . '/includes/orders.php';

require_login();
$num   = preg_replace('/[^A-Za-z0-9-]/', '', (string)($_GET['order'] ?? ''));
$order = $num !== '' ? order_by_number($num) : null;
if (!$order || (int)$order['user_id'] !== current_user_id()) {
    not_found();
}
$items  = order_items((int)$order['id']);
$method = $order['payment_method'];
$paid   = $order['payment_status'] === 'success';

// Headline by situation
if ($paid) {
    [$tone, $icon, $head, $sub] = ['success', 'fa-circle-check', 'Payment confirmed', 'Thank you! We have started processing your order.'];
} elseif ($method === 'cod') {
    [$tone, $icon, $head, $sub] = ['success', 'fa-circle-check', 'Order received', 'Pay ' . naira($order['total']) . ' in cash when your order arrives.'];
} elseif ($method === 'bank_transfer') {
    [$tone, $icon, $head, $sub] = ['info', 'fa-building-columns', 'Order received: awaiting your transfer', 'We will start processing as soon as your payment is confirmed.'];
} elseif (in_array($order['status'], ['abandoned', 'cancelled'], true)) {
    [$tone, $icon, $head, $sub] = ['error', 'fa-circle-xmark', 'Payment not completed', 'This order was not paid. Your items are still in your cart if you want to try again.'];
} else {
    [$tone, $icon, $head, $sub] = ['warning', 'fa-hourglass-half', 'Waiting for payment confirmation', 'If you have already paid, this page will update shortly. Do not pay twice.'];
}

$pageTitle = 'Order ' . $order['order_number'];
$bodyClass = 'page-confirmation';
$extraCss  = ['checkout.css'];
require_once __DIR__ . '/includes/header.php';
?>
<div class="container narrow">
    <div class="confirm-hero tone-<?= e($tone) ?>">
        <i class="fa-solid <?= e($icon) ?>"></i>
        <h1><?= e($head) ?></h1>
        <p><?= e($sub) ?></p>
        <p class="order-no">Order number <strong><?= e($order['order_number']) ?></strong></p>
    </div>

    <?php if (!$paid && $method === 'bank_transfer'): ?>
        <section class="card bank-box">
            <h2>Transfer details</h2>
            <dl>
                <div><dt>Bank</dt><dd><?= e(BANK_NAME) ?></dd></div>
                <div><dt>Account name</dt><dd><?= e(BANK_ACCOUNT_NAME) ?></dd></div>
                <div><dt>Account number</dt><dd><?= e(BANK_ACCOUNT_NUMBER) ?></dd></div>
                <div><dt>Amount</dt><dd><strong><?= e(naira($order['total'])) ?></strong></dd></div>
                <div><dt>Reference</dt><dd><strong><?= e($order['order_number']) ?></strong></dd></div>
            </dl>
        </section>
    <?php elseif (!$paid && in_array($method, ['paystack', 'flutterwave'], true) && $order['paystack_reference'] && !in_array($order['status'], ['abandoned', 'cancelled'], true)): ?>
        <p class="center"><a class="btn btn-outline" href="<?= e(url('payment-callback.php?' . ($method === 'flutterwave' ? 'gateway=flutterwave&tx_ref=' : 'reference=') . urlencode($order['paystack_reference']))) ?>">Check payment status</a></p>
    <?php endif; ?>

    <section class="card">
        <h2>Items</h2>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Product</th><th>Qty</th><th>Price</th><th>Total</th></tr></thead>
                <tbody>
                <?php foreach ($items as $it): ?>
                    <tr>
                        <td class="td-prod">
                            <img src="<?= e(img_url($it['product_image'])) ?>" alt="" width="52" height="52">
                            <span><?= e($it['product_name']) ?><small><?= e(trim(($it['size'] ?? '') . ' ' . ($it['color'] ?? ''))) ?></small></span>
                        </td>
                        <td><?= (int)$it['quantity'] ?></td>
                        <td><?= e(naira($it['unit_price'])) ?></td>
                        <td><?= e(naira($it['line_total'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <dl class="sum-list narrow-sum">
            <div><dt>Subtotal</dt><dd><?= e(naira($order['subtotal'])) ?></dd></div>
            <?php if ($order['discount'] > 0): ?><div><dt>Discount<?= $order['promo_code'] ? ' (' . e($order['promo_code']) . ')' : '' ?></dt><dd class="text-green">-<?= e(naira($order['discount'])) ?></dd></div><?php endif; ?>
            <div><dt>Shipping</dt><dd><?= $order['shipping_fee'] > 0 ? e(naira($order['shipping_fee'])) : 'FREE' ?></dd></div>
            <?php if ($order['cod_fee'] > 0): ?><div><dt>Cash on delivery fee</dt><dd><?= e(naira($order['cod_fee'])) ?></dd></div><?php endif; ?>
            <div class="sum-total"><dt>Total</dt><dd><?= e(naira($order['total'])) ?></dd></div>
        </dl>
    </section>

    <section class="card info-grid">
        <div>
            <h3>Delivery address</h3>
            <p><?= e($order['customer_name']) ?><br><?= e($order['shipping_address']) ?><br><?= e($order['shipping_city']) ?>, <?= e($order['shipping_state']) ?><br><?= e($order['customer_phone']) ?></p>
        </div>
        <div>
            <h3>Delivery estimate</h3>
            <p>Zone <?= e($order['delivery_zone']) ?>: <?= e($order['estimated_delivery']) ?></p>
        </div>
        <div>
            <h3>Payment</h3>
            <p><?= e(['paystack' => 'Paystack', 'flutterwave' => 'Flutterwave', 'bank_transfer' => 'Bank transfer', 'cod' => 'Cash on delivery'][$method] ?? $method) ?>
               <?php if ($paid): ?><br><span class="verified"><i class="fa-solid fa-circle-check"></i> Paid</span><?php endif; ?>
               <?php if ($order['paystack_reference']): ?><br><small class="muted">Ref: <?= e($order['paystack_reference']) ?></small><?php endif; ?></p>
        </div>
    </section>

    <p class="center actions-row">
        <a class="btn btn-primary btn-lg" href="<?= e(url('account.php#orders')) ?>">Track your order</a>
        <a class="btn btn-outline btn-lg" href="<?= e(url('products.php')) ?>">Continue shopping</a>
    </p>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
