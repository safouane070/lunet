<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final class LocaleSubscriber implements EventSubscriberInterface
{
    public const LANGUAGES = ['en', 'nl', 'de', 'fr', 'it', 'es', 'da', 'no', 'ar'];

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => ['selectLocale', 20], KernelEvents::RESPONSE => 'rememberLocale'];
    }

    public function selectLocale(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) { return; }
        $request = $event->getRequest();
        $locale = $request->query->getString('lang', $request->cookies->getString('lunet_locale', 'en'));
        if (!in_array($locale, self::LANGUAGES, true)) { $locale = 'en'; }
        $request->attributes->set('_locale', $locale);
        $request->setLocale($locale);
    }

    public function rememberLocale(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) { return; }
        $request = $event->getRequest();
        $response = $event->getResponse();
        $response->headers->set('Content-Language', $request->getLocale());
        if ($request->query->has('lang')) {
            $response->headers->setCookie(Cookie::create('lunet_locale', $request->getLocale(), strtotime('+1 year'), '/', secure: $request->isSecure(), httpOnly: true, sameSite: Cookie::SAMESITE_LAX));
        }
    }
}
