<?php
/** ShopVerse - admin/order-view.php?id= : order details, status updates, payment confirmation, email log. */
require_once __DIR__ . '/../includes/admin.php';
$admin = admin_guard();
$pdo = db();

$id = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare('SELECT * FROM orders WHERE id = ?'); $st->execute([$id]);
$o = $st->fetch();
if (!$o) { http_response_code(404); flash_set('error', 'Order not found.'); redirect('admin/orders.php'); }

if (admin_is_post()) {
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'status') {
        [$ok, $msg] = admin_order_set_status($id, (string)($_POST['status'] ?? ''));
        flash_set($ok ? 'success' : 'error', $msg);
    } elseif ($action === 'mark_paid') {
        [$ok, $msg] = admin_order_mark_paid($id);
        flash_set($ok ? 'success' : 'error', $msg);
    } elseif ($action === 'resend') {
        $sent = send_order_confirmation_email($id);
        flash_set($sent ? 'success' : 'error', $sent ? 'Confirmation email sent again.' : 'The email could not be sent. See the Email log.');
    }
    redirect('admin/order-view.php?id=' . $id);
}

$items = $pdo->prepare('SELECT * FROM order_items WHERE order_id = ? ORDER BY id'); $items->execute([$id]); $items = $items->fetchAll();
$hist  = $pdo->prepare('SELECT status, created_at FROM order_status_history WHERE order_id = ? ORDER BY id'); $hist->execute([$id]); $hist = $hist->fetchAll();
$pay   = $pdo->prepare('SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC'); $pay->execute([$id]); $pay = $pay->fetchAll();
$mails = $pdo->prepare('SELECT * FROM mail_log WHERE order_id = ? ORDER BY id DESC LIMIT 10'); $mails->execute([$id]); $mails = $mails->fetchAll();
$next  = admin_next_statuses($o['status']);
$methodNames = ['paystack' => 'Paystack', 'flutterwave' => 'Flutterwave', 'bank_transfer' => 'Bank transfer', 'cod' => 'Cash on delivery'];
$canMarkPaid = $o['payment_status'] !== 'success' && in_array($o['payment_method'], ['bank_transfer', 'cod'], true) && !in_array($o['status'], ['cancelled', 'abandoned'], true);

