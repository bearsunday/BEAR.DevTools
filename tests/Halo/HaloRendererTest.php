<?php

declare(strict_types=1);

namespace BEAR\Dev\Halo;

use BEAR\AppMeta\Meta;
use BEAR\Dev\FakeHalo;
use BEAR\Resource\NullRenderer;
use BEAR\Resource\RenderInterface;
use BEAR\Resource\ResourceObject;
use BEAR\Resource\Uri;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\TestCase;
use Ray\Aop\NullInterceptor;
use Ray\Di\AbstractModule;
use Ray\Di\Injector;

use function str_repeat;
use function substr;
use function substr_count;

class HaloRendererTest extends TestCase
{
    public function tearDown(): void
    {
        unset($_GET['halo']);

        parent::tearDown();
    }

    public function testNoHalo(): void
    {
        $renderer = new HaloRenderer(new NullRenderer(), new TemplateLocator(new Meta('MyVendor\MyProject')));
        $view = $renderer->render(new FakeHalo());
        $this->assertSame('', $view);
    }

    /** @return array{0:ResourceObject, 1:HaloRenderer} */
    public function testRender(): array
    {
        $_GET['halo'] = '1';
        $originalRenderer = new class implements RenderInterface
        {
            public function render(ResourceObject $ro): string
            {
                return '<html>
    <head>
        <title>Greting</title>
    </head>
    <body><h1>Greeting</h1><p>Hello World!</p></body>
</html>';
            }
        };
        $renderer = new HaloRenderer($originalRenderer, new TemplateLocator(new Meta('MyVendor\MyProject')));
        $ro = (new Injector(new class extends AbstractModule{
            protected function configure(): void
            {
                $this->bindInterceptor(
                    $this->matcher->any(),
                    $this->matcher->any(),
                    [NullInterceptor::class]
                );
                $this->bind(FakeHalo::class);
                $this->bind(RenderInterface::class)->to(NullRenderer::class);
            }
        }))->getInstance(FakeHalo::class);
        $ro->uri = new Uri('page://self/dummy');
        $view = $renderer->render($ro);
        $this->assertStringStartsWith('<html>', $view);
        $this->assertStringContainsString('<body><!-- resource:', $view);

        return [$ro, $renderer];
    }

    /** @return array<string, array{string, string}> */
    public static function bodyTagProvider(): array
    {
        return [
            'attributes' => ['<!doctype html><html><head lang="en"><title>Shop</title></head><body class="shop"><h1>Shop</h1></body></html>', '<body class="shop">'],
            '> in an attribute' => ['<html><head></head><body data-x="a>b" class="c"><h1>Shop</h1></body></html>', '<body data-x="a>b" class="c">'],
            '<body> in the head' => ['<html><head><!-- <body> --><script>var t = \'<body class="x">\';</script></head><body><h1>Shop</h1></body></html>', '</head><body>'],
            '<body> in a comment after the head' => ['<html><head></head><!-- <body class="preview"> --><body><h1>Shop</h1></body></html>', '--><body>'],
            '<body> in a script after the head' => ['<html><head></head><script>var s = \'<body class="preview">\';</script><body><h1>Shop</h1></body></html>', '</script><body>'],
            '<body> in a style after the head' => ['<html><head></head><style>/* <body id="fake"> */</style><body class="real"><h1>Shop</h1></body></html>', '<body class="real">'],
            '</head> in a head script' => ['<html><head><script>var s = \'</head><body id="fake">\';</script></head><body class="real"><h1>Shop</h1></body></html>', '<body class="real">'],
            'custom element named script-*' => ['<html><head></head><script-loader src="a"></script-loader><body class="real"><h1>Shop</h1></body></html>', '<body class="real">'],
            'empty comment <!-->' => ['<html><head></head><!--><body class="real"><p>x</p><!-- c --></body></html>', '<body class="real">'],
            'comment closed by --!>' => ['<html><head></head><!-- a --!><body class="real"><h1>Shop</h1></body></html>', '<body class="real">'],
            'large script before the body' => ['<html><head></head><script>' . str_repeat('var a = 1; ', 150000) . '</script><body class="real"><h1>Shop</h1></body></html>', '</script><body class="real">'],
            'upper case' => ['<HTML><HEAD></HEAD><BODY CLASS=X><H1>Shop</H1></BODY></HTML>', '<BODY CLASS=X>'],
            "' in an unquoted attribute" => ["<html><head></head><body data-name=O'Reilly><p>x</p></body></html>", "<body data-name=O'Reilly>"],
            '<body> in a textarea' => ['<html><head></head><textarea><body id="fake"></textarea><body class="real"><p>x</p></body></html>', '<body class="real">'],
            'vertical tab after the name' => ["<html><head></head><body\x0Bfake><body class=\"real\"><p>x</p></body></html>", '<body class="real">'],
        ];
    }

