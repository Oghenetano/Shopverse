<?php
/**
 * ShopVerse - includes/functions.php
 * Shared helpers: session, security, formatting, auth, cart, shipping, product card.
 * Every page and API endpoint starts with:  require_once __DIR__ . '/includes/functions.php';
 */

require_once __DIR__ . '/db.php';

/* =====================================================================
 | 1. SESSION (hardened)
 ===================================================================== */
if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_name('SHOPVERSESESS');
    session_start();
}

/* =====================================================================
 | 2. OUTPUT, URLS, REDIRECTS
 ===================================================================== */

/** Escape for HTML output (XSS protection). Use on EVERY dynamic value. */
function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Absolute URL for a path inside the site: url('cart.php') */
function url(string $path = ''): string
{
    return SITE_URL . '/' . ltrim($path, '/');
}

/** URL for a static asset: asset('css/style.css') */
function asset(string $path): string
{
    return SITE_URL . '/assets/' . ltrim($path, '/');
}

function redirect(string $path): void
{
    $target = preg_match('#^https?://#i', $path) ? $path : url($path);
    header('Location: ' . $target);
    exit;
}

/** Send a JSON response and stop (used by api/*.php). */
function json_out(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/** Trimmed string from POST/GET, safe default when missing. */
function input(string $key, string $default = '', string $source = 'POST'): string
{
    $arr = $source === 'GET' ? $_GET : $_POST;
    return isset($arr[$key]) && is_string($arr[$key]) ? trim($arr[$key]) : $default;
}

function slugify(string $text): string
{
    $text = strtolower(trim($text));
    $text = preg_replace('/[^a-z0-9]+/', '-', $text);
    return trim($text, '-') ?: 'item';
}

/* =====================================================================
 | 3. CSRF PROTECTION
 ===================================================================== */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/** Hidden input for every <form method="post">. */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/** Verifies POST field OR X-CSRF-Token header (AJAX). */
function csrf_valid(): bool
{
    $sent = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return is_string($sent) && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $sent);
}

/** For form pages: abort with a friendly message when the token is bad. */
function csrf_check(): void
{
    if (!csrf_valid()) {
        http_response_code(419);
        exit('Your session expired. Please go back, refresh the page and try again.');
    }
}

/** For AJAX endpoints: require POST + valid CSRF, else JSON error. */
function require_ajax_post(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        json_out(['success' => false, 'message' => 'Method not allowed.'], 405);
    }
    if (!csrf_valid()) {
        json_out(['success' => false, 'message' => 'Session expired. Please refresh the page.'], 419);
    }
}

/* =====================================================================
 | 4. MONEY (₦ / kobo)
 ===================================================================== */
function naira($amount): string
{
    return SV_CURRENCY_SYMBOL . number_format((float)$amount, 0);
}

/** ₦ -> kobo as integer (Paystack expects kobo). round() avoids float drift. */
function to_kobo($naira): int
{
    return (int)round(((float)$naira) * 100);
}

function from_kobo($kobo): float
{
    return ((int)$kobo) / 100;
}

/* =====================================================================
 | 5. FLASH MESSAGES
 ===================================================================== */
function flash_set(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message]; // success|error|info|warning
}

function flash_render(): string
{
    if (empty($_SESSION['flash'])) {
        return '';
    }
    $html = '<div class="container flash-wrap">';
    foreach ($_SESSION['flash'] as $f) {
        $html .= '<div class="alert alert-' . e($f['type']) . '" role="alert">' . e($f['message']) . '</div>';
    }
    unset($_SESSION['flash']);
    return $html . '</div>';
}

/* =====================================================================
 | 6. AUTH
 ===================================================================== */
function is_logged_in(): bool
{
    return !empty($_SESSION['user_id']);
}

function current_user_id(): ?int
{
    return is_logged_in() ? (int)$_SESSION['user_id'] : null;
}

function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $user = null;
        if (is_logged_in()) {
            $st = db()->prepare('SELECT id, first_name, last_name, email, phone, welcome_code FROM users WHERE id = ? AND is_active = 1');
            $st->execute([current_user_id()]);
            $user = $st->fetch() ?: null;
            if (!$user) {
                unset($_SESSION['user_id']);
            }
        }
    }
    return $user;
}

