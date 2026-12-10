<?php
/**
 * ShopVerse - api/search.php?q=term
 * Live-search suggestions for the header search box. Returns up to 6 products.
 */
require_once __DIR__ . '/../includes/functions.php';
header('Cache-Control: no-store');

$q = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 80);
if (mb_strlen($q) < 2) {
    json_out(['success' => true, 'results' => []]);
}

$like   = listing_like_api($q);
$prefix = addcslashes($q, '%_\\') . '%';

$st = db()->prepare(
    product_select_sql() . ' WHERE p.is_active = 1 AND (p.name LIKE ? OR p.brand LIKE ? OR c.name LIKE ?)
     ORDER BY (p.name LIKE ?) DESC, p.sold_count DESC LIMIT 6'
);
$st->execute([$like, $like, $like, $prefix]);

$results = [];
foreach ($st->fetchAll() as $p) {
    $results[] = [
        'name'     => $p['name'],
        'slug'     => $p['slug'],
        'price'    => (float)$p['price'],
        'image'    => img_url($p['image']),
        'category' => $p['category_name'],
    ];
}
json_out(['success' => true, 'results' => $results]);

function listing_like_api(string $s): string
{
    return '%' . addcslashes($s, '%_\\') . '%';
}
