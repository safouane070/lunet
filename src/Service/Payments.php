<?php

declare(strict_types=1);

namespace App\Service;

use Mollie\Api\Http\Data\Money;
use Mollie\Api\Http\Requests\CreatePaymentRequest;
use Mollie\Api\Http\Requests\GetEnabledMethodsRequest;
use Mollie\Api\Http\Requests\GetPaymentRequest;
use Mollie\Api\MollieApiClient;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/** Mollie behind three calls. The customer picks the method on Mollie's own page; we only show the methods that are active for the amount. */
final class Payments
{
    private const LOCALES = ['en' => 'en_US', 'nl' => 'nl_NL', 'de' => 'de_DE', 'fr' => 'fr_FR', 'it' => 'it_IT', 'es' => 'es_ES', 'da' => 'da_DK', 'no' => 'nb_NO', 'ar' => 'en_US'];

    public function __construct(#[Autowire('%env(MOLLIE_API_KEY)%')] private string $apiKey, #[Autowire('%lunet.email%')] private string $shopEmail, private CacheInterface $cache) {}

    /** Orders open only with a payment key and an address that hears about them. */
    public function ready(): bool { return $this->apiKey !== '' && $this->shopEmail !== ''; }

    public static function money(int $cents): Money { return Money::euro(sprintf('%d.%02d', intdiv($cents, 100), $cents % 100)); }

    /**
     * Active methods for this amount, as [id, description, image]; cached 10 minutes per amount and language.
     * @return list<array{id: string, description: string, image: ?string}>
     */
    public function methods(int $cents, string $locale): array
    {
        if (!$this->ready()) { return []; }
        return $this->cache->get(sprintf('mollie_methods_%d_%s_%s', $cents, $locale, substr(hash('sha256', $this->apiKey), 0, 8)), function (ItemInterface $item) use ($cents, $locale): array {
            $item->expiresAfter(600);
            $methods = $this->client()->send(new GetEnabledMethodsRequest(locale: self::LOCALES[$locale] ?? 'en_US', amount: self::money($cents)));
            $list = [];
            foreach ($methods as $method) { $list[] = ['id' => $method->id, 'description' => $method->description, 'image' => $method->image?->svg ?? null]; }
            return $list;
        });
    }

    /** @return array{id: string, checkoutUrl: string} */
    public function create(array $order, string $returnUrl, ?string $webhookUrl): array
    {
        $payment = $this->client()->send(new CreatePaymentRequest(
            description: 'LUNET '.$order['number'],
            amount: self::money((int) $order['total_cents']),
            redirectUrl: $returnUrl,
            webhookUrl: $webhookUrl,
            locale: self::LOCALES[$order['locale']] ?? 'en_US',
            metadata: ['order' => $order['number']],
        ));
        return ['id' => $payment->id, 'checkoutUrl' => $payment->getCheckoutUrl()];
    }

    /** @return array{status: string, order: ?string, checkoutUrl: ?string} */
    public function status(string $paymentId): array
    {
        $payment = $this->client()->send(new GetPaymentRequest(id: $paymentId));
        return ['status' => (string) $payment->status, 'order' => $payment->metadata->order ?? null, 'checkoutUrl' => $payment->getCheckoutUrl()];
    }

    private function client(): MollieApiClient
    {
        $client = new MollieApiClient();
        $client->setApiKey($this->apiKey);
        return $client;
    }
}
