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
use function str_starts_with;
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
                    '問い合わせに受付番号が返る' => [
                        'uri' => 'page://self/form#link=self:doCreate',
                        'code' => 200,
                        'path' => '/item',
                        'body' => ['id' => 5],
                        'description' => 'Creates an item and views its detail page.',
                        'flow' => ['flow-create', 'flow-view'],
                    ],
                ];
            }

            public static function unfollowable(): array
            {
                return [
                    'missing rel' => [
                        'uri' => 'page://self/form#link=self:missing',
                        'exception' => 'LinkRelException',
                    ],
                ];
            }
        }
        PHP);

        file_put_contents($goldenDir . '/問い合わせに受付番号が返る.stree.txt', "link_request get 'page://self/form'\n└── close link_response\n");
        file_put_contents($goldenDir . '/orphan-story.stree.txt', "link_request get 'page://self/orphan'\n");
        file_put_contents($httpLogDir . '/問い合わせに受付番号が返る.log', "curl -s -i 'http://127.0.0.1:50000/form'\n\nHTTP/1.1 200 OK\n");
        file_put_contents($htmlLogDir . '/問い合わせに受付番号が返る.log', "curl -s -i 'http://127.0.0.1:50001/form'\n\n<html>```fence``` and ~~~~tilde~~~~</html>\n");

        $result = $this->runCli([
            '--out=' . $outDir,
            '--stories=' . $storiesFile,
            '--method=followable',
            '--golden=' . $goldenDir,
            '--http-log=' . $httpLogDir,
            '--html-log=' . $htmlLogDir,
            '--alps-url=https://example.test/alps.json.html?tag={flow}&tagOnly=1',
        ]);

        $this->assertSame(0, $result['exit'], $result['output']);
        $this->assertStringContainsString('Generated 3 files in ' . $outDir, $result['output']);
        $this->assertFileExists($outDir . '/index.md');
        $this->assertFileExists($outDir . '/問い合わせに受付番号が返る.md');
        $this->assertFileExists($outDir . '/orphan-story.md');

        $index = (string) file_get_contents($outDir . '/index.md');
        $this->assertTrue(str_starts_with($index, "---\ntitle: \"Story Report\"\n---\n\n# Story Report\n"));
        $this->assertStringContainsString('2 stories (2 Semantic, 1 HTTP (API), 1 HTTP (HTML))', $index);
        $this->assertStringContainsString('| Story | Start | End | Diagram | Records |', $index);
        $this->assertStringContainsString('| [問い合わせに受付番号が返る](問い合わせに受付番号が返る.md) | `/form` | `200 /item` | [`flow-create`](https://example.test/alps.json.html?tag=flow-create&tagOnly=1), [`flow-view`](https://example.test/alps.json.html?tag=flow-view&tagOnly=1) | Semantic, HTTP (API), HTTP (HTML) |', $index);
        $this->assertStringContainsString('| [orphan-story](orphan-story.md) |  |  |  | Semantic |', $index);

        $page = (string) file_get_contents($outDir . '/問い合わせに受付番号が返る.md');
        $this->assertTrue(str_starts_with($page, "---\ntitle: \"問い合わせに受付番号が返る\"\n---\n\n[Story Report](index.md)\n\n# 問い合わせに受付番号が返る\n"));
        $this->assertStringContainsString('Creates an item and views its detail page.', $page);
        $this->assertStringContainsString('- **Story URI**: `page://self/form#link=self:doCreate`', $page);
        $this->assertStringContainsString('- **Start**: `/form`', $page);
        $this->assertStringContainsString('- **End**: `200 /item`', $page);
        $this->assertStringContainsString('- **Diagram**: [`flow-create`](https://example.test/alps.json.html?tag=flow-create&tagOnly=1), [`flow-view`](https://example.test/alps.json.html?tag=flow-view&tagOnly=1)', $page);
        $this->assertStringContainsString('<details open markdown="1"><summary>Semantic Log (2 lines)</summary>', $page);
        $this->assertStringContainsString('<details markdown="1"><summary>HTTP Log (API, 1 request)</summary>', $page);
        $this->assertStringContainsString("curl -s -i 'http://127.0.0.1:50000/form'", $page);
        $this->assertStringContainsString('<details markdown="1"><summary>HTTP Log (HTML, 1 request)</summary>', $page);
        $this->assertStringContainsString("````text\n", $page);
    }

    public function testGeneratesFlatIndexWithoutEmptyColumnsWhenNoFlowsExist(): void
    {
        $goldenDir = $this->tempDir . '/golden';
        $httpLogDir = $this->tempDir . '/log/http';
        $htmlLogDir = $this->tempDir . '/log/html';
        $outDir = $this->tempDir . '/out';
        mkdir($goldenDir, 0777, true);
        mkdir($httpLogDir, 0777, true);
        mkdir($htmlLogDir, 0777, true);

        $class = 'FlatStories_' . bin2hex(random_bytes(4));
        $storiesFile = $this->tempDir . '/' . $class . '.php';
        file_put_contents($storiesFile, <<<PHP
        <?php

        declare(strict_types=1);

        namespace BEAR\\Dev\\Story\\Fixture;

        final class {$class}
        {
            public static function stories(): array
            {
                return [
                    'index follows goIndex link' => [
                        'uri' => 'page://self/index#link=self:goIndex',
                        'code' => 200,
                        'path' => '/index',
                        'body' => ['greeting' => 'Hello BEAR'],
                        'description' => 'Starts at index.',
                    ],
                ];
            }
        }
        PHP);

        file_put_contents($goldenDir . '/index-follows-goindex-link.stree.txt', "link_request get 'page://self/index'\n");
        file_put_contents($httpLogDir . '/index-follows-goindex-link.log', "curl -s -i 'http://127.0.0.1:50000/index'\n");

        $result = $this->runCli([
            '--out=' . $outDir,
            '--stories=' . $storiesFile,
            '--golden=' . $goldenDir,
            '--http-log=' . $httpLogDir,
            '--html-log=' . $htmlLogDir,
        ]);

        $this->assertSame(0, $result['exit'], $result['output']);
        $index = (string) file_get_contents($outDir . '/index.md');
        $this->assertStringContainsString('1 story (1 Semantic, 1 HTTP (API))', $index);
        $this->assertStringNotContainsString('HTML', $index);
        $this->assertStringContainsString('| Story | Start | End |', $index);
        $this->assertStringContainsString('| [index follows goIndex link](index-follows-goindex-link.md) | `/index` | `200 /index` |', $index);
    }

    public function testEscapesYamlSpecialCharsInFrontMatterTitle(): void
    {
        $goldenDir = $this->tempDir . '/golden';
        $outDir = $this->tempDir . '/out';
        mkdir($goldenDir, 0777, true);

        $class = 'YamlTitleStories_' . bin2hex(random_bytes(4));
        $storiesFile = $this->tempDir . '/' . $class . '.php';
        file_put_contents($storiesFile, <<<PHP
        <?php

        declare(strict_types=1);

        namespace BEAR\\Dev\\Story\\Fixture;

        final class {$class}
        {
            public static function stories(): array
            {
                return [
                    'checkout: "guest" \\\\ flow' => [
                        'uri' => 'page://self/cart',
                        'code' => 200,
                        'path' => '/cart',
                        'body' => [],
                    ],
                ];
            }
        }
        PHP);

        $result = $this->runCli([
            '--out=' . $outDir,
            '--stories=' . $storiesFile,
            '--golden=' . $goldenDir,
        ]);

        $this->assertSame(0, $result['exit'], $result['output']);
        $page = (string) file_get_contents($outDir . '/checkout-guest-flow.md');
        $this->assertTrue(str_starts_with($page, "---\ntitle: \"checkout: \\\"guest\\\" \\\\ flow\"\n---\n\n[Story Report](index.md)\n\n# checkout: \"guest\" \\ flow\n"));
    }

    public function testRejectsReservedIndexSlugCollision(): void
    {
        $goldenDir = $this->tempDir . '/golden';
        $outDir = $this->tempDir . '/out';
        mkdir($goldenDir, 0777, true);
        file_put_contents($goldenDir . '/index.stree.txt', "link_request get 'page://self/index'\n");

        $result = $this->runCli([
            '--out=' . $outDir,
            '--golden=' . $goldenDir,
        ]);

        $this->assertSame(1, $result['exit']);
        $this->assertStringContainsString('reserved slug "index"', $result['output']);
    }

    public function testHelpAndValidationExitCodes(): void
    {
        $help = $this->runCli(['--help']);
        $this->assertSame(0, $help['exit']);
        $this->assertStringContainsString('Usage: story-report', $help['output']);
        $this->assertStringContainsString('--method=', $help['output']);
        $this->assertStringContainsString('https://bearsunday.github.io/BEAR.DevTools/story-testing', $help['output']);

        $bad = $this->runCli(['--nope']);
        $this->assertSame(1, $bad['exit']);
        $this->assertStringContainsString('Unknown option: --nope', $bad['output']);

        $badAlps = $this->runCli(['--alps-url=https://example.test/alps.html']);
        $this->assertSame(1, $badAlps['exit']);
        $this->assertStringContainsString('--alps-url must contain {flow} placeholder', $badAlps['output']);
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