function require_login(): void
{
    if (!is_logged_in()) {
        $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'] ?? '';
        flash_set('info', 'Please log in to continue.');
        redirect('login.php');
    }
}

function login_user(int $userId): void
{
    session_regenerate_id(true);           // prevent session fixation
    $_SESSION['user_id'] = $userId;
    cart_merge_into_db();                  // keep guest cart after login
}

function is_admin(): bool
{
    return !empty($_SESSION['admin_id']);
}

function require_admin(): void
{
    if (!is_admin()) {
        redirect('admin/login.php');
    }
}

/* =====================================================================
 | 7. CATEGORIES & PRODUCT QUERIES
 ===================================================================== */

/** Top-level categories with their subcategories (cached per request). */
function get_category_tree(): array
{
    static $tree = null;
    if ($tree !== null) {
        return $tree;
    }
    $rows = db()->query('SELECT id, parent_id, name, slug, icon, description, image FROM categories WHERE is_active = 1 ORDER BY sort_order, name')->fetchAll();
    $tree = [];
    foreach ($rows as $r) {
        if ($r['parent_id'] === null) {
            $r['children'] = [];
            $tree[$r['id']] = $r;
        }
    }
    foreach ($rows as $r) {
        if ($r['parent_id'] !== null && isset($tree[$r['parent_id']])) {
            $tree[$r['parent_id']]['children'][] = $r;
        }
    }
    return $tree;
}

/** Base SELECT that always includes the primary image + category name/slug. */
function product_select_sql(): string
{
    return 'SELECT p.*, c.name AS category_name, c.slug AS category_slug,
            (SELECT image_path FROM product_images WHERE product_id = p.id ORDER BY is_primary DESC, sort_order LIMIT 1) AS image
            FROM products p JOIN categories c ON c.id = p.category_id';
}

