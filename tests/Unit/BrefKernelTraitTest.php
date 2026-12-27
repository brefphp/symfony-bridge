<?php declare(strict_types=1);

namespace Bref\SymfonyBridge\Test\Unit;

use Bref\SymfonyBridge\Test\Fixtures\CustomKernel;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\HttpCache\HttpCache;
use Symfony\Component\Filesystem\Filesystem;

class BrefKernelTraitTest extends TestCase
{
    private const ENVIRONMENT = 'bref_kernel_trait_test';
    private const LAMBDA_CACHE_DIR = '/tmp/cache/' . self::ENVIRONMENT;

    private string $projectDir;
    private array $server;
    /** @var string|false */
    private $lambdaTaskRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->server = $_SERVER;
        $this->lambdaTaskRoot = getenv('LAMBDA_TASK_ROOT');
        putenv('LAMBDA_TASK_ROOT');
        unset($_SERVER['APP_CACHE_DIR'], $_SERVER['APP_SHARE_DIR']);

        $this->projectDir = sys_get_temp_dir() . '/' . uniqid('bref-kernel-trait-');
        (new Filesystem)->mkdir($this->projectDir);
        (new Filesystem)->remove(self::LAMBDA_CACHE_DIR);
    }

    protected function tearDown(): void
    {
        (new Filesystem)->remove([$this->projectDir, self::LAMBDA_CACHE_DIR]);
        $_SERVER = $this->server;
        putenv($this->lambdaTaskRoot === false ? 'LAMBDA_TASK_ROOT' : "LAMBDA_TASK_ROOT=$this->lambdaTaskRoot");

        parent::tearDown();
    }

    public function testItKeepsTheConstructorOfTheParentKernel(): void
    {
        $kernel = new CustomKernel(self::ENVIRONMENT, false, $this->projectDir, 'website');

        self::assertSame('website', $kernel->context);
    }

    public function testItUsesTheCacheWarmedUpBeforeDeploying(): void
    {
        // The Symfony skeleton sets this variable
        $_SERVER['APP_SHARE_DIR'] = 'var/share';

        $kernel = new CustomKernel(self::ENVIRONMENT, false, $this->projectDir);
        $kernel->boot();
        self::assertTrue($kernel->containerWasCompiled);
        self::assertSame($this->projectDir . '/var/cache/' . self::ENVIRONMENT, $kernel->getCacheDir());

        putenv('LAMBDA_TASK_ROOT=/var/task');
        $_SERVER['APP_SHARE_DIR'] = 'var/share';

        $kernel = new CustomKernel(self::ENVIRONMENT, false, $this->projectDir);
        $kernel->boot();
        self::assertFalse($kernel->containerWasCompiled);
        $cacheDir = realpath(self::LAMBDA_CACHE_DIR);
        self::assertSame($cacheDir, $kernel->getContainer()->getParameter('kernel.cache_dir'));
        if ($kernel->getContainer()->hasParameter('kernel.share_dir')) {
            self::assertSame($cacheDir, $kernel->getContainer()->getParameter('kernel.share_dir'));
        }
    }

    /**
     * The HTTP cache of Symfony does this
     */
    public function testTheShareDirIsWritableBeforeTheKernelBoots(): void
    {
        putenv('LAMBDA_TASK_ROOT=/var/task');
        $_SERVER['APP_SHARE_DIR'] = 'var/share';

        $kernel = new CustomKernel(self::ENVIRONMENT, false, $this->projectDir);

        self::assertSame(self::LAMBDA_CACHE_DIR, $kernel->getShareDir());
    }

    public function testItUsesTheWarmedUpCacheWhenTheHttpCacheIsCreatedBeforeTheKernelBoots(): void
    {
        $kernel = new CustomKernel(self::ENVIRONMENT, false, $this->projectDir);
        new HttpCache($kernel);
        $kernel->boot();
        self::assertDirectoryExists($this->projectDir . '/var/cache/' . self::ENVIRONMENT . '/http_cache');

        putenv('LAMBDA_TASK_ROOT=/var/task');

        $kernel = new CustomKernel(self::ENVIRONMENT, false, $this->projectDir);
        new HttpCache($kernel);
        $kernel->boot();

        self::assertFalse($kernel->containerWasCompiled);
        self::assertFalse(is_link(self::LAMBDA_CACHE_DIR . '/http_cache'), 'The HTTP cache must be writable');
    }

    public function testItPreparesTheCacheDirectoryOnce(): void
    {
        (new CustomKernel(self::ENVIRONMENT, false, $this->projectDir))->boot();

        putenv('LAMBDA_TASK_ROOT=/var/task');
        (new CustomKernel(self::ENVIRONMENT, false, $this->projectDir))->boot();
        (new Filesystem)->dumpFile($this->projectDir . '/var/cache/' . self::ENVIRONMENT . '/new-file', '');
        (new CustomKernel(self::ENVIRONMENT, false, $this->projectDir))->boot();

        self::assertFileNotExists(self::LAMBDA_CACHE_DIR . '/new-file');
    }
}
