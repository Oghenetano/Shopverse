<?php
/**
 * ShopVerse - includes/admin.php
 * Shared logic for the admin panel: guard, order status engine, product save,
 * secure image upload, and server-rendered SVG charts (no JavaScript chart library needed).
 */
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/mailer.php';

const ADMIN_IDLE_SECONDS = 7200;                 // auto log-out after 2 hours without activity
const ADMIN_DEFAULT_PASSWORD = 'Admin@12345';    // the seeded password; the dashboard nags until it is changed

/** All 36 states + FCT, exactly as stored in shipping_zones.states */
const NG_STATES = [
    'Abia', 'Adamawa', 'Akwa Ibom', 'Anambra', 'Bauchi', 'Bayelsa', 'Benue', 'Borno', 'Cross River', 'Delta', 'Ebonyi', 'Edo',
    'Ekiti', 'Enugu', 'FCT Abuja', 'Gombe', 'Imo', 'Jigawa', 'Kaduna', 'Kano', 'Katsina', 'Kebbi', 'Kogi', 'Kwara', 'Lagos',
    'Nasarawa', 'Niger', 'Ogun', 'Ondo', 'Osun', 'Oyo', 'Plateau', 'Rivers', 'Sokoto', 'Taraba', 'Yobe', 'Zamfara',
];

/* =====================================================================
 | 1. AUTH GUARD
 ===================================================================== */

function admin_current(): ?array
{
    static $admin = false;
    if ($admin === false) {
        $admin = null;
        if (!empty($_SESSION['admin_id'])) {
            $st = db()->prepare('SELECT id, name, email, role, password_hash FROM admins WHERE id = ? AND is_active = 1');
            $st->execute([(int)$_SESSION['admin_id']]);
            $admin = $st->fetch() ?: null;
        }
    }
    return $admin;
}

/** Call at the top of every admin page (except login). */
function admin_guard(): array
{
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-store');

    $last = (int)($_SESSION['admin_last'] ?? 0);
    if (!empty($_SESSION['admin_id']) && $last && time() - $last > ADMIN_IDLE_SECONDS) {
        unset($_SESSION['admin_id'], $_SESSION['admin_last']);
        flash_set('info', 'You were logged out after a period of inactivity.');
    }
    $admin = admin_current();
    if (!$admin) {
        unset($_SESSION['admin_id']);
        redirect('admin/login.php');
    }
    $_SESSION['admin_last'] = time();
    return $admin;
}

function admin_login(int $adminId): void
{
    session_regenerate_id(true);
    $_SESSION['admin_id']   = $adminId;
    $_SESSION['admin_last'] = time();
    db()->prepare('UPDATE admins SET last_login = NOW() WHERE id = ?')->execute([$adminId]);
}

/** For POST handlers: true when this request is a POST. Aborts with 419 if the CSRF token is wrong. */
function admin_is_post(): bool
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') return false;
    csrf_check();
    return true;
}

function admin_unread_messages(): int
{
    return (int)db()->query('SELECT COUNT(*) FROM contact_messages WHERE is_read = 0')->fetchColumn();
}

/* =====================================================================
 | 2. ORDER STATUS ENGINE
 ===================================================================== */

/** Which statuses an order may move to from its current status. */
function admin_next_statuses(string $current): array
{
    return [
        'pending'    => ['processing', 'cancelled'],
        'processing' => ['shipped', 'cancelled'],
        'shipped'    => ['delivered'],
    ][$current] ?? [];
}

/** True when stock was deducted for this order (so cancelling must put it back). */
function admin_order_stock_deducted(array $order): bool
{
    return in_array($order['payment_method'], ['cod', 'bank_transfer'], true) || $order['payment_status'] === 'success';
}

/**
 * Moves an order to $new, writes history, restores stock on cancel, emails the customer on shipped/delivered.
 * Returns [bool ok, string message].
 */
