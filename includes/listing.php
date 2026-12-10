<?php
/**
 * ShopVerse - includes/listing.php
 * Shared engine for products.php, category.php and search-results.php:
 * filters (category, price, brand, rating, colour), sorting, pagination,
 * and AJAX responses (?ajax=1 returns JSON instead of a full page).
 *
 * Usage in a page:
 *   $data = listing_run(['where' => 'p.category_id = ?', 'params' => [3]]);
 *   if (listing_is_ajax()) listing_ajax_exit($data);
 *   ... header ... listing_render_page($data, [...]) ... footer
 */
require_once __DIR__ . '/functions.php';

const LISTING_SORTS = [
    'relevance'  => ['Featured',            'p.is_featured DESC, p.sold_count DESC, p.id DESC'],
    'newest'     => ['Newest',              'p.id DESC'],
    'best'       => ['Best selling',        'p.sold_count DESC, p.id DESC'],
    'price_asc'  => ['Price: low to high',  'p.price ASC, p.id DESC'],
    'price_desc' => ['Price: high to low',  'p.price DESC, p.id DESC'],
];

function listing_is_ajax(): bool
{
    return ($_GET['ajax'] ?? '') === '1';
}

/** Escape LIKE wildcards in user input. */
function listing_like(string $s): string
{
    return '%' . addcslashes($s, '%_\\') . '%';
}

/** Clean list of strings from a GET array param (brand[]=..). */
function listing_list(string $key): array
{
    $v = $_GET[$key] ?? [];
    $v = is_array($v) ? $v : [$v];
    return array_values(array_unique(array_filter(array_map('trim', array_filter($v, 'is_string')), 'strlen')));
}

function listing_filters(): array
{
    $num = fn($k) => (isset($_GET[$k]) && is_string($_GET[$k]) && is_numeric($_GET[$k])) ? max(0, (float)$_GET[$k]) : null;
    $sort = $_GET['sort'] ?? 'relevance';
    return [
        'q'      => mb_substr(trim(is_string($_GET['q'] ?? null) ? $_GET['q'] : ''), 0, 80),
        'cat'    => preg_replace('/[^a-z0-9-]/', '', strtolower((string)($_GET['cat'] ?? ''))),
        'sub'    => preg_replace('/[^a-z0-9-]/', '', strtolower((string)($_GET['sub'] ?? ''))),
        'flash'  => !empty($_GET['flash']),
        'min'    => $num('min'),
        'max'    => $num('max'),
        'brand'  => listing_list('brand'),
        'color'  => listing_list('color'),
        'rating' => in_array((int)($_GET['rating'] ?? 0), [3, 4], true) ? (int)$_GET['rating'] : 0,
        'sort'   => isset(LISTING_SORTS[$sort]) ? $sort : 'relevance',
    ];
}

/**
 * Runs the listing query.
 * $scope = ['where' => 'SQL using aliases p (products) and c (categories)', 'params' => [...]]
 */
