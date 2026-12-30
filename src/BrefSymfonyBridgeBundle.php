<?php declare(strict_types=1);

namespace Bref\SymfonyBridge;

use Bref\SymfonyBridge\Http\ClientIpListener;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\Bundle;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Named after the package so that Symfony Flex registers it in `config/bundles.php` when the package is installed:
 * without a recipe, Flex looks for `<Vendor><Package>Bundle`.
 */
class BrefSymfonyBridgeBundle extends Bundle
{
    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new CloudWatchMonologFormatterPass);

        $container->register('bref.client_ip_listener', ClientIpListener::class)
            ->addTag('kernel.event_listener', [
                'event' => KernelEvents::REQUEST,
                'priority' => ClientIpListener::PRIORITY,
            ]);
    }
}
