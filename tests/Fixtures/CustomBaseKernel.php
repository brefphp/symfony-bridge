<?php declare(strict_types=1);

namespace Bref\SymfonyBridge\Test\Fixtures;

use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\Config\ConfigCache;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;

/**
 * A kernel provided by a framework or a CMS, with its own constructor argument.
 */
abstract class CustomBaseKernel extends Kernel
{
    use MicroKernelTrait;

    public string $context;
    public bool $containerWasCompiled = false;
    private string $projectDir;

    public function __construct(string $environment, bool $debug, string $projectDir, string $context = 'admin')
    {
        $this->projectDir = $projectDir;
        $this->context = $context;

        parent::__construct($environment, $debug);
    }

    public function getProjectDir(): string
    {
        return $this->projectDir;
    }

    public function registerBundles(): array
    {
        return [new FrameworkBundle];
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', ['secret' => 'test']);
    }

    /**
     * @param mixed $routes
     */
    protected function configureRoutes($routes): void
    {
    }

    protected function dumpContainer(ConfigCache $cache, ContainerBuilder $container, string $class, string $baseClass): void
    {
        $this->containerWasCompiled = true;

        parent::dumpContainer($cache, $container, $class, $baseClass);
    }
}
