<?php
/**
 * ShopVerse - admin/index.php : sales dashboard (KPIs + charts).
 * "Revenue" counts only orders whose payment is confirmed (payment_status = success).
 */
require_once __DIR__ . '/../includes/admin.php';
$admin = admin_guard();
$pdo = db();

$one = fn(string $sql, array $p = []) => (function () use ($pdo, $sql, $p) { $st = $pdo->prepare($sql); $st->execute($p); return $st->fetchColumn(); })();

// ---- KPIs ----
$rev = fn(string $where) => (float)$one("SELECT COALESCE(SUM(total),0) FROM orders WHERE payment_status = 'success' AND $where");
$revToday = $rev('DATE(created_at) = CURDATE()');
$rev7     = $rev('created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)');
$rev30    = $rev('created_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)');
$revAll   = $rev('1=1');
$orders30 = (int)$one("SELECT COUNT(*) FROM orders WHERE status <> 'abandoned' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)");
$toAction = (int)$one("SELECT COUNT(*) FROM orders WHERE status IN ('pending','processing')");
$customers = (int)$one('SELECT COUNT(*) FROM users');
$newCust30 = (int)$one('SELECT COUNT(*) FROM users WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)');
$aov = (int)$one("SELECT COUNT(*) FROM orders WHERE payment_status = 'success'") ? $revAll / (int)$one("SELECT COUNT(*) FROM orders WHERE payment_status = 'success'") : 0;
$unread = admin_unread_messages();

// ---- revenue by day (last 30 days, zero-filled) ----
$days = [];
for ($i = 29; $i >= 0; $i--) $days[date('Y-m-d', strtotime("-$i day"))] = 0.0;
$st = $pdo->query("SELECT DATE(created_at) d, SUM(total) s FROM orders WHERE payment_status = 'success' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY) GROUP BY DATE(created_at)");
foreach ($st->fetchAll() as $r) if (isset($days[$r['d']])) $days[$r['d']] = (float)$r['s'];
$labels = array_map(fn($d) => date('j M', strtotime($d)), array_keys($days));

