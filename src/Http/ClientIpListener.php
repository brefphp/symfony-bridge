<?php declare(strict_types=1);

namespace Bref\SymfonyBridge\Http;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;

/**
 * Clients can send their own X-Forwarded-For header. With Function URLs, Symfony would use the address they chose
 * as the IP address of the client, e.g. in `Request::getClientIp()` or to limit login attempts.
 *
 * @internal
 */
final class ClientIpListener
{
    /**
     * Runs before the listeners that use the IP address of the client, e.g. the firewall
     * or the `WebProcessor` of Monolog (4096).
     */
    public const PRIORITY = 8192;

    public function __invoke(RequestEvent $event): void
    {
        if (! $event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();

        // Set by Bref, unless it doesn't know the IP address (e.g. behind a load balancer)
        $clientIp = $request->server->get('BREF_CLIENT_IP');

        if ($clientIp === null || ! $this->usesRecommendedTrustedProxies($request)) {
            return;
        }

        $request->headers->set('X-Forwarded-For', $clientIp);
        // Sub-requests are created from the server variables
        $request->server->set('HTTP_X_FORWARDED_FOR', $clientIp);
    }

    /**
     * Applications that trust other proxies (e.g. the addresses of a CDN) decide how the IP address is found.
     */
    private function usesRecommendedTrustedProxies(Request $request): bool
    {
        $trustedProxies = Request::getTrustedProxies();

        // Symfony replaces `REMOTE_ADDR` with its value, which is not 127.0.0.1 without PHP-FPM
        return $trustedProxies !== []
            && array_diff($trustedProxies, ['127.0.0.1', $request->server->get('REMOTE_ADDR')]) === [];
    }
}
