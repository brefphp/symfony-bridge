<?php declare(strict_types=1);

namespace Bref\SymfonyBridge\Test\Unit;

use Bref\SymfonyBridge\BrefSymfonyBridgeBundle;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Controller\ControllerReference;
use Symfony\Component\HttpKernel\Fragment\InlineFragmentRenderer;
use Symfony\Component\HttpKernel\Kernel;

class ClientIpListenerTest extends TestCase
{
    private const FORGED_IP = '1.2.3.4';
    private const CLIENT_IP = '203.0.113.10';

    private string $projectDir;

    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir() . '/' . uniqid('bref-client-ip-', true);
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    }

    protected function tearDown(): void
    {
        unset($_SERVER['REMOTE_ADDR']);
        Request::setTrustedProxies([], Request::HEADER_X_FORWARDED_FOR);
        (new Filesystem)->remove($this->projectDir);
    }

    /**
     * @dataProvider recommendedTrustedProxies
     */
    public function test clients cannot choose their IP address(string $trustedProxies)
    {
        self::assertSame(self::CLIENT_IP, $this->clientIp($trustedProxies, [
            'BREF_CLIENT_IP' => self::CLIENT_IP,
            'HTTP_X_FORWARDED_FOR' => self::FORGED_IP,
        ]));
    }

    public function recommendedTrustedProxies(): array
    {
        return [['127.0.0.1'], ['REMOTE_ADDR'], ['127.0.0.1,REMOTE_ADDR']];
    }

    public function test clients cannot choose their IP address without FPM()
    {
        // Without PHP-FPM, REMOTE_ADDR is the source IP address of the request
        $_SERVER['REMOTE_ADDR'] = self::CLIENT_IP;

        self::assertSame(self::CLIENT_IP, $this->clientIp('REMOTE_ADDR', [
            'REMOTE_ADDR' => self::CLIENT_IP,
            'BREF_CLIENT_IP' => self::CLIENT_IP,
            'HTTP_X_FORWARDED_FOR' => self::FORGED_IP,
        ]));
    }

    public function test clients cannot choose their IP address in fragments()
    {
        self::assertSame(self::CLIENT_IP, $this->clientIp('127.0.0.1', [
            'BREF_CLIENT_IP' => self::CLIENT_IP,
            'HTTP_X_FORWARDED_FOR' => self::FORGED_IP,
        ], 'kernel::showIpInFragment'));
    }

    public function test applications can trust other proxies()
    {
        self::assertSame(self::CLIENT_IP, $this->clientIp('127.0.0.1,198.51.100.0/24', [
            'BREF_CLIENT_IP' => '198.51.100.7',
            'HTTP_X_FORWARDED_FOR' => self::FORGED_IP . ', ' . self::CLIENT_IP . ', 198.51.100.7',
        ]));
    }

    public function test applications that trust no proxy are not changed()
    {
        self::assertSame('127.0.0.1', $this->clientIp('', [
            'BREF_CLIENT_IP' => self::CLIENT_IP,
            'HTTP_X_FORWARDED_FOR' => self::FORGED_IP,
        ]));
    }

    public function test the header is used when Bref does not know the IP address()
    {
        self::assertSame(self::CLIENT_IP, $this->clientIp('127.0.0.1', [
            'HTTP_X_FORWARDED_FOR' => self::CLIENT_IP,
        ]));
    }

    private function clientIp(string $trustedProxies, array $server, string $controller = 'kernel::showIp'): string
    {
        $kernel = new class($this->projectDir, $trustedProxies) extends Kernel {
            use MicroKernelTrait;

            private string $directory;
            private string $trustedProxies;

            public function __construct(string $directory, string $trustedProxies)
            {
                $this->directory = $directory;
                $this->trustedProxies = $trustedProxies;
                parent::__construct('test_' . md5($trustedProxies), false);
            }

            public function getProjectDir(): string
            {
                return $this->directory;
            }

            public function registerBundles(): iterable
            {
                return [new FrameworkBundle, new BrefSymfonyBridgeBundle];
            }

            public function registerContainerConfiguration(LoaderInterface $loader): void
            {
                $loader->load(function (ContainerBuilder $container) {
                    $container->register('kernel', self::class)->setSynthetic(true)->setPublic(true)->addTag('controller.service_arguments');
                    $container->loadFromExtension('framework', [
                        'secret' => 'test',
                        'http_method_override' => false,
                        'trusted_proxies' => $this->trustedProxies,
                        'trusted_headers' => ['x-forwarded-for'],
                    ]);
                });
            }

            public function showIp(Request $request): Response
            {
                return new Response((string) $request->getClientIp());
            }

            public function showIpInFragment(Request $request): Response
            {
                $renderer = new InlineFragmentRenderer($this);

                return $renderer->render(new ControllerReference('kernel::showIp'), $request);
            }
        };

        $request = Request::create('/', 'GET', [], [], [], $server + ['REMOTE_ADDR' => '127.0.0.1']);
        $request->attributes->set('_controller', $controller);

        return (string) $kernel->handle($request, 1, false)->getContent();
    }
}