function admin_order_set_status(int $orderId, string $new): array
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
        $st->execute([$orderId]);
        $o = $st->fetch();
        if (!$o) { $pdo->rollBack(); return [false, 'Order not found.']; }

        if (!in_array($new, admin_next_statuses($o['status']), true)) {
            $pdo->rollBack();
            return [false, 'An order that is ' . $o['status'] . ' cannot be changed to ' . $new . '.'];
        }
        $online = in_array($o['payment_method'], ['paystack', 'flutterwave', 'bank_transfer'], true);
        if (in_array($new, ['processing', 'shipped', 'delivered'], true) && $online && $o['payment_status'] !== 'success') {
            $pdo->rollBack();
            return [false, 'Payment has not been confirmed for this order yet.'];
        }

        $pdo->prepare('UPDATE orders SET status = ? WHERE id = ?')->execute([$new, $orderId]);
        $pdo->prepare('INSERT INTO order_status_history (order_id, status) VALUES (?, ?)')->execute([$orderId, $new]);

        if ($new === 'delivered' && $o['payment_method'] === 'cod') {          // cash collected by the rider
            $pdo->prepare("UPDATE orders SET payment_status = 'success' WHERE id = ?")->execute([$orderId]);
        }
        if ($new === 'cancelled' && admin_order_stock_deducted($o)) {
            $items = $pdo->prepare('SELECT product_id, quantity FROM order_items WHERE order_id = ? AND product_id IS NOT NULL');
            $items->execute([$orderId]);
            $upd = $pdo->prepare('UPDATE products SET stock = stock + ?, sold_count = GREATEST(sold_count - ?, 0) WHERE id = ?');
            foreach ($items->fetchAll() as $it) $upd->execute([(int)$it['quantity'], (int)$it['quantity'], (int)$it['product_id']]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('admin_order_set_status failed: ' . $e->getMessage());
        return [false, 'Could not update the order.'];
    }

    $msg = 'Order is now ' . $new . '.';
    if (in_array($new, ['shipped', 'delivered'], true)) {
        $msg .= send_order_status_email($orderId, $new) ? ' The customer was emailed.' : ' (The customer email could not be sent. See Email log.)';
    }
    return [true, $msg];
}

/** Bank transfer / COD: admin confirms the money arrived. Starts processing and emails the receipt. */
function admin_order_mark_paid(int $orderId): array
{
    $pdo = db();
    $st = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
    $st->execute([$orderId]);
    $o = $st->fetch();
    if (!$o) return [false, 'Order not found.'];
    if ($o['payment_status'] === 'success') return [false, 'This order is already marked as paid.'];
    if (!in_array($o['payment_method'], ['bank_transfer', 'cod'], true)) return [false, 'Online payments are confirmed automatically by the payment gateway.'];
    if (in_array($o['status'], ['cancelled', 'abandoned'], true)) return [false, 'This order is ' . $o['status'] . '.'];

    $pdo->prepare("UPDATE orders SET payment_status = 'success' WHERE id = ?")->execute([$orderId]);
    if ($o['status'] === 'pending') {
        $pdo->prepare("UPDATE orders SET status = 'processing' WHERE id = ?")->execute([$orderId]);
        $pdo->prepare('INSERT INTO order_status_history (order_id, status) VALUES (?, ?)')->execute([$orderId, 'processing']);
    }
    $sent = send_order_confirmation_email($orderId);
    return [true, 'Payment recorded.' . ($sent ? ' A receipt was emailed to the customer.' : '')];
}

/* =====================================================================
 | 3. PRODUCT SAVE + IMAGE UPLOAD
 ===================================================================== */

/** "Key: Value" lines -> array. */
function admin_parse_specs(string $text): array
{
    $out = [];
    foreach (preg_split('/\R/', $text) as $line) {
        if (!str_contains($line, ':')) continue;
        [$k, $v] = array_map('trim', explode(':', $line, 2));
        if ($k !== '' && $v !== '' && count($out) < 20) $out[mb_substr($k, 0, 40)] = mb_substr($v, 0, 200);
    }
    return $out;
}

