<?php
/** ShopVerse - admin/users.php : customers (search, orders, spend, activate / deactivate). */
require_once __DIR__ . '/../includes/admin.php';
$admin = admin_guard();
$pdo = db();

if (admin_is_post()) {
    $uid = (int)($_POST['id'] ?? 0);
    if (($_POST['action'] ?? '') === 'toggle') {
        $pdo->prepare('UPDATE users SET is_active = 1 - is_active WHERE id = ?')->execute([$uid]);
        flash_set('success', 'Customer account updated. Deactivated customers cannot log in.');
    }
    redirect('admin/users.php?' . http_build_query(array_filter(['q' => $_POST['q'] ?? '', 'page' => $_POST['page'] ?? ''])));
}

$q = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 80);
$W = ['1=1']; $P = [];
if ($q !== '') { $like = '%' . addcslashes($q, '%_\\') . '%'; $W[] = '(u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)'; array_push($P, $like, $like, $like, $like); }
$where = implode(' AND ', $W);

$st = $pdo->prepare("SELECT COUNT(*) FROM users u WHERE $where"); $st->execute($P);
$pg = paginate((int)$st->fetchColumn(), 20);
$st = $pdo->prepare("SELECT u.*, (SELECT COUNT(*) FROM orders o WHERE o.user_id = u.id AND o.status <> 'abandoned') orders_n,
        (SELECT COALESCE(SUM(o.total),0) FROM orders o WHERE o.user_id = u.id AND o.payment_status = 'success') spent
        FROM users u WHERE $where ORDER BY u.id DESC LIMIT {$pg['per_page']} OFFSET {$pg['offset']}");
$st->execute($P);
$users = $st->fetchAll();

$adminTitle = 'Customers'; $adminActive = 'users';
require __DIR__ . '/_header.php';
?>
<form class="filter-bar card" method="get" action="<?= e(url('admin/users.php')) ?>">
    <input class="form-control" type="search" name="q" value="<?= e($q) ?>" placeholder="Search name, email or phone" aria-label="Search customers">
    <button class="btn btn-dark" type="submit">Search</button><a class="btn btn-outline" href="<?= e(url('admin/users.php')) ?>">Reset</a>
</form>
<section class="card">
    <p class="muted small"><?= (int)$pg['total'] ?> customer<?= $pg['total'] === 1 ? '' : 's' ?></p>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Customer</th><th>Phone</th><th>Joined</th><th>Orders</th><th>Total spent</th><th>Active</th></tr></thead>
        <tbody>
        <?php foreach ($users as $u): ?>
            <tr class="<?= $u['is_active'] ? '' : 'is-hidden' ?>">
                <td><strong><?= e($u['first_name'] . ' ' . $u['last_name']) ?></strong><br><small class="muted"><?= e($u['email']) ?></small></td>
                <td><?= e($u['phone'] ?: 'n/a') ?></td>
                <td><?= e(date('j M Y', strtotime($u['created_at']))) ?></td>
                <td><?= (int)$u['orders_n'] ? '<a href="' . e(url('admin/orders.php?user=' . (int)$u['id'])) . '">' . (int)$u['orders_n'] . '</a>' : '0' ?></td>
                <td><?= e(naira($u['spent'])) ?></td>
                <td><form method="post" action="<?= e(url('admin/users.php')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                    <input type="hidden" name="q" value="<?= e($q) ?>"><input type="hidden" name="page" value="<?= (int)$pg['page'] ?>">
                    <button class="switch <?= $u['is_active'] ? 'on' : '' ?>" type="submit" aria-label="<?= $u['is_active'] ? 'Deactivate' : 'Activate' ?> account"><i></i></button></form></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$users): ?><tr><td colspan="6" class="muted center">No customers found.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
    <?= pagination_html($pg) ?>
</section>
<?php require __DIR__ . '/_footer.php'; ?>
