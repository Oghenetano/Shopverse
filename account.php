<?php
/**
 * ShopVerse - account.php
 * Dashboard: overview, order history with live tracking bar
 * (Pending -> Processing -> Shipped -> Delivered), addresses, wishlist, profile & password.
 * Every form posts back here (CSRF-protected) and redirects (post/redirect/get).
 */
require_once __DIR__ . '/includes/functions.php';

require_login();
$pdo    = db();
$uid    = current_user_id();
$user   = current_user();
$states = get_all_states();
$errors = [];
$old    = [];
$active = 'overview';

/** Validate an address form. Returns [clean, errors]. */
function account_validate_address(array $in, array $states): array
{
    $c = [
        'full_name'    => trim((string)($in['full_name'] ?? '')),
        'phone'        => preg_replace('/[\s-]/', '', trim((string)($in['phone'] ?? ''))),
        'address_line' => trim((string)($in['address_line'] ?? '')),
        'city'         => trim((string)($in['city'] ?? '')),
        'state'        => trim((string)($in['state'] ?? '')),
        'is_default'   => !empty($in['is_default']) ? 1 : 0,
    ];
    $e = [];
    if (mb_strlen($c['full_name']) < 3)       $e['full_name']    = 'Enter the recipient\'s full name.';
    if (!valid_ng_phone($c['phone']))         $e['phone']        = 'Enter a valid Nigerian phone number.';
    if (mb_strlen($c['address_line']) < 8)    $e['address_line'] = 'Enter the full street address.';
    if (mb_strlen($c['city']) < 2)            $e['city']         = 'Enter the city or town.';
    if (!in_array($c['state'], $states, true)) $e['state']       = 'Select a state.';
    return [$c, $e];
}

/* ------------------------------------------------------------------
 | FORM ACTIONS
 ------------------------------------------------------------------ */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');

    switch ($action) {
        case 'add_address':
        case 'update_address':
            $active = 'addresses';
            [$clean, $errors] = account_validate_address($_POST, $states);
            $old = $clean;
            $aid = (int)($_POST['address_id'] ?? 0);
            if ($action === 'add_address') {
                $cnt = $pdo->prepare('SELECT COUNT(*) FROM addresses WHERE user_id = ?');
                $cnt->execute([$uid]);
                if ((int)$cnt->fetchColumn() >= 10) $errors['general'] = 'You can save up to 10 addresses. Delete one to add another.';
            }
            if (!$errors) {
                if ($clean['is_default']) {
                    $pdo->prepare('UPDATE addresses SET is_default = 0 WHERE user_id = ?')->execute([$uid]);
                }
                if ($action === 'add_address') {
                    $first = $pdo->prepare('SELECT COUNT(*) FROM addresses WHERE user_id = ?');
                    $first->execute([$uid]);
                    $isDef = $clean['is_default'] || (int)$first->fetchColumn() === 0 ? 1 : 0;
                    $pdo->prepare('INSERT INTO addresses (user_id, full_name, phone, address_line, city, state, is_default) VALUES (?,?,?,?,?,?,?)')
                        ->execute([$uid, $clean['full_name'], $clean['phone'], $clean['address_line'], $clean['city'], $clean['state'], $isDef]);
                    flash_set('success', 'Address saved.');
                } else {
                    $pdo->prepare('UPDATE addresses SET full_name = ?, phone = ?, address_line = ?, city = ?, state = ?, is_default = ? WHERE id = ? AND user_id = ?')
                        ->execute([$clean['full_name'], $clean['phone'], $clean['address_line'], $clean['city'], $clean['state'], $clean['is_default'], $aid, $uid]);
                    flash_set('success', 'Address updated.');
                }
                redirect('account.php#addresses');
            }
            $errors['_action'] = $action; $errors['_id'] = $aid;
            break;

        case 'delete_address':
            $pdo->prepare('DELETE FROM addresses WHERE id = ? AND user_id = ?')->execute([(int)($_POST['address_id'] ?? 0), $uid]);
            // keep one default if any addresses remain
            $pdo->prepare('UPDATE addresses SET is_default = 1 WHERE user_id = ? AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM addresses WHERE user_id = ? AND is_default = 1) d) ORDER BY id DESC LIMIT 1')->execute([$uid, $uid]);
            flash_set('success', 'Address removed.');
            redirect('account.php#addresses');

        case 'default_address':
            $aid = (int)($_POST['address_id'] ?? 0);
            $own = $pdo->prepare('SELECT 1 FROM addresses WHERE id = ? AND user_id = ?');
            $own->execute([$aid, $uid]);
            if ($own->fetchColumn()) {
                $pdo->prepare('UPDATE addresses SET is_default = (id = ?) WHERE user_id = ?')->execute([$aid, $uid]);
                flash_set('success', 'Default address updated.');
            }
            redirect('account.php#addresses');

        case 'update_profile':
            $active = 'profile';
            $fn = trim((string)($_POST['first_name'] ?? '')); $ln = trim((string)($_POST['last_name'] ?? ''));
            $ph = preg_replace('/[\s-]/', '', trim((string)($_POST['phone'] ?? '')));
            $old = ['first_name' => $fn, 'last_name' => $ln, 'phone' => $ph];
            if (mb_strlen($fn) < 2 || mb_strlen($fn) > 60) $errors['first_name'] = 'Enter your first name.';
            if (mb_strlen($ln) < 2 || mb_strlen($ln) > 60) $errors['last_name']  = 'Enter your last name.';
            if ($ph !== '' && !valid_ng_phone($ph))        $errors['phone']      = 'Enter a valid Nigerian phone number.';
            if (!$errors) {
                $pdo->prepare('UPDATE users SET first_name = ?, last_name = ?, phone = ? WHERE id = ?')->execute([$fn, $ln, $ph ?: null, $uid]);
                flash_set('success', 'Profile updated.');
                redirect('account.php#profile');
            }
            break;

        case 'change_password':
            $active = 'profile';
            $cur = (string)($_POST['current_password'] ?? ''); $new = (string)($_POST['new_password'] ?? ''); $conf = (string)($_POST['new_password_confirm'] ?? '');
            $h = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
            $h->execute([$uid]);
            if (rate_limited('chgpw', 6, 600))                    $errors['pw_general'] = 'Too many attempts. Please wait a few minutes.';
            elseif (!password_verify($cur, (string)$h->fetchColumn())) $errors['current_password'] = 'Your current password is incorrect.';
            elseif (!valid_password($new) || strlen($new) > 72)   $errors['new_password'] = 'Use 8-72 characters with at least one letter and one number.';
            elseif ($new !== $conf)                               $errors['new_password_confirm'] = 'Passwords do not match.';
            if (!$errors) {
                $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $uid]);
                session_regenerate_id(true);
                flash_set('success', 'Password changed.');
                redirect('account.php#profile');
            }
            break;
    }
}