function admin_specs_to_text(?string $json): string
{
    $a = json_decode((string)$json, true) ?: [];
    $lines = [];
    foreach ($a as $k => $v) $lines[] = "$k: $v";
    return implode("\n", $lines);
}

/** Comma list cleaned: "S, M ,L,," -> "S,M,L" (or null). */
function admin_clean_csv(string $s, int $maxItems = 20): ?string
{
    $parts = array_values(array_unique(array_filter(array_map(fn($x) => trim(mb_substr($x, 0, 30)), explode(',', $s)), 'strlen')));
    return $parts ? implode(',', array_slice($parts, 0, $maxItems)) : null;
}

function admin_unique_slug(string $name, ?int $exceptId = null): string
{
    $base = slugify($name); $slug = $base; $i = 2;
    $st = db()->prepare('SELECT id FROM products WHERE slug = ?');
    while (true) {
        $st->execute([$slug]);
        $found = $st->fetchColumn();
        if (!$found || ($exceptId && (int)$found === $exceptId)) return $slug;
        $slug = $base . '-' . $i++;
    }
}

/**
 * Validate + save a product. Returns [int|null productId, array errors].
 * Image files are handled separately by admin_save_uploaded_images().
 */
function admin_product_save(?int $id, array $in): array
{
    $pdo = db();
    $e = [];
    $name = trim((string)($in['name'] ?? ''));
    $brand = trim((string)($in['brand'] ?? ''));
    $desc = trim((string)($in['description'] ?? ''));
    $catId = (int)($in['category_id'] ?? 0);
    $subId = (int)($in['subcategory_id'] ?? 0) ?: null;
    $price = is_numeric($in['price'] ?? null) ? round((float)$in['price'], 2) : -1;
    $oldRaw = trim((string)($in['old_price'] ?? ''));
    $old = $oldRaw === '' ? null : (is_numeric($oldRaw) ? round((float)$oldRaw, 2) : -1);
    $stock = ctype_digit((string)($in['stock'] ?? '')) ? (int)$in['stock'] : -1;
    $weight = is_numeric($in['weight_kg'] ?? null) ? round((float)$in['weight_kg'], 2) : -1;

    if (mb_strlen($name) < 3 || mb_strlen($name) > 200) $e['name'] = 'Enter a product name (3-200 characters).';
    if ($brand === '' || mb_strlen($brand) > 100)       $e['brand'] = 'Enter the brand.';
    if (mb_strlen($desc) < 10)                          $e['description'] = 'Write a description of at least 10 characters.';
    $st = $pdo->prepare('SELECT 1 FROM categories WHERE id = ? AND parent_id IS NULL');
    $st->execute([$catId]);
    if (!$st->fetchColumn())                            $e['category_id'] = 'Choose a category.';
    if ($subId) {
        $st = $pdo->prepare('SELECT 1 FROM categories WHERE id = ? AND parent_id = ?');
        $st->execute([$subId, $catId]);
        if (!$st->fetchColumn())                        $e['subcategory_id'] = 'That subcategory does not belong to the chosen category.';
    }
    if ($price <= 0 || $price > 100000000)              $e['price'] = 'Enter a price in naira greater than 0.';
    if ($old === -1 || ($old !== null && $price > 0 && $old < $price)) $e['old_price'] = 'The old price must be a number at least equal to the price (or leave blank).';
    if ($stock < 0 || $stock > 1000000)                 $e['stock'] = 'Enter the stock as a whole number (0 or more).';
    if ($weight <= 0 || $weight > 100)                  $e['weight_kg'] = 'Enter the weight in kg (e.g. 0.5). It is used to calculate delivery fees.';

    $flash = !empty($in['is_flash_sale']);
    $flashEnds = null;
    if ($flash) {
        $ts = strtotime((string)($in['flash_sale_ends'] ?? ''));
        if (!$ts || $ts <= time()) $e['flash_sale_ends'] = 'Choose a flash sale end date and time in the future.';
        else $flashEnds = date('Y-m-d H:i:s', $ts);
    }
    if ($e) return [null, $e];

    $discount = ($old !== null && $old > $price) ? (int)round(($old - $price) / $old * 100) : 0;
    $row = [
        $catId, $subId, $name, $brand, $desc, json_encode(admin_parse_specs((string)($in['specifications'] ?? '')), JSON_UNESCAPED_UNICODE),
        $price, $old, $discount, $stock, $weight, admin_clean_csv((string)($in['sizes'] ?? '')), admin_clean_csv((string)($in['colors'] ?? '')),
        $flash ? 1 : 0, $flashEnds, !empty($in['is_best_seller']) ? 1 : 0, !empty($in['is_new']) ? 1 : 0, !empty($in['is_featured']) ? 1 : 0,
        !empty($in['is_active']) ? 1 : 0,
    ];

    if ($id) {
        $slug = admin_unique_slug($name, $id);
        $existing = $pdo->prepare('SELECT slug, name FROM products WHERE id = ?');
        $existing->execute([$id]);
        $cur = $existing->fetch();
        if ($cur && $cur['name'] === $name) $slug = $cur['slug'];       // keep the URL stable unless the name changed
        $pdo->prepare('UPDATE products SET category_id=?, subcategory_id=?, name=?, brand=?, description=?, specifications=?, price=?, old_price=?, discount_percent=?,
                       stock=?, weight_kg=?, sizes=?, colors=?, is_flash_sale=?, flash_sale_ends=?, is_best_seller=?, is_new=?, is_featured=?, is_active=?, slug=? WHERE id=?')
            ->execute([...$row, $slug, $id]);
        return [$id, []];
    }
    $slug = admin_unique_slug($name);
    $pdo->prepare('INSERT INTO products (category_id, subcategory_id, name, brand, description, specifications, price, old_price, discount_percent,
                   stock, weight_kg, sizes, colors, is_flash_sale, flash_sale_ends, is_best_seller, is_new, is_featured, is_active, slug)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([...$row, $slug]);
    return [(int)$pdo->lastInsertId(), []];
}

/** Turns $_FILES['images'] (multiple) into a clean list of single-file arrays. */
function admin_normalize_files(?array $f): array
{
    if (!$f || !isset($f['name'])) return [];
    $out = [];
    $names = (array)$f['name'];
    foreach ($names as $i => $n) {
        if (((array)$f['error'])[$i] === UPLOAD_ERR_NO_FILE) continue;
        $out[] = ['name' => $n, 'tmp_name' => ((array)$f['tmp_name'])[$i], 'error' => ((array)$f['error'])[$i], 'size' => ((array)$f['size'])[$i]];
    }
    return $out;
}

/**
 * Validates one uploaded image and stores a clean copy. Returns relative path or throws RuntimeException(message).
 * Safety: real upload only, size cap, MIME sniffed from the file CONTENT (not the name), getimagesize must succeed,
 * and when GD is available the image is re-encoded (strips any hidden payload/metadata) and capped at 1400px.
 */
function admin_store_image(array $file, string $slug): string
{
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE ? 'The image is larger than the server allows.' : 'Upload failed. Please try again.');
    }
    if (!is_uploaded_file($file['tmp_name'])) throw new RuntimeException('Invalid upload.');
    if ($file['size'] > UPLOAD_MAX_BYTES) throw new RuntimeException('Images must be ' . round(UPLOAD_MAX_BYTES / 1048576) . ' MB or smaller.');

    $mime = function_exists('finfo_open') ? finfo_file(finfo_open(FILEINFO_MIME_TYPE), $file['tmp_name']) : (getimagesize($file['tmp_name'])['mime'] ?? '');
    if (!in_array($mime, UPLOAD_ALLOWED_MIME, true)) throw new RuntimeException('Only JPG, PNG or WebP images are allowed.');
    $info = @getimagesize($file['tmp_name']);
    if (!$info || $info[0] < 100 || $info[1] < 100) throw new RuntimeException('The file is not a valid image (minimum 100x100 pixels).');

    if (!is_dir(UPLOAD_DIR) && !mkdir(UPLOAD_DIR, 0755, true)) throw new RuntimeException('Upload folder is missing and could not be created.');
    $base = slugify($slug) . '-' . bin2hex(random_bytes(4));

    if (function_exists('imagecreatefromstring')) {
        $src = @imagecreatefromstring((string)file_get_contents($file['tmp_name']));
        if (!$src) throw new RuntimeException('The image could not be read.');
        $w = imagesx($src); $h = imagesy($src); $max = 1400;
        $scale = min(1, $max / max($w, $h));
        $nw = max(1, (int)round($w * $scale)); $nh = max(1, (int)round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));      // flatten transparency onto white
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        $rel = 'assets/images/products/' . $base . '.jpg';
        $ok = imagejpeg($dst, BASE_PATH . '/' . $rel, 86);
        imagedestroy($src); imagedestroy($dst);
        if (!$ok) throw new RuntimeException('Could not save the image (check folder permissions).');
        return $rel;
    }
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime];       // no GD: store as uploaded
    $rel = 'assets/images/products/' . $base . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], BASE_PATH . '/' . $rel)) throw new RuntimeException('Could not save the image (check folder permissions).');
    return $rel;
}