/** Fetch products. Example: get_products('p.is_flash_sale = 1 AND p.stock > 0', [], 'p.sold_count DESC', 8) */
function get_products(string $where = '1=1', array $params = [], string $order = 'p.id DESC', int $limit = 8, int $offset = 0): array
{
    $sql = product_select_sql() . " WHERE p.is_active = 1 AND ($where) ORDER BY $order LIMIT " . (int)$limit . ' OFFSET ' . (int)$offset;
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

/** IDs of products the logged-in user has wishlisted (for filled hearts). */
function wishlist_ids(): array
{
    static $ids = null;
    if ($ids === null) {
        $ids = [];
        if (is_logged_in()) {
            $st = db()->prepare('SELECT product_id FROM wishlist WHERE user_id = ?');
            $st->execute([current_user_id()]);
            $ids = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
        }
    }
    return $ids;
}

function wishlist_count(): int
{
    return count(wishlist_ids());
}

/** Image URL with graceful fallback when the file hasn't been uploaded yet. */
function img_url(?string $path): string
{
    if ($path && is_file(BASE_PATH . '/' . ltrim($path, '/'))) {
        return url($path);
    }
    return asset('images/placeholder.svg');
}

function stars_html(float $rating): string
{
    $html = '<span class="stars" aria-label="' . e(number_format($rating, 1)) . ' out of 5 stars">';
    for ($i = 1; $i <= 5; $i++) {
        if ($rating >= $i) {
            $html .= '<i class="fa-solid fa-star"></i>';
        } elseif ($rating >= $i - 0.5) {
            $html .= '<i class="fa-solid fa-star-half-stroke"></i>';
        } else {
            $html .= '<i class="fa-regular fa-star"></i>';
        }
    }
    return $html . '</span>';
}

function stock_label(int $stock): array
{
    if ($stock <= 0) return ['Out of stock', 'out'];
    if ($stock <= 5) return ["Only $stock left", 'low'];
    return ['In stock', 'in'];
}

/** Renders one product card. Used on home, listings, search, wishlist, related. */
function render_product_card(array $p, bool $showTimer = false): string
{
    $wished   = in_array((int)$p['id'], wishlist_ids(), true);
    $link     = url('product-details.php?slug=' . urlencode($p['slug']));
    $hasOpts  = !empty($p['sizes']) || !empty($p['colors']);
    $soldOut  = (int)$p['stock'] <= 0;

    $badges = '';
    if ((int)$p['discount_percent'] > 0) $badges .= '<span class="badge badge-discount">-' . (int)$p['discount_percent'] . '%</span>';
    if (!empty($p['is_best_seller']))     $badges .= '<span class="badge badge-best">Best Seller</span>';
    if (!empty($p['is_flash_sale']))      $badges .= '<span class="badge badge-flash"><i class="fa-solid fa-bolt"></i> Flash</span>';
    if (!empty($p['is_new']))             $badges .= '<span class="badge badge-new">New</span>';

    ob_start(); ?>
    <article class="product-card" data-product-id="<?= (int)$p['id'] ?>">
        <div class="pc-media">
            <div class="pc-badges"><?= $badges ?></div>
            <button type="button" class="pc-wish<?= $wished ? ' active' : '' ?>" data-wishlist="<?= (int)$p['id'] ?>" aria-label="Add to wishlist" aria-pressed="<?= $wished ? 'true' : 'false' ?>">
                <i class="<?= $wished ? 'fa-solid' : 'fa-regular' ?> fa-heart"></i>
            </button>
            <a href="<?= e($link) ?>" class="pc-img skeleton">
                <img src="<?= e(img_url($p['image'] ?? null)) ?>" alt="<?= e($p['name']) ?>" loading="lazy" width="400" height="400">
            </a>
        </div>
        <div class="pc-body">
            <span class="pc-brand"><?= e($p['brand']) ?></span>
            <h3 class="pc-title"><a href="<?= e($link) ?>"><?= e($p['name']) ?></a></h3>
            <div class="pc-rating"><?= stars_html((float)$p['rating_avg']) ?> <small>(<?= (int)$p['rating_count'] ?>)</small></div>
            <div class="pc-price">
                <strong><?= e(naira($p['price'])) ?></strong>
                <?php if (!empty($p['old_price']) && $p['old_price'] > $p['price']): ?>
                    <del><?= e(naira($p['old_price'])) ?></del>
                <?php endif; ?>
            </div>
            <?php if ($showTimer && !empty($p['flash_sale_ends'])): ?>
                <div class="pc-timer"><i class="fa-regular fa-clock"></i> <span data-countdown="<?= e(strtotime($p['flash_sale_ends'])) ?>" data-countdown-compact></span></div>
            <?php endif; ?>
            <?php if ($soldOut): ?>
                <button class="btn btn-block btn-disabled" disabled>Out of stock</button>
            <?php else: ?>
                <button type="button" class="btn btn-primary btn-block pc-add"
                        data-add-to-cart="<?= (int)$p['id'] ?>"
                        data-has-options="<?= $hasOpts ? '1' : '0' ?>"
                        data-href="<?= e($link) ?>">
                    <i class="fa-solid fa-cart-plus"></i> <?= $hasOpts ? 'Select options' : 'Add to cart' ?>
                </button>
            <?php endif; ?>
        </div>
    </article>
    <?php
    return ob_get_clean();
}

/* =====================================================================
 | 8. CART  (session = source of truth; mirrored to cart_items when logged in)
 |   $_SESSION['cart'][key] = ['product_id'=>int,'size'=>?string,'color'=>?string,'qty'=>int]
 ===================================================================== */
const CART_MAX_QTY = 10;

function cart_key(int $productId, ?string $size, ?string $color): string
{
    return $productId . '|' . ($size ?? '') . '|' . ($color ?? '');
}

function cart_raw(): array
{
    return $_SESSION['cart'] ?? [];
}

function cart_count(): int
{
    $n = 0;
    foreach (cart_raw() as $row) {
        $n += (int)$row['qty'];
    }
    return $n;
}

/**
 * Add item. Validates product, stock, size/color. Returns [bool ok, string message].
 */
function cart_add(int $productId, int $qty = 1, ?string $size = null, ?string $color = null): array
{
    $st = db()->prepare('SELECT id, name, stock, sizes, colors FROM products WHERE id = ? AND is_active = 1');
    $st->execute([$productId]);
    $p = $st->fetch();
    if (!$p) return [false, 'This product is no longer available.'];

    $size  = $size !== null && $size !== '' ? $size : null;
    $color = $color !== null && $color !== '' ? $color : null;

    if (!empty($p['sizes'])) {
        $allowed = array_map('trim', explode(',', $p['sizes']));
        if ($size === null || !in_array($size, $allowed, true)) return [false, 'Please select a size/option.'];
    } else { $size = null; }
    if (!empty($p['colors'])) {
        $allowed = array_map('trim', explode(',', $p['colors']));
        if ($color === null || !in_array($color, $allowed, true)) return [false, 'Please select a colour.'];
    } else { $color = null; }

    $key  = cart_key($productId, $size, $color);
    $have = (int)($_SESSION['cart'][$key]['qty'] ?? 0);
    $new  = min(CART_MAX_QTY, $have + max(1, $qty));
    if ($new > (int)$p['stock']) {
        return [false, (int)$p['stock'] > 0 ? 'Only ' . (int)$p['stock'] . ' left in stock.' : 'Sorry, this item is out of stock.'];
    }
    $_SESSION['cart'][$key] = ['product_id' => $productId, 'size' => $size, 'color' => $color, 'qty' => $new];
    cart_sync_to_db();
    return [true, 'Added to cart'];
}

function cart_set_qty(string $key, int $qty): array
{
    if (!isset($_SESSION['cart'][$key])) return [false, 'Item not found in cart.'];
    if ($qty <= 0) { return cart_remove($key); }
    $qty = min(CART_MAX_QTY, $qty);
    $st = db()->prepare('SELECT stock FROM products WHERE id = ?');
    $st->execute([$_SESSION['cart'][$key]['product_id']]);
    $stock = (int)$st->fetchColumn();
    if ($qty > $stock) return [false, 'Only ' . $stock . ' left in stock.'];
    $_SESSION['cart'][$key]['qty'] = $qty;
    cart_sync_to_db();
    return [true, 'Cart updated'];
}

function cart_remove(string $key): array
{
    unset($_SESSION['cart'][$key]);
    cart_sync_to_db();
    return [true, 'Item removed'];
}

function cart_clear(): void
{
    $_SESSION['cart'] = [];
    if (is_logged_in()) {
        db()->prepare('DELETE FROM cart_items WHERE user_id = ?')->execute([current_user_id()]);
    }
}

/**
 * Full cart with live DB prices. Returns:
 * ['items'=>[...], 'subtotal'=>float, 'weight'=>float, 'count'=>int]
 * Prices ALWAYS come from the database, never from the browser.
 */
function cart_details(): array
{
    $raw = cart_raw();
    $out = ['items' => [], 'subtotal' => 0.0, 'weight' => 0.0, 'count' => 0];
    if (!$raw) return $out;

    $ids = array_values(array_unique(array_map(fn($r) => (int)$r['product_id'], $raw)));
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $st  = db()->prepare(product_select_sql() . " WHERE p.id IN ($in) AND p.is_active = 1");
    $st->execute($ids);
    $products = [];
    foreach ($st->fetchAll() as $p) $products[(int)$p['id']] = $p;

    foreach ($raw as $key => $row) {
        $p = $products[(int)$row['product_id']] ?? null;
        if (!$p) { unset($_SESSION['cart'][$key]); continue; }      // product removed by admin
        $qty = min((int)$row['qty'], max(0, (int)$p['stock']));
        if ($qty <= 0) continue;
        $line = (float)$p['price'] * $qty;
        $out['items'][] = [
            'key' => $key, 'product' => $p, 'size' => $row['size'], 'color' => $row['color'],
            'qty' => $qty, 'unit_price' => (float)$p['price'], 'line_total' => $line,
            'weight' => (float)$p['weight_kg'] * $qty,
        ];
        $out['subtotal'] += $line;
        $out['weight']   += (float)$p['weight_kg'] * $qty;
        $out['count']    += $qty;
    }
    return $out;
}

/** Mirror the session cart into cart_items (for abandoned-cart reminders). */
function cart_sync_to_db(): void
{
    if (!is_logged_in()) return;
    $uid = current_user_id();
    $pdo = db();
    $pdo->prepare('DELETE FROM cart_items WHERE user_id = ?')->execute([$uid]);
    $ins = $pdo->prepare('INSERT INTO cart_items (user_id, session_id, product_id, size, color, quantity) VALUES (?,?,?,?,?,?)');
    foreach (cart_raw() as $row) {
        $ins->execute([$uid, session_id(), $row['product_id'], $row['size'], $row['color'], $row['qty']]);
    }
}

/** After login: merge saved DB cart with the guest session cart. */
function cart_merge_into_db(): void
{
    if (!is_logged_in()) return;
    $st = db()->prepare('SELECT product_id, size, color, quantity FROM cart_items WHERE user_id = ?');
    $st->execute([current_user_id()]);
    foreach ($st->fetchAll() as $r) {
        $key = cart_key((int)$r['product_id'], $r['size'], $r['color']);
        if (!isset($_SESSION['cart'][$key])) {
            $_SESSION['cart'][$key] = ['product_id' => (int)$r['product_id'], 'size' => $r['size'], 'color' => $r['color'], 'qty' => (int)$r['quantity']];
        }
    }
    cart_sync_to_db();
}

/* =====================================================================
 | 9. SHIPPING CALCULATOR  (per-state zones)
 ===================================================================== */

/** All 36 states + FCT, alphabetical, taken from shipping_zones so admin edits apply. */
function get_all_states(): array
{
    $states = [];
    foreach (db()->query('SELECT states FROM shipping_zones WHERE is_active = 1')->fetchAll(PDO::FETCH_COLUMN) as $csv) {
        foreach (explode(',', $csv) as $s) $states[] = trim($s);
    }
    sort($states, SORT_NATURAL | SORT_FLAG_CASE);
    return array_values(array_unique($states));
}

function get_zone_for_state(string $state): ?array
{
    $st = db()->prepare('SELECT * FROM shipping_zones WHERE is_active = 1 AND FIND_IN_SET(?, REPLACE(states, ", ", ",")) > 0 LIMIT 1');
    $st->execute([trim($state)]);
    return $st->fetch() ?: null;
}

/**
 * shipping = zone base_fee + (fee_per_kg x total weight); FREE above threshold.
 * Returns breakdown array or null if the state is unknown.
 */
function calc_shipping(string $state, float $weightKg, float $subtotal, string $paymentMethod = ''): ?array
{
    $zone = get_zone_for_state($state);
    if (!$zone) return null;

    $raw  = (float)$zone['base_fee'] + ((float)$zone['fee_per_kg'] * ceil($weightKg * 100) / 100);
    $free = $subtotal > FREE_SHIPPING_THRESHOLD;
    $cod  = ($paymentMethod === 'cod') ? (float)COD_SURCHARGE : 0.0;

    return [
        'zone_code'      => $zone['zone_code'],
        'zone_name'      => $zone['zone_name'],
        'base_fee'       => (float)$zone['base_fee'],
        'fee_per_kg'     => (float)$zone['fee_per_kg'],
        'weight'         => $weightKg,
        'fee_before_free'=> round($raw),
        'shipping_fee'   => $free ? 0.0 : round($raw),
        'is_free'        => $free,
        'cod_fee'        => $cod,
        'estimated_days' => $zone['estimated_days'],
        'estimated_text' => 'Delivered in ' . $zone['estimated_days'] . ' days',
    ];
}

/* =====================================================================
 | 10. PROMO CODES
 ===================================================================== */
/** Returns [discountAmount, message|null error]. */
function promo_apply(string $code, float $subtotal): array
{
    $code = strtoupper(trim($code));
    if ($code === '') return [0.0, null];
    $st = db()->prepare('SELECT * FROM promo_codes WHERE code = ? AND is_active = 1');
    $st->execute([$code]);
    $p = $st->fetch();
    if (!$p) return [0.0, 'Invalid or expired promo code.'];
    if ($subtotal < (float)$p['min_order']) return [0.0, 'Spend at least ' . naira($p['min_order']) . ' to use this code.'];
    $disc = $p['type'] === 'percent' ? $subtotal * ((float)$p['value'] / 100) : (float)$p['value'];
    if (!empty($p['max_discount'])) $disc = min($disc, (float)$p['max_discount']);
    return [round(min($disc, $subtotal)), null];
}

/* =====================================================================
 | 11. ORDERS
 ===================================================================== */
/** Unique order number like SV-2026-48213. */
function generate_order_number(): string
{
    $st = db()->prepare('SELECT COUNT(*) FROM orders WHERE order_number = ?');
    do {
        $num = 'SV-' . date('Y') . '-' . random_int(10000, 99999);
        $st->execute([$num]);
    } while ((int)$st->fetchColumn() > 0);
    return $num;
}

function order_status_steps(): array
{
    return ['pending' => 'Pending', 'processing' => 'Processing', 'shipped' => 'Shipped', 'delivered' => 'Delivered'];
}

/* =====================================================================
 | 12. VALIDATION & PAGINATION
 ===================================================================== */
function valid_email(string $email): bool
{
    return (bool)filter_var($email, FILTER_VALIDATE_EMAIL);
}

/** Nigerian phone: 0803..., 08..., +234803... */
function valid_ng_phone(string $phone): bool
{
    return (bool)preg_match('/^(?:\+?234|0)[789][01]\d{8}$/', preg_replace('/[\s-]/', '', $phone));
}

function valid_password(string $pw): bool
{
    return strlen($pw) >= 8 && preg_match('/[A-Za-z]/', $pw) && preg_match('/\d/', $pw);
}

/** Returns ['page','per_page','offset','pages','total']. */
function paginate(int $total, int $perPage = ITEMS_PER_PAGE): array
{
    $pages = max(1, (int)ceil($total / $perPage));
    $page  = min($pages, max(1, (int)($_GET['page'] ?? 1)));
    return ['page' => $page, 'per_page' => $perPage, 'offset' => ($page - 1) * $perPage, 'pages' => $pages, 'total' => $total];
}

/** Renders pagination links preserving the current query string. */
function pagination_html(array $pg): string
{
    if ($pg['pages'] <= 1) return '';
    $q = $_GET; unset($q['page']);
    $link = fn(int $n) => '?' . http_build_query($q + ['page' => $n]);
    $html = '<nav class="pagination" aria-label="Pagination">';
    if ($pg['page'] > 1) $html .= '<a href="' . e($link($pg['page'] - 1)) . '" aria-label="Previous"><i class="fa-solid fa-chevron-left"></i></a>';
    for ($i = 1; $i <= $pg['pages']; $i++) {
        if ($i === 1 || $i === $pg['pages'] || abs($i - $pg['page']) <= 1) {
            $html .= '<a href="' . e($link($i)) . '"' . ($i === $pg['page'] ? ' class="active" aria-current="page"' : '') . '>' . $i . '</a>';
        } elseif (abs($i - $pg['page']) === 2) {
            $html .= '<span>…</span>';
        }
    }
    if ($pg['page'] < $pg['pages']) $html .= '<a href="' . e($link($pg['page'] + 1)) . '" aria-label="Next"><i class="fa-solid fa-chevron-right"></i></a>';
    return $html . '</nav>';
}

/** Simple per-session rate limit (e.g. login attempts): rate_limited('login', 5, 300) */
function rate_limited(string $bucket, int $max, int $windowSec): bool
{
    $now = time();
    $_SESSION['rl'][$bucket] = array_filter($_SESSION['rl'][$bucket] ?? [], fn($t) => $t > $now - $windowSec);
    if (count($_SESSION['rl'][$bucket]) >= $max) return true;
    $_SESSION['rl'][$bucket][] = $now;
    return false;
}

/* =====================================================================
 | 13. MISC HELPERS (added in Phase 3)
 ===================================================================== */

/** Send a 404 and render 404.php (if it exists). */
function not_found(): void
{
    http_response_code(404);
    if (is_file(BASE_PATH . '/404.php')) {
        require BASE_PATH . '/404.php';
    } else {
        echo 'Page not found.';
    }
    exit;
}

/** Colour name -> CSS colour for swatches. Unknown names get a neutral grey. */
function color_hex(string $name): string
{
    static $map = [
        'black' => '#111111', 'white' => '#FFFFFF', 'navy' => '#1B2A49', 'blue' => '#2563EB', 'sky blue' => '#87CEEB',
        'royal blue' => '#2B50C8', 'red' => '#DC2626', 'green' => '#15803D', 'grey' => '#8A8A94', 'gray' => '#8A8A94',
        'silver' => '#C0C0C8', 'gold' => '#D4A017', 'brown' => '#7B4A2B', 'tan' => '#C8A27A', 'beige' => '#D8C3A5',
        'olive' => '#6B7A2F', 'nude' => '#E3BFA6', 'yellow' => '#FACC15', 'tortoise' => '#8B5A2B', 'clear' => '#F1F1F4',
    ];
    return $map[strtolower(trim($name))] ?? '#CFCFD6';
}

/* =====================================================================
 | 14. ACCOUNT / TRACKING HELPERS (added in Phase 5)
 ===================================================================== */

/** Load includes/mailer.php (Phase 6) when it exists. Auth pages call send_* helpers only if defined. */
function load_mailer(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    $f = __DIR__ . '/mailer.php';
    if (is_file($f)) require_once $f;
}

/** Returns $p only if it is a safe same-site path ("/shopverse/checkout.php?x=1"), else null (blocks open redirects). */
function safe_local_path(?string $p): ?string
{
    if ($p === null || $p === '' || $p[0] !== '/' || str_starts_with($p, '//') || str_contains($p, '\\') || preg_match('/[\r\n]/', $p)) {
        return null;
    }
    return $p;
}

/** Pretty label + CSS class for an order status. */
function status_badge(string $status): string
{
    $labels = ['pending' => 'Pending', 'processing' => 'Processing', 'shipped' => 'Shipped', 'delivered' => 'Delivered',
               'cancelled' => 'Cancelled', 'abandoned' => 'Payment not completed'];
    return '<span class="status status-' . e($status) . '" data-status-badge>' . e($labels[$status] ?? ucfirst($status)) . '</span>';
}

/** status => first time it was reached, for the tracking bar. */
function order_history_times(int $orderId): array
{
    $st = db()->prepare('SELECT status, MIN(created_at) t FROM order_status_history WHERE order_id = ? GROUP BY status');
    $st->execute([$orderId]);
    return $st->fetchAll(PDO::FETCH_KEY_PAIR);
}

/** Live order tracking bar: Pending -> Processing -> Shipped -> Delivered. */
function render_order_tracker(array $order, array $times): string
{
    $status = $order['status'];
    if (in_array($status, ['cancelled', 'abandoned'], true)) {
        return '<div class="tracker-off" data-tracker-off>' . status_badge($status) . '</div>';
    }
    $steps = order_status_steps();                       // pending, processing, shipped, delivered
    $keys  = array_keys($steps);
    $idx   = max(0, array_search($status, $keys, true));
    $icons = ['pending' => 'fa-clock', 'processing' => 'fa-box-open', 'shipped' => 'fa-truck-fast', 'delivered' => 'fa-house-circle-check'];

    $html = '<ol class="tracker" data-tracker aria-label="Order progress">';
    foreach ($keys as $i => $key) {
        $cls = $i < $idx || ($status === 'delivered' && $i === $idx) ? 'done' : ($i === $idx ? 'current' : '');
        $time = !empty($times[$key]) ? date('j M, g:ia', strtotime($times[$key])) : '';
        $html .= '<li class="' . $cls . '" data-step="' . e($key) . '"><span class="dot"><i class="fa-solid ' . ($cls === 'done' ? 'fa-check' : $icons[$key]) . '"></i></span>'
               . '<strong>' . e($steps[$key]) . '</strong><small data-step-time>' . e($time) . '</small></li>';
    }
    return $html . '</ol>';
}

/** Stores a contact/bulk enquiry in contact_messages. Returns true on success. */
function save_contact_message(string $name, string $email, ?string $phone, string $subject, string $message): bool
{
    try {
        db()->prepare('INSERT INTO contact_messages (name, email, phone, subject, message) VALUES (?,?,?,?,?)')
            ->execute([mb_substr($name, 0, 100), mb_substr($email, 0, 150), $phone ? mb_substr($phone, 0, 20) : null, mb_substr($subject, 0, 200), mb_substr($message, 0, 4000)]);
        return true;
    } catch (Throwable $e) {
        error_log('Contact message save failed: ' . $e->getMessage());
        return false;
    }
}