    /** @return array<string, array{string, string}> */
    public static function headEndTagProvider(): array
    {
        return [
            '</head> in an attribute' => ['<html><head><meta content="</head>"></head><body><p>x</p></body></html>', '<meta content="</head>">'],
            '</script> in a script attribute' => ['<html><head><script data-end="</script>">let x = "</head>";</script></head><body><p>x</p></body></html>', 'let x = "</head>";</script>'],
            '</head> in a processing instruction' => ['<html><head><?probe </head><meta charset=utf-8></head><body><p>x</p></body></html>', '<meta charset=utf-8>'],
            '</head> in the title' => ['<html><head><title>a</head>b</title></head><body><p>x</p></body></html>', 'b</title>'],
            '</script> in a double-escaped script' => ['<html><head><script><!-- document.write("<script></script></head>"); --></script></head><body><p>x</p></body></html>', '--></script>'],
            '</head/>' => ['<html><head><meta charset=utf-8></head/><body><p>x</p></body></html>', '<meta charset=utf-8>'],
        ];
    }

    #[DataProvider('headEndTagProvider')]
    public function testDevToolsAreInsertedBeforeHeadEndTag(string $html, string $beforeHeadEnd): void
    {
        $view = $this->renderHtml($html);

        $this->assertStringContainsString($beforeHeadEnd . "\n<!-- BEAR.Sunday dev tools -->", $view);
    }

    #[DataProvider('bodyTagProvider')]
    public function testHaloFollowsBodyTag(string $html, string $bodyTag): void
    {
        $view = $this->renderHtml($html);

        $this->assertStringStartsWith(substr($html, 0, 6), $view);
        $this->assertStringContainsString($bodyTag . '<!-- resource:page://self/shop -->', $view);
        $this->assertSame(1, substr_count($view, '<!-- resource:page://self/shop -->'));
        $this->assertSame(1, substr_count($view, '<!-- BEAR.Sunday dev tools -->'));
    }

    private function renderHtml(string $html): string
    {
        $_GET['halo'] = '1';
        $originalRenderer = new class ($html) implements RenderInterface
        {
            public function __construct(private readonly string $html)
            {
            }

            public function render(ResourceObject $ro): string
            {
                return $this->html;
            }
        };
        $renderer = new HaloRenderer($originalRenderer, new TemplateLocator(new Meta('MyVendor\MyProject')));
        $ro = new FakeHalo();
        $ro->uri = new Uri('page://self/shop');

        return $renderer->render($ro);
    }

    /** @param array{0:ResourceObject, 1:HaloRenderer} $roRenderer */
    #[Depends('testRender')]
    public function testRenderWithHaloBodyString(array $roRenderer): void
    {
        [$ro, $renderer] = $roRenderer;
        $ro->body = 'Hello World!';
        $view = $renderer->render($ro);
        $this->assertStringContainsString('<p>Hello World!</p>', $view);
    }

    /** @param array{0:ResourceObject, 1:HaloRenderer} $roRenderer */
    #[Depends('testRender')]
    public function testRenderReturnsViewWithDevTools(array $roRenderer): void
    {
        [$ro, $renderer] = $roRenderer;
        $_GET['halo'] = '1';
        $view = $renderer->render($ro);

        $this->assertStringContainsString('<!-- BEAR.Sunday dev tools -->', $view);
        $this->assertSame($ro->view, $view);
    }

    /** @param array{0:ResourceObject, 1:HaloRenderer} $roRenderer */
    #[Depends('testRender')]
    public function testDevToolsDoNotLoadStylesheetsOfTheirOwn(array $roRenderer): void
    {
        [$ro, $renderer] = $roRenderer;
        $_GET['halo'] = '1';
        $view = $renderer->render($ro);

        $this->assertStringContainsString('.halo-toolbar', $view);
        $this->assertStringNotContainsString('<link', $view);
        $this->assertStringNotContainsString('<script src=', $view);
    }

    /** @param array{0:ResourceObject, 1:HaloRenderer} $roRenderer */
    #[Depends('testRender')]
    public function testStateIsEscaped(array $roRenderer): void
    {
        [$ro, $renderer] = $roRenderer;
        $_GET['halo'] = '1';
        $ro->body = ['name' => '<script>alert(1)</script>'];
        $view = $renderer->render($ro);

        $this->assertStringNotContainsString('<script>alert(1)</script>', $view);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $view);
    }

    /** @param array{0:ResourceObject, 1:HaloRenderer} $roRenderer */
    #[Depends('testRender')]
    public function testResourceUriIsEscaped(array $roRenderer): void
    {
        [$ro, $renderer] = $roRenderer;
        $_GET['halo'] = '1';
        $ro->uri = new Uri('page://self/dummy?q=1&x=2');
        $view = $renderer->render($ro);

        $this->assertStringNotContainsString('?q=1&x=2', $view);
        $this->assertStringContainsString('?q=1&amp;x=2', $view);
    }
}