/** Saves uploaded images for a product. Returns [savedCount, errors[]]. */
function admin_save_uploaded_images(int $pid, string $slug, array $files): array
{
    $pdo = db();
    $saved = 0; $errors = [];
    $cnt = $pdo->prepare('SELECT COUNT(*) FROM product_images WHERE product_id = ?');

    // Seed rows that point at files which do not exist are dead placeholders: drop them once a real image arrives
    $rows = $pdo->prepare('SELECT id, image_path FROM product_images WHERE product_id = ?');
    foreach ($files as $f) {
        $cnt->execute([$pid]);
        if ((int)$cnt->fetchColumn() >= 8) { $errors[] = 'A product can have up to 8 images.'; break; }
        try {
            $rel = admin_store_image($f, $slug);
        } catch (RuntimeException $ex) {
            $errors[] = $f['name'] . ': ' . $ex->getMessage();
            continue;
        }
        $rows->execute([$pid]);
        $hadReal = false;
        foreach ($rows->fetchAll() as $r) {
            if (is_file(BASE_PATH . '/' . $r['image_path'])) { $hadReal = true; }
            else $pdo->prepare('DELETE FROM product_images WHERE id = ?')->execute([$r['id']]);
        }
        $sort = (int)$pdo->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM product_images WHERE product_id = ' . (int)$pid)->fetchColumn();
        $pdo->prepare('INSERT INTO product_images (product_id, image_path, alt_text, is_primary, sort_order) VALUES (?,?,?,?,?)')
            ->execute([$pid, $rel, $slug, $hadReal ? 0 : 1, $sort]);
        $saved++;
    }
    return [$saved, $errors];
}

