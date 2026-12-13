<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\RateLimiter\RateLimiterFactory;

/**
 * /admin opens without a password only for a direct request from this computer.
 * Anything that came through a proxy or tunnel (Cloudflare, Docker, nginx) also arrives from 127.0.0.1,
 * so a forwarding header always demands the password: user "admin" + ADMIN_PASSWORD_HASH (bcrypt/argon, from password_hash()).
 * Without a hash the admin does not exist for the outside world (plain 404).
 */
final class AdminGuard implements EventSubscriberInterface
{
    private const FORWARD_HEADERS = ['X-Forwarded-For', 'X-Forwarded-Host', 'X-Forwarded-Proto', 'Forwarded', 'CF-Connecting-IP', 'X-Real-IP'];

    public function __construct(
        #[Autowire('%env(default::ADMIN_PASSWORD_HASH)%')] private ?string $passwordHash,
        #[Autowire(service: 'limiter.admin_login')] private RateLimiterFactory $limiter,
    ) {}

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => ['guard', 40], KernelEvents::RESPONSE => 'noindex'];
    }

    public static function isAdminPath(string $path): bool { return $path === '/admin' || str_starts_with($path, '/admin/'); }

    public static function isDirectLocal(Request $request): bool
    {
        if (!in_array($request->server->get('REMOTE_ADDR'), ['127.0.0.1', '::1'], true)) { return false; }
        foreach (self::FORWARD_HEADERS as $header) { if ($request->headers->has($header)) { return false; } }
        return true;
    }

    public function guard(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !self::isAdminPath($request->getPathInfo()) || self::isDirectLocal($request)) { return; }
        if (!$this->passwordHash) { throw new NotFoundHttpException(); }
        $limit = $this->limiter->create($request->getClientIp() ?? 'unknown');
        // consume(0) only peeks (it is always "accepted"): block once failed attempts used up the window
        if ($limit->consume(0)->getRemainingTokens() === 0) { $event->setResponse(new Response('Too many attempts. Try again later.', 429, ['Retry-After' => '900'])); return; }
        $ok = hash_equals('admin', (string) $request->getUser()) & password_verify((string) $request->getPassword(), $this->passwordHash);
        if (!$ok) {
            if ($request->getUser() !== null) { $limit->consume(); }
            $event->setResponse(new Response('Login required.', 401, ['WWW-Authenticate' => 'Basic realm="LUNET beheer", charset="UTF-8"']));
        }
    }

    public function noindex(ResponseEvent $event): void
    {
        if (self::isAdminPath($event->getRequest()->getPathInfo())) {
            $event->getResponse()->headers->set('X-Robots-Tag', 'noindex, nofollow');
            $event->getResponse()->headers->set('Cache-Control', 'private, no-store');
        }
    }
}
