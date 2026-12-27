<?php declare(strict_types=1);

namespace Bref\SymfonyBridge;

use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * The logic of `BrefKernel`, for applications that must extend another kernel.
 *
 * The parent class must be (or extend) the Symfony `Kernel` class.
 */
// phpcs:ignore SlevomatCodingStandard.Classes.SuperfluousTraitNaming.SuperfluousSuffix
trait BrefKernelTrait
{
    public function isLambda(): bool
    {
        return getenv('LAMBDA_TASK_ROOT') !== false;
    }

    public function getCacheDir(): string
    {
        if ($this->isLambda()) {
            return '/tmp/cache/' . $this->environment;
        }

        return parent::getCacheDir();
    }

    /**
     * Symfony can call this method before booting the kernel, for example to create its HTTP cache.
     */
    public function getShareDir(): ?string
    {
        $this->configureShareDir();

        // The method exists since Symfony 7.4
        // @phpstan-ignore function.alreadyNarrowedType
        return method_exists(parent::class, 'getShareDir') ? parent::getShareDir() : $this->getCacheDir();
    }

    public function getLogDir(): string
    {
        if ($this->isLambda()) {
            return '/tmp/log/';
        }

        return parent::getLogDir();
    }

    /**
     * {@inheritDoc}
     *
     * When on the lambda, copy the cache dir over to /tmp where it is writable
     * We have to do this before Symfony does anything else with the Kernel
     * otherwise it might prematurely warm the cache before we can copy it
     *
     * @see https://github.com/brefphp/symfony-bridge/pull/37
     */
    public function handle(Request $request, int $type = HttpKernelInterface::MAIN_REQUEST, bool $catch = true): Response
    {
        $this->prepareCacheDir(parent::getCacheDir(), $this->getCacheDir());

        return parent::handle($request, $type, $catch);
    }

    /**
     * {@inheritdoc}
     *
     * We also need to prepare the Cache dir in Kernel::boot in case we are in a Console or worker context
     * in which Kernel::handle is not called.
     */
    public function boot(): void
    {
        $this->prepareCacheDir(parent::getCacheDir(), $this->getCacheDir());
        $this->ensureLogDir($this->getLogDir());

        parent::boot();
    }

    /**
     * Return the pre-warmed directories in var/cache/[env] that should be copied to
     * a writable directory in the Lambda environment.
     *
     * For optimal performance one should prewarm the cache folder and override this
     * function to return an empty array.
     */
    protected function getWritableCacheDirectories(): array
    {
        return ['pools'];
    }

    protected function prepareCacheDir(string $readOnlyDir, string $writeDir): void
    {
        // The directory can exist without being prepared: Symfony's `HttpCache` creates it before the kernel boots
        $preparedMarker = "$writeDir/.prepared-by-bref";
        if (! $this->isLambda() || is_file($preparedMarker) || ! is_dir($readOnlyDir)) {
            return;
        }

        $startTime = microtime(true);
        $cacheDirectoriesToCopy = $this->getWritableCacheDirectories();
        $filesystem = new Filesystem;
        $filesystem->mkdir($writeDir);

        $scandir = scandir($readOnlyDir, SCANDIR_SORT_NONE);
        if ($scandir === false) {
            return;
        }

        foreach ($scandir as $item) {
            if (in_array($item, ['.', '..'])) {
                continue;
            }

            // Copy directories to a writable space on Lambda.
            if (in_array($item, $cacheDirectoriesToCopy)) {
                $filesystem->mirror("$readOnlyDir/$item", "$writeDir/$item");
                continue;
            }

            // Symlink all other directories
            // This is especially important with the Container* directories since it uses require_once statements
            if (is_dir("$readOnlyDir/$item")) {
                if (! is_dir("$writeDir/$item")) {
                    $filesystem->symlink("$readOnlyDir/$item", "$writeDir/$item");
                }
                continue;
            }

            // Copy all other files.
            $filesystem->copy("$readOnlyDir/$item", "$writeDir/$item");
        }

        $filesystem->touch($preparedMarker);

        $this->logToStderr(sprintf(
            'Symfony cache directory prepared in %s ms.',
            number_format((microtime(true) - $startTime) * 1000, 2)
        ));
    }

    /**
     * Even though applications should never write into it on Lambda, there are parts of Symfony
     * (like "about" CLI command) that expect the log dir exists, so we have to make sure of it.
     *
     * @see https://github.com/brefphp/symfony-bridge/issues/42
     */
    private function ensureLogDir(string $writeLogDir): void
    {
        if (! $this->isLambda() || is_dir($writeLogDir)) {
            return;
        }

        $filesystem = new Filesystem;
        $filesystem->mkdir($writeLogDir);
    }

    /**
     * Since Symfony 7.4, `cache.app` is stored in the share dir, and the Symfony skeleton sets
     * `APP_SHARE_DIR=var/share`. That directory is in the project, which is read-only on Lambda.
     *
     * Without a relative `APP_SHARE_DIR`, Symfony uses the cache dir as the share dir. The compiled
     * container then resolves it from the location of the cache dir at runtime, like `kernel.cache_dir`:
     * it points to `/tmp/cache` on Lambda even when the cache was warmed up before deploying.
     * An absolute `APP_SHARE_DIR` (for example an EFS mount) is kept.
     *
     * This applies outside Lambda too, because the container is usually compiled before deploying.
     */
    private function configureShareDir(): void
    {
        $shareDir = $_SERVER['APP_SHARE_DIR'] ?? null;
        if (! is_string($shareDir) || (new Filesystem)->isAbsolutePath($shareDir)) {
            return;
        }

        unset($_SERVER['APP_SHARE_DIR']);
    }

    /**
     * This method logs to stderr.
     *
     * It must only be used in a lambda environment since all error output will be logged.
     *
     * @param string $message The message to log
     */
    protected function logToStderr(string $message): void
    {
        file_put_contents('php://stderr', date('[c] ') . $message . PHP_EOL, FILE_APPEND);
    }
}