/** Deletes an image row + its file (only inside assets/images/products, and only if no other row uses it). */
function admin_delete_image(int $imageId, int $pid): bool
{
    $pdo = db();
    $st = $pdo->prepare('SELECT * FROM product_images WHERE id = ? AND product_id = ?');
    $st->execute([$imageId, $pid]);
    $img = $st->fetch();
    if (!$img) return false;
    $pdo->prepare('DELETE FROM product_images WHERE id = ?')->execute([$imageId]);
    $other = $pdo->prepare('SELECT COUNT(*) FROM product_images WHERE image_path = ?');
    $other->execute([$img['image_path']]);
    $full = BASE_PATH . '/' . $img['image_path'];
    if ((int)$other->fetchColumn() === 0 && str_starts_with($img['image_path'], 'assets/images/products/') && !str_contains($img['image_path'], '..') && is_file($full)) {
        @unlink($full);
    }
    if ($img['is_primary']) {            // promote another image
        $pdo->prepare('UPDATE product_images SET is_primary = 1 WHERE product_id = ? ORDER BY sort_order LIMIT 1')->execute([$pid]);
    }
    return true;
}

/* =====================================================================
 | 4. SVG CHARTS (server-rendered, hard-coded colours so they work everywhere)
 ===================================================================== */

/** 1200 -> "1.2k", 1500000 -> "1.5M" */
function admin_short_money($n): string
{
    $n = (float)$n;
    if ($n >= 1000000) return rtrim(rtrim(number_format($n / 1000000, 1), '0'), '.') . 'M';
    if ($n >= 1000) return rtrim(rtrim(number_format($n / 1000, 1), '0'), '.') . 'k';
    return (string)(int)$n;
}

