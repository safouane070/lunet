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
        $headers->set('Permissions-Policy', 'camera=(self), microphone=(), geolocation=()');
        // Try-on: the Jeeliz engine fetches its neural net and GlassesDB frames from *.jeeliz.com and injects one fixed <style> (allowed by hash).
        // Its optional iframe to appstatic.jeeliz.com stays blocked (default-src): the mirror works without it and it would add third-party tracking.
        $headers->set('Content-Security-Policy', "default-src 'self'; img-src 'self' data: blob: https://*.jeeliz.com; media-src 'self' blob:; style-src 'self' 'sha256-2xBiKLhKxjoFOm95TgkVqsM/h19y7hsW6oyJ522SwPQ='; script-src 'self' 'wasm-unsafe-eval' 'inline-speculation-rules'; worker-src 'self' blob:; font-src 'self'; connect-src 'self' data: https://*.jeeliz.com; form-action 'self'; frame-ancestors 'none'; object-src 'none'; base-uri 'self'");
        if ($event->getRequest()->hasPreviousSession()) { $headers->set('Cache-Control', 'private, no-store'); }
    }
}
