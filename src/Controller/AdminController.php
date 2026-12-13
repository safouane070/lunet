<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\AdminStore;
use App\Service\Catalog;
use App\Service\OrderStore;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Local-only back office (see AdminGuard): products, prices, photos, colourways, homepage, orders. */
#[Route('/admin')]
final class AdminController extends AbstractController
{
    private const PER_PAGE = 48;

    public function __construct(private Catalog $catalog, private AdminStore $store) {}

    #[Route('', name: 'admin', methods: ['GET'])]
    public function dashboard(OrderStore $orders): Response
    {
        $all = $this->catalog->all();
        $brands = [];
        foreach ($all as $p) {
            $b = &$brands[$p['brand']];
            $b ??= ['total' => 0, 'priced' => 0, 'hidden' => 0];
            $b['total']++;
            $b['priced'] += ($p['price'] ?? null) !== null ? 1 : 0;
            $b['hidden'] += ($p['hidden'] ?? false) ? 1 : 0;
        }
        unset($b);
        uasort($brands, static fn (array $a, array $b): int => $b['total'] <=> $a['total']);
        return $this->render('admin/dashboard.html.twig', [
            'total' => count($all),
            'visible' => count(array_filter($all, static fn (array $p): bool => !($p['hidden'] ?? false))),
            'priced' => count(array_filter($all, static fn (array $p): bool => ($p['price'] ?? null) !== null)),
            'edited' => count($this->store->overrides()),
            'brands' => $brands,
            'orders' => $orders->all(5),
        ]);
    }

    #[Route('/products', name: 'admin_products', methods: ['GET'])]
    public function products(Request $request): Response
    {
        $filters = $this->filters($request);
        $matches = $this->matching($filters);
        $pages = max(1, (int) ceil(count($matches) / self::PER_PAGE));
        $page = min($pages, max(1, $request->query->getInt('page', 1)));
        return $this->render('admin/products.html.twig', [
            'products' => array_slice($matches, ($page - 1) * self::PER_PAGE, self::PER_PAGE),
            'count' => count($matches), 'page' => $page, 'pages' => $pages, 'filters' => $filters,
            'brands' => array_keys(array_count_values(array_column($this->catalog->all(), 'brand'))),
        ]);
    }

    #[Route('/products/bulk', name: 'admin_bulk', methods: ['POST'])]
    public function bulk(Request $request): Response
    {
        $this->csrf($request, 'admin-bulk');
        $filters = $this->filters($request, $request->request->all('filters'));
        try {
            $products = $request->request->get('scope') === 'all'
                ? $this->matching($filters)
                : array_values(array_filter(array_map($this->catalog->find(...), array_filter($request->request->all('ids'), 'is_string'))));
            if (!$products) { throw new \InvalidArgumentException('Select at least one product.'); }
            $action = $request->request->getString('action');
            $count = $this->store->bulk($products, $action, $action === 'price' ? AdminStore::price($request->request->getString('price')) : null);
            $this->addFlash('success', match ($action) { 'price' => "Prijs bijgewerkt voor $count producten.", 'show' => "$count producten zichtbaar gemaakt.", default => "$count producten verborgen." });
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('error', $e->getMessage());
        }
        return $this->redirectToRoute('admin_products', array_filter($filters), 303);
    }

    #[Route('/products/{id}', name: 'admin_product', requirements: ['id' => '[a-f0-9]{12}'], methods: ['GET', 'POST'])]
    public function product(string $id, Request $request): Response
    {
        $product = $this->catalog->find($id) ?? throw $this->createNotFoundException();
        if ($request->isMethod('POST')) {
            $this->csrf($request, 'admin-product-'.$id);
            try {
                $this->store->saveProduct($id, AdminStore::cleanProduct($request->request->all(), $product));
                $this->addFlash('success', 'Opgeslagen. De winkel toont de wijziging meteen.');
                return $this->redirectToRoute('admin_product', array_filter(['id' => $id, 'back' => $request->query->getString('back')]), 303);
            } catch (\InvalidArgumentException $e) {
                $this->addFlash('error', $e->getMessage());
            }
        }
        return $this->render('admin/product.html.twig', [
            'product' => $product, 'photos' => $product['photos'] ?? $product['images'], 'edited' => isset($this->store->overrides()[$id]),
            'back' => str_starts_with($back = $request->query->getString('back'), '/admin/products') ? $back : $this->generateUrl('admin_products'),
            'shapes' => Catalog::SHAPES, 'materials' => Catalog::MATERIALS, 'colours' => Catalog::COLOURS, 'frames' => Catalog::FRAMES, 'lenses' => Catalog::LENSES, 'audiences' => Catalog::AUDIENCES,
            'brands' => array_keys(array_count_values(array_column($this->catalog->all(), 'brand'))),
        ], new Response(status: $request->isMethod('POST') ? 422 : 200));
    }

