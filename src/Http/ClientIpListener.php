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
     * Runs before the listeners that use the IP address of the client, e.g. the firewall.
     */
    public const PRIORITY = 1024;

    /**
     * What `trusted_proxies` contains with the configuration recommended for Bref: `127.0.0.1` or `REMOTE_ADDR`.
     */
    private const TRUSTED_PROXIES = ['127.0.0.1'];

    public function __invoke(RequestEvent $event): void
    {
        if (! $event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();

        // Set by Bref, unless it doesn't know the IP address (e.g. behind a load balancer)
        $clientIp = $request->server->get('BREF_CLIENT_IP');

        // Applications that trust other proxies (e.g. the addresses of a CDN) decide how the IP address is found
        $usesRecommendedTrustedProxies = array_unique(Request::getTrustedProxies()) === self::TRUSTED_PROXIES;

        if ($clientIp !== null && $usesRecommendedTrustedProxies) {
            $request->headers->set('X-Forwarded-For', $clientIp);
        }
    }
}
