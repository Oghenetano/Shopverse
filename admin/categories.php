<?php
/** ShopVerse - admin/categories.php : categories + subcategories (add, edit, hide, delete). */
require_once __DIR__ . '/../includes/admin.php';
$admin = admin_guard();
$pdo = db();
$errors = [];
$editId = (int)($_GET['edit'] ?? 0);

function category_unique_slug(string $name, ?int $exceptId = null): string
{
    $base = slugify($name); $slug = $base; $i = 2;
    $st = db()->prepare('SELECT id FROM categories WHERE slug = ?');
    while (true) {
        $st->execute([$slug]); $found = $st->fetchColumn();
        if (!$found || ($exceptId && (int)$found === $exceptId)) return $slug;
        $slug = $base . '-' . $i++;
    }
}

if (admin_is_post()) {
    $action = (string)($_POST['action'] ?? '');
    $cid = (int)($_POST['id'] ?? 0);

    if ($action === 'save') {
        $name = trim((string)($_POST['name'] ?? ''));
        $parent = (int)($_POST['parent_id'] ?? 0) ?: null;
        $icon = preg_replace('/[^a-z0-9-]/', '', strtolower(trim((string)($_POST['icon'] ?? ''))));
        $desc = mb_substr(trim((string)($_POST['description'] ?? '')), 0, 250);
        $sort = (int)($_POST['sort_order'] ?? 0);
        $active = !empty($_POST['is_active']) ? 1 : 0;

        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) $errors['name'] = 'Enter a name (2-100 characters).';
        if ($parent) {
            $chk = $pdo->prepare('SELECT 1 FROM categories WHERE id = ? AND parent_id IS NULL'); $chk->execute([$parent]);
            if (!$chk->fetchColumn() || $parent === $cid) $errors['parent_id'] = 'Choose a top-level category as the parent.';
        }
        if ($cid && $parent) {                                      // a category that has subcategories cannot become a subcategory
            $kids = $pdo->prepare('SELECT COUNT(*) FROM categories WHERE parent_id = ?'); $kids->execute([$cid]);
            if ((int)$kids->fetchColumn() > 0) $errors['parent_id'] = 'This category has subcategories, so it cannot be moved under another.';
        }
        if (!$errors) {
            if ($cid) {
                $cur = $pdo->prepare('SELECT name, slug FROM categories WHERE id = ?'); $cur->execute([$cid]); $c = $cur->fetch();
                $slug = ($c && $c['name'] === $name) ? $c['slug'] : category_unique_slug($name, $cid);
                $pdo->prepare('UPDATE categories SET name=?, slug=?, parent_id=?, icon=?, description=?, sort_order=?, is_active=? WHERE id=?')
                    ->execute([$name, $slug, $parent, $icon ?: null, $desc ?: null, $sort, $active, $cid]);
                flash_set('success', 'Category updated.');
            } else {
                $pdo->prepare('INSERT INTO categories (name, slug, parent_id, icon, description, sort_order, is_active) VALUES (?,?,?,?,?,?,?)')
                    ->execute([$name, category_unique_slug($name), $parent, $icon ?: null, $desc ?: null, $sort, $active]);
                flash_set('success', 'Category added.');
            }
            redirect('admin/categories.php');
        }
        $editId = $cid;
    } elseif ($action === 'delete') {
        $p = $pdo->prepare('SELECT COUNT(*) FROM products WHERE category_id = ? OR subcategory_id = ?'); $p->execute([$cid, $cid]);
        $k = $pdo->prepare('SELECT COUNT(*) FROM categories WHERE parent_id = ?'); $k->execute([$cid]);
        if ((int)$p->fetchColumn() > 0)      flash_set('error', 'This category still has products. Move or delete them first.');
        elseif ((int)$k->fetchColumn() > 0)  flash_set('error', 'This category has subcategories. Delete those first.');
        else { $pdo->prepare('DELETE FROM categories WHERE id = ?')->execute([$cid]); flash_set('success', 'Category deleted.'); }
        redirect('admin/categories.php');
    } elseif ($action === 'toggle') {
        $pdo->prepare('UPDATE categories SET is_active = 1 - is_active WHERE id = ?')->execute([$cid]);
        flash_set('success', 'Category visibility updated.');
        redirect('admin/categories.php');
    }
}