    #[Route('/products/{id}/reset', name: 'admin_product_reset', requirements: ['id' => '[a-f0-9]{12}'], methods: ['POST'])]
    public function reset(string $id, Request $request): Response
    {
        $this->csrf($request, 'admin-product-'.$id);
        $this->store->resetProduct($id);
        $this->addFlash('success', 'Alle wijzigingen aan dit product zijn teruggezet naar de bron.');
        return $this->redirectToRoute('admin_product', ['id' => $id], 303);
    }

    #[Route('/home', name: 'admin_home', methods: ['GET', 'POST'])]
    public function home(Request $request): Response
    {
        if ($request->isMethod('POST')) {
            $this->csrf($request, 'admin-home');
            $this->store->saveHome($request->request->all(), fn (string $id): bool => $this->catalog->find($id) !== null);
            $this->addFlash('success', 'Homepage opgeslagen.');
            return $this->redirectToRoute('admin_home', status: 303);
        }
        $home = $this->store->home();
        $pick = fn (array $ids): array => array_values(array_filter(array_map($this->catalog->find(...), $ids)));
        return $this->render('admin/home.html.twig', [
            'cartier' => $pick($home['cartier'] ?? []), 'edit' => $pick($home['edit'] ?? []),
            'shapes' => array_map(fn (string $shape): array => ['shape' => $shape, 'product' => $this->catalog->find($home['shapes'][$shape] ?? '')], Catalog::SHAPES),
            'all' => array_values(array_filter($this->catalog->all(), static fn (array $p): bool => !($p['hidden'] ?? false) && $p['images'])),
        ]);
    }

    #[Route('/orders', name: 'admin_orders', methods: ['GET'])]
    public function orders(OrderStore $orders): Response
    {
        return $this->render('admin/orders.html.twig', ['orders' => $orders->all()]);
    }

    private function filters(Request $request, ?array $source = null): array
    {
        $get = static fn (string $key): string => is_string($v = ($source ?? $request->query->all())[$key] ?? '') ? trim($v) : '';
        return [
            'q' => mb_substr($get('q'), 0, 80),
            'brand' => $get('brand'),
            'status' => in_array($s = $get('status'), ['visible', 'hidden', 'edited', 'official'], true) ? $s : '',
            'price' => in_array($p = $get('price'), ['set', 'missing'], true) ? $p : '',
        ];
    }

    private function matching(array $f): array
    {
        $edited = $this->store->overrides();
        $products = array_values(array_filter($this->catalog->all(), static function (array $p) use ($f, $edited): bool {
            $haystack = $p['brand'].' '.$p['name'].' '.($p['model'] ?? '').' '.$p['reference'].' '.$p['id'];
            return (!$f['q'] || mb_stripos($haystack, $f['q']) !== false)
                && (!$f['brand'] || $p['brand'] === $f['brand'])
                && match ($f['status']) { 'visible' => !($p['hidden'] ?? false), 'hidden' => (bool) ($p['hidden'] ?? false), 'edited' => isset($edited[$p['id']]), 'official' => (bool) ($p['official'] ?? false), default => true }
                && match ($f['price']) { 'set' => ($p['price'] ?? null) !== null, 'missing' => ($p['price'] ?? null) === null, default => true };
        }));
        usort($products, static fn (array $a, array $b): int => ($a['position'] ?? 0) <=> ($b['position'] ?? 0));
        return $products;
    }

    private function csrf(Request $request, string $id): void
    {
        if (!$this->isCsrfTokenValid($id, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Deze pagina is verlopen. Ververs en probeer opnieuw.');
        }
    }
}
