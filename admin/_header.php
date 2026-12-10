<?php
/**
 * ShopVerse - admin/_header.php
 * Admin layout (top). Set before including: $adminTitle (string), $adminActive (nav key), optional $adminActions (HTML for the title row).
 * Requires admin_guard() to have been called ($admin array).
 */
$adminTitle  = $adminTitle ?? 'Admin';
$adminActive = $adminActive ?? '';
$pendingOrders = (int)db()->query("SELECT COUNT(*) FROM orders WHERE status IN ('pending','processing')")->fetchColumn();
$unread = admin_unread_messages();
$nav = [
    'dashboard'  => ['index.php',      'fa-gauge-high',  'Dashboard', 0],
    'orders'     => ['orders.php',     'fa-box',         'Orders', $pendingOrders],
    'products'   => ['products.php',   'fa-shirt',       'Products', 0],
    'categories' => ['categories.php', 'fa-tags',        'Categories', 0],
    'users'      => ['users.php',      'fa-users',       'Customers', 0],
    'messages'   => ['messages.php',   'fa-envelope',    'Messages', $unread],
    'shipping'   => ['shipping.php',   'fa-truck-fast',  'Shipping zones', 0],
    'maillog'    => ['mail-log.php',   'fa-paper-plane', 'Email log', 0],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($adminTitle) ?> | <?= e(SITE_NAME) ?> Admin</title>
    <link rel="icon" type="image/svg+xml" href="<?= e(asset('images/favicon.svg')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700&family=Sora:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/admin.css')) ?>">
</head>
<body class="admin">
<div class="adm-shell">
    <div class="adm-overlay" id="admOverlay" hidden></div>
    <aside class="adm-side" id="admSide" aria-label="Admin navigation">
        <a class="adm-brand" href="<?= e(url('admin/index.php')) ?>"><img src="<?= e(asset('images/logo.svg')) ?>" alt="<?= e(SITE_NAME) ?>" width="140" height="32"><span>Admin</span></a>
        <nav>
            <?php foreach ($nav as $key => [$href, $icon, $label, $badge]): ?>
                <a href="<?= e(url('admin/' . $href)) ?>" class="<?= $adminActive === $key ? 'active' : '' ?>">
                    <i class="fa-solid <?= e($icon) ?>"></i> <?= e($label) ?>
                    <?php if ($badge > 0): ?><span class="adm-badge"><?= (int)$badge ?></span><?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>
        <div class="adm-side-foot">
            <a href="<?= e(url()) ?>" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i> View store</a>
            <a href="<?= e(url('admin/account.php')) ?>" class="<?= $adminActive === 'account' ? 'active' : '' ?>"><i class="fa-solid fa-user-shield"></i> My account</a>
            <a href="<?= e(url('admin/logout.php?t=' . csrf_token())) ?>"><i class="fa-solid fa-arrow-right-from-bracket"></i> Log out</a>
        </div>
    </aside>

    <div class="adm-main">
        <header class="adm-top">
            <button class="icon-btn adm-menu" id="admMenu" aria-label="Open menu" aria-controls="admSide"><i class="fa-solid fa-bars"></i></button>
            <h1><?= e($adminTitle) ?></h1>
            <div class="adm-top-actions"><?= $adminActions ?? '' ?></div>
            <span class="adm-user" title="<?= e($admin['email']) ?>"><i class="fa-regular fa-circle-user"></i> <?= e($admin['name']) ?></span>
        </header>
        <?= flash_render() ?>
        <main class="adm-content" id="main">
