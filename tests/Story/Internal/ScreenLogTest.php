<?php

declare(strict_types=1);

namespace BEAR\Dev\Story\Internal;

use BEAR\Dev\Http\CreateResponse;
use BEAR\Dev\Http\HrefExtractor;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

use function array_column;
use function array_map;
use function array_unique;
use function base64_decode;
use function bin2hex;
use function file_put_contents;
use function implode;
use function json_encode;
use function mkdir;
use function random_bytes;
use function rmdir;
use function sprintf;
use function sys_get_temp_dir;
use function unlink;

use const JSON_THROW_ON_ERROR;

/** @psalm-import-type StoryEntry from StoryDocs */
final class ScreenLogTest extends TestCase
{
    private const ONE_PIXEL_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private string $tempDir = '';

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/bear-screen-log-' . bin2hex(random_bytes(4));
        mkdir($this->tempDir . '/screen/checkout', 0777, true);
        foreach (['01', '02', '03', '04', '05', '06', '07'] as $name) {
            file_put_contents(sprintf('%s/screen/checkout/%s.png', $this->tempDir, $name), base64_decode(self::ONE_PIXEL_PNG));
        }

        $safe = static fn (string $id, string $rt, string $title = ''): array => ['id' => $id, 'type' => 'safe', 'rt' => $rt] + ($title === '' ? [] : ['title' => $title]);
        file_put_contents($this->tempDir . '/alps.json', json_encode([
            'alps' => [
                'descriptor' => [
                    ['id' => 'Top', 'title' => 'Top page'],
                    ['id' => 'CheckoutEntry', 'title' => 'Sign in or continue as a guest'],
                    ['id' => 'Shopping', 'title' => 'Shopping cart'],
                    ['id' => 'Contact', 'title' => 'Contact form'],
                    ['id' => 'Done', 'title' => 'Thank you'],
                    $safe('goTop', '#Top'),
                    $safe('goCheckoutEntry', '#CheckoutEntry'),
                    $safe('goShopping', '#Shopping'),
                    $safe('goContact', '#Contact', 'See the contact form'),
                    $safe('goMissing', '#Missing'),
                    $safe('goDone', '#Done'),
                    ['id' => 'doCheckout', 'type' => 'unsafe', 'rt' => '#Shopping', 'title' => 'Check out'],
                    ['id' => 'doSubmit', 'type' => 'unsafe', 'rt' => '#Done', 'title' => 'Send'],
                ],
            ],
        ], JSON_THROW_ON_ERROR));
    }

    protected function tearDown(): void
    {
        $entries = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->tempDir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($entries as $entry) {
            if (! ($entry instanceof SplFileInfo)) {
                continue;
            }

            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }

        rmdir($this->tempDir);
    }

    public function testEachScreenIsCaptionedWithTheStateItShows(): void
    {
        $screenLog = $this->screenLog();

        $figures = $screenLog->figures($this->entry(), $this->tempDir . '/docs', null);

        $this->assertSame(
            [
                ['/', 'Top', 'Top page', 200, null, null],
                ['/shopping', 'Shopping', 'Shopping cart', 200, 'doCheckout', 'Check out'],
                ['/contact', 'Contact', 'Contact form', 200, 'goContact', 'See the contact form'],
                ['/contact', 'Contact', 'Contact form', 400, 'doSubmit', 'Send'],
                ['/missing', null, null, 404, 'goMissing', null],
                ['/done', 'Done', 'Thank you', 200, 'goDone', null],
                ['/faq', null, null, 200, 'goFaq', null],
            ],
            array_map(static fn (array $figure): array => [$figure['path'], $figure['state'], $figure['title'], $figure['code'], $figure['rel'], $figure['relTitle']], $figures),
        );
        $this->assertSame([null], array_unique([...array_column($figures, 'stateHref'), ...array_column($figures, 'relHref')]));
        $this->assertFileExists($this->tempDir . '/docs/screens/checkout/07.png');
        $this->assertSame([], $screenLog->notices());
    }

    public function testEachDescribedStateAndRelLinksToItsDescriptor(): void
    {
        $figures = $this->screenLog()->figures($this->entry(), $this->tempDir . '/docs', '../alps.html');

        $this->assertSame(
            [
                ['../alps.html#Top', null],
                ['../alps.html#Shopping', '../alps.html#doCheckout'],
                ['../alps.html#Contact', '../alps.html#goContact'],
                ['../alps.html#Contact', '../alps.html#doSubmit'],
                [null, '../alps.html#goMissing'],
                ['../alps.html#Done', '../alps.html#goDone'],
                [null, null],
            ],
            array_map(static fn (array $figure): array => [$figure['stateHref'], $figure['relHref']], $figures),
        );
    }

    private function screenLog(): ScreenLog
    {
        return new ScreenLog(
            $this->tempDir . '/screen',
            new HtmlLogScreens(new CreateResponse(), new HrefExtractor()),
            new AlpsProfile($this->tempDir . '/alps.json'),
        );
    }

    /** @return StoryEntry */
    private function entry(): array
    {
        $request = static fn (string $command, string $status, string $headers, string $h1): string => "{$command}\n\nHTTP/1.1 {$status}\n{$headers}"
            . "Content-Type: text/html; charset=utf-8\n\n<html><body><h1>{$h1}</h1></body></html>";
        $links = 'Link: </>; rel="goTop"; method="get", </shopping>; rel="goCheckoutEntry"; method="get", '
            . '</shopping>; rel="goShopping"; method="get", </contact>; rel="goContact"; method="get"' . "\n";
        $log = implode("\n\n", [
            $request("curl -s -i 'http://127.0.0.1:8080/'", '200 OK', $links, 'Top'),
            $request("curl -s -i -X 'POST' 'http://127.0.0.1:8080/checkout'", '303 See Other', "Location: /shopping\n", ''),
            $request("curl -s -i 'http://127.0.0.1:8080/shopping'", '200 OK', '', 'Cart'),
            $request("curl -s -i 'http://127.0.0.1:8080/contact'", '200 OK', '', 'Contact'),
            $request("curl -s -i -X 'POST' 'http://127.0.0.1:8080/contact'", '400 Bad Request', '', 'Contact'),
            $request("curl -s -i 'http://127.0.0.1:8080/missing'", '404 Not Found', '', 'Not Found'),
            $request("curl -s -i 'http://127.0.0.1:8080/done'", '200 OK', '', 'Done'),
            $request("curl -s -i 'http://127.0.0.1:8080/faq'", '200 OK', '', 'FAQ'),
        ]) . "\n\n";
        $stree = implode("\n", array_map(
            static fn (int $i, string $rel): string => sprintf('├── links[%d]: self:%s', $i, $rel),
            [0, 1, 2, 3, 4, 5],
            ['doCheckout', 'goContact', 'doSubmit', 'goMissing', 'goDone', 'goFaq'],
        ));

        return [
            'title' => 'Checkout',
            'slug' => 'checkout',
            'uri' => null,
            'code' => null,
            'path' => null,
            'description' => '',
            'flows' => [],
            'notes' => [],
            'stree' => $stree,
            'httpLog' => null,
            'htmlLog' => $log,
        ];
    }
}
