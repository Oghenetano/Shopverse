<?php
/**
 * ShopVerse - admin/shipping.php : shipping zone editor.
 * Edit each zone's fees and delivery time, and choose which zone every state belongs to.
 * Fee at checkout = zone base_fee + (fee_per_kg x cart weight); free above FREE_SHIPPING_THRESHOLD (config.php).
 */
require_once __DIR__ . '/../includes/admin.php';
$admin = admin_guard();
$pdo = db();
$errors = [];

$zones = $pdo->query('SELECT * FROM shipping_zones ORDER BY zone_code')->fetchAll();
$zoneIds = array_map(fn($z) => (int)$z['id'], $zones);
$stateZone = [];                                          // state => zone id (current)
foreach ($zones as $z) foreach (explode(',', $z['states']) as $s) $stateZone[trim($s)] = (int)$z['id'];

if (admin_is_post()) {
    $in = $_POST['zones'] ?? [];
    $assign = $_POST['assign'] ?? [];
    $clean = [];
    foreach ($zones as $z) {
        $zid = (int)$z['id']; $r = is_array($in[$zid] ?? null) ? $in[$zid] : [];
        $name = trim((string)($r['zone_name'] ?? '')); $base = $r['base_fee'] ?? ''; $kg = $r['fee_per_kg'] ?? '';
        $dmin = $r['days_min'] ?? ''; $dmax = $r['days_max'] ?? '';
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100)                       $errors[$zid]['zone_name'] = 'Enter a zone name.';
        if (!is_numeric($base) || $base < 0 || $base > 1000000)                    $errors[$zid]['base_fee'] = 'Base fee must be 0 or more.';
        if (!is_numeric($kg) || $kg < 0 || $kg > 100000)                           $errors[$zid]['fee_per_kg'] = 'Per-kg fee must be 0 or more.';
        if (!ctype_digit((string)$dmin) || $dmin < 1 || $dmin > 60 || !ctype_digit((string)$dmax) || $dmax < $dmin || $dmax > 60) $errors[$zid]['days'] = 'Use whole days (min 1, max not below min).';
        $clean[$zid] = ['name' => $name, 'base' => (float)$base, 'kg' => (float)$kg, 'dmin' => (int)$dmin, 'dmax' => (int)$dmax, 'active' => !empty($r['is_active']) ? 1 : 0, 'states' => []];
    }
    foreach (NG_STATES as $i => $state) {
        $zid = (int)($assign[$i] ?? 0);
        if (!in_array($zid, $zoneIds, true)) { $errors['assign'] = 'Every state must be assigned to a zone (missing: ' . $state . ').'; break; }
        $clean[$zid]['states'][] = $state;
    }
    if (!$errors) {
        $pdo->beginTransaction();
        try {
            $up = $pdo->prepare('UPDATE shipping_zones SET zone_name=?, states=?, base_fee=?, fee_per_kg=?, estimated_days=?, est_days_min=?, est_days_max=?, is_active=? WHERE id=?');
            foreach ($clean as $zid => $c) {
                $up->execute([$c['name'], implode(',', $c['states']), $c['base'], $c['kg'], $c['dmin'] . '-' . $c['dmax'], $c['dmin'], $c['dmax'], $c['active'], $zid]);
            }
            $pdo->commit();
            flash_set('success', 'Shipping zones saved. Checkout uses the new fees immediately.');
            redirect('admin/shipping.php');
        } catch (Throwable $e) {
            $pdo->rollBack(); error_log('shipping save failed: ' . $e->getMessage());
            $errors['assign'] = 'Could not save. Please try again.';
        }
    }
}

// calculator
$calc = null;
if (isset($_GET['calc_state'])) {
    $kg = is_numeric($_GET['calc_kg'] ?? null) ? max(0, (float)$_GET['calc_kg']) : 1;
    $sub = is_numeric($_GET['calc_sub'] ?? null) ? max(0, (float)$_GET['calc_sub']) : 0;
    $calc = calc_shipping((string)$_GET['calc_state'], $kg, $sub, '');
    $calcIn = ['state' => (string)$_GET['calc_state'], 'kg' => $kg, 'sub' => $sub];
}

$counts = []; foreach ($stateZone as $s => $zid) $counts[$zid] = ($counts[$zid] ?? 0) + 1;
$val = fn(array $z, string $k, $fallback) => $errors && isset($_POST['zones'][$z['id']][$k]) ? $_POST['zones'][$z['id']][$k] : $fallback;
$e = fn(string $k, int $zid) => isset($errors[$zid][$k]) ? '<span class="field-error" role="alert">' . e($errors[$zid][$k]) . '</span>' : '';

$adminTitle = 'Shipping zones'; $adminActive = 'shipping';
require __DIR__ . '/_header.php';
?>
<div class="alert alert-info">Free shipping applies to orders above <strong><?= e(naira(FREE_SHIPPING_THRESHOLD)) ?></strong> and Cash on Delivery adds <strong><?= e(naira(COD_SURCHARGE)) ?></strong>. Change those two in <code>includes/config.php</code> (<code>FREE_SHIPPING_THRESHOLD</code>, <code>COD_SURCHARGE</code>).</div>
<?php if (isset($errors['assign'])): ?><div class="alert alert-error" role="alert"><?= e($errors['assign']) ?></div><?php elseif ($errors): ?><div class="alert alert-error" role="alert">Please fix the highlighted fields.</div><?php endif; ?>