/* ------------------------------------------------------------------
 | PAGE DATA
 ------------------------------------------------------------------ */
$st = $pdo->prepare('SELECT * FROM orders WHERE user_id = ? ORDER BY id DESC LIMIT 20');
$st->execute([$uid]);
$orders = $st->fetchAll();

$itemsBy = []; $timesBy = [];
if ($orders) {
    $ids = array_map(fn($o) => (int)$o['id'], $orders);
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $q = $pdo->prepare("SELECT oi.*, p.slug FROM order_items oi LEFT JOIN products p ON p.id = oi.product_id WHERE oi.order_id IN ($in) ORDER BY oi.id");
    $q->execute($ids);
    foreach ($q->fetchAll() as $it) $itemsBy[$it['order_id']][] = $it;
    $q = $pdo->prepare("SELECT order_id, status, MIN(created_at) t FROM order_status_history WHERE order_id IN ($in) GROUP BY order_id, status");
    $q->execute($ids);
    foreach ($q->fetchAll() as $r) $timesBy[$r['order_id']][$r['status']] = $r['t'];
}

$st = $pdo->prepare('SELECT * FROM addresses WHERE user_id = ? ORDER BY is_default DESC, id DESC');
$st->execute([$uid]);
$addresses = $st->fetchAll();

$wish = get_products('p.id IN (SELECT product_id FROM wishlist WHERE user_id = ' . (int)$uid . ')', [], 'p.id DESC', 4);
$wishCount = wishlist_count();

$full = $pdo->prepare('SELECT first_name, last_name, email, phone, welcome_code, created_at FROM users WHERE id = ?');
$full->execute([$uid]);
$profile = $full->fetch();
if ($active === 'profile' && $old && isset($old['first_name'])) { $profile = array_merge($profile, $old); }

$f   = fn(string $k) => isset($errors[$k]) ? '<span class="field-error" role="alert">' . e($errors[$k]) . '</span>' : '';
$inv = fn(string $k) => isset($errors[$k]) ? ' is-invalid' : '';
$hasLive = (bool)array_filter($orders, fn($o) => in_array($o['status'], ['pending', 'processing', 'shipped'], true));
$methodNames = ['paystack' => 'Paystack', 'flutterwave' => 'Flutterwave', 'bank_transfer' => 'Bank transfer', 'cod' => 'Cash on delivery'];

