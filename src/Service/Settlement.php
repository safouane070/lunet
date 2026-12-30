<?php

declare(strict_types=1);

namespace App\Service;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/** What happens when Mollie reports on a payment: the order status, the sold frame, and who hears about it. */
final class Settlement
{
    public function __construct(private Catalog $catalog, private OrderStore $orders, private AdminStore $admin, private MailerInterface $mailer, private TranslatorInterface $translator, private Environment $twig, private LoggerInterface $logger, #[Autowire('%lunet.email%')] private string $shop) {}

    public function apply(array $order, string $paymentId, string $status): void
    {
        if ($status === 'paid' && $order['status'] === 'paid' && $order['payment_id'] !== $paymentId) {
            $this->alert("Bestelling {$order['number']} is twee keer betaald ({$order['payment_id']} en $paymentId). Betaal $paymentId terug in Mollie.");
            return;
        }
        if (!$this->orders->setStatus($order['number'], $paymentId, $status)) { return; }
        if ($sold = $this->soldLines($order)) { $this->alert("Bestelling {$order['number']} is betaald, maar dit was al verkocht of verborgen: ".implode(', ', $sold).'. Lever een ander exemplaar of betaal terug.'); }
        // Each frame is unique: a paid one leaves the shop. /admin can show it again when there is another.
        try { $this->admin->bulk(array_filter(array_map(fn (array $line): ?array => $this->catalog->find($line['id']), $order['lines'])), 'hide', null); }
        catch (\Throwable $e) {
            $this->logger->error('Hide sold frame: {error}', ['error' => $e->getMessage()]);
            $this->alert("Bestelling {$order['number']} is betaald, maar de bril kon niet worden verborgen. Verberg hem zelf in /admin.");
        }
        $this->mailPaid($this->orders->byNumber($order['number']));
    }

    /** @return list<string> the frames in an order that are no longer for sale */
    public function soldLines(array $order): array
    {
        return array_values(array_map(static fn (array $line): string => $line['brand'].' '.$line['name'], array_filter($order['lines'], fn (array $line): bool => !Catalog::forSale($this->catalog->find($line['id'])))));
    }

    /** Something with money needs a person: always logged, and mailed to the shop. */
    public function alert(string $message): void
    {
        $this->logger->critical($message);
        $this->send(fn (): Email => $this->toShop()->subject('Let op: controleer deze betaling')->text($message));
    }

    private function mailPaid(array $order): void
    {
        $this->send(fn (): Email => $this->toShop()->replyTo(new Address($order['email'], $order['customer']['name']))
            ->subject(sprintf('Betaalde bestelling %s — € %s', $order['number'], number_format($order['total_cents'] / 100, 2, ',', '.')))
            ->text($this->twig->render('emails/order_shop.txt.twig', ['order' => $order])));
        $this->send(fn (): Email => (new Email())->from(new Address($this->shop, 'LUNET'))->to(new Address($order['email'], $order['customer']['name']))
            ->subject($this->translator->trans('Thank you for your order %number%', ['%number%' => $order['number']], locale: $order['locale']))
            ->text($this->twig->render('emails/order_customer.txt.twig', ['order' => $order])));
    }

    private function toShop(): Email { return (new Email())->from(new Address($this->shop, 'LUNET'))->to($this->shop); }

    /** The money is in by now: no mail problem, also not a bad address, may stop the rest. The order itself is in the database. */
    private function send(callable $mail): void
    {
        try { $this->mailer->send($mail()); }
        catch (\Throwable $e) { $this->logger->critical('Order mail failed: {error}', ['error' => $e->getMessage()]); }
    }
}
