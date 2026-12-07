<?php

declare(strict_types=1);

namespace BEAR\Dev\Halo;

use BEAR\AppMeta\AbstractAppMeta;
use BEAR\AppMeta\Meta;
use BEAR\Dev\FakeHalo;
use BEAR\Resource\RenderInterface;
use BEAR\Resource\ResourceInterface;
use BEAR\Resource\ResourceObject;
use MyVendor\MyProject\Injector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Ray\Di\AbstractModule;
use Ray\Di\Injector as RayInjector;

use function dirname;
use function is_dir;
use function mkdir;
use function strpos;

class HaloModuleTest extends TestCase
{
    private ResourceInterface $resource;

    protected function setUp(): void
    {
        $injector = Injector::getInstance('dev-app');
        $this->resource = $injector->getInstance(ResourceInterface::class);
    }

    protected function tearDown(): void
    {
        unset($_GET['halo']);

        parent::tearDown();
    }

    /** @return array<array<string>> */
    public static function pageProvider(): array
    {
        return [
            ['page://self/'],
            ['page://self/aop'],
        ];
    }

    #[DataProvider('pageProvider')]
    public function testModule(string $uri): void
    {
        $_GET['halo'] = '1';
        $ro = $this->resource->get($uri);
        $view = (string) $ro;
        $this->assertStringContainsString('<!-- resource:page://self/', $view);
        $this->assertStringContainsString('<!-- resource_tab_end -->', $view);
    }

    public function testEmbeddedResourcesAreFramedInsideThePage(): void
    {
        $tmpDir = dirname(__DIR__) . '/Fake/app/var/tmp/dev-twig-app';
        // TwigModule creates its cache directory but not the parent
        is_dir($tmpDir) || mkdir($tmpDir, 0777, true);
        $_GET['halo'] = '1';
        $resource = Injector::getInstance('dev-twig-app')->getInstance(ResourceInterface::class);
        $view = (string) $resource->get('page://self/shop');

        $pageStart = strpos($view, '<body class="shop"><!-- resource:page://self/shop -->');
        $pageEnd = strpos($view, "<!-- /resource:'page://self/shop' -->");
        $this->assertIsInt($pageStart);
        $this->assertIsInt($pageEnd);
        foreach (['app://self/products', 'app://self/cart', 'app://self/news'] as $uri) {
            $appStart = strpos($view, "<!-- resource:{$uri} -->");
            $this->assertIsInt($appStart, $uri);
            $this->assertGreaterThan($pageStart, $appStart, $uri);
            $this->assertLessThan($pageEnd, $appStart, $uri);
        }
    }

    public function testHaloModuleWrapsBuiltModule(): void
    {
        $appModule = new class extends AbstractModule {
            protected function configure(): void
            {
                $this->bind(RenderInterface::class)->toInstance(new class implements RenderInterface {
                    public function render(ResourceObject $ro): string
                    {
                        return '<html><head></head><body>app view</body></html>';
                    }
                });
                $this->bind(AbstractAppMeta::class)->toInstance(new Meta('MyVendor\\MyProject'));
            }
        };
        $renderer = (new RayInjector(new HaloModule($appModule)))->getInstance(RenderInterface::class);
        $this->assertInstanceOf(HaloRenderer::class, $renderer);

        $_GET['halo'] = '1';
        $view = $renderer->render(new FakeHalo());

        $this->assertStringContainsString('app view', $view);
    }
}
