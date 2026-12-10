<?php
/**
 * ShopVerse - includes/address_fields.php
 * Shared address form fields for account.php (add + edit).
 * Expects: $a (existing row or []), $v (values to show), $editing (bool: show validation errors),
 *          $states, $f (error span closure), $inv (invalid class closure).
 */
$k    = $a['id'] ?? 'new';
$show = !empty($editing);
$val  = fn(string $key) => e($v[$key] ?? '');
$fe   = fn(string $key) => $show ? $f($key) : '';
$iv   = fn(string $key) => $show ? $inv($key) : '';
$isDefault = !empty($v['is_default']) || !empty($a['is_default']);
?>
<div class="form-row">
    <div class="form-group"><label for="af_name_<?= e($k) ?>">Full name</label>
        <input class="form-control<?= $iv('full_name') ?>" id="af_name_<?= e($k) ?>" name="full_name" value="<?= $val('full_name') ?>" required><?= $fe('full_name') ?></div>
    <div class="form-group"><label for="af_phone_<?= e($k) ?>">Phone</label>
        <input class="form-control<?= $iv('phone') ?>" id="af_phone_<?= e($k) ?>" name="phone" type="tel" value="<?= $val('phone') ?>" placeholder="08031234567" required><?= $fe('phone') ?></div>
</div>
<div class="form-group"><label for="af_addr_<?= e($k) ?>">Street address</label>
    <input class="form-control<?= $iv('address_line') ?>" id="af_addr_<?= e($k) ?>" name="address_line" value="<?= $val('address_line') ?>" placeholder="House number, street, landmark" required><?= $fe('address_line') ?></div>
<div class="form-row">
    <div class="form-group"><label for="af_city_<?= e($k) ?>">City / town</label>
        <input class="form-control<?= $iv('city') ?>" id="af_city_<?= e($k) ?>" name="city" value="<?= $val('city') ?>" required><?= $fe('city') ?></div>
    <div class="form-group"><label for="af_state_<?= e($k) ?>">State</label>
        <select class="form-control<?= $iv('state') ?>" id="af_state_<?= e($k) ?>" name="state" required>
            <option value="">Select state</option>
            <?php foreach ($states as $stName): ?>
                <option value="<?= e($stName) ?>" <?= ($v['state'] ?? '') === $stName ? 'selected' : '' ?>><?= e($stName) ?></option>
            <?php endforeach; ?>
        </select><?= $fe('state') ?></div>
</div>
<label class="check addr-default"><input type="checkbox" name="is_default" value="1" <?= $isDefault ? 'checked' : '' ?>> <span>Make this my default address</span></label>