$all = $pdo->query('SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id OR p.subcategory_id = c.id) products FROM categories c ORDER BY c.parent_id IS NOT NULL, c.sort_order, c.name')->fetchAll();
$tops = array_values(array_filter($all, fn($c) => $c['parent_id'] === null));
$kids = []; foreach ($all as $c) if ($c['parent_id'] !== null) $kids[$c['parent_id']][] = $c;
$editing = null; foreach ($all as $c) if ((int)$c['id'] === $editId) $editing = $c;
$v = $editing ?: ['id' => 0, 'name' => '', 'parent_id' => null, 'icon' => '', 'description' => '', 'sort_order' => count($tops) + 1, 'is_active' => 1];
if ($errors) { $v = array_merge($v, ['name' => $_POST['name'] ?? '', 'icon' => $_POST['icon'] ?? '', 'description' => $_POST['description'] ?? '', 'parent_id' => $_POST['parent_id'] ?? null, 'sort_order' => $_POST['sort_order'] ?? 0, 'is_active' => !empty($_POST['is_active']) ? 1 : 0]); }
$f = fn(string $k) => isset($errors[$k]) ? '<span class="field-error" role="alert">' . e($errors[$k]) . '</span>' : '';

$adminTitle = 'Categories'; $adminActive = 'categories';
require __DIR__ . '/_header.php';
?>
<div class="grid-main">
    <section class="card">
        <h2>All categories</h2>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Name</th><th>Products</th><th>Order</th><th>Visible</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($tops as $c): foreach (array_merge([$c], $kids[$c['id']] ?? []) as $row): $isSub = $row['parent_id'] !== null; ?>
                <tr class="<?= $isSub ? 'sub-row' : '' ?><?= $row['is_active'] ? '' : ' is-hidden' ?>">
                    <td><?= $isSub ? '<span class="indent">&#8627;</span> ' : '<i class="fa-solid ' . e($row['icon'] ?: 'fa-tag') . ' cat-ico"></i> ' ?><strong><?= e($row['name']) ?></strong> <small class="muted">/<?= e($row['slug']) ?></small></td>
                    <td><?= (int)$row['products'] ?></td><td><?= (int)$row['sort_order'] ?></td>
                    <td><form method="post" action="<?= e(url('admin/categories.php')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                        <button class="switch <?= $row['is_active'] ? 'on' : '' ?>" type="submit" aria-label="Toggle visibility"><i></i></button></form></td>
                    <td class="right nowrap">
                        <a class="btn btn-outline btn-sm" href="<?= e(url('admin/categories.php?edit=' . (int)$row['id'])) ?>">Edit</a>
                        <form method="post" action="<?= e(url('admin/categories.php')) ?>" class="inline" data-confirm="Delete &quot;<?= e($row['name']) ?>&quot;?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                            <button class="btn btn-outline btn-sm danger" type="submit" aria-label="Delete <?= e($row['name']) ?>"><i class="fa-regular fa-trash-can"></i></button></form>
                    </td>
                </tr>
            <?php endforeach; endforeach; ?>
            </tbody>
        </table></div>
    </section>

    <aside>
        <form class="card" method="post" action="<?= e(url('admin/categories.php' . ($v['id'] ? '?edit=' . (int)$v['id'] : ''))) ?>" novalidate>
            <h2><?= $v['id'] ? 'Edit category' : 'Add category' ?></h2>
            <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
            <div class="form-group"><label for="c_name">Name</label><input class="form-control<?= isset($errors['name']) ? ' is-invalid' : '' ?>" id="c_name" name="name" value="<?= e($v['name']) ?>" required><?= $f('name') ?></div>
            <div class="form-group"><label for="c_parent">Parent</label>
                <select class="form-control" id="c_parent" name="parent_id"><option value="">None (top-level category)</option>
                    <?php foreach ($tops as $c): if ((int)$c['id'] === (int)$v['id']) continue; ?><option value="<?= (int)$c['id'] ?>" <?= (int)$v['parent_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
                </select><?= $f('parent_id') ?></div>
            <div class="form-group"><label for="c_icon">Icon <span class="muted">(Font Awesome name, top-level only)</span></label><input class="form-control" id="c_icon" name="icon" value="<?= e($v['icon']) ?>" placeholder="fa-shirt"></div>
            <div class="form-group"><label for="c_desc">Description</label><input class="form-control" id="c_desc" name="description" maxlength="250" value="<?= e($v['description']) ?>"></div>
            <div class="form-row">
                <div class="form-group"><label for="c_sort">Sort order</label><input class="form-control" id="c_sort" name="sort_order" type="number" value="<?= (int)$v['sort_order'] ?>"></div>
                <label class="check inline-check"><input type="checkbox" name="is_active" value="1" <?= $v['is_active'] ? 'checked' : '' ?>> <span>Visible</span></label>
            </div>
            <button class="btn btn-primary" type="submit"><?= $v['id'] ? 'Save changes' : 'Add category' ?></button>
            <?php if ($v['id']): ?><a class="btn btn-outline" href="<?= e(url('admin/categories.php')) ?>">Cancel</a><?php endif; ?>
        </form>
    </aside>
</div>
<?php require __DIR__ . '/_footer.php'; ?>
