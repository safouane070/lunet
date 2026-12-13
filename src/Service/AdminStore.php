<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Writes /admin edits: product overrides (data/overrides.json) and the homepage picks (data/home.json).
 * Everything is validated here, the trust boundary; Catalog applies the stored overrides as they are.
 */
final class AdminStore
{
    public function __construct(#[Autowire('%kernel.project_dir%')] private string $projectDir) {}

    public function overrides(): array { return $this->read('data/overrides.json'); }

    /** Cleans the posted product form against the product it edits; throws on anything that is not a known value. */
    public static function cleanProduct(array $form, array $product): array
    {
        $text = static function (mixed $value, int $max, bool $required): ?string {
            $value = trim((string) $value);
            if ($value === '') { if ($required) { throw new \InvalidArgumentException('A required field is empty.'); } return null; }
            if (mb_strlen($value) > $max || preg_match('/[\x00-\x1F\x7F<>]/u', $value)) { throw new \InvalidArgumentException('A text field is too long or has characters that are not allowed.'); }
            return $value;
        };
        $pick = static function (mixed $value, array $allowed): ?string {
            if ($value === null || $value === '') { return null; }
            if (!in_array($value, $allowed, true)) { throw new \InvalidArgumentException('Unknown choice: '.$value); }
            return $value;
        };
        $clean = [
            'brand' => $text($form['brand'] ?? '', 60, true),
            'name' => $text($form['name'] ?? '', 80, true),
            'model' => $text($form['model'] ?? '', 30, false),
            'price' => self::price($form['price'] ?? ''),
            'shape' => $pick($form['shape'] ?? '', Catalog::SHAPES),
            'material' => $pick($form['material'] ?? '', Catalog::MATERIALS),
            'colour' => $pick($form['colour'] ?? '', Catalog::COLOURS),
            'audience' => $pick($form['audience'] ?? '', Catalog::AUDIENCES),
            'hidden' => ($form['visible'] ?? '') !== '1',
        ];
        $colourways = [];
        foreach (array_values($form['colourways'] ?? []) as $way) {
            if (!is_array($way)) { continue; }
            $colourways[] = array_filter([
                'ref' => $text($way['ref'] ?? '', 30, false),
                'frame' => $pick($way['frame'] ?? '', Catalog::FRAMES) ?? throw new \InvalidArgumentException('Each colourway needs a frame colour.'),
                'lens' => $pick($way['lens'] ?? '', Catalog::LENSES) ?? throw new \InvalidArgumentException('Each colourway needs a lens colour.'),
                'gradient' => ($way['gradient'] ?? '') === '1',
            ], static fn (mixed $v): bool => $v !== null);
        }
        if (count($colourways) > 12) { throw new \InvalidArgumentException('At most 12 colourways.'); }
        $clean['colourways'] = $colourways;
        // Photos: only this product's own photos, in the posted order; each may be hidden or tied to a colourway.
        $known = [];
        foreach ($product['photos'] ?? $product['images'] as $photo) { $known[$photo['small']] = $photo; }
        $photos = [];
        foreach (array_values($form['photos'] ?? []) as $photo) {
            $small = is_array($photo) ? (string) ($photo['small'] ?? '') : '';
            if (!isset($known[$small])) { throw new \InvalidArgumentException('Unknown photo.'); }
            $way = ($photo['colourway'] ?? '') === '' ? null : (int) $photo['colourway'];
            if ($way !== null && ($way < 0 || $way >= count($colourways))) { $way = null; }
            $photos[$small] = ['small' => $small, 'large' => $known[$small]['large'], 'colourway' => $way, 'hidden' => ($photo['hidden'] ?? '') === '1'];
        }
        if ($photos && count($photos) !== count($known)) { throw new \InvalidArgumentException('Every photo must be listed once.'); }
        if ($photos && !array_filter($photos, static fn (array $p): bool => !$p['hidden'])) { throw new \InvalidArgumentException('Keep at least one photo visible.'); }
        if ($photos) { $clean['photos'] = array_values($photos); }
        return $clean;
    }

    /** "1.400", "1400", "1 400,00", "€ 1,400" → 1400; empty → null (price on request). */
    public static function price(mixed $value): ?int
    {
        $value = preg_replace('/[\s€]/u', '', (string) $value);
        if (preg_match('/[.,](\d{1,2})$/', $value, $cents)) {
            if ((int) $cents[1] !== 0) { throw new \InvalidArgumentException('Prices are whole euros (no cents).'); }
            $value = substr($value, 0, -strlen($cents[0]));
        }
        $value = str_replace(['.', ','], '', $value);
        if ($value === '') { return null; }
        if (!ctype_digit($value) || (int) $value > 1_000_000) { throw new \InvalidArgumentException('The price must be a whole number of euros.'); }
        return (int) $value;
    }

    public function saveProduct(string $id, array $clean): void
    {
        $this->update('data/overrides.json', static function (array $all) use ($id, $clean): array { $all[$id] = $clean; return $all; });
    }

    public function resetProduct(string $id): void
    {
        $this->update('data/overrides.json', static function (array $all) use ($id): array { unset($all[$id]); return $all; });
    }

    /** Bulk edit: price (null = on request) or visibility for many products at once. */
    public function bulk(array $products, string $action, ?int $price): int
    {
        if (!in_array($action, ['price', 'show', 'hide'], true)) { throw new \InvalidArgumentException('Unknown bulk action.'); }
        $this->update('data/overrides.json', static function (array $all) use ($products, $action, $price): array {
            foreach ($products as $p) {
                $current = $all[$p['id']] ?? [];  // only the bulk field is stored; untouched fields keep following the source
                match ($action) { 'price' => $current['price'] = $price, 'show' => $current['hidden'] = false, 'hide' => $current['hidden'] = true };
                $all[$p['id']] = $current;
            }
            return $all;
        });
        return count($products);
    }

    public function home(): array { return $this->read('data/home.json'); }

    /** Homepage picks: ordered product ids per block, and one product per shape tile. */
    public function saveHome(array $form, callable $exists): void
    {
        $ids = static function (mixed $list, int $max) use ($exists): array {
            $list = array_values(array_unique(array_filter((array) $list, static fn (mixed $id): bool => is_string($id) && preg_match('/^[a-f0-9]{12}$/', $id) && $exists($id))));
            return array_slice($list, 0, $max);
        };
        $shapes = [];
        foreach (Catalog::SHAPES as $shape) {
            $id = $form['shapes'][$shape] ?? '';
            if (is_string($id) && preg_match('/^[a-f0-9]{12}$/', $id) && $exists($id)) { $shapes[$shape] = $id; }
        }
        $this->update('data/home.json', static fn (array $home): array => ['cartier' => $ids($form['cartier'] ?? [], 8), 'edit' => $ids($form['edit'] ?? [], 16), 'shapes' => $shapes] + $home);
    }

    private function read(string $file): array
    {
        $path = $this->projectDir.'/'.$file;
        return is_file($path) ? json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR) : [];
    }

    /** Read-modify-write under a lock, then an atomic rename, so two tabs saving at once never corrupt the file. */
    private function update(string $file, callable $change): void
    {
        $path = $this->projectDir.'/'.$file;
        $lock = fopen($this->projectDir.'/var/admin.lock', 'c');  // one lock for all admin files, outside data/
        flock($lock, LOCK_EX);
        try {
            $data = $change($this->read($file));
            $temp = $path.'.'.bin2hex(random_bytes(4));
            file_put_contents($temp, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n");
            rename($temp, $path);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