$adminTitle = 'Order ' . $o['order_number']; $adminActive = 'orders';
$adminActions = '<a class="btn btn-outline btn-sm" href="' . e(url('admin/orders.php')) . '"><i class="fa-solid fa-arrow-left"></i> All orders</a>';
require __DIR__ . '/_header.php';
?>
<div class="grid-main">
    <div>
        <section class="card">
            <div class="card-head"><h2>Items</h2><span><?= status_badge($o['status']) ?></span></div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Product</th><th>Qty</th><th>Price</th><th>Total</th></tr></thead>
                    <tbody>
                    <?php foreach ($items as $it): ?>
                        <tr>
                            <td class="td-prod"><img src="<?= e(img_url($it['product_image'])) ?>" alt="" width="48" height="48">
                                <span><?= e($it['product_name']) ?><small><?= e(trim(($it['size'] ?? '') . ' ' . ($it['color'] ?? ''))) ?></small></span></td>
                            <td><?= (int)$it['quantity'] ?></td><td><?= e(naira($it['unit_price'])) ?></td><td><?= e(naira($it['line_total'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <dl class="sum-list narrow-sum">
                <div><dt>Subtotal</dt><dd><?= e(naira($o['subtotal'])) ?></dd></div>
                <div><dt>Shipping (<?= e($o['total_weight_kg']) ?> kg, zone <?= e($o['delivery_zone']) ?>)</dt><dd><?= $o['shipping_fee'] > 0 ? e(naira($o['shipping_fee'])) : 'FREE' ?></dd></div>
                <?php if ($o['discount'] > 0): ?><div><dt>Discount <?= e($o['promo_code'] ?: '') ?></dt><dd>-<?= e(naira($o['discount'])) ?></dd></div><?php endif; ?>
                <?php if ($o['cod_fee'] > 0): ?><div><dt>COD fee</dt><dd><?= e(naira($o['cod_fee'])) ?></dd></div><?php endif; ?>
                <div class="sum-total"><dt>Total</dt><dd><?= e(naira($o['total'])) ?></dd></div>
            </dl>
        </section>

        <section class="card">
            <h2>Customer &amp; delivery</h2>
            <div class="info-cols">
                <div><h4>Customer</h4><p><?= e($o['customer_name']) ?><br><a href="mailto:<?= e($o['customer_email']) ?>"><?= e($o['customer_email']) ?></a><br><a href="tel:<?= e($o['customer_phone']) ?>"><?= e($o['customer_phone']) ?></a></p></div>
                <div><h4>Deliver to</h4><p><?= e($o['shipping_address']) ?><br><?= e($o['shipping_city']) ?>, <?= e($o['shipping_state']) ?><br><span class="muted">Zone <?= e($o['delivery_zone']) ?> &middot; <?= e($o['estimated_delivery']) ?></span></p></div>
                <?php if ($o['notes']): ?><div><h4>Customer note</h4><p><?= nl2br(e($o['notes'])) ?></p></div><?php endif; ?>
            </div>
        </section>

        <?php if ($mails): ?>
        <section class="card">
            <h2>Emails sent for this order</h2>
            <table class="table compact"><tbody>
            <?php foreach ($mails as $m): ?>
                <tr><td><?= e(date('j M, g:ia', strtotime($m['created_at']))) ?></td><td><?= e($m['subject']) ?></td>
                    <td><?= $m['status'] === 'sent' ? '<span class="pay-pill ok">Sent</span>' : '<span class="pay-pill bad" title="' . e($m['error_message']) . '">Failed</span>' ?></td></tr>
            <?php endforeach; ?>
            </tbody></table>
        </section>
        <?php endif; ?>
    </div>

    <aside>
        <section class="card">
            <h2>Update order</h2>
            <p class="muted small">Order <strong><?= e($o['order_number']) ?></strong> placed <?= e(date('j M Y, g:ia', strtotime($o['created_at']))) ?></p>
            <?php if ($next): ?>
                <form method="post" action="<?= e(url('admin/order-view.php?id=' . $id)) ?>" class="status-actions">
                    <?= csrf_field() ?><input type="hidden" name="action" value="status">
                    <?php foreach ($next as $s): ?>
                        <button class="btn <?= $s === 'cancelled' ? 'btn-outline danger' : 'btn-primary' ?> btn-block" name="status" value="<?= e($s) ?>" type="submit"
                            <?= $s === 'cancelled' ? 'data-confirm="Cancel this order? Stock will be restored."' : '' ?>>
                            <?= ['processing' => 'Start processing', 'shipped' => 'Mark as shipped (emails customer)', 'delivered' => 'Mark as delivered (emails customer)', 'cancelled' => 'Cancel order'][$s] ?></button>
                    <?php endforeach; ?>
                </form>
            <?php else: ?>
                <p class="muted">This order is <?= e($o['status']) ?>. No further status changes.</p>
            <?php endif; ?>

            <?php if ($canMarkPaid): ?>
                <form method="post" action="<?= e(url('admin/order-view.php?id=' . $id)) ?>" class="mt">
                    <?= csrf_field() ?><input type="hidden" name="action" value="mark_paid">
                    <button class="btn btn-dark btn-block" type="submit" data-confirm="Confirm that the payment of <?= e(naira($o['total'])) ?> has been received?"><i class="fa-solid fa-check"></i> Confirm payment received</button>
                </form>
            <?php endif; ?>
            <form method="post" action="<?= e(url('admin/order-view.php?id=' . $id)) ?>" class="mt">
                <?= csrf_field() ?><input type="hidden" name="action" value="resend">
                <button class="btn btn-outline btn-block btn-sm" type="submit"><i class="fa-regular fa-envelope"></i> Resend confirmation email</button>
            </form>
        </section>

        <section class="card">
            <h2>Payment</h2>
            <p><?= e($methodNames[$o['payment_method']] ?? $o['payment_method']) ?> &middot; <?= $o['payment_status'] === 'success' ? '<span class="pay-pill ok">Paid</span>' : '<span class="pay-pill">' . e(ucfirst($o['payment_status'])) . '</span>' ?></p>
            <?php if ($o['paystack_reference']): ?><p class="small muted">Reference<br><code><?= e($o['paystack_reference']) ?></code></p><?php endif; ?>
            <?php foreach ($pay as $p): ?>
                <p class="small muted"><?= e(ucfirst($p['gateway'])) ?>: <?= e($p['status']) ?> &middot; <?= e(naira(from_kobo($p['amount_kobo']))) ?><?= $p['channel'] ? ' via ' . e($p['channel']) : '' ?><?= $p['gateway_response'] ? '<br>' . e($p['gateway_response']) : '' ?></p>
            <?php endforeach; ?>
        </section>

        <section class="card">
            <h2>History</h2>
            <ol class="timeline">
                <?php foreach (array_reverse($hist) as $h): ?>
                    <li><strong><?= e(ucfirst($h['status'])) ?></strong><small><?= e(date('j M Y, g:ia', strtotime($h['created_at']))) ?></small></li>
                <?php endforeach; ?>
            </ol>
        </section>
    </aside>
</div>
<?php require __DIR__ . '/_footer.php'; ?>
