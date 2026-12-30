<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use App\Service\Catalog;
use App\Service\AdminStore;
use App\Service\OrderStore;

function check(bool $condition, string $label): void {
    if (!$condition) { throw new RuntimeException($label); }
    echo "PASS: $label\n";
}

$root = dirname(__DIR__);
$catalog = new Catalog($root);
$prada = $catalog->filter(['Prada']);
check($prada && array_all($prada, static fn (array $p): bool => $p['brand'] === 'Prada'), 'Exact designer filtering');
$goldRimless = $catalog->filter(material: 'rimless', colour: 'gold');
check($goldRimless && array_all($goldRimless, static fn (array $p): bool => $p['material'] === 'rimless' && $p['colour'] === 'gold'), 'Material and colour filters combine');
check(array_all($catalog->filter(), static fn (array $p): bool => $p['official'] ?? false), 'Only official house references are for sale');
check(($catalog->filter(search: 'ESW00745')[0]['brand'] ?? null) === 'Cartier', 'A model code finds its designer');
check(count($catalog->filter(['Prada', 'Dior'])) === count($prada) + count($catalog->filter(['Dior'])), 'Multiple designer filters');
foreach (['men', 'women', 'unisex'] as $audience) {
    $matches = $catalog->filter(audiences: [$audience]);
    check(count($matches) > 0, 'Source audience available: '.$audience);
    check(array_all($matches, static fn (array $p): bool => $p['audience'] === $audience || ($audience !== 'unisex' && $p['audience'] === 'unisex')), 'Audience excludes unknown and other classifications: '.$audience);
}
$womenPrada = $catalog->filter(['Prada'], audiences: ['women']);
check(array_all($womenPrada, static fn (array $p): bool => $p['brand'] === 'Prada' && in_array($p['audience'], ['women', 'unisex'], true)), 'Designer and audience filters combine');
check($catalog->filter(search: 'no-such-frame-xyz') === [], 'Empty search');
check($catalog->find('../../.env') === null, 'Invalid product identifiers');
check(array_all($catalog->filter(), static fn (array $p): bool => array_all($p['images'], static fn (array $i): bool => is_file($root.'/public'.$i['small']) && is_file($root.'/public'.$i['large']))), 'Every photo of every frame for sale is in the repository');
$database = tempnam($root.'/var', 'order-test-');
try {
    $store = new OrderStore($database);
    $order = $store->create('nl', ['name' => "O'Connor", 'email' => 'test@example.invalid', 'street' => "<b>'s-Gravenweg</b> 1", 'postcode' => '1234 AB', 'city' => 'Delft', 'country' => 'NL', 'phone' => ''], [['id' => 'test', 'price' => 1700]], 170000);
    $row = $store->byNumber($order['number']);
    check($row['customer']['name'] === "O'Connor" && $row['customer']['street'] === "<b>'s-Gravenweg</b> 1" && $row['lines'][0]['id'] === 'test' && $row['status'] === 'open', 'Order stored safely with prepared SQL');
    // Two payment links for one order: an older link that gets paid still pays the order, exactly once, and nothing moves it back.
    $n = $order['number'];
    $store->attachPayment($n, 'tr_old');
    $store->attachPayment($n, 'tr_new');
    check(!$store->setStatus($n, 'tr_old', 'expired') && $store->byNumber($n)['status'] === 'open', 'An older payment that expires does not touch the order');
    check($store->setStatus($n, 'tr_old', 'paid') && $store->byNumber($n)['payment_id'] === 'tr_old' && $store->byNumber($n)['paid_at'] !== null, 'An older payment that gets paid pays the order');
    check(!$store->setStatus($n, 'tr_old', 'paid') && !$store->setStatus($n, 'tr_new', 'failed') && $store->byNumber($n)['status'] === 'paid', 'A paid order is reported once and never moves back');
    unset($store);
} finally {
    if (is_file($database)) { unlink($database); }
}
$official = array_values(array_filter($catalog->all(), static fn (array $p): bool => $p['official'] ?? false));
check(count(array_filter($official, static fn (array $p): bool => $p['brand'] === 'Cartier')) === count(json_decode(file_get_contents($root.'/data/cartier-official.json'), true)) && array_all($official, static fn (array $p): bool => is_file($root.'/public'.$p['images'][0]['small']) && ($p['worn'] === null || str_contains($p['images'][$p['worn']]['small'], '/official/'))), 'Official house frames (every Cartier reference) load with local photos');
$prices = array_map(AdminStore::price(...), ['1.400', '1,400', '1400', '€ 1 400', '1400,00', '690', '']);
check($prices === [1400, 1400, 1400, 1400, 1400, 690, null], 'Admin reads prices the way people type them');
$rejects = 0;
foreach (['14,50', 'abc', '-5', '2000000'] as $bad) { try { AdminStore::price($bad); } catch (InvalidArgumentException) { $rejects++; } }
check($rejects === 4, 'Admin refuses cents, text, negatives and absurd prices');
$base = ['brand' => 'Cartier', 'name' => 'Test', 'images' => [['small' => '/a.webp', 'large' => '/a-l.webp'], ['small' => '/b.webp', 'large' => '/b-l.webp']]];
$form = ['brand' => 'Cartier', 'name' => 'Test', 'price' => '1.200', 'visible' => '1', 'colourways' => [['frame' => 'gold', 'lens' => 'grey'], ['frame' => 'silver', 'lens' => 'blue', 'gradient' => '1']],
    'photos' => [['small' => '/b.webp', 'colourway' => '1'], ['small' => '/a.webp', 'hidden' => '1']]];
