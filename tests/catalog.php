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
$imported=array_values(array_filter($catalog->all(),static fn(array $p): bool=>!str_starts_with($p['sourceId'],'sketchfab:') && !($p['official'] ?? false)));
check($imported === [], 'Only official house references and the 3D references are loaded');
$references=array_values(array_filter($catalog->all(),static fn(array $p): bool=>str_starts_with($p['sourceId'],'sketchfab:')));
check(count($references)===3,'Three separate designer 3D references');
foreach($references as $reference){
 check($reference['tryOnReady'], 'Reference opens in the fitting room: '.$reference['brand']);
 check($reference['fit']['materialMode']==='original' && !$reference['fit']['mm']['measured'], 'Reference preserves source material detail and unmeasured size disclosure');
 check(count($reference['images'])===3 && is_file($root.'/public'.$reference['images'][0]['large']), 'Reference gallery renders its own model from three views');
}
// Live try-on: every product opens on a GlassesDB frame whose family offers the product's shape.
$glassesDb = array_column(json_decode(file_get_contents($root.'/data/glassesdb.json'), true), null, 'sku');
$families = json_decode(file_get_contents($root.'/data/tryon-families.json'), true);
check(array_all($catalog->all(), static fn (array $p): bool => $p['tryOnReady'] && isset($glassesDb[$p['tryOn']['sku']])), 'Every product opens on a validated GlassesDB frame');
check(array_all($catalog->all(), static fn (array $p): bool => count($p['tryOn']['variants']) >= 1 && array_all($p['tryOn']['variants'], static fn (array $v): bool => isset($glassesDb[$v['sku']]) && $glassesDb[$v['sku']]['family'] === $p['tryOn']['family'])), 'Colour variants are real frames of the same family');
$used = count(array_unique(array_map(static fn (array $p): string => $p['tryOn']['family'], $catalog->all())));
check($used >= 25, "Matches spread over $used frame families");
$match = Catalog::tryOnMatch(['shape' => 'aviator', 'material' => 'metal', 'finish' => 'gold', 'lens' => 'green'], 'Other', 'abc123', array_values($glassesDb), $families);
check(in_array('aviator', $families[$match['family']]['shapes'], true) && $glassesDb[$match['sku']]['frame'] === 'gold', 'Gold metal aviator matches a gold aviator');
$match = Catalog::tryOnMatch(['shape' => 'cat-eye', 'material' => 'acetate', 'finish' => 'black', 'lens' => 'smoke'], 'Dior', 'abc123', array_values($glassesDb), $families);
check($match['family'] === 'dior', "A Dior cat-eye shows the Dior frame (got {$match['family']})");
$prada = $catalog->filter(['Prada']);
check($prada && array_all($prada, static fn (array $p): bool => $p['brand'] === 'Prada'), 'Exact designer filtering');
$goldRimless = $catalog->filter(material: 'rimless', colour: 'gold');
check($goldRimless && array_all($goldRimless, static fn (array $p): bool => $p['material'] === 'rimless' && $p['colour'] === 'gold'), 'Material and colour filters combine');
check(array_all($catalog->filter(), static fn (array $p): bool => $p['official'] ?? false), 'Only official house references are for sale (3D references stay hidden)');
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
// Try-on profiles: explicit listing words win over the designer's house style; every product gets a renderable profile.
$fit = Catalog::fitProfile(...);
check($fit('金属飞行员 太阳镜', 'Gucci', null) === ['shape' => 'aviator', 'material' => 'metal', 'finish' => 'gold', 'lens' => 'smoke', 'mm' => ['lens' => 58, 'bridge' => 15, 'temple' => 140, 'measured' => false]], 'Metal aviator in house gold, standard aviator size');
check($fit('无框 渐变 茶色', 'Cartier', null)['material'] === 'rimless' && $fit('无框 渐变 茶色', 'Cartier', null)['lens'] === 'brown-gradient', 'Rimless with brown gradient');
check($fit('光学镜 近视', 'Chanel', 'Cat-eye')['lens'] === 'clear', 'Optical frames get clear lenses');
check($fit('连体 大框', 'Dior', null)['shape'] === 'shield' && $fit('连体 大框', 'Dior', null)['mm']['lens'] === 69, 'Oversized shield is wider');
$size = Catalog::frameSize(...);
check($size('MODEL：GG1550S SIZE：54口18-145', 'square') === ['lens' => 54, 'bridge' => 18, 'temple' => 145, 'measured' => true], 'Size 54口18-145');
check($size('SIZE: 59-18-135', 'square') === ['lens' => 59, 'bridge' => 18, 'temple' => 135, 'measured' => true], 'Size with hyphens');
check($size('Size：54口18 女士款', 'square') === ['lens' => 54, 'bridge' => 18, 'temple' => 145, 'measured' => true], 'Size without temple keeps standard temple');
check($size('2025新款 GG1032O', 'round')['measured'] === false, 'Years and model numbers are not sizes (control: same parser matched above)');
check($size('2025-12 新款', 'round')['measured'] === false, 'Date is not a size');
check(array_all($catalog->all(), static fn (array $p): bool => $p['fit']['mm']['lens'] >= 40 && $p['fit']['mm']['lens'] <= 72 && $p['fit']['mm']['temple'] >= 120), 'Every product has plausible millimetre dimensions');
check($fit('', 'Chanel', null)['shape'] === 'cat-eye', 'House style fallback');
$shapes = ['rectangle', 'square', 'round', 'oval', 'cat-eye', 'aviator', 'shield', 'geometric', 'butterfly'];
check(array_all($catalog->all(), static fn (array $p): bool => in_array($p['fit']['shape'], $shapes, true)), 'Every product has a renderable try-on shape');
[$kept, $ways] = Catalog::applyGallery([['large' => 'a'], ['large' => 'b'], ['large' => 'c'], ['large' => 'd']], ['hide' => [1], 'colourways' => [['frame' => 'gold', 'lens' => 'grey', 'images' => [0]], ['frame' => 'black', 'lens' => 'blue', 'gradient' => true, 'images' => [2]]]]);
check(array_column($kept, 'large') === ['a', 'c', 'd'] && array_column($kept, 'colourway') === [0, 1, null] && $ways[1]['gradient'] === true, 'Gallery review hides photos and tags colourways');
check(Catalog::applyGallery([['large' => 'a']], ['colourways' => [['frame' => 'gold', 'lens' => 'grey', 'images' => [0]]]])[1] === [], 'A single colourway shows no picker');
$database = tempnam($root.'/var', 'order-test-');
try {
    $store = new OrderStore($database);
    $order = $store->create('nl', ['name' => "O'Connor", 'email' => 'test@example.invalid', 'street' => "<b>'s-Gravenweg</b> 1", 'postcode' => '1234 AB', 'city' => 'Delft', 'country' => 'NL', 'phone' => ''], [['id' => 'test', 'price' => 1700]], 170000);
    $row = $store->byNumber($order['number']);
    check($row['customer']['name'] === "O'Connor" && $row['customer']['street'] === "<b>'s-Gravenweg</b> 1" && $row['lines'][0]['id'] === 'test' && $row['status'] === 'open', 'Order stored safely with prepared SQL');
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
$table = ['brands' => ['Gucci' => 395], 'other' => 320, 'material' => ['metal' => 50]];
check(App\Service\Catalog::listPrice($table, 'Gucci', 'metal') === 445 && App\Service\Catalog::listPrice($table, 'Unknown', null) === 320 && App\Service\Catalog::listPrice([], 'Gucci', null) === null, 'House list price fills frames without a price');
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
// Hidden frames (sold, or the 3D references) cannot be bought: the bag refuses them like unknown ones.
$hiddenFrames = array_filter($catalog->all(), static fn (array $p): bool => $p['hidden'] ?? false);
check($hiddenFrames && !array_filter($hiddenFrames, \App\Controller\CheckoutController::forSale(...)) && array_all($catalog->filter(), \App\Controller\CheckoutController::forSale(...)) && !\App\Controller\CheckoutController::forSale(null), 'Only frames for sale can go in the bag');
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
