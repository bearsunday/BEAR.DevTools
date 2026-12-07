<?php

declare(strict_types=1);

namespace BEAR\Dev\Story;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

use function bin2hex;
use function dirname;
use function escapeshellarg;
use function exec;
use function file_get_contents;
use function file_put_contents;
use function implode;
use function is_dir;
use function mkdir;
use function random_bytes;
use function rmdir;
use function sys_get_temp_dir;
use function unlink;

use const PHP_BINARY;

final class StoryReportCliTest extends TestCase
{
    private string $tempDir = '';

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/bear-story-report-' . bin2hex(random_bytes(4));
        mkdir($this->tempDir, 0777, true);
    }

    protected function tearDown(): void
    {
        if ($this->tempDir === '' || ! is_dir($this->tempDir)) {
            return;
        }

        $entries = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->tempDir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($entries as $entry) {
            if (! $entry instanceof SplFileInfo) {
                continue;
            }

            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }

        rmdir($this->tempDir);
    }

    public function testGeneratesIndexAndPerStoryReportsWithAlpsStreeHttpAndHtmlLogs(): void
    {
        $goldenDir = $this->tempDir . '/golden';
        $httpLogDir = $this->tempDir . '/log/http';
        $htmlLogDir = $this->tempDir . '/log/html';
        $outDir = $this->tempDir . '/out';
        mkdir($goldenDir, 0777, true);
        mkdir($httpLogDir, 0777, true);
        mkdir($htmlLogDir, 0777, true);

        $class = 'ReportStories_' . bin2hex(random_bytes(4));
        $storiesFile = $this->tempDir . '/' . $class . '.php';
        file_put_contents($storiesFile, <<<PHP
        <?php

        declare(strict_types=1);

        namespace BEAR\\Dev\\Story\\Fixture;

        final class {$class}
        {
            public static function followable(): array
            {
                return [
                    'create and view item' => [
                        'uri' => 'page://self/form#link=self:doCreate',
                        'code' => 200,
                        'path' => '/item',
                        'body' => ['id' => 5],
                        'description' => 'Creates an item and views its detail page.',
                        'flow' => ['flow-create', 'flow-view'],
                    ],
                ];
            }
        }
        PHP);

        file_put_contents($goldenDir . '/create-and-view-item.stree.txt', "link_request get 'page://self/form'\n└── close link_response\n");
        file_put_contents($goldenDir . '/orphan-story.stree.txt', "link_request get 'page://self/orphan'\n");
        file_put_contents($httpLogDir . '/create-and-view-item.log', "curl -s -i 'http://127.0.0.1:50000/form'\n\nHTTP/1.1 200 OK\n");
        file_put_contents($htmlLogDir . '/create-and-view-item.log', "curl -s -i 'http://127.0.0.1:50001/form'\n\n<html>```fence```</html>\n");

        $result = $this->runCli([
            '--out=' . $outDir,
            '--stories=' . $storiesFile,
            '--golden=' . $goldenDir,
            '--http-log=' . $httpLogDir,
            '--html-log=' . $htmlLogDir,
            '--alps-url=https://example.test/alps.json.html?tag={flow}&tagOnly=1',
        ]);

        $this->assertSame(0, $result['exit'], $result['output']);
        $this->assertFileExists($outDir . '/index.md');
        $this->assertFileExists($outDir . '/create-and-view-item.md');
        $this->assertFileExists($outDir . '/orphan-story.md');

        $index = (string) file_get_contents($outDir . '/index.md');
        $this->assertStringContainsString('2 stories (2 stree, 1 HTTP, 1 HTML)', $index);
        $this->assertStringContainsString('[create and view item](create-and-view-item.md)', $index);
        $this->assertStringContainsString('`stree` `HTTP` `HTML`', $index);
        $this->assertStringContainsString('[orphan-story](orphan-story.md)', $index);

        $page = (string) file_get_contents($outDir . '/create-and-view-item.md');
        $this->assertStringContainsString('# create and view item', $page);
        $this->assertStringContainsString('Creates an item and views its detail page.', $page);
        $this->assertStringContainsString('[`flow-create`](https://example.test/alps.json.html?tag=flow-create&tagOnly=1)', $page);
        $this->assertStringContainsString('[`flow-view`](https://example.test/alps.json.html?tag=flow-view&tagOnly=1)', $page);
        $this->assertStringContainsString('<details open><summary>Semantic Log (stree)</summary>', $page);
        $this->assertStringContainsString('<details><summary>HTTP Log</summary>', $page);
        $this->assertStringContainsString("curl -s -i 'http://127.0.0.1:50000/form'", $page);
        $this->assertStringContainsString('<details><summary>HTML Log</summary>', $page);
        $this->assertStringContainsString('~~~~http', $page);
    }

    public function testHelpAndUnknownOptionExitCodes(): void
    {
        $help = $this->runCli(['--help']);
        $this->assertSame(0, $help['exit']);
        $this->assertStringContainsString('Usage: story-report', $help['output']);
        $this->assertStringContainsString('https://bearsunday.github.io/BEAR.DevTools/story-testing', $help['output']);

        $bad = $this->runCli(['--nope']);
        $this->assertSame(1, $bad['exit']);
        $this->assertStringContainsString('Unknown option: --nope', $bad['output']);
    }

    /**
     * @param list<string> $args
     *
     * @return array{exit: int, output: string}
     */
    private function runCli(array $args): array
    {
        $bin = dirname(__DIR__, 2) . '/bin/story-report';
        $parts = [escapeshellarg(PHP_BINARY), escapeshellarg($bin)];
        foreach ($args as $arg) {
            $parts[] = escapeshellarg($arg);
        }

        $lines = [];
        $exit = 0;
        exec(implode(' ', $parts) . ' 2>&1', $lines, $exit);

        return ['exit' => $exit, 'output' => implode("\n", $lines)];
    }
}