function listing_run(array $scope = []): array
{
    $pdo = db();
    $f   = listing_filters();

    // ---- context = scope + search + flash + category (used for facets too) ----
    $ctxW = [$scope['where'] ?? '1=1'];
    $ctxP = $scope['params'] ?? [];

    if ($f['q'] !== '') {
        $ctxW[] = '(p.name LIKE ? OR p.brand LIKE ? OR c.name LIKE ? OR p.description LIKE ?)';
        $like = listing_like($f['q']);
        array_push($ctxP, $like, $like, $like, $like);
    }
    if ($f['flash']) {
        $ctxW[] = 'p.is_flash_sale = 1';
    }
    $noCatW = $ctxW; $noCatP = $ctxP;      // for the category facet counts

    if ($f['cat'] !== '') {
        $ctxW[] = 'c.slug = ?';
        $ctxP[] = $f['cat'];
    }
    if ($f['sub'] !== '') {
        $ctxW[] = 'p.subcategory_id = (SELECT id FROM categories WHERE slug = ? AND parent_id IS NOT NULL LIMIT 1)';
        $ctxP[] = $f['sub'];
    }

    $ctxWhere = implode(' AND ', $ctxW);

    // ---- facets (computed on context only, so options don't vanish as you filter) ----
    $base = 'FROM products p JOIN categories c ON c.id = p.category_id WHERE p.is_active = 1 AND (' . $ctxWhere . ')';

    $st = $pdo->prepare('SELECT MIN(p.price) lo, MAX(p.price) hi ' . $base);
    $st->execute($ctxP);
    $r = $st->fetch();
    $lo = $r['lo'] !== null ? (int)(floor($r['lo'] / 500) * 500) : 0;
    $hi = $r['hi'] !== null ? (int)(ceil($r['hi'] / 500) * 500) : 0;

    $st = $pdo->prepare('SELECT p.brand, COUNT(*) n ' . $base . ' GROUP BY p.brand ORDER BY p.brand');
    $st->execute($ctxP);
    $brands = $st->fetchAll();

    $st = $pdo->prepare('SELECT p.colors ' . $base . ' AND p.colors IS NOT NULL');
    $st->execute($ctxP);
    $colors = [];
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $csv) {
        foreach (explode(',', $csv) as $c) {
            $c = trim($c);
            if ($c !== '') $colors[$c] = ($colors[$c] ?? 0) + 1;
        }
    }
    ksort($colors);

    $st = $pdo->prepare(
        'SELECT c.name, c.slug, COUNT(*) n FROM products p JOIN categories c ON c.id = p.category_id
         WHERE p.is_active = 1 AND (' . implode(' AND ', $noCatW) . ') GROUP BY c.id ORDER BY c.sort_order'
    );
    $st->execute($noCatP);
    $cats = $st->fetchAll();

    // ---- apply user filters ----
    $W = [$ctxWhere]; $P = $ctxP;
    if ($f['min'] !== null && $f['min'] > $lo) { $W[] = 'p.price >= ?'; $P[] = $f['min']; }
    if ($f['max'] !== null && ($hi === 0 || $f['max'] < $hi)) { $W[] = 'p.price <= ?'; $P[] = $f['max']; }
    if ($f['brand']) {
        $W[] = 'p.brand IN (' . implode(',', array_fill(0, count($f['brand']), '?')) . ')';
        $P = array_merge($P, $f['brand']);
    }
    if ($f['color']) {
        $or = [];
        foreach ($f['color'] as $col) { $or[] = 'FIND_IN_SET(?, p.colors) > 0'; $P[] = $col; }
        $W[] = '(' . implode(' OR ', $or) . ')';
    }
    if ($f['rating']) { $W[] = 'p.rating_avg >= ?'; $P[] = $f['rating']; }
    $where = implode(' AND ', $W);

    $st = $pdo->prepare('SELECT COUNT(*) FROM products p JOIN categories c ON c.id = p.category_id WHERE p.is_active = 1 AND (' . $where . ')');
    $st->execute($P);
    $total = (int)$st->fetchColumn();

    $pg = paginate($total, ITEMS_PER_PAGE);
    $products = get_products($where, $P, LISTING_SORTS[$f['sort']][1], $pg['per_page'], $pg['offset']);

    return [
        'products' => $products, 'total' => $total, 'pg' => $pg, 'filters' => $f,
        'facets'   => ['lo' => $lo, 'hi' => $hi, 'brands' => $brands, 'colors' => $colors, 'cats' => $cats],
    ];
}

/** Grid HTML (or empty state) for the product list. */
function listing_grid_html(array $d): string
{
    if (!$d['products']) {
        return '<div class="empty-state" style="grid-column:1/-1"><i class="fa-solid fa-magnifying-glass"></i>
                <h2>No products match your filters</h2>
                <p>Try removing a filter or widening the price range.</p>
                <a class="btn btn-primary" href="' . e(strtok($_SERVER['REQUEST_URI'], '?')) . '">Clear all filters</a></div>';
    }
    $html = '';
    foreach ($d['products'] as $p) {
        $html .= render_product_card($p, !empty($p['is_flash_sale']) && $d['filters']['flash']);
    }
    return $html;
}

function listing_count_text(array $d): string
{
    $pg = $d['pg'];
    if ($d['total'] === 0) return '0 products';
    $from = $pg['offset'] + 1;
    $to   = min($d['total'], $pg['offset'] + $pg['per_page']);
    return "Showing $from-$to of {$d['total']} products";
}

/** JSON reply for AJAX filtering/sorting/pagination, then exit. */
function listing_ajax_exit(array $d): void
{
    json_out([
        'success'    => true,
        'html'       => listing_grid_html($d),
        'pagination' => pagination_html($d['pg']),
        'count'      => listing_count_text($d),
        'total'      => $d['total'],
    ]);
}

/**
 * Prints toolbar + filter sidebar + grid.
 * $o = ['action' => form action URL, 'hidden' => [name => value], 'show_cat_facet' => bool]
 */
