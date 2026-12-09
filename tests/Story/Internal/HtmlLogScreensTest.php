<?php

declare(strict_types=1);

namespace BEAR\Dev\Story\Internal;

use BEAR\Dev\Http\CreateResponse;
use BEAR\Dev\Http\HrefExtractor;
use PHPUnit\Framework\TestCase;

use function array_map;
use function implode;
use function str_replace;

final class HtmlLogScreensTest extends TestCase
{
    private HtmlLogScreens $htmlLogScreens;

    protected function setUp(): void
    {
        $this->htmlLogScreens = new HtmlLogScreens(new CreateResponse(), new HrefExtractor());
    }

    public function testScreensAreTheHtmlResponsesNotFollowedToTheirLocation(): void
    {
        $screens = $this->htmlLogScreens->screens($this->log(), ['goContact', 'doSubmit', 'goApi', 'goMissing']);

        $this->assertSame(
            [
                ['01.webp', '/', 200, null],
                ['02.webp', '/contact', 200, 'goContact'],
                ['03.webp', '/contact/done', 200, 'doSubmit'],
                ['04.webp', '/missing', 404, 'goMissing'],
            ],
            array_map(static fn (array $screen): array => [$screen['file'], $screen['path'], $screen['code'], $screen['rel']], $screens),
        );
        $this->assertStringContainsString('<h1>Done</h1>', $screens[2]['html']);
    }

    public function testALogWrittenOnWindowsIsRead(): void
    {
        $log = str_replace(["\n", "'"], ["\r\n", '"'], $this->log());

        $screens = $this->htmlLogScreens->screens($log, ['goContact', 'doSubmit', 'goApi', 'goMissing']);

        $this->assertSame(
            [['/', null], ['/contact', 'goContact'], ['/contact/done', 'doSubmit'], ['/missing', 'goMissing']],
            array_map(static fn (array $screen): array => [$screen['path'], $screen['rel']], $screens),
        );
    }

    public function testA302IsNotFollowedSoTheNextRequestTakesTheNextRel(): void
    {
        $log = implode("\n\n", [
            $this->request("curl -s -i 'http://127.0.0.1:8080/'", '200 OK', [], '<html><body><h1>Top</h1></body></html>'),
            $this->request("curl -s -i 'http://127.0.0.1:8080/old'", '302 Found', ['Location: /new', 'Link: </new>; rel="goNew"; method="get"'], '<html><body>Moved</body></html>'),
            $this->request("curl -s -i 'http://127.0.0.1:8080/new'", '200 OK', [], '<html><body><h1>New</h1></body></html>'),
        ]) . "\n\n";

        $screens = $this->htmlLogScreens->screens($log, ['goOld', 'goNew']);

        $this->assertSame(
            [['/', null], ['/new', 'goNew']],
            array_map(static fn (array $screen): array => [$screen['path'], $screen['rel']], $screens),
        );
    }

    public function testLinkedPathsAreTheGetLinksOfTheLinkHeaders(): void
    {
        $this->assertSame(
            ['/contact' => ['goContact'], '/items' => ['goItems']],
            $this->htmlLogScreens->linkedPaths($this->log()),
        );
    }

    public function testLinkedPathsKeepEveryGetRelOfAPath(): void
    {
        $log = $this->request(
            "curl -s -i 'http://127.0.0.1:8080/'",
            '200 OK',
            ['Link: </shopping>; rel="goCheckoutEntry"; method="get", </shopping>; rel="goShopping"; method="get", </orders>; rel="doOrder"; method="post"'],
            '<html><body><h1>Top</h1></body></html>',
        ) . "\n\n";

        $this->assertSame(['/shopping' => ['goCheckoutEntry', 'goShopping']], $this->htmlLogScreens->linkedPaths($log));
    }

    private function log(): string
    {
        return implode("\n\n", [
            $this->request(
                "curl -s -i 'http://127.0.0.1:8080/'",
                '200 OK',
                ['Link: </contact>; rel="goContact"; method="get", </contact>; rel="doSubmit"; method="post", </items{?page}>; rel="goItems"; method="get"'],
                '<html><head><title>Top</title></head><body><h1>Top</h1></body></html>',
            ),
            $this->request(
                "curl -s -i 'http://127.0.0.1:8080/contact'",
                '200 OK',
                ['Link: </contact>; rel="goContact"; method="get"'],
                '<html><body><h1>Contact</h1></body></html>',
            ),
            $this->request(
                "curl -s -i -H 'Content-Type:application/json' -X 'POST' -d '{\n    \"name\": \"Ann\"\n}' 'http://127.0.0.1:8080/contact'",
                '201 Created',
                ['Location: /contact/done?id=1'],
                '<html><body><h1>Created</h1></body></html>',
            ),
            $this->request(
                "curl -s -i 'http://127.0.0.1:8080/contact/done?id=1'",
                '200 OK',
                [],
                '<html><body><h1>Done</h1></body></html>',
            ),
            $this->request("curl -s -i 'http://127.0.0.1:8080/api'", '200 OK', [], '{"id": 1}', 'application/json'),
            $this->request("curl -s -i 'http://127.0.0.1:8080/missing'", '404 Not Found', [], '<html><body><h1>Not Found</h1></body></html>'),
        ]) . "\n\n";
    }

    /** @param list<string> $headers */
    private function request(string $command, string $status, array $headers, string $body, string $type = 'text/html; charset=utf-8'): string
    {
        return implode("\n", [$command, '', 'HTTP/1.1 ' . $status, ...$headers, 'Content-Type: ' . $type, '', $body]);
    }
}
