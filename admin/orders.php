<?php
/** ShopVerse - admin/orders.php : order list with filters, search and pagination. */
require_once __DIR__ . '/../includes/admin.php';
$admin = admin_guard();
$pdo = db();

$status  = (string)($_GET['status'] ?? '');
$pay     = (string)($_GET['pay'] ?? '');
$method  = (string)($_GET['method'] ?? '');
$q       = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 80);
$userId  = (int)($_GET['user'] ?? 0);

$W = ['1=1']; $P = [];
if (in_array($status, ['pending', 'processing', 'shipped', 'delivered', 'cancelled', 'abandoned'], true)) { $W[] = 'o.status = ?'; $P[] = $status; } else { $status = ''; }
if ($pay === 'paid') { $W[] = "o.payment_status = 'success'"; } elseif ($pay === 'unpaid') { $W[] = "o.payment_status <> 'success'"; } else { $pay = ''; }
if (in_array($method, ['paystack', 'flutterwave', 'bank_transfer', 'cod'], true)) { $W[] = 'o.payment_method = ?'; $P[] = $method; } else { $method = ''; }
if ($userId) { $W[] = 'o.user_id = ?'; $P[] = $userId; }
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $W[] = '(o.order_number LIKE ? OR o.customer_name LIKE ? OR o.customer_email LIKE ? OR o.customer_phone LIKE ?)';
    array_push($P, $like, $like, $like, $like);
}
$where = implode(' AND ', $W);

$st = $pdo->prepare("SELECT COUNT(*) FROM orders o WHERE $where"); $st->execute($P);
$pg = paginate((int)$st->fetchColumn(), 20);
$st = $pdo->prepare("SELECT o.*, (SELECT COUNT(*) FROM order_items WHERE order_id = o.id) items FROM orders o WHERE $where ORDER BY o.id DESC LIMIT {$pg['per_page']} OFFSET {$pg['offset']}");
$st->execute($P);
$orders = $st->fetchAll();

$methodNames = ['paystack' => 'Paystack', 'flutterwave' => 'Flutterwave', 'bank_transfer' => 'Bank transfer', 'cod' => 'Cash on delivery'];
$adminTitle = 'Orders'; $adminActive = 'orders';
require __DIR__ . '/_header.php';
?>
<form class="filter-bar card" method="get" action="<?= e(url('admin/orders.php')) ?>">
    <input class="form-control" type="search" name="q" value="<?= e($q) ?>" placeholder="Search order no., name, email, phone" aria-label="Search orders">
    <select class="form-control" name="status" aria-label="Status">
        <option value="">All statuses</option>
        <?php foreach (['pending', 'processing', 'shipped', 'delivered', 'cancelled', 'abandoned'] as $s): ?><option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option><?php endforeach; ?>
    </select>
    <select class="form-control" name="pay" aria-label="Payment">
        <option value="">Any payment</option><option value="paid" <?= $pay === 'paid' ? 'selected' : '' ?>>Paid</option><option value="unpaid" <?= $pay === 'unpaid' ? 'selected' : '' ?>>Not paid</option>
    </select>
    <select class="form-control" name="method" aria-label="Method">
        <option value="">Any method</option>
        <?php foreach ($methodNames as $k => $v): ?><option value="<?= $k ?>" <?= $method === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
    </select>
    <?php if ($userId): ?><input type="hidden" name="user" value="<?= $userId ?>"><?php endif; ?>
    <button class="btn btn-dark" type="submit">Filter</button>
    <a class="btn btn-outline" href="<?= e(url('admin/orders.php')) ?>">Reset</a>
</form>

<section class="card">
    <p class="muted small"><?= (int)$pg['total'] ?> order<?= $pg['total'] === 1 ? '' : 's' ?><?= $userId ? ' for this customer' : '' ?></p>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Order</th><th>Customer</th><th>Date</th><th>Items</th><th>Total</th><th>Method</th><th>Payment</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($orders as $o): ?>
                <tr>
                    <td><a href="<?= e(url('admin/order-view.php?id=' . (int)$o['id'])) ?>"><strong><?= e($o['order_number']) ?></strong></a></td>
                    <td><?= e($o['customer_name']) ?><br><small class="muted"><?= e($o['shipping_state']) ?></small></td>
                    <td><?= e(date('j M Y, g:ia', strtotime($o['created_at']))) ?></td>
                    <td><?= (int)$o['items'] ?></td>
                    <td><strong><?= e(naira($o['total'])) ?></strong></td>
                    <td><?= e($methodNames[$o['payment_method']] ?? $o['payment_method']) ?></td>
                    <td><?= $o['payment_status'] === 'success' ? '<span class="pay-pill ok">Paid</span>' : '<span class="pay-pill">' . e(ucfirst($o['payment_status'])) . '</span>' ?></td>
                    <td><?= status_badge($o['status']) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$orders): ?><tr><td colspan="8" class="muted center">No orders match.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
    <?= pagination_html($pg) ?>
</section>
<?php require __DIR__ . '/_footer.php'; ?>
