<?php
/** ShopVerse - admin/mail-log.php : every email the store tried to send (with errors). Helps debug SMTP. */
require_once __DIR__ . '/../includes/admin.php';
$admin = admin_guard();
$pdo = db();

$status = ($_GET['status'] ?? '') === 'failed' ? 'failed' : '';
$where = $status ? "WHERE status = 'failed'" : '';
$pg = paginate((int)$pdo->query("SELECT COUNT(*) FROM mail_log $where")->fetchColumn(), 25);
$rows = $pdo->query("SELECT * FROM mail_log $where ORDER BY id DESC LIMIT {$pg['per_page']} OFFSET {$pg['offset']}")->fetchAll();
$failed = (int)$pdo->query("SELECT COUNT(*) FROM mail_log WHERE status = 'failed' AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)")->fetchColumn();

$adminTitle = 'Email log'; $adminActive = 'maillog';
require __DIR__ . '/_header.php';
?>
<?php if (!MAIL_ENABLED): ?><div class="alert alert-warning">Email is switched OFF (<code>MAIL_ENABLED</code> is false in <code>includes/config.php</code>). Nothing is being sent.</div><?php endif; ?>
<?php if ($failed): ?><div class="alert alert-error"><?= $failed ?> email<?= $failed === 1 ? '' : 's' ?> failed in the last 7 days. Check your SMTP settings in <code>includes/config.php</code> and run <code>php tools/mail-test.php you@example.com</code>.</div><?php endif; ?>
<div class="tabs-bar"><a class="<?= $status === '' ? 'active' : '' ?>" href="<?= e(url('admin/mail-log.php')) ?>">All</a><a class="<?= $status === 'failed' ? 'active' : '' ?>" href="<?= e(url('admin/mail-log.php?status=failed')) ?>">Failed</a></div>
<section class="card">
    <div class="table-wrap"><table class="table">
        <thead><tr><th>When</th><th>To</th><th>Subject</th><th>Type</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr><td class="nowrap"><?= e(date('j M, g:ia', strtotime($r['created_at']))) ?></td><td><?= e($r['recipient']) ?></td>
                <td><?= e($r['subject']) ?><?php if ($r['status'] === 'failed' && $r['error_message']): ?><br><small class="err-text"><?= e(mb_strimwidth($r['error_message'], 0, 220, '…')) ?></small><?php endif; ?></td>
                <td><?= e($r['template'] ?: 'n/a') ?></td>
                <td><?= $r['status'] === 'sent' ? '<span class="pay-pill ok">Sent</span>' : '<span class="pay-pill bad">Failed</span>' ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="5" class="muted center">Nothing logged yet.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
    <?= pagination_html($pg) ?>
</section>
<?php require __DIR__ . '/_footer.php'; ?>
