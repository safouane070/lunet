<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class Catalog
{
    private array $products;

    public function __construct(#[Autowire('%kernel.project_dir%')] string $projectDir)
    {
        // Building the catalogue takes ~250 ms; keep the result as a PHP file until any input changes. OPcache holds that array
        // in shared memory, so loading it costs next to nothing (unserializing it took ~3 ms on every page).
        $inputs = array_filter(array_map(static fn (string $f): string => $projectDir.'/'.$f, ['data/cartier-official.json', 'data/houses-official.json', 'data/overrides.json']), 'is_file');
        $cache = $projectDir.'/var/catalog/'.md5(implode('|', array_map(static fn (string $f): string => $f.filemtime($f).filesize($f), [...$inputs, __FILE__]))).'.php';
        // Another request may drop this file between the check and the include: then simply build again.
        $cached = is_file($cache) ? @include $cache : null;
        if (is_array($cached)) {
            $this->products = $cached;
            return;
        }
        $this->products = self::build($projectDir);
        @mkdir(dirname($cache), 0775, true);
        array_map('unlink', glob(dirname($cache).'/*.{ser,php}', GLOB_BRACE) ?: []);  // drop caches of older data
        $temp = $cache.'.'.bin2hex(random_bytes(4));
        file_put_contents($temp, '<?php return '.var_export($this->products, true).";\n");
        rename($temp, $cache);
    }

    private static function build(string $projectDir): array
    {
        $products = [];
        // Official references with each house's own photos: Cartier (scripts/cartier-official.py) and the other houses (scripts/houses-official.py).
        foreach (['data/cartier-official.json', 'data/houses-official.json'] as $file) {
            foreach (json_decode(file_get_contents($projectDir.'/'.$file), true, flags: JSON_THROW_ON_ERROR) as $official) {
                // A bare house code (Gucci A00EQF, Chanel A71833, Prada SPRD20) reads as a stock number: show the house's own words instead; the code stays the model.
                if (preg_match('/^(?=.*\d)[A-Z0-9]{5,8}$/', $official['name']) && in_array($official['shape'] ?? null, self::SHAPES, true)) {
                    $official['model'] ??= $official['name'];
                    $official['name'] = self::houseName($official);
                }
                // "Screen FOL175", "Shadowplay SPRE01": the trailing model code goes, the house's own line name stays (it is still the model).
                if (preg_match('/^(.+) ((?=\S*\d)[A-Z0-9]{5,8})$/', $official['name'], $m) && str_contains((string) ($official['model'] ?? ''), $m[2])) {
                    $official['name'] = $m[1];
                }
                $products[$official['id']] = $official;
            }
        }
        // Edits made in /admin (data/overrides.json, validated by AdminStore) win over every source.
        $overrides = is_file($projectDir.'/data/overrides.json') ? json_decode(file_get_contents($projectDir.'/data/overrides.json'), true, flags: JSON_THROW_ON_ERROR) : [];
        foreach ($overrides as $id => $override) {
            if (isset($products[$id])) { $products[$id] = self::applyOverride($products[$id], $override); }
        }
        foreach ($products as $id => $product) {
            $products[$id]['images'] = array_map(static fn (array $image): array => self::withMedium($image, $projectDir), $product['images']);
            // Folding accents is the slow part of searching: do it once here, not per product per search.
            $products[$id]['haystack'] = self::fold($product['brand'].' '.(self::BRAND_ALIASES[$product['brand']] ?? '').' '.$product['name'].' '.($product['model'] ?? '').' '.($product['material'] ?? '').' '.($product['colour'] ?? '').' '.$product['reference'].' '.$product['sourceTitle']);
        }
        return $products;
    }

    /** Heavy photos also have a 1080 px version for phones (scripts/medium-photos.py); light ones do not need it. */
    private static function withMedium(array $image, string $projectDir): array
    {
        $medium = str_replace('-1600.webp', '-1080.webp', $image['large']);
        return $medium !== $image['large'] && is_file($projectDir.'/public'.$medium) ? $image + ['medium' => $medium] : $image;
    }

    public const SHAPES = ['Rectangle', 'Round', 'Oval', 'Cat-eye', 'Aviator', 'Geometric'];
    /**
     * The house's own wording for a frame it lists by shape (sourceTitle = "<brand> <house name> <code> …"):
     * "Pantos Sunglasses" -> "Pantos frame", "Prada sunglasses with the iconic metal plaque" -> "Iconic metal plaque",
     * "Frameless mask sunglasses with crystals" -> "Frameless mask with crystals"; a bare shape ("Oval Sunglasses") -> "Oval frame".
     */
    public static function houseName(array $product): string
    {
        $shapeName = $product['shape'].' frame';
        $title = substr((string) ($product['sourceTitle'] ?? ''), strlen($product['brand']) + 1);
        $code = preg_quote((string) $product['name'], '/');
        if (!preg_match('/^(.*?)\s+'.$code.'/u', $title, $m)) { return $shapeName; }
        $words = trim(preg_replace(['/\b'.preg_quote($product['brand'], '/').'\b/iu', '/\bsun ?glasses\b/iu', '/\beyewear collection\b/iu', '/^\s*with the\b/iu', '/\s+/'], ['', '', '', '', ' '], $m[1]));
        $bare = trim(preg_replace('/\b(frame|shape)\b/iu', '', $words));
        if ($bare === '' || preg_match('/^(oval|round|square|rectangular|rectangle|cat-eye|cat eye)$/iu', $bare)) { return $shapeName; }
        $words = str_contains($bare, ' ') ? $words : $bare.' frame';
        return mb_strtoupper(mb_substr($words, 0, 1)).mb_substr($words, 1);
    }

    public const MATERIALS = ['acetate', 'metal', 'rimless'];
    public const COLOURS = ['black', 'tortoise', 'gold', 'silver', 'clear', 'colour'];
    public const FRAMES = ['black', 'tortoise', 'gold', 'silver', 'gunmetal', 'navy', 'brown', 'clear', 'colour'];
    public const LENSES = ['grey', 'blue', 'brown', 'green', 'olive', 'pink', 'yellow', 'violet', 'burgundy'];
    public const AUDIENCES = ['men', 'women', 'unisex'];

    /** An admin edit on top of the built product; 'photos' is the full ordered list including hidden ones. */
    public static function applyOverride(array $product, array $override): array
    {
        foreach (['brand', 'name', 'model', 'price', 'shape', 'material', 'colour', 'audience', 'hidden'] as $field) {
            if (array_key_exists($field, $override)) { $product[$field] = $override[$field]; }
        }
        if (isset($override['colourways'])) { $product['colourways'] = count($override['colourways']) > 1 ? $override['colourways'] : []; }
        if (isset($override['photos'])) {
            $product['photos'] = $override['photos'];
            $product['images'] = array_values(array_map(static fn (array $p): array => ['small' => $p['small'], 'large' => $p['large'], 'colourway' => $p['colourway']],
                array_filter($override['photos'], static fn (array $p): bool => !$p['hidden'])));
            $product['coverIndex'] = 0;
            $product['worn'] = null;
            $product['detail'] = null;
        }
        $product['edited'] = true;
        return $product;
    }

    /** Only what the shop shows can be bought: a hidden frame (sold, or never for sale) is refused like an unknown one. */
    public static function forSale(?array $product): bool
    {
        return $product !== null && !($product['hidden'] ?? false) && ($product['price'] ?? null) !== null;
    }

    public function all(): array { return array_values($this->products); }
    public function find(string $id): ?array { return $this->products[$id] ?? null; }

    public function brands(): array
    {
        $counts = array_count_values(array_column(array_filter($this->products, static fn (array $p): bool => !($p['hidden'] ?? false)), 'brand'));
        ksort($counts, SORT_NATURAL | SORT_FLAG_CASE);
        return $counts;
    }

    /** What shoppers type for a house that its name does not contain. */
    private const BRAND_ALIASES = ['Saint Laurent' => 'YSL Yves', 'Louis Vuitton' => 'LV', 'Bottega Veneta' => 'BV', 'Dolce & Gabbana' => 'D&G'];

    /** Lowercase without accents, so "panthere" finds "Panthère". */
    public static function fold(string $text): string
    {
        return mb_strtolower(preg_replace('/\p{Mn}+/u', '', \Normalizer::normalize($text, \Normalizer::FORM_D)) ?? $text);
    }

    /** Price filter on /collection (?prijs=…): EUR bounds, both inclusive. */
    public const PRICE_RANGES = ['under-500' => [0, 499], '500-1000' => [500, 1000], '1000-2000' => [1001, 2000], 'over-2000' => [2001, PHP_INT_MAX]];

    /** Products that match, in source order. Use this for counts; filter() also sorts. */
    public function matching(array $brands = [], string $shape = '', string $search = '', array $audiences = [], string $material = '', string $colour = '', string $price = ''): array
    {
        $search = self::fold($search);
        [$min, $max] = self::PRICE_RANGES[$price] ?? [null, null];
        return array_values(array_filter($this->products, static function (array $p) use ($brands, $shape, $search, $audiences, $material, $colour, $min, $max): bool {
            return !($p['hidden'] ?? false) && (!$brands || in_array($p['brand'], $brands, true))
                && ($min === null || (is_int($p['price'] ?? null) && $p['price'] >= $min && $p['price'] <= $max))
                && (!$shape || $p['shape'] === $shape)
                && (!$material || ($p['material'] ?? null) === $material)
                && (!$colour || ($p['colour'] ?? null) === $colour)
                && (!$audiences || in_array($p['audience'], $audiences, true) || ($p['audience'] === 'unisex' && (in_array('men', $audiences, true) || in_array('women', $audiences, true))))
                && (!$search || str_contains($p['haystack'], $search));
        }));
    }

    public function filter(array $brands = [], string $shape = '', string $search = '', string $sort = 'selection', array $audiences = [], string $material = '', string $colour = '', string $price = ''): array
    {
        $products = $this->matching($brands, $shape, $search, $audiences, $material, $colour, $price);
        // Our edit: studio packshots first, designers in turn (Gucci is half the catalogue), then the rest in source order.
        $turn = [];
        foreach ($products as $p) {
            $turn[$p['id']] = $turn[$p['brand']] = ($turn[$p['brand']] ?? 0) + 1;
        }
        usort($products, static fn (array $a, array $b): int => match ($sort) {
            'brand' => strnatcasecmp($a['brand'], $b['brand']) ?: ($a['position'] ?? 0) <=> ($b['position'] ?? 0),
            'newest' => ($a['position'] ?? 0) <=> ($b['position'] ?? 0),
            'price-asc' => ($a['price'] ?? PHP_INT_MAX) <=> ($b['price'] ?? PHP_INT_MAX) ?: ($a['position'] ?? 0) <=> ($b['position'] ?? 0),
            'price-desc' => ($b['price'] ?? 0) <=> ($a['price'] ?? 0) ?: ($a['position'] ?? 0) <=> ($b['position'] ?? 0),
            default => ($b['packshot'] ?? false) <=> ($a['packshot'] ?? false) ?: $turn[$a['id']] <=> $turn[$b['id']] ?: ($a['position'] ?? 0) <=> ($b['position'] ?? 0),
        });
        return $products;
    }
}