$clean = AdminStore::cleanProduct($form, $base);
$edited = Catalog::applyOverride($base + ['coverIndex' => 1], $clean);
check($edited['price'] === 1200 && $edited['hidden'] === false && array_column($edited['images'], 'small') === ['/b.webp'] && $edited['images'][0]['colourway'] === 1 && count($edited['photos']) === 2 && $edited['colourways'][1]['gradient'] === true, 'Admin edits reorder, hide and tag photos');
$refused = 0;
foreach ([['photos' => [['small' => '/evil.webp'], ['small' => '/a.webp']]], ['shape' => 'Hexagon'], ['name' => '<script>'], ['brand' => ''], ['photos' => [['small' => '/a.webp', 'hidden' => '1'], ['small' => '/b.webp', 'hidden' => '1']]]] as $bad) {
    try { AdminStore::cleanProduct($bad + $form, $base); } catch (InvalidArgumentException) { $refused++; }
}
check($refused === 5, 'Admin refuses foreign photos, unknown values, markup, empty names and all-hidden galleries');
check(Catalog::applyOverride($base, ['price' => 990])['name'] === 'Test', 'A bulk price leaves the other fields to the source');
check(App\EventSubscriber\AdminGuard::isAdminPath('/admin') && App\EventSubscriber\AdminGuard::isAdminPath('/admin/products/abc') && !App\EventSubscriber\AdminGuard::isAdminPath('/administrator') && !App\EventSubscriber\AdminGuard::isAdminPath('/frames/admin'), 'Admin guard covers exactly /admin');
check(array_all($catalog->all(), static fn (array $p): bool => is_int($p['price'] ?? null)), 'Every frame in the shop has a price');
$ranges = array_map(static fn (string $r): int => count($catalog->filter(price: $r)), array_keys(Catalog::PRICE_RANGES));
$mid = $catalog->filter(price: '500-1000', sort: 'price-asc');
check(array_sum($ranges) === count($catalog->filter()) && $mid && array_all($mid, static fn (array $p): bool => $p['price'] >= 500 && $p['price'] <= 1000) && array_column($mid, 'price') === (static function (array $a): array { sort($a); return $a; })(array_column($mid, 'price')), 'Price ranges cover every frame once and sort by price');
check(Catalog::houseName(['brand' => 'Chanel', 'name' => 'A71835', 'shape' => 'Round', 'sourceTitle' => 'Chanel Pantos Sunglasses A71835X01060L2513 Metal Gold']) === 'Pantos frame'
    && Catalog::houseName(['brand' => 'Chanel', 'name' => 'A71833', 'shape' => 'Oval', 'sourceTitle' => 'Chanel Oval Sunglasses A71833X01060L1523 Metal Gold']) === 'Oval frame'
    && Catalog::houseName(['brand' => 'Prada', 'name' => 'SPRD20', 'shape' => 'Oval', 'sourceTitle' => 'Prada Prada sunglasses with the iconic metal plaque SPRD20 x']) === 'Iconic metal plaque', 'A house code shows the house\'s own name');

// Checkout ships to the 27 EU member states; each postcode rule takes a real local postcode and refuses another country's.
$eu = \App\Controller\CheckoutController::COUNTRIES;
check(count($eu) === 27, 'Checkout lists the 27 EU member states');
foreach (['NL' => '1017 AB', 'BE' => '1000', 'DE' => '10115', 'FR' => '75001', 'IE' => 'D02 X285', 'PL' => '00-950', 'PT' => '1000-001', 'MT' => 'VLT 1117', 'LU' => 'L-1111', 'SE' => '114 55', 'CZ' => '110 00'] as $code => $postcode) {
    check((bool) preg_match($eu[$code], $postcode), "Postcode $postcode accepted for $code");
}
check(!preg_match($eu['NL'], '10115') && !preg_match($eu['DE'], '1017 AB'), 'A postcode from another country is refused');
// Hidden (sold) frames cannot be bought: the bag refuses them like unknown ones.
check(!Catalog::forSale(['hidden' => true, 'price' => 100]) && array_all($catalog->filter(), Catalog::forSale(...)) && !Catalog::forSale(null), 'Only frames for sale can go in the bag');
// Speed: the second load comes from the cache file and must be the same catalogue; counting without sorting must not lose products.
check((new Catalog($root))->all() === $catalog->all(), 'The cached catalogue equals the freshly built one');
$ids = static function (array $products): array { $ids = array_column($products, 'id'); sort($ids); return $ids; };
check(array_all([['search' => 'panthere'], ['search' => 'YSL'], ['shape' => 'Oval'], ['brands' => ['Prada'], 'audiences' => ['women']], []], static fn (array $f): bool => $catalog->matching(...$f) && $ids($catalog->matching(...$f)) === $ids($catalog->filter(...$f))), 'matching() and filter() find the same frames');
$medium = array_filter(array_merge(...array_column($catalog->filter(), 'images')), static fn (array $i): bool => isset($i['medium']));
check($medium && array_all($medium, static fn (array $i): bool => is_file($root.'/public'.$i['medium']) && filesize($root.'/public'.$i['medium']) < filesize($root.'/public'.$i['large'])), 'Heavy photos have a smaller version for phones');
// app.js and the page must name the same module versions, or the browser downloads them twice.
preg_match_all("~^import .*?'\\./([^']+)'~m", file_get_contents($root.'/public/app.js'), $imports);
check($imports[1] && array_all($imports[1], static fn (string $m): bool => str_contains(file_get_contents($root.'/templates/base.html.twig'), "'$m'")), 'Preloaded modules match the imports in app.js');
echo "ALL CATALOG CHECKS PASSED\n";