<form method="post" action="<?= e(url('admin/shipping.php')) ?>" novalidate>
    <?= csrf_field() ?>
    <section class="card">
        <h2>Zones</h2>
        <div class="table-wrap"><table class="table zones-edit">
            <thead><tr><th>Zone</th><th>Base fee (<?= e(SV_CURRENCY_SYMBOL) ?>)</th><th>Per kg (<?= e(SV_CURRENCY_SYMBOL) ?>)</th><th>Days (min&ndash;max)</th><th>Active</th><th>States</th></tr></thead>
            <tbody>
            <?php foreach ($zones as $z): $zid = (int)$z['id']; ?>
                <tr>
                    <td><input class="form-control<?= isset($errors[$zid]['zone_name']) ? ' is-invalid' : '' ?>" name="zones[<?= $zid ?>][zone_name]" value="<?= e($val($z, 'zone_name', $z['zone_name'])) ?>" aria-label="Zone <?= e($z['zone_code']) ?> name"><?= $e('zone_name', $zid) ?></td>
                    <td><input class="form-control<?= isset($errors[$zid]['base_fee']) ? ' is-invalid' : '' ?>" type="number" min="0" step="1" name="zones[<?= $zid ?>][base_fee]" value="<?= e($val($z, 'base_fee', (int)$z['base_fee'])) ?>" aria-label="Zone <?= e($z['zone_code']) ?> base fee"><?= $e('base_fee', $zid) ?></td>
                    <td><input class="form-control<?= isset($errors[$zid]['fee_per_kg']) ? ' is-invalid' : '' ?>" type="number" min="0" step="1" name="zones[<?= $zid ?>][fee_per_kg]" value="<?= e($val($z, 'fee_per_kg', (int)$z['fee_per_kg'])) ?>" aria-label="Zone <?= e($z['zone_code']) ?> fee per kg"><?= $e('fee_per_kg', $zid) ?></td>
                    <td class="days"><input class="form-control" type="number" min="1" max="60" name="zones[<?= $zid ?>][days_min]" value="<?= e($val($z, 'days_min', (int)$z['est_days_min'])) ?>" aria-label="Min days"> <span>&ndash;</span>
                        <input class="form-control" type="number" min="1" max="60" name="zones[<?= $zid ?>][days_max]" value="<?= e($val($z, 'days_max', (int)$z['est_days_max'])) ?>" aria-label="Max days"><?= $e('days', $zid) ?></td>
                    <td><label class="check"><input type="checkbox" name="zones[<?= $zid ?>][is_active]" value="1" <?= ($errors ? !empty($_POST['zones'][$zid]['is_active']) : $z['is_active']) ? 'checked' : '' ?>> <span class="sr-only">Active</span></label></td>
                    <td><span class="pill-count"><?= (int)($counts[$zid] ?? 0) ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <p class="muted small">Zones set to inactive are not offered at checkout, so customers in their states cannot order. Delivery time is shown to customers as &ldquo;Delivered in X-Y days&rdquo;.</p>
    </section>

    <section class="card">
        <h2>Which zone does each state belong to?</h2>
        <div class="state-grid">
            <?php foreach (NG_STATES as $i => $state):
                $cur = $errors ? (int)($_POST['assign'][$i] ?? 0) : ($stateZone[$state] ?? 0); ?>
                <label class="state-pick"><span><?= e($state) ?></span>
                    <select class="form-control" name="assign[<?= $i ?>]" aria-label="Zone for <?= e($state) ?>">
                        <?php foreach ($zones as $z): ?><option value="<?= (int)$z['id'] ?>" <?= $cur === (int)$z['id'] ? 'selected' : '' ?>><?= e($z['zone_code']) ?></option><?php endforeach; ?>
                    </select></label>
            <?php endforeach; ?>
        </div>
    </section>
    <div class="form-actions"><button class="btn btn-primary btn-lg" type="submit">Save shipping zones</button></div>
</form>

<form class="card calc" method="get" action="<?= e(url('admin/shipping.php')) ?>">
    <h2>Test the calculator</h2>
    <div class="filter-bar flat">
        <select class="form-control" name="calc_state" aria-label="State"><?php foreach (NG_STATES as $s): ?><option <?= ($calcIn['state'] ?? '') === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?></select>
        <input class="form-control" type="number" step="0.1" min="0" name="calc_kg" value="<?= e($calcIn['kg'] ?? 1) ?>" aria-label="Weight in kg" placeholder="kg">
        <input class="form-control" type="number" step="100" min="0" name="calc_sub" value="<?= e($calcIn['sub'] ?? 0) ?>" aria-label="Order subtotal" placeholder="Subtotal">
        <button class="btn btn-dark" type="submit">Calculate</button>
    </div>
    <?php if ($calc): ?>
        <p class="calc-result"><strong><?= $calc['is_free'] ? 'FREE shipping' : e(naira($calc['shipping_fee'])) ?></strong>
            <?php if ($calc['is_free']): ?><span class="muted">(would be <?= e(naira($calc['fee_before_free'])) ?>)</span><?php endif; ?>
            &middot; <?= e($calc['zone_name']) ?> &middot; <?= e($calc['estimated_text']) ?>
            <span class="muted small">= <?= e(naira($calc['base_fee'])) ?> + <?= e(naira($calc['fee_per_kg'])) ?> &times; <?= e($calc['weight']) ?> kg</span></p>
    <?php elseif (isset($_GET['calc_state'])): ?><p class="alert alert-error">No active zone covers that state.</p><?php endif; ?>
</form>
<?php require __DIR__ . '/_footer.php'; ?>