// ---- orders by status ----
$statusColors = ['pending' => '#F5A623', 'processing' => '#2563EB', 'shipped' => '#7C3AED', 'delivered' => '#15803D', 'cancelled' => '#D92D20', 'abandoned' => '#9A9AAA'];
$counts = $pdo->query('SELECT status, COUNT(*) n FROM orders GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);
$slices = [];
foreach ($statusColors as $s => $c) $slices[] = ['label' => ucfirst($s), 'value' => (int)($counts[$s] ?? 0), 'color' => $c];

// ---- top products + sales by category (paid orders, last 90 days) ----
$top = $pdo->query(
    "SELECT oi.product_name name, SUM(oi.quantity) units, SUM(oi.line_total) revenue
       FROM order_items oi JOIN orders o ON o.id = oi.order_id
      WHERE o.payment_status = 'success' AND o.created_at >= DATE_SUB(CURDATE(), INTERVAL 90 DAY)
      GROUP BY oi.product_name ORDER BY units DESC, revenue DESC LIMIT 6"
)->fetchAll();
$topRows = array_map(fn($r) => ['label' => $r['name'], 'value' => (int)$r['units'], 'display' => (int)$r['units'] . ' sold'], $top);

$byCat = $pdo->query(
    "SELECT c.name, SUM(oi.line_total) revenue
       FROM order_items oi JOIN orders o ON o.id = oi.order_id JOIN products p ON p.id = oi.product_id JOIN categories c ON c.id = p.category_id
      WHERE o.payment_status = 'success' AND o.created_at >= DATE_SUB(CURDATE(), INTERVAL 90 DAY)
      GROUP BY c.id ORDER BY revenue DESC LIMIT 8"
)->fetchAll();
$catRows = array_map(fn($r) => ['label' => $r['name'], 'value' => (float)$r['revenue'], 'display' => naira($r['revenue'])], $byCat);

// ---- lists ----
$recent = $pdo->query('SELECT id, order_number, customer_name, total, status, payment_status, payment_method, created_at FROM orders ORDER BY id DESC LIMIT 8')->fetchAll();
$low = $pdo->query('SELECT id, name, stock FROM products WHERE is_active = 1 AND stock <= 5 ORDER BY stock, name LIMIT 8')->fetchAll();
$lowCount = (int)$one('SELECT COUNT(*) FROM products WHERE is_active = 1 AND stock <= 5');

$defaultPw = password_verify(ADMIN_DEFAULT_PASSWORD, $admin['password_hash']);

$adminTitle = 'Dashboard'; $adminActive = 'dashboard';
require __DIR__ . '/_header.php';
?>
<?php if ($defaultPw): ?>
    <div class="alert alert-warning" role="alert"><strong>Security:</strong> you are still using the default admin password. <a href="<?= e(url('admin/account.php')) ?>"><u>Change it now</u></a> before going live.</div>
<?php endif; ?>

<section class="kpis" aria-label="Key figures">
    <div class="kpi card"><span>Revenue today</span><strong><?= e(naira($revToday)) ?></strong><small>Last 7 days <?= e(naira($rev7)) ?></small></div>
    <div class="kpi card"><span>Revenue, last 30 days</span><strong><?= e(naira($rev30)) ?></strong><small><?= (int)$orders30 ?> orders</small></div>
    <div class="kpi card"><span>Average order value</span><strong><?= e(naira($aov)) ?></strong><small>All time paid: <?= e(naira($revAll)) ?></small></div>
    <a class="kpi card link" href="<?= e(url('admin/orders.php?status=pending')) ?>"><span>Orders to handle</span><strong><?= $toAction ?></strong><small>Pending + processing</small></a>
    <div class="kpi card"><span>Customers</span><strong><?= $customers ?></strong><small>+<?= $newCust30 ?> in 30 days</small></div>
    <a class="kpi card link" href="<?= e(url('admin/messages.php?filter=unread')) ?>"><span>Unread messages</span><strong><?= $unread ?></strong><small>Contact + bulk enquiries</small></a>
</section>

<section class="card chart-card">
    <div class="card-head"><h2>Revenue, last 30 days</h2><span class="muted small">Paid orders only</span></div>
    <?= svg_line_chart($labels, array_values($days)) ?>
</section>

<div class="grid-2">
    <section class="card"><div class="card-head"><h2>Orders by status</h2></div><?= svg_donut_chart($slices, 'orders') ?></section>
    <section class="card"><div class="card-head"><h2>Best sellers <small class="muted">(90 days)</small></h2></div><?= svg_bar_chart($topRows) ?></section>
</div>

<div class="grid-2">
    <section class="card"><div class="card-head"><h2>Revenue by category <small class="muted">(90 days)</small></h2></div><?= svg_bar_chart($catRows, '#1F1F2B') ?></section>
    <section class="card">
        <div class="card-head"><h2>Low stock <?php if ($lowCount): ?><span class="adm-badge static"><?= $lowCount ?></span><?php endif; ?></h2><a class="link-more" href="<?= e(url('admin/products.php?stock=low')) ?>">View all</a></div>
        <?php if (!$low): ?><p class="muted">All products have healthy stock.</p><?php else: ?>
            <table class="table compact"><tbody>
            <?php foreach ($low as $p): ?>
                <tr><td><a href="<?= e(url('admin/product-edit.php?id=' . (int)$p['id'])) ?>"><?= e($p['name']) ?></a></td>
                    <td class="right"><span class="stock-pill <?= (int)$p['stock'] === 0 ? 'out' : 'low' ?>"><?= (int)$p['stock'] === 0 ? 'Out of stock' : (int)$p['stock'] . ' left' ?></span></td></tr>
            <?php endforeach; ?>
            </tbody></table>
        <?php endif; ?>
    </section>
</div>

<section class="card">
    <div class="card-head"><h2>Recent orders</h2><a class="link-more" href="<?= e(url('admin/orders.php')) ?>">All orders</a></div>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Order</th><th>Customer</th><th>Date</th><th>Total</th><th>Payment</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($recent as $o): ?>
                <tr>
                    <td><a href="<?= e(url('admin/order-view.php?id=' . (int)$o['id'])) ?>"><strong><?= e($o['order_number']) ?></strong></a></td>
                    <td><?= e($o['customer_name']) ?></td>
                    <td><?= e(date('j M, g:ia', strtotime($o['created_at']))) ?></td>
                    <td><?= e(naira($o['total'])) ?></td>
                    <td><?= $o['payment_status'] === 'success' ? '<span class="pay-pill ok">Paid</span>' : '<span class="pay-pill">' . e(ucfirst($o['payment_status'])) . '</span>' ?></td>
                    <td><?= status_badge($o['status']) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$recent): ?><tr><td colspan="6" class="muted">No orders yet.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<?php require __DIR__ . '/_footer.php'; ?>