/** Area/line chart. $labels and $values have equal length. */
function svg_line_chart(array $labels, array $values, string $color = '#F68B1E'): string
{
    $W = 760; $H = 280; $pl = 54; $pr = 14; $pt = 14; $pb = 34;
    $n = count($values);
    if ($n < 2) return '<p class="muted">Not enough data yet.</p>';
    $max = max($values); $max = $max > 0 ? $max : 1;
    $step = pow(10, floor(log10($max))); $top = ceil($max / $step) * $step; if ($top / $step < 2) $top = 2 * $step;
    $x = fn($i) => $pl + ($W - $pl - $pr) * $i / ($n - 1);
    $y = fn($v) => $pt + ($H - $pt - $pb) * (1 - $v / $top);

    $s = '<svg class="chart" viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="Revenue over time" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="xMidYMid meet">';
    $s .= '<defs><linearGradient id="gArea" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="' . $color . '" stop-opacity=".30"/><stop offset="1" stop-color="' . $color . '" stop-opacity="0"/></linearGradient></defs>';
    for ($g = 0; $g <= 4; $g++) {
        $v = $top * $g / 4; $yy = round($y($v), 1);
        $s .= '<line x1="' . $pl . '" y1="' . $yy . '" x2="' . ($W - $pr) . '" y2="' . $yy . '" stroke="#E6E6EC" stroke-width="1"/>';
        $s .= '<text x="' . ($pl - 8) . '" y="' . ($yy + 4) . '" text-anchor="end" font-size="11" fill="#6B6B7B" font-family="Arial,sans-serif">' . e(SV_CURRENCY_SYMBOL . admin_short_money($v)) . '</text>';
    }
    $pts = []; foreach ($values as $i => $v) $pts[] = round($x($i), 1) . ',' . round($y($v), 1);
    $s .= '<polygon points="' . $pl . ',' . round($y(0), 1) . ' ' . implode(' ', $pts) . ' ' . round($x($n - 1), 1) . ',' . round($y(0), 1) . '" fill="url(#gArea)"/>';
    $s .= '<polyline points="' . implode(' ', $pts) . '" fill="none" stroke="' . $color . '" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round"/>';
    $every = max(1, (int)ceil($n / 7));
    foreach ($values as $i => $v) {
        $cx = round($x($i), 1); $cy = round($y($v), 1);
        $s .= '<circle cx="' . $cx . '" cy="' . $cy . '" r="' . ($v > 0 ? 3.5 : 2) . '" fill="#fff" stroke="' . $color . '" stroke-width="2"><title>' . e($labels[$i] . ': ' . naira($v)) . '</title></circle>';
        if ($i % $every === 0 || $i === $n - 1) {
            $s .= '<text x="' . $cx . '" y="' . ($H - 10) . '" text-anchor="middle" font-size="11" fill="#6B6B7B" font-family="Arial,sans-serif">' . e($labels[$i]) . '</text>';
        }
    }
    return $s . '</svg>';
}

