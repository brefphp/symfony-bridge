<?php declare(strict_types=1);

namespace Bref\SymfonyBridge;

use Symfony\Component\HttpKernel\Kernel;

abstract class BrefKernel extends Kernel
{
    use BrefKernelTrait;

    public function __construct(string $environment, bool $debug)
    {
        parent::__construct($environment, $debug);

        $this->configureCacheDir();
        $this->configureShareDir();
    }

    private function configureCacheDir(): void
    {
        if (isset($_SERVER['APP_CACHE_DIR']) || ! $this->isLambda()) {
            return;
        }

        $_SERVER['APP_CACHE_DIR'] = '/tmp/cache';
    }
}
