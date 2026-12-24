<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\Catalog;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class ShopController extends AbstractController
{
    public function __construct(private Catalog $catalog) {}

    #[Route('/', name: 'home', methods: ['GET'])]
    public function home(): Response
    {
        // Cartier block (official references), shape tiles and the edit are picked by hand from reviewed packshots (data/home.json); missing ids are skipped.
        $home = json_decode(file_get_contents($this->getParameter('kernel.project_dir').'/data/home.json'), true, flags: JSON_THROW_ON_ERROR);
        $visible = fn (string $id): ?array => ($p = $this->catalog->find($id)) && !($p['hidden'] ?? false) ? $p : null;
        $cartier = array_values(array_filter(array_map($visible, $home['cartier'] ?? [])));
        $shapes = [];
        foreach ($home['shapes'] as $shape => $id) {
            if (($p = $visible($id)) && ($p['packshot'] ?? false)) { $shapes[$shape] = ['product' => $p, 'count' => count($this->catalog->matching(shape: $shape))]; }
        }
        // The edit: hand-picked in data/home.json; otherwise one studio frame per house, luxury first, none repeated from the Cartier block or shapes.
        $edit = array_values(array_filter(array_map($visible, $home['edit'] ?? []), static fn (?array $p): bool => $p !== null && ($p['packshot'] ?? false)));
        $used = array_flip([...($home['cartier'] ?? []), ...array_values($home['shapes'])]);
        foreach ($edit ? [] : self::EDIT_HOUSES as $house) {
            foreach ($this->catalog->filter([$house]) as $p) {
                if (($p['packshot'] ?? false) && !isset($used[$p['id']])) { $edit[] = $p; break; }
            }
            if (count($edit) === 8) { break; }
        }
        return $this->render('home.html.twig', ['hero' => array_values(array_filter(array_map($visible, (array) ($home['hero'] ?? [])))), 'cartier' => $cartier, 'edit' => $edit, 'shapes' => $shapes, 'studioFrame' => $this->catalog->studioFrame()]);
    }

    private const EDIT_HOUSES = ['Cartier', 'Chanel', 'Dior', 'Louis Vuitton', 'Saint Laurent', 'Prada', 'Bottega Veneta', 'Fendi', 'Gucci', 'Celine', 'Miu Miu', 'Gentle Monster', 'Balenciaga'];

    #[Route('/collection', name: 'collection', methods: ['GET'])]
    public function collection(Request $request): Response
    {
        // ?merk=Cartier and ?merk[]=Cartier both work; a hand-typed single value must not give a 400.
        $list = static fn (string $key): array => array_values(array_filter((array) ($request->query->all()[$key] ?? []), 'is_string'));
        $brand = $list('merk');
        $audiences = array_values(array_unique(array_intersect($list('gender'), ['men', 'women', 'unisex'])));
        // A garbled or hand-edited value (?pagina=abc, ?vorm[]=Round) is ignored instead of answered with a 400 page.
        $one = static fn (string $key, string $default = ''): string => is_string($v = $request->query->all()[$key] ?? $default) ? $v : $default;
        $shape = mb_substr($one('vorm'), 0, 30);
        $search = mb_substr(trim($one('q')), 0, 100);
        $sort = $one('sort', 'selection');
        $previewOnly = filter_var($one('preview'), FILTER_VALIDATE_BOOL);
        $material = in_array($m = $one('materiaal'), Catalog::MATERIALS, true) ? $m : '';
        $colour = in_array($c = $one('kleur'), Catalog::COLOURS, true) ? $c : '';
        $price = array_key_exists($pr = $one('prijs'), Catalog::PRICE_RANGES) ? $pr : '';
        $products = $this->catalog->filter($brand, $shape, $search, $sort, $audiences, $material, $colour, $price);
        $facetProducts = $this->catalog->matching(shape: $shape, search: $search, audiences: $audiences, material: $material, colour: $colour, price: $price);
        // Each facet counts what its options would show with every other active filter applied.
        $count = fn (string $key, array $values, array $products): array => array_replace(array_fill_keys($values, 0), array_intersect_key(array_count_values(array_filter(array_column($products, $key), 'is_string')), array_flip($values)));
        $shapeCounts = $count('shape', Catalog::SHAPES, $this->catalog->matching($brand, '', $search, audiences: $audiences, material: $material, colour: $colour, price: $price));
        $materialCounts = $count('material', Catalog::MATERIALS, $this->catalog->matching($brand, $shape, $search, audiences: $audiences, colour: $colour, price: $price));
        $colourCounts = $count('colour', Catalog::COLOURS, $this->catalog->matching($brand, $shape, $search, audiences: $audiences, material: $material, price: $price));
        $priced = $this->catalog->matching($brand, $shape, $search, audiences: $audiences, material: $material, colour: $colour);
        $priceCounts = array_map(static fn (array $r): int => count(array_filter($priced, static fn (array $p): bool => is_int($p['price'] ?? null) && $p['price'] >= $r[0] && $p['price'] <= $r[1])), Catalog::PRICE_RANGES);
        if ($previewOnly) {
            $products = array_values(array_filter($products, static fn(array $p): bool => $p['tryOnReady']));
            $facetProducts = array_values(array_filter($facetProducts, static fn(array $p): bool => $p['tryOnReady']));
        }
        $brandCounts = array_count_values(array_column($facetProducts, 'brand'));
        $pages = max(1, (int) ceil(count($products) / 24));
        $page = min($pages, max(1, (int) filter_var($one('pagina', '1'), FILTER_VALIDATE_INT, ['options' => ['default' => 1]])));
        return $this->render('collection.html.twig', [
            'products' => array_slice($products, ($page - 1) * 24, 24),
            'total' => count($products), 'brands' => array_replace(array_fill_keys(array_keys($this->catalog->brands()), 0), $brandCounts),
            'selectedBrands' => $brand, 'shape' => $shape, 'search' => $search,
            'material' => $material, 'colour' => $colour, 'price' => $price, 'priceCounts' => $priceCounts,
            'shapeCounts' => $shapeCounts, 'materialCounts' => $materialCounts, 'colourCounts' => $colourCounts,
            'sort' => $sort, 'page' => $page, 'pages' => $pages,
            'selectedAudiences' => $audiences,
            'previewOnly' => $previewOnly,
        ]);
    }

    #[Route('/frames/{id}', name: 'product', requirements: ['id' => '[a-f0-9]{12}'], methods: ['GET'])]
    public function product(string $id): Response
    {
        $product = $this->catalog->find($id);
        if (!$product || ($product['hidden'] ?? false)) { throw $this->createNotFoundException('This frame could not be found.'); }
        return $this->render('product.html.twig', ['product' => $product, 'related' => array_slice(array_filter($this->catalog->filter([$product['brand']]), static fn (array $p): bool => $p['id'] !== $id), 0, 4)]);
    }

    #[Route('/selection/toggle', name: 'selection_toggle', methods: ['POST'])]
    public function toggle(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('selection', $request->request->getString('_token'))) { throw $this->createAccessDeniedException('Refresh the page and try again.'); }
        $id = $request->request->getString('id');
        if (!$this->catalog->find($id)) { throw $this->createNotFoundException(); }
        $ids = $request->getSession()->get('selection', []);
        if (in_array($id, $ids, true)) { $ids = array_values(array_diff($ids, [$id])); }
        elseif (count($ids) < 12) { $ids[] = $id; }
        else { $this->addFlash('notice', 'You can save up to 12 frames. Remove one from your selection first.'); }
        $request->getSession()->set('selection', $ids);
        if ($request->headers->get('X-Requested-With') === 'XMLHttpRequest') {
            return $this->json(['count' => count($ids), 'selected' => in_array($id, $ids, true), 'ids' => $ids]);
        }
        $return = $request->request->getString('return', '/selection');
        if (!preg_match('#^/(?:collection(?:\?|$)|frames/[a-f0-9]{12}$|selection$|$)#', $return) || str_contains($return, "\r") || str_contains($return, "\n")) { $return = '/selection'; }
        return $this->redirect($return, 303);
    }

    #[Route('/selection', name: 'selection', methods: ['GET'])]
    public function selection(Request $request): Response
    {
        $products = array_values(array_filter(array_map($this->catalog->find(...), $request->getSession()->get('selection', []))));
        return $this->render('selection.html.twig', compact('products'));
    }


    #[Route('/about', name: 'about', methods: ['GET'])]
    public function about(): Response { return $this->render('about.html.twig'); }

    /** Terms, withdrawal and shipping: written in Dutch and English; other languages read the English text. */
    #[Route('/legal/{page}', name: 'legal', requirements: ['page' => 'terms|withdrawal|shipping|care'], methods: ['GET'])]
    public function legal(string $page, Request $request, \Twig\Environment $twig): Response
    {
        $template = sprintf('legal/%s.%s.html.twig', $page, $request->getLocale());
        return $this->render($twig->getLoader()->exists($template) ? $template : sprintf('legal/%s.en.html.twig', $page));
    }

    #[Route('/privacy', name: 'privacy', methods: ['GET'])]
    public function privacy(): Response { return $this->render('privacy.html.twig'); }


    /** The fitting room data: the chosen frame plus frames to swap to without leaving the camera. */
    #[Route('/try-on/products/{id}', name: 'tryon_product', requirements: ['id' => '[a-f0-9]{12}'], methods: ['GET'])]
    public function tryOnProduct(string $id, TranslatorInterface $translator): Response
    {
        $product = $this->catalog->find($id) ?? throw $this->createNotFoundException();
        $card = fn (array $p): array => [
            'id' => $p['id'], 'brand' => $p['brand'], 'name' => $translator->trans($p['name']), 'reference' => $p['reference'],
            'image' => $p['images'][$p['coverIndex']]['small'] ?? null, 'url' => $this->generateUrl('product', ['id' => $p['id']]), 'fit' => $p['fit'] + ['available' => $p['tryOnReady']],
            'tryOn' => $p['tryOn'],
        ];
        $seen = [$id => true];
        $more = [];
        foreach ([...$this->catalog->filter([$product['brand']]), ...$this->catalog->filter()] as $p) {
            if (count($more) >= 15) { break; }
            $key = $p['brand'].'|'.$p['name'];
            if (isset($seen[$p['id']]) || isset($seen[$key]) || !$p['tryOnReady']) { continue; }
            $seen[$p['id']] = $seen[$key] = true;
            $more[] = $card($p);
        }
        return $this->json([...$card($product), 'more' => $more]);
    }

}
