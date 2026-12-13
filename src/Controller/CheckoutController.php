<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\Catalog;
use App\Service\OrderStore;
use App\Service\Payments;
use Mollie\Api\Exceptions\MollieException;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email as EmailMessage;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Bag → checkout → Mollie → order page. Each frame is unique, so the bag holds each one once. Shipping is free. */
final class CheckoutController extends AbstractController
{
    private const MAX_ITEMS = 12;
    /** We ship to the 27 EU member states: one postcode format each. */
    public const COUNTRIES = [
        'AT' => '/^\d{4}$/', 'BE' => '/^\d{4}$/', 'BG' => '/^\d{4}$/', 'CY' => '/^\d{4}$/', 'CZ' => '/^\d{3}\s?\d{2}$/',
        'DE' => '/^\d{5}$/', 'DK' => '/^\d{4}$/', 'EE' => '/^\d{5}$/', 'ES' => '/^\d{5}$/', 'FI' => '/^\d{5}$/',
        'FR' => '/^\d{5}$/', 'GR' => '/^\d{3}\s?\d{2}$/', 'HR' => '/^\d{5}$/', 'HU' => '/^\d{4}$/',
        'IE' => '/^[AC-FHKNPRTV-Y]\d[0-9W]\s?[0-9AC-FHKNPRTV-Y]{4}$/i', 'IT' => '/^\d{5}$/', 'LT' => '/^(LT-?)?\d{5}$/i',
        'LU' => '/^(L-?)?\d{4}$/i', 'LV' => '/^(LV-?)?\d{4}$/i', 'MT' => '/^[A-Z]{3}\s?\d{2,4}$/i', 'NL' => '/^\d{4}\s?[A-Z]{2}$/i',
        'PL' => '/^\d{2}-?\d{3}$/', 'PT' => '/^\d{4}-?\d{3}$/', 'RO' => '/^\d{6}$/', 'SE' => '/^\d{3}\s?\d{2}$/',
        'SI' => '/^(SI-?)?\d{4}$/i', 'SK' => '/^\d{3}\s?\d{2}$/',
    ];
    /** Preselect the shopper's own country from the site language; NL otherwise. */
    private const LOCALE_COUNTRY = ['nl' => 'NL', 'de' => 'DE', 'fr' => 'FR', 'it' => 'IT', 'es' => 'ES', 'da' => 'DK'];

    public function __construct(private Catalog $catalog, private OrderStore $orders, private Payments $payments, private LoggerInterface $logger) {}

    #[Route('/bag/add/{id}', name: 'bag_add', requirements: ['id' => '[a-f0-9]{12}'], methods: ['POST'])]
    public function add(string $id, Request $request): Response
    {
        $this->guard($request);
        $product = $this->catalog->find($id);
        if (!self::forSale($product)) { throw $this->createNotFoundException(); }
        $bag = $request->getSession()->get('bag', []);
        if (!in_array($id, $bag, true)) {
            if (count($bag) >= self::MAX_ITEMS) { $this->addFlash('notice', 'Your bag holds up to 12 frames.'); }
            else { $bag[] = $id; $request->getSession()->set('bag', $bag); }
        }
        return $this->redirectToRoute('bag', status: 303);
    }

    #[Route('/bag/remove/{id}', name: 'bag_remove', requirements: ['id' => '[a-f0-9]{12}'], methods: ['POST'])]
    public function remove(string $id, Request $request): Response
    {
        $this->guard($request);
        $request->getSession()->set('bag', array_values(array_diff($request->getSession()->get('bag', []), [$id])));
        return $this->redirectToRoute('bag', status: 303);
    }

    #[Route('/bag', name: 'bag', methods: ['GET'])]
    public function bag(Request $request): Response
    {
        [$lines, $total] = $this->lines($request);
        return $this->render('checkout/bag.html.twig', ['lines' => $lines, 'total' => $total]);
    }

