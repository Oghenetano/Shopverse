<?php
/** ShopVerse - admin/messages.php : contact form + bulk enquiries. */
require_once __DIR__ . '/../includes/admin.php';
$admin = admin_guard();
$pdo = db();

if (admin_is_post()) {
    $mid = (int)($_POST['id'] ?? 0);
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'read')   $pdo->prepare('UPDATE contact_messages SET is_read = 1 WHERE id = ?')->execute([$mid]);
    if ($action === 'unread') $pdo->prepare('UPDATE contact_messages SET is_read = 0 WHERE id = ?')->execute([$mid]);
    if ($action === 'delete') { $pdo->prepare('DELETE FROM contact_messages WHERE id = ?')->execute([$mid]); flash_set('success', 'Message deleted.'); }
    if ($action === 'read_all') { $pdo->exec('UPDATE contact_messages SET is_read = 1'); flash_set('success', 'All messages marked as read.'); }
    redirect('admin/messages.php' . (!empty($_POST['filter']) ? '?filter=' . urlencode((string)$_POST['filter']) : ''));
}

$filter = ($_GET['filter'] ?? '') === 'unread' ? 'unread' : '';
$view = (int)($_GET['view'] ?? 0);
if ($view) $pdo->prepare('UPDATE contact_messages SET is_read = 1 WHERE id = ?')->execute([$view]);      // opening a message reads it

$where = $filter === 'unread' ? 'WHERE is_read = 0' : '';
$total = (int)$pdo->query("SELECT COUNT(*) FROM contact_messages $where")->fetchColumn();
$pg = paginate($total, 20);
$msgs = $pdo->query("SELECT * FROM contact_messages $where ORDER BY id DESC LIMIT {$pg['per_page']} OFFSET {$pg['offset']}")->fetchAll();

$adminTitle = 'Messages'; $adminActive = 'messages';
$adminActions = '<form method="post" action="' . e(url('admin/messages.php')) . '" class="inline">' . csrf_field() . '<input type="hidden" name="action" value="read_all"><button class="btn btn-outline btn-sm" type="submit">Mark all read</button></form>';
require __DIR__ . '/_header.php';
?>
<div class="tabs-bar">
    <a class="<?= $filter === '' ? 'active' : '' ?>" href="<?= e(url('admin/messages.php')) ?>">All</a>
    <a class="<?= $filter === 'unread' ? 'active' : '' ?>" href="<?= e(url('admin/messages.php?filter=unread')) ?>">Unread</a>
</div>
<section class="msg-list">
<?php foreach ($msgs as $m): $open = $view === (int)$m['id']; $bulk = str_starts_with($m['subject'], 'Bulk'); ?>
    <article class="msg card<?= $m['is_read'] ? '' : ' unread' ?>">
        <header>
            <div><strong><?= e($m['name']) ?></strong> <?= $bulk ? '<span class="badge badge-flash">Bulk</span>' : '' ?><br><small class="muted"><?= e($m['email']) ?><?= $m['phone'] ? ' &middot; ' . e($m['phone']) : '' ?> &middot; <?= e(date('j M Y, g:ia', strtotime($m['created_at']))) ?></small></div>
            <a class="msg-subject" href="<?= e(url('admin/messages.php?' . ($filter ? 'filter=unread&' : '') . 'view=' . (int)$m['id'])) ?>"><?= e($m['subject']) ?></a>
        </header>
        <?php if ($open): ?>
            <div class="msg-body"><?= nl2br(e($m['message'])) ?></div>
            <div class="msg-actions">
                <a class="btn btn-primary btn-sm" href="mailto:<?= e($m['email']) ?>?subject=<?= rawurlencode('Re: ' . $m['subject']) ?>"><i class="fa-regular fa-envelope"></i> Reply by email</a>
                <?php if ($m['phone']): ?><a class="btn btn-outline btn-sm" href="https://wa.me/<?= e(preg_replace('/^0/', '234', preg_replace('/\D/', '', $m['phone']))) ?>" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i> WhatsApp</a><?php endif; ?>
                <form method="post" action="<?= e(url('admin/messages.php')) ?>" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><input type="hidden" name="filter" value="<?= e($filter) ?>"><input type="hidden" name="action" value="unread"><button class="btn btn-outline btn-sm" type="submit">Mark unread</button></form>
                <form method="post" action="<?= e(url('admin/messages.php')) ?>" class="inline" data-confirm="Delete this message?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><input type="hidden" name="filter" value="<?= e($filter) ?>"><input type="hidden" name="action" value="delete"><button class="btn btn-outline btn-sm danger" type="submit">Delete</button></form>
            </div>
        <?php else: ?>
            <p class="msg-preview"><?= e(mb_strimwidth(preg_replace('/\s+/', ' ', $m['message']), 0, 160, '…')) ?></p>
        <?php endif; ?>
    </article>
<?php endforeach; ?>
<?php if (!$msgs): ?><div class="card empty-state"><i class="fa-regular fa-envelope-open"></i><h2>No messages</h2><p>Messages from your contact and bulk-order forms appear here.</p></div><?php endif; ?>
</section>
<?= pagination_html($pg) ?>
<?php require __DIR__ . '/_footer.php'; ?>
