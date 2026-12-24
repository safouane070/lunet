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
        $inputs = array_filter(array_map(static fn (string $f): string => $projectDir.'/'.$f, ['catalog.json', 'var/media.json', 'data/frame-looks.json',
            'data/packshots.json', 'data/packshot-rejects.json', 'data/gallery.json', 'data/cartier-official.json', 'data/houses-official.json', 'data/overrides.json', 'data/designer-frames.json', 'data/glassesdb.json', 'data/tryon-families.json', 'data/list-prices.json']), 'is_file');
        $cache = $projectDir.'/var/catalog/'.md5(implode('|', array_map(static fn (string $f): string => $f.filemtime($f), [...$inputs, __FILE__]))).'.php';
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
        // An imported listing (catalog.json) is optional: the shop runs on the official house references below.
        $source = is_file($projectDir.'/catalog.json') ? json_decode(file_get_contents($projectDir.'/catalog.json'), true, flags: JSON_THROW_ON_ERROR) : ['products' => []];
        $media = is_file($projectDir.'/var/media.json') ? json_decode(file_get_contents($projectDir.'/var/media.json'), true, flags: JSON_THROW_ON_ERROR) : [];
        // Frame looks recorded by reviewing each product's photos (colour, rim weight, lens, details). See data/frame-looks.json.
        $looks = is_file($projectDir.'/data/frame-looks.json') ? json_decode(file_get_contents($projectDir.'/data/frame-looks.json'), true, flags: JSON_THROW_ON_ERROR) : [];
        // Studio packshots cut from listing photos; the originals stay as extra photos.
        $packshots = is_file($projectDir.'/data/packshots.json') ? json_decode(file_get_contents($projectDir.'/data/packshots.json'), true, flags: JSON_THROW_ON_ERROR) : [];
        // Packshots rejected in the visual review (two pairs, props, folded frames, stickers), by the photo they were cut from;
        // a recut from another photo is used again.
        $rejects = is_file($projectDir.'/data/packshot-rejects.json') ? json_decode(file_get_contents($projectDir.'/data/packshot-rejects.json'), true, flags: JSON_THROW_ON_ERROR) : [];
        // Per-product photo review: junk photos to hide and which photos show which colourway (index = product page order).
        $listPrices = is_file($projectDir.'/data/list-prices.json') ? json_decode(file_get_contents($projectDir.'/data/list-prices.json'), true, flags: JSON_THROW_ON_ERROR) : [];
        $galleries = is_file($projectDir.'/data/gallery.json') ? json_decode(file_get_contents($projectDir.'/data/gallery.json'), true, flags: JSON_THROW_ON_ERROR) : [];
        $products = [];
        foreach ($source['products'] as $index => $item) {
            $id = substr(hash('sha256', $item['sourceId']), 0, 12);
            $title = $item['sourceTitle'];
            $audience = match (true) {
                (bool) preg_match('/unisex|男女|men\s*(?:and|&)\s*women/iu', $title) => 'unisex',
                (bool) preg_match('/\bwomen\b|\bfemale\b|女士|女款|女式/iu', $title) => 'women',
                (bool) preg_match('/\bmen\b|\bmale\b|男士|男款|男式/iu', $title) => 'men',
                default => null,
            };
            $brand = $item['brand'] ?? 'Other designers';
            $shape = match (true) {
                (bool) preg_match('/cat.?eye|猫眼/iu', $title) => 'Cat-eye',
                (bool) preg_match('/aviator|pilot|飞行员/iu', $title) => 'Aviator',
                (bool) preg_match('/oval|椭圆/iu', $title) => 'Oval',
                (bool) preg_match('/round|圆框|圆形/iu', $title) => 'Round',
                (bool) preg_match('/square|rectang|方框|方形/iu', $title) => 'Rectangle',
                default => null,
            };
            $look = $looks[$id] ?? null;
            if (isset($look['shape'])) { $shape = ucfirst($look['shape']); }  // reviewed photo beats listing words
            // Official house model codes (GG1550S, CH5468B …); stock numbers are not model names.
            $model = null;
            if (preg_match('/\b(GG\d{4}[A-Z]{0,2}|CT\d{4}[A-Z]?|CH\d{4}[A-Z]?|BV\d{4}[A-Z]?|FE\d{5}[A-Z]{0,2}|SMU\s?\d{2}[A-Z]{2}|MM\d{4}|TF\d{4}|VE\d{4})\b/i', $title, $m)) {
                $model = strtoupper(str_replace(' ', '', $m[1]));
                $house = self::MODEL_HOUSES[preg_replace('/\d.*/', '', $model)];
                if ($brand === 'Other designers') { $brand = $house; }
                if ($brand !== $house) { $model = null; }  // a code from another house in the listing text
            }
            $images = $media[$item['sourceId']] ?? [];
            // Editorial choices refer to inspected source photos, never generated variants.
            $coverIndex = $item['sourceId'] === '_dxUqfjkL7nrT_5vGGOvKJYNZn4U-ch1F0VfJFpg' ? 6 : 3;
            $assortment = $item['sourceId'] === '_dulqfebkmSxl2nbEAWe9FtskE5xhBvIPa34MghA';
            if (!$images) {
                $images = array_map(static fn (string $url): array => ['small' => $url.'?imageMogr2/auto-orient/thumbnail/640x640/quality/85/format/webp', 'large' => $url], array_slice($item['images'], 0, 8));
            }
            $coverIndex = isset($media[$item['sourceId']]) && count($images) > $coverIndex ? $coverIndex : 0;
            $rejected = array_key_exists($id, $rejects) && $rejects[$id] === ($packshots[$id]['source'] ?? null);
            if ($packshot = $rejected ? null : ($packshots[$id]['packshot'] ?? null)) {
                // Packshot leads; the editorial cover follows so the card hover shows it.
                $cover = array_splice($images, $coverIndex, 1);
                $images = [$packshot, ...$cover, ...$images];
                $coverIndex = 0;
            }
            [$images, $colourways] = self::applyGallery($images, $galleries[$id] ?? []);
            $coverIndex = min($coverIndex, max(count($images) - 1, 0));
            $products[$id] = [
                'id' => $id, 'sourceId' => $item['sourceId'], 'brand' => $brand, 'price' => is_numeric($item['price'] ?? null) ? (int) $item['price'] : self::listPrice($listPrices, $brand, $look['material'] ?? null),
                'name' => $assortment ? 'Frame assortment' : ($model ?? ($shape ? $shape.' frame' : 'Sunglasses')),
                'reference' => 'LN-'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT),
                'model' => $assortment ? null : $model, 'material' => $look['material'] ?? null, 'colour' => $look['frame'] ?? null,
                'shape' => $shape, 'images' => $images, 'colourways' => $colourways, 'local' => isset($media[$item['sourceId']]),
                'coverIndex' => $coverIndex, 'packshot' => $packshot !== null,
                'assortment' => $assortment,
                'sourceTitle' => $title, 'position' => $index,
                'audience' => $audience,
                'tryOnReady' => false,
                'fit' => self::withLook(self::fitProfile($title, $brand, $shape), $look, $title),
            ];
        }
        // Explicit additional designer references, each bound to its own licensed 3D asset.
        // They are never substituted for an imported product with no prepared model.
        if (is_file($projectDir.'/data/designer-frames.json')) {
            foreach (json_decode(file_get_contents($projectDir.'/data/designer-frames.json'), true, flags: JSON_THROW_ON_ERROR) as $reference) {
                $reference['price'] ??= self::listPrice($listPrices, $reference['brand'], $reference['material'] ?? null);
                $reference['colourways'] ??= [];  // the product page reads it for every frame
                $products[$reference['id']] = $reference;
            }
        }
        // Official references with each house's own photos: Cartier (scripts/cartier-official.py) and the other houses (scripts/houses-official.py).
        foreach (['data/cartier-official.json', 'data/houses-official.json'] as $file) {
            if (!is_file($projectDir.'/'.$file)) { continue; }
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
        // Once official references exist, only those are for sale; the 3D try-on references (no house's own frame) stay hidden.
        if (is_file($projectDir.'/data/houses-official.json')) {
            foreach ($products as $id => $product) {
                if (!($product['official'] ?? false)) { $products[$id]['hidden'] = true; }
            }
        }
        // Live try-on: every product is shown on its closest studio-digitised GlassesDB frame (Jeeliz GlassesDB).
        $frames = json_decode(file_get_contents($projectDir.'/data/glassesdb.json'), true, flags: JSON_THROW_ON_ERROR);
        $families = json_decode(file_get_contents($projectDir.'/data/tryon-families.json'), true, flags: JSON_THROW_ON_ERROR);
        foreach ($products as $id => $product) {
            $products[$id]['tryOn'] = self::tryOnMatch($product['fit'] ?? [], $product['brand'], (string) $id, $frames, $families);
            $products[$id]['tryOnReady'] = $products[$id]['tryOn'] !== null;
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

    private const MODEL_HOUSES = ['GG' => 'Gucci', 'CT' => 'Cartier', 'CH' => 'Chanel', 'BV' => 'Bottega Veneta', 'FE' => 'Fendi', 'SMU' => 'Miu Miu', 'MM' => 'Miu Miu', 'TF' => 'Tom Ford', 'VE' => 'Versace'];
    private const FINISH_COLOURS = ['black' => ['black'], 'tortoise' => ['tortoise'], 'havana' => ['tortoise', 'brown'], 'gold' => ['gold'], 'silver' => ['silver', 'gunmetal'],
        'gunmetal' => ['gunmetal', 'grey', 'black', 'silver'], 'crystal' => ['crystal', 'white'], 'ivory' => ['white', 'crystal']];
    private const LENS_COLOURS = ['smoke' => 'grey', 'grey-gradient' => 'grey', 'brown' => 'brown', 'brown-gradient' => 'brown', 'green' => 'green', 'rose' => 'pink', 'blue' => 'blue', 'clear' => 'clear'];
    private const HOUSE_BRANDS = ['Gucci' => 'gucci', 'Prada' => 'prada', 'Dior' => 'dior', 'Burberry' => 'burberry'];

    /**
     * Pick the GlassesDB frame that looks most like a product: shape first (the family must offer it), then material,
     * frame colour and lens; a product's own designer family wins when it has the shape. Ties spread over the best frames
     * by product id, so similar products do not all show the same pair. Returns the SKU, family name and colour variants.
     */
    public static function tryOnMatch(array $fit, string $brand, string $id, array $frames, array $families): ?array
    {
        $shape = $fit['shape'] ?? 'rectangle';
        $material = ($fit['material'] ?? 'acetate') === 'rimless' ? 'metal' : ($fit['material'] ?? 'acetate');
        $colours = self::FINISH_COLOURS[$fit['finish'] ?? 'black'] ?? ['black'];
        $lens = $fit['lens'] ?? 'smoke';
        $scored = []; $top = -INF;
        foreach ($frames as $frame) {
            $family = $families[$frame['family']] ?? null;
            if (!$family) { continue; }
            $rank = array_search($shape, $family['shapes'], true);
            $score = $rank === false ? -100 : 20 - 6 * $rank;
            $score += $family['material'] === $material ? 4 : 0;
            $colourRank = array_search($frame['frame'], $colours, true);
            $score += $colourRank === false ? 0 : 4 - $colourRank;
            $score += ($frame['lens'] ?? 'grey') === (self::LENS_COLOURS[$lens] ?? 'grey') ? 2 : 0;
            $score += str_ends_with($lens, 'gradient') === $frame['gradient'] ? 1 : 0;
            $score -= $frame['mirror'] && $lens !== 'blue' ? 1 : 0;
            $score += isset(self::HOUSE_BRANDS[$brand]) && $frame['family'] === self::HOUSE_BRANDS[$brand] && $rank !== false ? 8 : 0;
            $scored[] = [$score, $frame];
            $top = max($top, $score);
        }
        if ($top < 0) { return null; }
        // Near-equal frames (within 2 points) are all good matches; spreading over them keeps the shop from showing one pair everywhere.
        $best = array_column(array_filter($scored, static fn (array $s): bool => $s[0] >= $top - 2), 1);
        $chosen = $best[hexdec(substr($id, -6)) % count($best)];
        // One swatch per distinct colourway (frame, lens, gradient, mirror); the chosen frame always stays in the list.
        $variants = [];
        foreach ([$chosen, ...$frames] as $f) {
            if ($f['family'] !== $chosen['family'] || $f['frame'] === null) { continue; }
            $variants[$f['frame'].'|'.$f['lens'].'|'.(int) $f['gradient'].'|'.(int) $f['mirror']] ??= ['sku' => $f['sku'], 'frame' => $f['frame'], 'lens' => $f['lens'], 'gradient' => $f['gradient'], 'mirror' => $f['mirror']];
        }
        $variants = array_values($variants);
        return ['sku' => $chosen['sku'], 'family' => $chosen['family'], 'name' => $families[$chosen['family']]['name'], 'variants' => array_slice($variants, 0, 12)];
    }

    /** Try-on profile from explicit listing words, with a house style per designer as fallback. Never shown as a product claim. */
    public static function fitProfile(string $title, string $brand, ?string $shape): array
    {
        $has = static fn (string $pattern): bool => (bool) preg_match('/'.$pattern.'/iu', $title);
        $houseShape = ['Balenciaga' => 'cat-eye', 'Chanel' => 'cat-eye', 'Celine' => 'cat-eye', 'Bottega Veneta' => 'cat-eye', 'Miu Miu' => 'oval', 'Cartier' => 'aviator', 'Gentle Monster' => 'rectangle', 'Chrome Hearts' => 'rectangle', 'Prada' => 'rectangle', 'Saint Laurent' => 'rectangle'];
        $fitShape = match (true) {
            $has('连体|shield|mask') => 'shield',
            $has('飞行|蛤蟆|aviator|pilot') => 'aviator',
            $shape === 'Cat-eye' || $has('猫眼|cat.?eye') => 'cat-eye',
            $shape === 'Oval' || $has('椭圆|oval') => 'oval',
            $shape === 'Round' || $has('圆框|圆形|round') => 'round',
            $has('大框|方框|方形|square') => 'square',
            $shape === 'Rectangle' || $has('矩形|rectang') => 'rectangle',
            default => $houseShape[$brand] ?? 'square',
        };
        $material = match (true) {
            $has('无框|rimless') => 'rimless',
            $has('板材|acetate') => 'acetate',
            $has('金属|钛|metal|titan') || $fitShape === 'aviator' || $brand === 'Cartier' => 'metal',
            default => 'acetate',
        };
        $finish = match (true) {
            $has('玳瑁|琥珀|tortoise|havana') => 'tortoise',
            $has('透明|crystal|clear') => 'crystal',
            $has('银色|银框|silver') => 'silver',
            $has('金色|金框|金边|鎏金|gold') || ($material !== 'acetate' && in_array($brand, ['Cartier', 'Gucci', 'Dior', 'Louis Vuitton', 'Chanel'], true)) => 'gold',
            $material !== 'acetate' => 'gunmetal',
            default => 'black',
        };
        $optical = $has('光学|平光|近视|optical|镜架|镜框');
        $lens = match (true) {
            $has('渐变|gradient') => $has('茶|棕|褐|brown') ? 'brown-gradient' : 'grey-gradient',
            $has('茶色|棕|褐|brown') => 'brown',
            $has('绿|green') => 'green',
            $has('粉|pink|rose') => 'rose',
            $has('蓝膜|蓝色|blue') => 'blue',
            $optical && !$has('太阳|墨镜|sunglass') => 'clear',
            $brand === 'Cartier' => 'brown-gradient',
            default => 'smoke',
        };
        return ['shape' => $fitShape, 'material' => $material, 'finish' => $finish, 'lens' => $lens, 'mm' => self::frameSize($title, $fitShape)];
    }

    /** Apply a reviewed look: shape and material from the photos win over listing words; listing sizes are kept. */
    public static function withLook(array $fit, ?array $look, string $title): array
    {
        if (!$look) { return $fit; }
        if (isset($look['shape']) && $look['shape'] !== $fit['shape']) {
            $fit['shape'] = $look['shape'];
            if (!$fit['mm']['measured']) { $fit['mm'] = self::frameSize($title, $look['shape']); }
        }
        if (isset($look['material'])) { $fit['material'] = $look['material']; }
        $fit['look'] = array_intersect_key($look, array_flip(['frame', 'lens', 'rim', 'bridge', 'accent']));
        return $fit;
    }

    /**
     * Frame size in millimetres (lens width, bridge, temple) as printed on frames: "54口18-145", "SIZE: 56-17-135".
     * Listings without a plausible size get the common size for the shape, marked as not measured.
     */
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

    /** House list price for a frame without its own price; null when there is no price table. */
    public static function listPrice(array $table, string $brand, ?string $material): ?int
    {
        if (!isset($table['brands'])) { return null; }
        return (int) (($table['brands'][$brand] ?? $table['other']) + ($table['material'][$material] ?? 0));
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

    /** Drops hidden photos and tags each kept photo with its colourway index (null = shows every colourway). */
    public static function applyGallery(array $images, array $review): array
    {
        if (!$review) { return [$images, []]; }
        $hide = array_flip($review['hide'] ?? []);
        $wayOf = [];
        foreach ($review['colourways'] ?? [] as $way => $colourway) { foreach ($colourway['images'] as $i) { $wayOf[$i] = $way; } }
        $kept = [];
        foreach ($images as $i => $image) {
            if (!isset($hide[$i])) { $kept[] = $image + ['colourway' => $wayOf[$i] ?? null]; }
        }
        $colourways = array_map(static fn (array $c): array => ['frame' => $c['frame'], 'lens' => $c['lens'], 'gradient' => (bool) ($c['gradient'] ?? false)], $review['colourways'] ?? []);
        return [$kept, count($colourways) > 1 ? $colourways : []];
    }

    public static function frameSize(string $title, string $shape): array
    {
        $standard = ['rectangle' => [55, 18, 145], 'square' => [54, 19, 145], 'round' => [49, 21, 145], 'oval' => [53, 19, 145], 'cat-eye' => [55, 17, 145], 'aviator' => [58, 15, 140], 'shield' => [66, 0, 140], 'geometric' => [52, 19, 145], 'butterfly' => [57, 16, 145]];
        [$lens, $bridge, $temple] = $standard[$shape] ?? $standard['square'];
        if (preg_match('/(?<!\d)([4-6]\d)\s*(?:口|□|\[\]|-|–|\/)\s*([1-2]\d)(?:\s*[-–\/]\s*(1[2-5]\d))?(?!\d)/u', $title, $m)) {
            return ['lens' => (int) $m[1], 'bridge' => (int) $m[2], 'temple' => isset($m[3]) && $m[3] !== '' ? (int) $m[3] : $temple, 'measured' => true];
        }
        if (preg_match('/大框|oversize|\bXL\b/iu', $title)) { $lens += 3; }
        if (preg_match('/小框|\bsmall\b/iu', $title)) { $lens -= 3; }
        return ['lens' => $lens, 'bridge' => $bridge, 'temple' => $temple, 'measured' => false];
    }

    public function all(): array { return array_values($this->products); }
    public function studioFrame(): ?array { return current(array_filter($this->products, static fn(array $p): bool => $p['tryOnReady'])) ?: null; }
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
            default => ($b['packshot'] ?? false) <=> ($a['packshot'] ?? false) ?: ($a['brand'] === 'Other designers') <=> ($b['brand'] === 'Other designers') ?: $turn[$a['id']] <=> $turn[$b['id']] ?: ($a['position'] ?? 0) <=> ($b['position'] ?? 0),
        });
        return $products;
    }
}