/** Horizontal bar chart. $rows = [['label'=>, 'value'=>, 'display'=>?], ...] */
function svg_bar_chart(array $rows, string $color = '#F68B1E'): string
{
    if (!$rows) return '<p class="muted">No sales data yet.</p>';
    $max = max(array_column($rows, 'value')) ?: 1;
    $rowH = 36; $W = 560; $labelW = 190; $H = $rowH * count($rows) + 6;
    $s = '<svg class="chart" viewBox="0 0 ' . $W . ' ' . $H . '" role="img" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="xMinYMin meet">';
    foreach ($rows as $i => $r) {
        $y = $i * $rowH + 4; $bw = max(3, ($W - $labelW - 90) * $r['value'] / $max);
        $label = mb_strlen($r['label']) > 28 ? mb_substr($r['label'], 0, 27) . '…' : $r['label'];
        $s .= '<text x="0" y="' . ($y + 19) . '" font-size="13" fill="#1F1F2B" font-family="Arial,sans-serif">' . e($label) . '</text>';
        $s .= '<rect x="' . $labelW . '" y="' . ($y + 5) . '" width="' . round($bw, 1) . '" height="18" rx="4" fill="' . $color . '"><title>' . e($r['label'] . ': ' . ($r['display'] ?? $r['value'])) . '</title></rect>';
        $s .= '<text x="' . round($labelW + $bw + 8, 1) . '" y="' . ($y + 19) . '" font-size="12" font-weight="bold" fill="#1F1F2B" font-family="Arial,sans-serif">' . e($r['display'] ?? $r['value']) . '</text>';
    }
    return $s . '</svg>';
}

/** Donut chart + legend. $slices = [['label'=>, 'value'=>, 'color'=>], ...] */
function svg_donut_chart(array $slices, string $centerLabel = ''): string
{
    $total = array_sum(array_column($slices, 'value'));
    if ($total <= 0) return '<p class="muted">No orders yet.</p>';
    $cx = 90; $cy = 90; $r = 68; $sw = 26; $circ = 2 * M_PI * $r;
    $s = '<div class="donut"><svg viewBox="0 0 180 180" width="180" height="180" role="img" aria-label="Orders by status" xmlns="http://www.w3.org/2000/svg">';
    $s .= '<circle cx="' . $cx . '" cy="' . $cy . '" r="' . $r . '" fill="none" stroke="#ECECEF" stroke-width="' . $sw . '"/>';
    $offset = 0;
    foreach ($slices as $sl) {
        if ($sl['value'] <= 0) continue;
        $len = $circ * $sl['value'] / $total;
        $s .= '<circle cx="' . $cx . '" cy="' . $cy . '" r="' . $r . '" fill="none" stroke="' . $sl['color'] . '" stroke-width="' . $sw . '" stroke-dasharray="' . round($len, 2) . ' ' . round($circ - $len, 2) . '" stroke-dashoffset="' . round(-$offset, 2) . '" transform="rotate(-90 ' . $cx . ' ' . $cy . ')"><title>' . e($sl['label'] . ': ' . $sl['value']) . '</title></circle>';
        $offset += $len;
    }
    $s .= '<text x="' . $cx . '" y="' . ($cy + 2) . '" text-anchor="middle" font-size="28" font-weight="bold" fill="#1F1F2B" font-family="Arial,sans-serif">' . (int)$total . '</text>';
    $s .= '<text x="' . $cx . '" y="' . ($cy + 22) . '" text-anchor="middle" font-size="12" fill="#6B6B7B" font-family="Arial,sans-serif">' . e($centerLabel) . '</text></svg><ul class="legend">';
    foreach ($slices as $sl) {
        if ($sl['value'] <= 0) continue;
        $s .= '<li><i style="background:' . e($sl['color']) . '"></i>' . e($sl['label']) . ' <strong>' . (int)$sl['value'] . '</strong></li>';
    }
    return $s . '</ul></div>';
}