$pageTitle = 'My account';
$bodyClass = 'page-account';
$extraCss  = ['account.css'];
$extraJs   = ['account.js'];
require_once __DIR__ . '/includes/header.php';
?>
<div class="container">
    <ul class="breadcrumb"><li><a href="<?= e(url()) ?>">Home</a></li><li>My account</li></ul>

    <div class="acc-layout" data-active="<?= e($active) ?>" data-live="<?= $hasLive ? '1' : '0' ?>">
        <nav class="acc-nav card" aria-label="Account sections">
            <p class="acc-hello">Hi, <strong><?= e($profile['first_name']) ?></strong></p>
            <a href="#overview" data-acc-link="overview"><i class="fa-solid fa-gauge-high"></i> Overview</a>
            <a href="#orders" data-acc-link="orders"><i class="fa-solid fa-box"></i> My orders <?php if ($orders): ?><span class="pill"><?= count($orders) ?></span><?php endif; ?></a>
            <a href="#addresses" data-acc-link="addresses"><i class="fa-solid fa-location-dot"></i> Addresses</a>
            <a href="#wishlist" data-acc-link="wishlist"><i class="fa-regular fa-heart"></i> Wishlist <?php if ($wishCount): ?><span class="pill"><?= (int)$wishCount ?></span><?php endif; ?></a>
            <a href="#profile" data-acc-link="profile"><i class="fa-regular fa-user"></i> Profile &amp; password</a>
            <a href="<?= e(url('logout.php?t=' . csrf_token())) ?>" class="acc-logout"><i class="fa-solid fa-arrow-right-from-bracket"></i> Log out</a>
        </nav>

        <div class="acc-main">

            <!-- ============ OVERVIEW ============ -->
            <section id="overview" class="acc-section" data-acc-section aria-labelledby="h-overview">
                <h1 id="h-overview" class="acc-title">Welcome back, <?= e($profile['first_name']) ?></h1>
                <div class="stat-grid">
                    <a class="stat card" href="#orders" data-acc-link="orders"><i class="fa-solid fa-box"></i><strong><?= count($orders) ?></strong><span>Orders</span></a>
                    <a class="stat card" href="#wishlist" data-acc-link="wishlist"><i class="fa-regular fa-heart"></i><strong><?= (int)$wishCount ?></strong><span>Wishlist items</span></a>
                    <a class="stat card" href="#addresses" data-acc-link="addresses"><i class="fa-solid fa-location-dot"></i><strong><?= count($addresses) ?></strong><span>Saved addresses</span></a>
                </div>

                <?php if (!$orders && $profile['welcome_code']): ?>
                    <div class="card welcome-card">
                        <i class="fa-solid fa-gift"></i>
                        <div><h2>Your welcome gift</h2><p>Use code <strong class="code"><?= e($profile['welcome_code']) ?></strong> in your cart for <?= (int)WELCOME_DISCOUNT_PERCENT ?>% off your first order.</p></div>
                        <a class="btn btn-primary" href="<?= e(url('products.php')) ?>">Start shopping</a>
                    </div>
                <?php endif; ?>

                <?php if ($orders): $o = $orders[0]; ?>
                    <div class="card" data-order="<?= e($o['order_number']) ?>">
                        <div class="card-head"><h2>Latest order <small class="muted"><?= e($o['order_number']) ?></small></h2><a class="link-more" href="#orders" data-acc-link="orders">All orders</a></div>
                        <?= render_order_tracker($o, $timesBy[$o['id']] ?? []) ?>
                    </div>
                <?php endif; ?>
            </section>

            <!-- ============ ORDERS ============ -->
            <section id="orders" class="acc-section" data-acc-section aria-labelledby="h-orders">
                <h2 id="h-orders" class="acc-title">My orders</h2>
                <?php if (!$orders): ?>
                    <div class="card empty-state"><i class="fa-solid fa-box-open"></i><h2>No orders yet</h2><p>When you place an order, you can follow it here.</p>
                        <a class="btn btn-primary" href="<?= e(url('products.php')) ?>">Start shopping</a></div>
                <?php endif; ?>

                <?php foreach ($orders as $o): $its = $itemsBy[$o['id']] ?? []; ?>
                    <article class="order-card card" data-order="<?= e($o['order_number']) ?>">
                        <header class="oc-head">
                            <div><strong class="oc-num"><?= e($o['order_number']) ?></strong><small class="muted">Placed <?= e(date('j M Y, g:ia', strtotime($o['created_at']))) ?></small></div>
                            <div class="oc-right"><?= status_badge($o['status']) ?><strong><?= e(naira($o['total'])) ?></strong></div>
                        </header>

                        <?= render_order_tracker($o, $timesBy[$o['id']] ?? []) ?>

                        <?php if ($o['payment_status'] === 'pending' && in_array($o['payment_method'], ['paystack', 'flutterwave'], true) && $o['status'] === 'pending'): ?>
                            <p class="note">Waiting for payment confirmation. <a href="<?= e(url('order-confirmation.php?order=' . urlencode($o['order_number']))) ?>">Check status</a></p>
                        <?php elseif ($o['payment_method'] === 'bank_transfer' && $o['payment_status'] !== 'success' && $o['status'] === 'pending'): ?>
                            <p class="note">Awaiting your bank transfer. <a href="<?= e(url('order-confirmation.php?order=' . urlencode($o['order_number']))) ?>">See transfer details</a></p>
                        <?php endif; ?>

                        <details class="oc-details">
                            <summary>View details (<?= count($its) ?> <?= count($its) === 1 ? 'item' : 'items' ?>)</summary>
                            <ul class="oc-items">
                                <?php foreach ($its as $it): ?>
                                    <li>
                                        <img src="<?= e(img_url($it['product_image'])) ?>" alt="" width="56" height="56" loading="lazy">
                                        <span><?= e($it['product_name']) ?><small><?= e(trim(($it['size'] ?? '') . ' ' . ($it['color'] ?? ''))) ?> &times; <?= (int)$it['quantity'] ?></small>
                                            <?php if ($o['status'] === 'delivered' && !empty($it['slug'])): ?><a class="small-link" href="<?= e(url('product-details.php?slug=' . urlencode($it['slug']) . '#reviews')) ?>">Write a review</a><?php endif; ?>
                                        </span>
                                        <strong><?= e(naira($it['line_total'])) ?></strong>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                            <div class="oc-meta">
                                <div><h4>Delivery</h4><p><?= e($o['customer_name']) ?>, <?= e($o['shipping_address']) ?>, <?= e($o['shipping_city']) ?>, <?= e($o['shipping_state']) ?><br>Zone <?= e($o['delivery_zone']) ?>: <?= e($o['estimated_delivery']) ?></p></div>
                                <div><h4>Payment</h4><p><?= e($methodNames[$o['payment_method']] ?? $o['payment_method']) ?><?= $o['payment_status'] === 'success' ? ' (paid)' : '' ?><br>
                                    Subtotal <?= e(naira($o['subtotal'])) ?> &middot; Shipping <?= $o['shipping_fee'] > 0 ? e(naira($o['shipping_fee'])) : 'FREE' ?><?= $o['discount'] > 0 ? ' &middot; Discount -' . e(naira($o['discount'])) : '' ?></p></div>
                            </div>
                        </details>
                    </article>
                <?php endforeach; ?>
            </section>

            <!-- ============ ADDRESSES ============ -->
            <section id="addresses" class="acc-section" data-acc-section aria-labelledby="h-addr">
                <h2 id="h-addr" class="acc-title">Saved addresses</h2>
                <?php if (isset($errors['general'])): ?><div class="alert alert-error"><?= e($errors['general']) ?></div><?php endif; ?>

                <div class="addr-grid">
                    <?php foreach ($addresses as $a):
                        $editing = ($errors['_action'] ?? '') === 'update_address' && (int)($errors['_id'] ?? 0) === (int)$a['id'];
                        $v = $editing ? $old : $a; ?>
                        <article class="addr card<?= $a['is_default'] ? ' is-default' : '' ?>">
                            <?php if ($a['is_default']): ?><span class="badge badge-best">Default</span><?php endif; ?>
                            <p><strong><?= e($a['full_name']) ?></strong><br><?= e($a['address_line']) ?><br><?= e($a['city']) ?>, <?= e($a['state']) ?><br><?= e($a['phone']) ?></p>
                            <div class="addr-actions">
                                <?php if (!$a['is_default']): ?>
                                    <form method="post" action="<?= e(url('account.php')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="default_address"><input type="hidden" name="address_id" value="<?= (int)$a['id'] ?>"><button class="link-btn">Make default</button></form>
                                <?php endif; ?>
                                <form method="post" action="<?= e(url('account.php')) ?>" data-confirm="Delete this address?"><?= csrf_field() ?><input type="hidden" name="action" value="delete_address"><input type="hidden" name="address_id" value="<?= (int)$a['id'] ?>"><button class="link-btn danger">Delete</button></form>
                            </div>
                            <details class="addr-edit" <?= $editing ? 'open' : '' ?>>
                                <summary>Edit</summary>
                                <form method="post" action="<?= e(url('account.php')) ?>" novalidate>
                                    <?= csrf_field() ?><input type="hidden" name="action" value="update_address"><input type="hidden" name="address_id" value="<?= (int)$a['id'] ?>">
                                    <?php include __DIR__ . '/includes/address_fields.php'; ?>
                                    <button class="btn btn-primary btn-sm" type="submit">Save changes</button>
                                </form>
                            </details>
                        </article>
                    <?php endforeach; ?>

                    <?php $addingErr = ($errors['_action'] ?? '') === 'add_address'; ?>
                    <details class="addr-add card" <?= $addingErr || !$addresses ? 'open' : '' ?>>
                        <summary><i class="fa-solid fa-plus"></i> Add a new address</summary>
                        <form method="post" action="<?= e(url('account.php')) ?>" novalidate>
                            <?= csrf_field() ?><input type="hidden" name="action" value="add_address">
                            <?php $a = []; $v = $addingErr ? $old : []; $editing = $addingErr; include __DIR__ . '/includes/address_fields.php'; ?>
                            <button class="btn btn-primary" type="submit">Save address</button>
                        </form>
                    </details>
                </div>
            </section>

            <!-- ============ WISHLIST ============ -->
            <section id="wishlist" class="acc-section" data-acc-section aria-labelledby="h-wish">
                <div class="card-head"><h2 id="h-wish" class="acc-title">Wishlist</h2><?php if ($wishCount > 4): ?><a class="link-more" href="<?= e(url('wishlist.php')) ?>">View all <?= (int)$wishCount ?></a><?php endif; ?></div>
                <?php if (!$wish): ?>
                    <div class="card empty-state"><i class="fa-regular fa-heart"></i><h2>Your wishlist is empty</h2><p>Tap the heart on any product to save it here.</p>
                        <a class="btn btn-primary" href="<?= e(url('products.php')) ?>">Browse products</a></div>
                <?php else: ?>
                    <div class="grid grid-products"><?php foreach ($wish as $p) echo render_product_card($p); ?></div>
                <?php endif; ?>
            </section>

            <!-- ============ PROFILE ============ -->
            <section id="profile" class="acc-section" data-acc-section aria-labelledby="h-prof">
                <h2 id="h-prof" class="acc-title">Profile &amp; password</h2>
                <div class="two-col">
                    <form class="card" method="post" action="<?= e(url('account.php')) ?>" novalidate>
                        <h3>Your details</h3>
                        <?= csrf_field() ?><input type="hidden" name="action" value="update_profile">
                        <div class="form-row">
                            <div class="form-group"><label for="pf_fn">First name</label><input class="form-control<?= $inv('first_name') ?>" id="pf_fn" name="first_name" value="<?= e($profile['first_name']) ?>" required><?= $f('first_name') ?></div>
                            <div class="form-group"><label for="pf_ln">Last name</label><input class="form-control<?= $inv('last_name') ?>" id="pf_ln" name="last_name" value="<?= e($profile['last_name']) ?>" required><?= $f('last_name') ?></div>
                        </div>
                        <div class="form-group"><label for="pf_em">Email</label><input class="form-control" id="pf_em" value="<?= e($profile['email']) ?>" disabled><small class="muted">Contact support to change your email.</small></div>
                        <div class="form-group"><label for="pf_ph">Phone</label><input class="form-control<?= $inv('phone') ?>" id="pf_ph" name="phone" type="tel" value="<?= e($profile['phone'] ?? '') ?>" placeholder="08031234567"><?= $f('phone') ?></div>
                        <button class="btn btn-primary" type="submit">Save profile</button>
                    </form>

                    <form class="card" method="post" action="<?= e(url('account.php')) ?>" novalidate>
                        <h3>Change password</h3>
                        <?= csrf_field() ?><input type="hidden" name="action" value="change_password">
                        <?= $f('pw_general') ?>
                        <div class="form-group"><label for="pw_cur">Current password</label><input class="form-control<?= $inv('current_password') ?>" id="pw_cur" name="current_password" type="password" autocomplete="current-password" required><?= $f('current_password') ?></div>
                        <div class="form-group"><label for="pw_new">New password</label><input class="form-control<?= $inv('new_password') ?>" id="pw_new" name="new_password" type="password" autocomplete="new-password" minlength="8" maxlength="72" required><?= $f('new_password') ?></div>
                        <div class="form-group"><label for="pw_new2">Confirm new password</label><input class="form-control<?= $inv('new_password_confirm') ?>" id="pw_new2" name="new_password_confirm" type="password" autocomplete="new-password" required><?= $f('new_password_confirm') ?></div>
                        <button class="btn btn-dark" type="submit">Update password</button>
                    </form>
                </div>
            </section>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
