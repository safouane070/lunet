<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final class ResponseHeaders implements EventSubscriberInterface
{
    public function __construct(#[Autowire('%env(bool:LUNET_NOINDEX)%')] private bool $noindex) {}

    public static function getSubscribedEvents(): array { return [KernelEvents::RESPONSE => 'secure']; }

    public function secure(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) { return; }
        $headers = $event->getResponse()->headers;
        $headers->set('X-Content-Type-Options', 'nosniff');
        if ($this->noindex) { $headers->set('X-Robots-Tag', 'noindex, nofollow'); }
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        // Mollie: the checkout form redirects to its payment page (browsers check form-action on redirects too) and shows its method icons.
        $headers->set('Content-Security-Policy', "default-src 'self'; img-src 'self' data: https://mollie.com https://*.mollie.com; style-src 'self'; script-src 'self' 'inline-speculation-rules'; font-src 'self'; connect-src 'self'; form-action 'self' https://mollie.com https://*.mollie.com; frame-ancestors 'none'; object-src 'none'; base-uri 'self'");
        if ($event->getRequest()->hasPreviousSession()) { $headers->set('Cache-Control', 'private, no-store'); }
    }
}