    #[Route('/checkout', name: 'checkout', methods: ['GET', 'POST'])]
    public function checkout(Request $request, ValidatorInterface $validator, #[Autowire(service: 'limiter.checkout')] RateLimiterFactory $limiter): Response
    {
        [$lines, $total] = $this->lines($request);
        if (!$lines) { return $this->redirectToRoute('bag'); }
        $methods = [];
        $methodsFailed = false;
        try { $methods = $this->payments->methods($total, $request->getLocale()); }
        catch (MollieException $e) { $methodsFailed = true; $this->logger->error('Mollie methods: {error}', ['error' => $e->getMessage()]); }
        $values = ['name' => '', 'email' => '', 'street' => '', 'postcode' => '', 'city' => '', 'country' => self::LOCALE_COUNTRY[$request->getLocale()] ?? 'NL', 'phone' => '', 'terms' => false];
        $errors = [];
        $status = 200;
        if ($request->isMethod('POST')) {
            $this->guard($request);
            foreach ($values as $field => $default) { $values[$field] = is_bool($default) ? $request->request->getBoolean($field) : trim($request->request->getString($field)); }
            $values['country'] = isset(self::COUNTRIES[$values['country']]) ? $values['country'] : 'NL';
            if (mb_strlen($values['name']) < 2 || mb_strlen($values['name']) > 100) { $errors['name'] = 'Enter your name (2–100 characters).'; }
            if (mb_strlen($values['email']) > 254 || !$values['email'] || count($validator->validate($values['email'], new Email())) > 0) { $errors['email'] = 'Enter a valid email address.'; }
            if (mb_strlen($values['street']) < 3 || mb_strlen($values['street']) > 120) { $errors['street'] = 'Enter your street and house number.'; }
            if (!preg_match(self::COUNTRIES[$values['country']], $values['postcode'])) { $errors['postcode'] = 'Enter a valid postcode.'; }
            if (mb_strlen($values['city']) < 2 || mb_strlen($values['city']) > 80) { $errors['city'] = 'Enter your town or city.'; }
            if (mb_strlen($values['phone']) > 30) { $errors['phone'] = 'Enter a shorter phone number.'; }
            if (!$values['terms']) { $errors['terms'] = 'Please accept the terms and conditions.'; }
            if (!$errors && !$limiter->create($request->getClientIp() ?? 'unknown')->consume()->isAccepted()) { $errors['form'] = 'Too many attempts. Please wait a few minutes.'; $status = 429; }
            if (!$errors) {
                $customer = array_diff_key($values, ['terms' => true]);
                $customer['postcode'] = strtoupper($customer['postcode']);
                $order = $this->orders->create($request->getLocale(), $customer, $lines, $total);
                $checkout = $this->startPayment($order, $request);
                if ($checkout) { return $this->redirect($checkout, 303); }
                return $this->redirectToRoute('order', ['token' => $order['token']], 303);
            }
            $status = $status === 200 ? 422 : $status;
        }
        return $this->render('checkout/checkout.html.twig', compact('lines', 'total', 'methods', 'methodsFailed', 'values', 'errors') + ['countries' => self::countryNames($request->getLocale()), 'ready' => $this->payments->ready()], new Response(status: $status));
    }

    /** The page Mollie sends the customer back to: its status comes from Mollie itself, never from the URL. */
    #[Route('/order/{token}', name: 'order', requirements: ['token' => '[a-f0-9]{32}'], methods: ['GET'])]
    public function order(string $token, Request $request): Response
    {
        $order = $this->orders->byToken($token) ?? throw $this->createNotFoundException();
        $order = $this->sync($order);
        if ($order['status'] === 'paid') { $request->getSession()->set('bag', array_values(array_diff($request->getSession()->get('bag', []), array_column($order['lines'], 'id')))); }
        // Twig block variables do not reach other blocks, so the page gets this once for both the refresh tag and the body.
        $waiting = $order['payment_id'] !== null && in_array($order['status'], ['open', 'pending', 'authorized'], true);
        return $this->render('checkout/order.html.twig', ['order' => $order, 'waiting' => $waiting]);
    }

    #[Route('/order/{token}/pay', name: 'order_pay', requirements: ['token' => '[a-f0-9]{32}'], methods: ['POST'])]
    public function pay(string $token, Request $request): Response
    {
        $this->guard($request);
        $order = $this->sync($this->orders->byToken($token) ?? throw $this->createNotFoundException());
        if ($order['status'] !== 'paid' && $checkout = $this->startPayment($order, $request)) { return $this->redirect($checkout, 303); }
        return $this->redirectToRoute('order', ['token' => $token], 303);
    }

    /** Mollie posts only a payment id: look it up at Mollie and answer 200, also for ids we do not know. */
    #[Route('/payments/webhook', name: 'mollie_webhook', methods: ['POST'])]
    public function webhook(Request $request): Response
    {
        $id = $request->request->getString('id');
        if (!preg_match('/^tr_[A-Za-z0-9]+$/', $id)) { return new Response('', 200); }
        try {
            $payment = $this->payments->status($id);
            $order = $payment['order'] ? $this->orders->byNumber($payment['order']) : null;
            if ($order && $order['payment_id'] === $id) { $this->apply($order, $payment['status']); }
        } catch (MollieException $e) {
            $this->logger->error('Mollie webhook {id}: {error}', ['id' => $id, 'error' => $e->getMessage()]);
            return new Response('', 500);
        }
        return new Response('', 200);
    }

    /** @return array{0: list<array>, 1: int} the bag as order lines (a price snapshot) and the total in cents */
    private function lines(Request $request): array
    {
        $lines = [];
        foreach ($request->getSession()->get('bag', []) as $id) {
            $p = $this->catalog->find($id);
            if (!self::forSale($p)) { continue; }  // a frame hidden after it was added leaves the bag
            $lines[] = ['id' => $p['id'], 'brand' => $p['brand'], 'name' => $p['name'], 'model' => $p['model'] ?? null, 'price_cents' => (int) $p['price'] * 100, 'image' => $p['images'][0]['small'] ?? null];
        }
        return [$lines, array_sum(array_column($lines, 'price_cents'))];
    }

    /** Only what the shop shows can be bought: a hidden frame (sold, or never for sale) is refused like an unknown one. */
    public static function forSale(?array $product): bool
    {
        return $product !== null && !($product['hidden'] ?? false) && ($product['price'] ?? null) !== null;
    }

    private function startPayment(array $order, Request $request): ?string
    {
        if (!$this->payments->ready()) { $this->addFlash('notice', 'Online payment is being set up. Your order is saved; we will contact you by email.'); $this->logger->error('Order {n} saved but MOLLIE_API_KEY is empty.', ['n' => $order['number']]); return null; }
        $host = $request->getHost();
        $public = !in_array($host, ['localhost', '127.0.0.1', '::1'], true) && !str_ends_with($host, '.localhost') && !str_ends_with($host, '.test');
        try {
            $payment = $this->payments->create($order, $this->generateUrl('order', ['token' => $order['token']], 0), $public ? $this->generateUrl('mollie_webhook', [], 0) : null);
            $this->orders->attachPayment($order['number'], $payment['id']);
            return $payment['checkoutUrl'];
        } catch (MollieException $e) {
            $this->logger->error('Mollie payment for {n}: {error}', ['n' => $order['number'], 'error' => $e->getMessage()]);
            $this->addFlash('notice', 'The payment page could not be opened. Your order is saved; try again below.');
            return null;
        }
    }

    private function sync(array $order): array
    {
        if ($order['status'] === 'paid' || !$order['payment_id']) { return $order; }
        try { $this->apply($order, $this->payments->status($order['payment_id'])['status']); }
        catch (MollieException $e) { $this->logger->error('Mollie status {n}: {error}', ['n' => $order['number'], 'error' => $e->getMessage()]); }
        return $this->orders->byNumber($order['number']);
    }

    private function apply(array $order, string $status): void
    {
        if ($this->orders->setStatus($order['number'], $order['payment_id'], $status)) { $this->mailPaid($this->orders->byNumber($order['number'])); }
    }

    /** Sent once, when the order turns paid. A failed mail is logged; the paid order is safe in the database. */
    private function mailPaid(array $order): void
    {
        $shop = $this->getParameter('lunet.email');
        if (!$shop) { $this->logger->warning('Order {n} paid; no mail sent: LUNET_EMAIL is empty.', ['n' => $order['number']]); return; }
        $mailer = $this->container->get('mailer');
        $translator = $this->container->get('translator');
        $customer = new Address($order['email'], $order['customer']['name']);
        $messages = [
            (new EmailMessage())->from(new Address($shop, 'LUNET'))->to($shop)->replyTo($customer)
                ->subject(sprintf('Betaalde bestelling %s — € %s', $order['number'], number_format($order['total_cents'] / 100, 2, ',', '.')))
                ->text($this->renderView('emails/order_shop.txt.twig', ['order' => $order])),
            (new EmailMessage())->from(new Address($shop, 'LUNET'))->to($customer)
                ->subject($translator->trans('Thank you for your order %number%', ['%number%' => $order['number']], locale: $order['locale']))
                ->text($this->renderView('emails/order_customer.txt.twig', ['order' => $order])),
        ];
        foreach ($messages as $message) {
            try { $mailer->send($message); } catch (TransportExceptionInterface $e) { $this->logger->error('Order {n}: email failed: {error}', ['n' => $order['number'], 'error' => $e->getMessage()]); }
        }
    }

    /** @return array<string, string> code => country name in the shopper's language, A–Z; codes only without ext-intl. */
    private static function countryNames(string $locale): array
    {
        $names = [];
        foreach (array_keys(self::COUNTRIES) as $code) { $names[$code] = extension_loaded('intl') ? \Locale::getDisplayRegion('-' . $code, $locale) : $code; }
        if (extension_loaded('intl')) { \Collator::create($locale)?->asort($names); }
        return $names;
    }

    private function guard(Request $request): void
    {
        if (!$this->isCsrfTokenValid('bag', $request->request->getString('_token'))) { throw $this->createAccessDeniedException('Refresh the page and try again.'); }
    }

    public static function getSubscribedServices(): array
    {
        return parent::getSubscribedServices() + ['mailer' => MailerInterface::class, 'translator' => TranslatorInterface::class];
    }
}
