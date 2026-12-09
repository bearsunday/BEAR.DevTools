<?php

declare(strict_types=1);

namespace BEAR\Dev\Story;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

use function array_map;
use function bin2hex;
use function chmod;
use function escapeshellarg;
use function exec;
use function file_get_contents;
use function file_put_contents;
use function glob;
use function implode;
use function mkdir;
use function putenv;
use function random_bytes;
use function realpath;
use function rmdir;
use function sort;
use function sprintf;
use function sys_get_temp_dir;
use function unlink;
use function var_export;

use const PHP_BINARY;
use const PHP_OS_FAMILY;

final class StoryScreensCliTest extends TestCase
{
    private string $tempDir = '';

    protected function setUp(): void
    {
        $this->tempDir = realpath(sys_get_temp_dir()) . '/bear-story-screens-' . bin2hex(random_bytes(4));
        mkdir($this->tempDir . '/log/html', 0777, true);
        mkdir($this->tempDir . '/public', 0777, true);
        $html = static fn (string $url, string $status, string $headers, string $h1): string => "curl -s -i '{$url}'\n\nHTTP/1.1 {$status}\n{$headers}"
            . "Content-Type: text/html; charset=utf-8\n\n<html><head><title>{$h1}</title></head><body><h1>{$h1}</h1></body></html>\n\n";
        file_put_contents(
            $this->tempDir . '/log/html/contact.log',
            $html('http://127.0.0.1:8080/', '200 OK', '', 'Top')
            . $html('http://127.0.0.1:8080/contact', '303 See Other', "Location: /contact/done\n", '')
            . $html('http://127.0.0.1:8080/contact/done', '200 OK', '', 'Done')
            . $html('http://127.0.0.1:8080/missing', '404 Not Found', '', 'Not Found'),
        );
        file_put_contents($this->tempDir . '/log/html/api.log', "curl -s -i 'http://127.0.0.1:8080/api'\n\nHTTP/1.1 200 OK\nContent-Type: application/json\n\n{}\n\n");
        file_put_contents($this->tempDir . '/public/style.css', 'h1 {}');
        file_put_contents($this->tempDir . '/public/index.php', sprintf('<?php touch(%s);', var_export($this->tempDir . '/app-ran', true)));
    }

    protected function tearDown(): void
    {
        putenv('CHROME_PATH');
        putenv('FAKE_CHROME');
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

    public function testTakesAScreenshotOfEachScreenServedAtItsOwnUrl(): void
    {
        $this->fakeChrome('shoot');
        mkdir($this->tempDir . '/log/screen/contact', 0777, true);
        file_put_contents($this->tempDir . '/log/screen/contact/09.png', 'stale');

        $result = $this->runCli();

        $this->assertSame(0, $result['exit'], $result['output']);
        $this->assertStringContainsString('Took 3 screenshots of 1 story in ' . $this->tempDir . '/log/screen', $result['output']);
        $pngs = glob($this->tempDir . '/log/screen/contact/*.png') ?: [];
        sort($pngs);
        $this->assertSame(['01.png', '02.png', '03.png'], array_map('basename', $pngs));
        $this->assertDirectoryDoesNotExist($this->tempDir . '/log/screen/api');
        $this->assertMatchesRegularExpression('#^http://127\.0\.0\.1:\d+/contact/done$#', (string) file_get_contents($this->tempDir . '/pages/02.url'));
        $this->assertStringContainsString('<h1>Done</h1>', (string) file_get_contents($this->tempDir . '/pages/02.html'));
        $this->assertStringContainsString('<h1>Not Found</h1>', (string) file_get_contents($this->tempDir . '/pages/03.html'));
    }

    public function testServesThePublicFilesWithoutRunningTheApplication(): void
    {
        $this->fakeChrome('shoot');

        $result = $this->runCli();

        $this->assertSame(0, $result['exit'], $result['output']);
        $this->assertSame('h1 {}', file_get_contents($this->tempDir . '/pages/01.css'));
        $this->assertSame('', file_get_contents($this->tempDir . '/pages/01.missing'));
        $this->assertFileDoesNotExist($this->tempDir . '/app-ran');
    }

    public function testReportsTheScreenshotsChromeDidNotWrite(): void
    {
        $this->fakeChrome('fail');

        $result = $this->runCli();

        $this->assertSame(1, $result['exit'], $result['output']);
        $this->assertStringContainsString('story-screens: could not write ' . $this->tempDir . '/log/screen/contact/01.png', $result['output']);
    }

    public function testTakesNothingWithoutChrome(): void
    {
        putenv('CHROME_PATH=' . $this->tempDir . '/no-chrome');

        $result = $this->runCli();

        $this->assertSame(0, $result['exit'], $result['output']);
        $this->assertStringContainsString('story-screens: Chrome not found, so no screenshots were taken. Set CHROME_PATH to take them.', $result['output']);
        $this->assertDirectoryDoesNotExist($this->tempDir . '/log/screen');
    }

    /**
     * A Chrome that writes a one-pixel PNG for `shoot` and nothing for `fail`
     *
     * It keeps the URL it was given, the page there, `/style.css` and `/missing.jpg` of that host in pages/<nn>.*.
     */
    private function fakeChrome(string $mode): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $this->markTestSkipped('The fake Chrome is a shell script.');
        }

        mkdir($this->tempDir . '/pages');
        $script = $this->tempDir . '/fake-chrome.php';
        file_put_contents($script, sprintf(<<<'PHP'
        <?php
        $png = '';
        foreach ($argv as $arg) {
            if (str_starts_with($arg, '--screenshot=')) {
                $png = substr($arg, 13);
            }
        }

        $url = (string) end($argv);
        $origin = (string) preg_replace('#^(https?://[^/]+).*#', '$1', $url);
        $saved = %s . '/' . basename($png, '.png');
        $get = static fn (string $url): string => (string) file_get_contents($url, false, stream_context_create(['http' => ['ignore_errors' => true]]));
        file_put_contents($saved . '.url', $url);
        file_put_contents($saved . '.html', $get($url));
        file_put_contents($saved . '.css', $get($origin . '/style.css'));
        file_put_contents($saved . '.missing', $get($origin . '/missing.jpg'));
        if (getenv('FAKE_CHROME') === 'shoot') {
            file_put_contents($png, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
        }

        PHP, var_export($this->tempDir . '/pages', true)));
        $chrome = $this->tempDir . '/chrome';
        file_put_contents($chrome, sprintf("#!/bin/sh\nexec %s %s \"\$@\"\n", escapeshellarg(PHP_BINARY), escapeshellarg($script)));
        chmod($chrome, 0755);
        putenv('CHROME_PATH=' . $chrome);
        putenv('FAKE_CHROME=' . $mode);
    }

    /** @return array{exit: int, output: string} */
    private function runCli(): array
    {
        $parts = [escapeshellarg(PHP_BINARY), escapeshellarg(__DIR__ . '/../../bin/story-screens')];
        foreach (['html-log' => '/log/html', 'screen-log' => '/log/screen', 'public' => '/public'] as $option => $dir) {
            $parts[] = escapeshellarg(sprintf('--%s=%s%s', $option, $this->tempDir, $dir));
        }

        $lines = [];
        $exit = 0;
        exec(implode(' ', $parts) . ' 2>&1', $lines, $exit);

        return ['exit' => $exit, 'output' => implode("\n", $lines)];
    }
}