function listing_render_page(array $d, array $o): void
{
    $f  = $d['filters'];
    $fx = $d['facets'];
    $curMin = $f['min'] !== null ? max($fx['lo'], min($f['min'], $fx['hi'])) : $fx['lo'];
    $curMax = $f['max'] !== null ? min($fx['hi'], max($f['max'], $fx['lo'])) : $fx['hi'];
    ?>
    <div class="container">
        <div class="listing-toolbar">
            <button type="button" class="btn btn-outline btn-sm filter-open" id="openFilters"><i class="fa-solid fa-sliders"></i> Filters</button>
            <p class="result-count" id="resultCount" aria-live="polite"><?= e(listing_count_text($d)) ?></p>
            <label class="sort-box">Sort by
                <select name="sort" id="sortSelect" form="filterForm" class="form-control">
                    <?php foreach (LISTING_SORTS as $key => $s): ?>
                        <option value="<?= e($key) ?>" <?= $f['sort'] === $key ? 'selected' : '' ?>><?= e($s[0]) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>

        <div class="listing">
            <div class="filters-overlay" id="filtersOverlay" hidden></div>
            <aside class="filters" id="filters" aria-label="Filters">
                <div class="filters-head">
                    <h2>Filters</h2>
                    <button type="button" class="icon-btn filter-close" id="closeFilters" aria-label="Close filters"><i class="fa-solid fa-xmark"></i></button>
                </div>
                <form id="filterForm" method="get" action="<?= e($o['action']) ?>" data-lo="<?= (int)$fx['lo'] ?>" data-hi="<?= (int)$fx['hi'] ?>">
                    <?php foreach (($o['hidden'] ?? []) as $name => $val): if ($val === '' || $val === null) continue; ?>
                        <input type="hidden" name="<?= e($name) ?>" value="<?= e($val) ?>">
                    <?php endforeach; ?>

                    <?php if (!empty($o['show_cat_facet']) && $fx['cats']): ?>
                    <details class="f-group" open>
                        <summary>Category</summary>
                        <ul class="f-list">
                            <?php foreach ($fx['cats'] as $c): ?>
                                <li><label class="check"><input type="radio" name="cat" value="<?= e($c['slug']) ?>" <?= $f['cat'] === $c['slug'] ? 'checked' : '' ?>> <span><?= e($c['name']) ?> <small>(<?= (int)$c['n'] ?>)</small></span></label></li>
                            <?php endforeach; ?>
                            <li><label class="check"><input type="radio" name="cat" value="" <?= $f['cat'] === '' ? 'checked' : '' ?>> <span>All categories</span></label></li>
                        </ul>
                    </details>
                    <?php endif; ?>

                    <?php if ($fx['hi'] > $fx['lo']): ?>
                    <details class="f-group" open>
                        <summary>Price (<?= e(SV_CURRENCY_SYMBOL) ?>)</summary>
                        <div class="price-range">
                            <div class="pr-values"><output id="prMinLabel"><?= e(naira($curMin)) ?></output><span>to</span><output id="prMaxLabel"><?= e(naira($curMax)) ?></output></div>
                            <div class="pr-sliders">
                                <div class="pr-track" id="prTrack"></div>
                                <input type="range" name="min" id="prMin" min="<?= (int)$fx['lo'] ?>" max="<?= (int)$fx['hi'] ?>" step="500" value="<?= (int)$curMin ?>" aria-label="Minimum price">
                                <input type="range" name="max" id="prMax" min="<?= (int)$fx['lo'] ?>" max="<?= (int)$fx['hi'] ?>" step="500" value="<?= (int)$curMax ?>" aria-label="Maximum price">
                            </div>
                        </div>
                    </details>
                    <?php endif; ?>

                    <?php if (count($fx['brands']) > 1): ?>
                    <details class="f-group" open>
                        <summary>Brand</summary>
                        <ul class="f-list f-scroll">
                            <?php foreach ($fx['brands'] as $b): ?>
                                <li><label class="check"><input type="checkbox" name="brand[]" value="<?= e($b['brand']) ?>" <?= in_array($b['brand'], $f['brand'], true) ? 'checked' : '' ?>> <span><?= e($b['brand']) ?> <small>(<?= (int)$b['n'] ?>)</small></span></label></li>
                            <?php endforeach; ?>
                        </ul>
                    </details>
                    <?php endif; ?>

                    <details class="f-group" open>
                        <summary>Rating</summary>
                        <ul class="f-list">
                            <?php foreach ([4 => '4 stars & up', 3 => '3 stars & up', 0 => 'Any rating'] as $val => $label): ?>
                                <li><label class="check"><input type="radio" name="rating" value="<?= $val ?>" <?= $f['rating'] === $val ? 'checked' : '' ?>> <span><?= $val ? stars_html((float)$val) . ' ' : '' ?><?= e($label) ?></span></label></li>
                            <?php endforeach; ?>
                        </ul>
                    </details>

                    <?php if ($fx['colors']): ?>
                    <details class="f-group" open>
                        <summary>Colour</summary>
                        <ul class="f-list f-colors">
                            <?php foreach ($fx['colors'] as $name => $n): ?>
                                <li><label class="color-chip" title="<?= e($name) ?>">
                                    <input type="checkbox" name="color[]" value="<?= e($name) ?>" <?= in_array($name, $f['color'], true) ? 'checked' : '' ?>>
                                    <span class="dot" style="background:<?= e(color_hex($name)) ?>"></span><span class="cname"><?= e($name) ?></span>
                                </label></li>
                            <?php endforeach; ?>
                        </ul>
                    </details>
                    <?php endif; ?>

                    <div class="filters-actions">
                        <a class="btn btn-outline btn-block" href="<?= e(strtok($_SERVER['REQUEST_URI'], '?') . (($o['keep'] ?? '') ? '?' . $o['keep'] : '')) ?>" id="clearFilters">Clear all</a>
                        <button type="button" class="btn btn-primary btn-block filter-apply" id="applyFilters">Show results</button>
                    </div>
                </form>
            </aside>

            <section class="listing-main" aria-label="Products">
                <div class="grid grid-products" id="productGrid"><?= listing_grid_html($d) ?></div>
                <div id="paginationWrap"><?= pagination_html($d['pg']) ?></div>
            </section>
        </div>
    </div>
    <?php
}
