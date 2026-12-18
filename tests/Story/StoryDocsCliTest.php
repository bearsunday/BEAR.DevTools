<?php

declare(strict_types=1);

namespace BEAR\Dev\Story;

use MyVendor\MyProject\Resource\App\News;
use MyVendor\MyProject\Resource\Page\Form;
use MyVendor\MyProject\Resource\Page\Index;
use MyVendor\MyProject\Resource\Page\Item;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionMethod;
use SplFileInfo;

use function base64_decode;
use function bin2hex;
use function dirname;
use function escapeshellarg;
use function exec;
use function file_get_contents;
use function file_put_contents;
use function implode;
use function is_dir;
use function json_encode;
use function mkdir;
use function random_bytes;
use function rawurlencode;
use function realpath;
use function rmdir;
use function sprintf;
use function str_replace;
use function str_starts_with;
use function substr_count;
use function sys_get_temp_dir;
use function unlink;
use function var_export;

use const JSON_THROW_ON_ERROR;
use const PHP_BINARY;

final class StoryDocsCliTest extends TestCase
{
    private const ONE_PIXEL_WEBP = 'UklGRhwAAABXRUJQVlA4TA8AAAAvAAAAEAcQ0f/+BSKi/wEA';

    private string $tempDir = '';

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/bear-story-docs-' . bin2hex(random_bytes(4));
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

    public function testGeneratesIndexAndPerStoryDocsWithAlpsStreeHttpAndHtmlLogs(): void
    {
        $goldenDir = $this->tempDir . '/golden';
        $httpLogDir = $this->tempDir . '/log/http';
        $htmlLogDir = $this->tempDir . '/log/html';
        $outDir = $this->tempDir . '/out';
        mkdir($goldenDir, 0777, true);
        mkdir($httpLogDir, 0777, true);
        mkdir($htmlLogDir, 0777, true);

        $class = 'DocsStories_' . bin2hex(random_bytes(4));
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

        file_put_contents(
            $goldenDir . '/問い合わせに受付番号が返る.stree.txt',
            "link_request get 'page://self/form'\n├── resource_request get 'page://self/form'\n├── resource_request post 'page://self/confirm'\n├── resource_request post 'page://self/save'\n├── resource_request get 'page://self/item'\n└── close link_response\n",
        );
        file_put_contents(
            $goldenDir . '/orphan-story.stree.txt',
            "link_request get 'page://self/a'\n├── resource_request get 'page://self/a'\n├── resource_request get 'page://self/b'\n├── resource_request get 'page://self/c'\n",
        );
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
            '--alps-embed',
        ]);

        $this->assertSame(0, $result['exit'], $result['output']);
        $this->assertStringContainsString('Generated 3 files in ' . $outDir, $result['output']);
        $this->assertFileExists($outDir . '/index.md');
        $this->assertFileExists($outDir . '/問い合わせに受付番号が返る.md');
        $this->assertFileExists($outDir . '/orphan-story.md');

        $index = (string) file_get_contents($outDir . '/index.md');
        $this->assertTrue(str_starts_with($index, "---\ntitle: \"Story Docs\"\n---\n\n# Story Docs\n"));
        $this->assertStringContainsString('Story (2) · Flow (2)', $index);
        $this->assertStringContainsString("| Story | Flow |\n| --- | --- |", $index);
        $this->assertStringContainsString('| **flow-create** [↗](https://example.test/alps.json.html?tag=flow-create&tagOnly=1 "ALPS Diagram") | |', $index);
        $this->assertStringContainsString('| [問い合わせに受付番号が返る](問い合わせに受付番号が返る.md) | /form<br>/confirm (2)<br>/item `200` |', $index);
        $this->assertStringContainsString('| **Untagged** | |', $index);
        $this->assertStringContainsString('| [orphan-story](orphan-story.md) | /a<br>/b (1)<br>/c |', $index);

        $page = (string) file_get_contents($outDir . '/問い合わせに受付番号が返る.md');
        $this->assertTrue(str_starts_with($page, "---\ntitle: \"問い合わせに受付番号が返る\"\n---\n\n[Story Docs](index.md)\n\n# 問い合わせに受付番号が返る\n"));
        $this->assertStringContainsString('Creates an item and views its detail page.', $page);
        $this->assertStringContainsString(
            "Creates an item and views its detail page.\n\n"
            . "**Diagram**\n\n[`flow-create`](https://example.test/alps.json.html?tag=flow-create&tagOnly=1), [`flow-view`](https://example.test/alps.json.html?tag=flow-view&tagOnly=1)\n\n"
            . '<iframe src="https://example.test/alps.json.html?tag=flow-create,flow-view&amp;tagOnly=1&amp;embed=1" title="ALPS Diagram: flow-create, flow-view" loading="lazy" style="display:block;width:100%;height:120px;border:0;margin-bottom:16px"></iframe>'
            . "\n\n**Flow**\n\n/form<br>\n/confirm<br>\n/save<br>\n/item `200`\n\n"
            . "**Story URI**\n\n```text\npage://self/form#link=self:doCreate\n```\n\n"
            . '<details open markdown="1"><summary>Semantic Log (6 lines)</summary>',
            $page,
        );
        $this->assertStringNotContainsString('**Start**', $page);
        $this->assertStringNotContainsString('- **', $page);
        $this->assertStringContainsString('<details markdown="1"><summary>HTTP Log (API, 1 request)</summary>', $page);
        $this->assertStringContainsString("curl -s -i 'http://127.0.0.1:50000/form'", $page);
        $this->assertStringContainsString('<details markdown="1"><summary>HTTP Log (HTML, 1 request)</summary>', $page);
        $this->assertStringContainsString("````text\n", $page);

        $orphan = (string) file_get_contents($outDir . '/orphan-story.md');
        $this->assertStringContainsString("**Flow**\n\n/a<br>\n/b<br>\n/c\n", $orphan);
        $this->assertStringNotContainsString('**Diagram**', $orphan);
        $this->assertStringNotContainsString('<iframe', $orphan);
    }

    public function testShowsTheAlpsDiagramsOfTheAlpsDirectoryAsImages(): void
    {
        $goldenDir = $this->tempDir . '/golden';
        $alpsDir = $this->tempDir . '/docs';
        $outDir = $alpsDir . '/stories';
        mkdir($goldenDir, 0777, true);
        mkdir($alpsDir, 0777, true);
        foreach (['alps.svg', 'alps.html', 'alps.flow-create.svg'] as $file) {
            file_put_contents($alpsDir . '/' . $file, '');
        }

        $class = 'ImageStories_' . bin2hex(random_bytes(4));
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
                    'two flows' => [
                        'uri' => 'page://self/form#link=self:doCreate',
                        'code' => 200,
                        'path' => '/form',
                        'body' => [],
                        'description' => 'Creates an item.',
                        'flow' => ['flow-create', 'flow-view'],
                    ],
                    'untagged' => [
                        'uri' => 'page://self/form',
                        'code' => 200,
                        'path' => '/form',
                        'body' => [],
                    ],
                ];
            }
        }
        PHP);
        file_put_contents($goldenDir . '/two-flows.stree.txt', "link_request get 'page://self/form'\n├── resource_request get 'page://self/form'\n");
        file_put_contents($goldenDir . '/untagged.stree.txt', "link_request get 'page://self/form'\n├── resource_request get 'page://self/form'\n");

        $args = ['--out=' . $outDir, '--stories=' . $storiesFile, '--golden=' . $goldenDir, '--alps=' . $alpsDir];

        $linked = $this->runCli([...$args, '--alps-url=https://example.test/alps.html?tag={flow}&tagOnly=1']);

        $this->assertSame(0, $linked['exit'], $linked['output']);
        $this->assertStringContainsString(
            "# Story Docs\n\n[![ALPS Diagram](../alps.svg)](../alps.html)\n\nStory (2)",
            (string) file_get_contents($outDir . '/index.md'),
        );
        $page = (string) file_get_contents($outDir . '/two-flows.md');
        $this->assertStringContainsString(
            "**Diagram**\n\n[`flow-create`](https://example.test/alps.html?tag=flow-create&tagOnly=1), [`flow-view`](https://example.test/alps.html?tag=flow-view&tagOnly=1)\n\n"
            . "[![ALPS Diagram: flow-create](../alps.flow-create.svg)](https://example.test/alps.html?tag=flow-create&tagOnly=1)\n\n"
            . "**Flow**\n",
            $page,
        );
        $this->assertStringNotContainsString('<iframe', $page);
        $this->assertStringNotContainsString('![', (string) file_get_contents($outDir . '/untagged.md'));

        unlink($alpsDir . '/alps.html');
        $plain = $this->runCli($args);

        $this->assertSame(0, $plain['exit'], $plain['output']);
        $this->assertStringContainsString('[![ALPS Diagram](../alps.svg)](../alps.svg)', (string) file_get_contents($outDir . '/index.md'));
        $this->assertStringContainsString(
            "**Diagram**\n\n`flow-create`, `flow-view`\n\n"
            . "[![ALPS Diagram: flow-create](../alps.flow-create.svg)](../alps.flow-create.svg)\n\n**Flow**\n",
            (string) file_get_contents($outDir . '/two-flows.md'),
        );

        $embedded = $this->runCli([...$args, '--alps-url=https://example.test/alps.html?tag={flow}', '--alps-embed']);

        $this->assertSame(0, $embedded['exit'], $embedded['output']);
        $page = (string) file_get_contents($outDir . '/two-flows.md');
        $this->assertStringContainsString('<iframe', $page);
        $this->assertStringNotContainsString('![ALPS Diagram: ', $page);
        $this->assertStringContainsString(
            '[![ALPS Diagram](../alps.svg)](../alps.svg)',
            (string) file_get_contents($outDir . '/index.md'),
        );
    }

    public function testFindsTheAlpsDiagramsInAnyDirectory(): void
    {
        $goldenDir = $this->tempDir . '/golden';
        $outDir = $this->tempDir . '/out';
        $publicDir = $this->tempDir . '/public docs';
        mkdir($goldenDir, 0777, true);
        mkdir($outDir, 0777, true);
        mkdir($publicDir, 0777, true);
        file_put_contents($outDir . '/alps.svg', '');
        file_put_contents($publicDir . '/alps.svg', '');
        file_put_contents($goldenDir . '/plain.stree.txt', "link_request get 'page://self/'\n");
        $args = ['--out=' . $outDir, '--golden=' . $goldenDir];

        $same = $this->runCli([...$args, '--alps=' . $outDir]);

        $this->assertSame(0, $same['exit'], $same['output']);
        $this->assertStringContainsString('[![ALPS Diagram](alps.svg)](alps.svg)', (string) file_get_contents($outDir . '/index.md'));

        $sibling = $this->runCli([...$args, '--alps=' . $publicDir . '/']);

        $this->assertSame(0, $sibling['exit'], $sibling['output']);
        $this->assertStringContainsString('[![ALPS Diagram](../public%20docs/alps.svg)](../public%20docs/alps.svg)', (string) file_get_contents($outDir . '/index.md'));

        $missing = $this->runCli([...$args, '--alps=' . $this->tempDir . '/none']);

        $this->assertSame(0, $missing['exit'], $missing['output']);
        $this->assertStringContainsString("# Story Docs\n\nStory (1)", (string) file_get_contents($outDir . '/index.md'));
    }

    public function testListsTheTransitionsNoGoldenFollows(): void
    {
        $goldenDir = $this->tempDir . '/golden';
        $alpsDir = $this->tempDir . '/docs';
        $outDir = $alpsDir . '/stories';
        mkdir($goldenDir, 0777, true);
        mkdir($alpsDir, 0777, true);
        file_put_contents($alpsDir . '/alps.json', json_encode([
            'alps' => [
                'descriptor' => [
                    ['id' => 'Item', 'title' => 'Item page'],
                    ['id' => 'goItem', 'type' => 'safe', 'rt' => '#Item'],
                    ['id' => 'doBuy', 'type' => 'unsafe', 'rt' => '#Item'],
                    ['id' => 'goTop', 'type' => 'safe', 'rt' => '#Item', 'title' => "Back to\nthe top"],
                ],
            ],
        ], JSON_THROW_ON_ERROR));
        $response = static fn (string $method, string $uri, int $code): string => "├── resource_request {$method} '{$uri}'\n│   └── close resource_response\n│       ├── code: {$code}\n";
        file_put_contents(
            $goldenDir . '/sold-out.stree.txt',
            "link_request get 'page://self/index#link=self:goItem,self:doBuy,self:goTop'\n"
            . "├── links[0]: self:goItem\n├── links[1]: self:doBuy\n├── links[2]: self:goTop\n"
            . $response('get', 'page://self/index', 200) . $response('get', 'page://self/item', 200) . $response('post', 'page://self/item', 409)
            . "└── close link_response\n    ├── code: 409\n",
        );
        file_put_contents(
            $goldenDir . '/browse.stree.txt',
            "link_request get 'page://self/index#link=self:goItem'\n├── links[0]: self:goItem\n"
            . $response('get', 'page://self/index', 200) . $response('get', 'page://self/item', 200)
            . "└── close link_response\n    ├── code: 200\n",
        );
        $args = ['--out=' . $outDir, '--golden=' . $goldenDir, '--alps=' . $alpsDir];

        $plain = $this->runCli($args);

        $this->assertSame(0, $plain['exit'], $plain['output']);
        $this->assertStringEndsWith("\n\n## Unfollowed Transitions (2)\n\n- `doBuy`\n- `goTop` Back to the top\n", (string) file_get_contents($outDir . '/index.md'));

        file_put_contents($alpsDir . '/alps.html', '');
        $linked = $this->runCli($args);

        $this->assertSame(0, $linked['exit'], $linked['output']);
        $this->assertStringEndsWith("\n- [`goTop`](../alps.html#goTop) Back to the top\n", (string) file_get_contents($outDir . '/index.md'));
    }

    public function testListsNotesUnderTheDescription(): void
    {
        $goldenDir = $this->tempDir . '/golden';
        $outDir = $this->tempDir . '/out';
        mkdir($goldenDir, 0777, true);

        $class = 'NotesStories_' . bin2hex(random_bytes(4));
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
                    'with notes' => [
                        'uri' => 'page://self/cart#link=self:doAdd',
                        'code' => 200,
                        'path' => '/cart',
                        'body' => [],
                        'description' => 'Adds an item.',
                        'flow' => 'flow-cart',
                        'notes' => ['role' => 'Guest', 'help' => '[Cart help](https://example.test/help/cart)'],
                    ],
                    'without notes' => [
                        'uri' => 'page://self/cart',
                        'code' => 200,
                        'path' => '/cart',
                        'body' => [],
                        'description' => 'Views the cart.',
                    ],
                ];
            }
        }
        PHP);
        file_put_contents($goldenDir . '/with-notes.stree.txt', "link_request get 'page://self/cart'\n");
        file_put_contents($goldenDir . '/without-notes.stree.txt', "link_request get 'page://self/cart'\n");

        $result = $this->runCli(['--out=' . $outDir, '--stories=' . $storiesFile, '--golden=' . $goldenDir]);

        $this->assertSame(0, $result['exit'], $result['output']);
        $this->assertStringContainsString(
            "Adds an item.\n\n**Notes**\n\n- **role**: Guest\n- **help**: [Cart help](https://example.test/help/cart)\n\n**Tag**\n",
            (string) file_get_contents($outDir . '/with-notes.md'),
        );
        $this->assertStringNotContainsString('**Notes**', (string) file_get_contents($outDir . '/without-notes.md'));
        $this->assertStringNotContainsString('Guest', (string) file_get_contents($outDir . '/index.md'));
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

        file_put_contents(
            $goldenDir . '/index-follows-goindex-link.stree.txt',
            "link_request get 'page://self/index'\n├── resource_request get 'page://self/index'\n├── resource_request get 'page://self/middle'\n├── resource_request get 'page://self/index'\n",
        );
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
        $this->assertStringContainsString('Story (1)', $index);
        $this->assertStringNotContainsString('Flow (', $index);
        $this->assertStringContainsString("| Story | Flow |\n| --- | --- |", $index);
        $this->assertStringNotContainsString('**Untagged**', $index);
        $this->assertStringContainsString('| [index follows goIndex link](index-follows-goindex-link.md) | /<br>/middle (1)<br>/ `200` |', $index);
    }

    public function testFlowColumnKeepsUnmatchedPathsAndFlowIdsStayStrings(): void
    {
        $goldenDir = $this->tempDir . '/golden';
        $outDir = $this->tempDir . '/out';
        mkdir($goldenDir, 0777, true);

        $class = 'EdgeStories_' . bin2hex(random_bytes(4));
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
                    'first [item]' => [
                        'uri' => 'page://self/#link=self:goItem',
                        'code' => 200,
                        'path' => '/items[0]',
                        'body' => [],
                        'flow' => ['2024', '2024'],
                    ],
                    'second' => [
                        'uri' => 'page://self/b#link=self:next,self:back',
                        'code' => 200,
                        'path' => '/b',
                        'body' => [],
                        'flow' => 'flow-b',
                    ],
                ];
            }
        }
        PHP);
        file_put_contents(
            $goldenDir . '/first-item.stree.txt',
            "link_request get 'page://self/'\n├── resource_request get 'page://self/index'\n├── resource_request post 'page://self/save'\n└── close link_response\n",
        );
        file_put_contents(
            $goldenDir . '/second.stree.txt',
            "link_request get 'page://self/b#link=self:next,self:back'\n├── resource_request get 'page://self/b'\n├── resource_request get 'page://self/o'\\''reilly' ← tests/Story/LinkStories.php:12\n└── resource_request get 'page://self/b'\n",
        );

        $result = $this->runCli([
            '--out=' . $outDir,
            '--stories=' . $storiesFile,
            '--golden=' . $goldenDir,
            '--alps-url=https://example.test/a.html?tag={flow}&noembed=0#diagram',
            '--alps-embed',
        ]);

        $this->assertSame(0, $result['exit'], $result['output']);
        $index = (string) file_get_contents($outDir . '/index.md');
        $this->assertStringContainsString('Story (2) · Flow (2)', $index);
        $this->assertStringContainsString('| **2024** [↗](https://example.test/a.html?tag=2024&noembed=0#diagram "ALPS Diagram") | |', $index);
        $this->assertStringContainsString('| **flow-b** [↗](https://example.test/a.html?tag=flow-b&noembed=0#diagram "ALPS Diagram") | |', $index);
        $firstRow = '| [first \\[item\\]](first-item.md) | /<br>/save (1)<br>/items\\[0\\] `200` |';
        $this->assertSame(1, substr_count($index, $firstRow), $index);
        $this->assertStringContainsString("| [second](second.md) | /b<br>/o\\'reilly (1)<br>/b `200` |", $index);

        $page = (string) file_get_contents($outDir . '/first-item.md');
        $this->assertStringContainsString('<iframe src="https://example.test/a.html?tag=2024&amp;noembed=0&amp;embed=1#diagram" title="ALPS Diagram: 2024"', $page);

        $plain = $this->runCli([
            '--out=' . $outDir,
            '--stories=' . $storiesFile,
            '--golden=' . $goldenDir,
        ]);
        $this->assertSame(0, $plain['exit'], $plain['output']);
        $this->assertStringContainsString("| **2024** | |\n" . $firstRow, (string) file_get_contents($outDir . '/index.md'));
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
        $this->assertTrue(str_starts_with($page, "---\ntitle: \"checkout: \\\"guest\\\" \\\\ flow\"\n---\n\n[Story Docs](index.md)\n\n# checkout: \"guest\" \\ flow\n"));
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
        $this->assertStringContainsString('Usage: story-docs', $help['output']);
        $this->assertStringContainsString('--method=', $help['output']);
        $this->assertStringContainsString('https://bearsunday.github.io/BEAR.DevTools/story-testing', $help['output']);

        $bad = $this->runCli(['--nope']);
        $this->assertSame(1, $bad['exit']);
        $this->assertStringContainsString('Unknown option: --nope', $bad['output']);

        $badAlps = $this->runCli(['--alps-url=https://example.test/alps.html']);
        $this->assertSame(1, $badAlps['exit']);
        $this->assertStringContainsString('--alps-url must contain {flow} placeholder', $badAlps['output']);

        $badEmbed = $this->runCli(['--alps-embed']);
        $this->assertSame(1, $badEmbed['exit']);
        $this->assertStringContainsString('--alps-embed requires --alps-url', $badEmbed['output']);
    }

    public function testFlowColumnTreatsIndexAndRootAsTheSamePage(): void
    {
        $goldenDir = $this->tempDir . '/golden';
        $outDir = $this->tempDir . '/out';
        mkdir($goldenDir, 0777, true);

        $class = 'RootStories_' . bin2hex(random_bytes(4));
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
                    'index to root' => [
                        'uri' => 'page://self/index#link=self:goMiddle,self:goRoot',
                        'code' => 200,
                        'path' => '/',
                        'body' => [],
                        'flow' => 'f',
                    ],
                    'root to index' => [
                        'uri' => 'page://self/#link=self:goX,self:goIndex',
                        'code' => 200,
                        'path' => '/index',
                        'body' => [],
                        'flow' => 'f',
                    ],
                    'root alias in between' => [
                        'uri' => 'page://self/a#link=self:goIndex,self:goRoot,self:goB',
                        'code' => 200,
                        'path' => '/b',
                        'body' => [],
                        'flow' => 'f',
                    ],
                    'directory to item' => [
                        'uri' => 'page://self/blog/#link=self:goItem',
                        'code' => 200,
                        'path' => '/item',
                        'body' => [],
                        'flow' => 'f',
                    ],
                    'directory before its snapshot' => [
                        'uri' => 'page://self/blog/',
                        'code' => 200,
                        'path' => '/blog/index',
                        'body' => [],
                        'flow' => 'f',
                    ],
                ];
            }
        }
        PHP);
        file_put_contents(
            $goldenDir . '/index-to-root.stree.txt',
            "link_request get 'page://self/index'\n├── resource_request get 'page://self/index'\n├── resource_request get 'page://self/middle'\n└── resource_request get 'page://self/index'\n",
        );
        file_put_contents(
            $goldenDir . '/root-to-index.stree.txt',
            "link_request get 'page://self/'\n├── resource_request get 'page://self/index'\n├── resource_request get 'page://self/x'\n└── resource_request get 'page://self/index'\n",
        );
        file_put_contents(
            $goldenDir . '/root-alias-in-between.stree.txt',
            "link_request get 'page://self/a'\n├── resource_request get 'page://self/a'\n├── resource_request get 'page://self/index'\n├── resource_request get 'page://self/'\n└── resource_request get 'page://self/b'\n",
        );
        file_put_contents(
            $goldenDir . '/directory-to-item.stree.txt',
            "link_request get 'page://self/blog/'\n├── resource_request get 'page://self/blog/index'\n└── resource_request get 'page://self/item?id=1'\n",
        );

        $result = $this->runCli([
            '--out=' . $outDir,
            '--stories=' . $storiesFile,
            '--golden=' . $goldenDir,
            '--alps-url=https://example.test/a.html?tag={flow}&return=/help?embed=1',
            '--alps-embed',
        ]);

        $this->assertSame(0, $result['exit'], $result['output']);
        $index = (string) file_get_contents($outDir . '/index.md');
        $this->assertStringContainsString('| [index to root](index-to-root.md) | /<br>/middle (1)<br>/ `200` |', $index);
        $this->assertStringContainsString('| [root to index](root-to-index.md) | /<br>/x (1)<br>/ `200` |', $index);
        $this->assertStringContainsString('| [root alias in between](root-alias-in-between.md) | /a<br>/ (1)<br>/b `200` |', $index);
        $this->assertStringContainsString('| [directory to item](directory-to-item.md) | /blog/<br>/item `200` |', $index);
        $this->assertStringContainsString('| [directory before its snapshot](directory-before-its-snapshot.md) | /blog/ `200` |', $index);
        $page = (string) file_get_contents($outDir . '/index-to-root.md');
        $this->assertStringContainsString('<iframe src="https://example.test/a.html?tag=f&amp;return=/help?embed=1&amp;embed=1" title="ALPS Diagram: f"', $page);
        $this->assertStringContainsString("**Flow**\n\n/<br>\n/middle<br>\n/ `200`\n", $page);

        $kept = $this->runCli([
            '--out=' . $outDir,
            '--stories=' . $storiesFile,
            '--golden=' . $goldenDir,
            '--alps-url=https://example.test/a.html?tag={flow}&embed=0',
            '--alps-embed',
        ]);
        $this->assertSame(0, $kept['exit'], $kept['output']);
        $page = (string) file_get_contents($outDir . '/index-to-root.md');
        $this->assertStringContainsString('<iframe src="https://example.test/a.html?tag=f&amp;embed=0" title="ALPS Diagram: f"', $page);
    }

    public function testFlowEscapesMarkdownInPaths(): void
    {
        $goldenDir = $this->tempDir . '/golden';
        $outDir = $this->tempDir . '/out';
        mkdir($goldenDir, 0777, true);

        $class = 'MarkdownPathStories_' . bin2hex(random_bytes(4));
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
                    'markdown in paths' => [
                        'uri' => 'page://self/_a_',
                        'code' => 200,
                        'path' => '/x|y',
                        'body' => [],
                        'flow' => 'f',
                    ],
                ];
            }
        }
        PHP);
        file_put_contents(
            $goldenDir . '/markdown-in-paths.stree.txt',
            "link_request get 'page://self/_a_'\n├── resource_request get 'page://self/_a_'\n├── resource_request get 'page://self/*b*'\n├── resource_request get 'page://self/c<d>&e~f~'\n├── resource_request get 'page://self/g`h\\i'\n├── resource_request get 'page://self/a--b...c'\n├── resource_request get 'page://self/\"q\"'\\''s\$\$x\$\${:y}'\n└── resource_request get 'page://self/x|y'\n",
        );

        $result = $this->runCli([
            '--out=' . $outDir,
            '--stories=' . $storiesFile,
            '--golden=' . $goldenDir,
        ]);

        $this->assertSame(0, $result['exit'], $result['output']);
        $index = (string) file_get_contents($outDir . '/index.md');
        $this->assertStringContainsString('| [markdown in paths](markdown-in-paths.md) | /\\_a\\_<br>/\\*b\\* (5)<br>/x\\|y `200` |', $index);
        $page = (string) file_get_contents($outDir . '/markdown-in-paths.md');
        $this->assertStringContainsString("**Tag**\n\n`f`\n\n**Flow**\n\n", $page);
        $this->assertStringContainsString("/x\\|y `200`\n\n**Story URI**\n\n```text\npage://self/_a_\n```\n", $page);
        // A Windows checkout gives the nowdoc CRLF line endings.
        $this->assertStringContainsString(str_replace("\r\n", "\n", <<<'MD'
            **Flow**

            /\_a\_<br>
            /\*b\*<br>
            /c&lt;d&gt;&amp;e&#126;f&#126;<br>
            /g\`h\\i<br>
            /a\-\-b\.\.\.c<br>
            /\"q\"\'s\$\$x\$\$\{:y}<br>
            /x\|y `200`
            MD), $page);
    }

    public function testFlowLinksEachPageToItsResourceMethod(): void
    {
        $goldenDir = $this->tempDir . '/golden';
        $outDir = $this->tempDir . '/out';
        mkdir($goldenDir, 0777, true);

        $class = 'SourceStories_' . bin2hex(random_bytes(4));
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
                    'post then item' => [
                        'uri' => 'page://self/index#link=self:doPost,self:goNowhere,self:goItem',
                        'code' => 200,
                        'path' => '/item',
                        'body' => [],
                    ],
                    'stays on index' => [
                        'uri' => 'page://self/index#link=self:doPut',
                        'code' => 200,
                        'path' => '/',
                        'body' => [],
                    ],
                    'not accepted yet' => [
                        'uri' => 'page://self/index',
                        'code' => 200,
                        'path' => '/item',
                        'body' => [],
                    ],
                    'gets one page' => [
                        'uri' => 'page://self/item?id=1',
                        'code' => 200,
                        'path' => '/item',
                        'body' => [],
                    ],
                    'gets one page before its snapshot' => [
                        'uri' => 'page://self/item?id=2',
                        'code' => 200,
                        'path' => '/item',
                        'body' => [],
                    ],
                    'leaves for the app' => [
                        'uri' => 'page://self/index#link=self:goItem,self:doPost,self:goNews',
                        'code' => 200,
                        'path' => '/news',
                        'body' => [],
                    ],
                    'outdated snapshot' => [
                        'uri' => 'page://self/item?id=1#link=self:goNews',
                        'code' => 200,
                        'path' => '/news',
                        'body' => [],
                    ],
                    'returns before its snapshot' => [
                        'uri' => 'page://self/index#link=self:goItem,self:goIndex',
                        'code' => 200,
                        'path' => '/',
                        'body' => [],
                    ],
                ];
            }
        }
        PHP);
        file_put_contents(
            $goldenDir . '/post-then-item.stree.txt',
            "link_request get 'page://self/index'\n├── resource_request get 'page://self/index'\n│   └── resource_request get 'app://self/news'\n├── resource_request post 'page://self/'\n├── resource_request get 'page://self/nowhere'\n└── resource_request get 'page://self/item?id=1'\n",
        );
        file_put_contents($goldenDir . '/stays-on-index.stree.txt', "link_request get 'page://self/index#link=self:doPut'\n└── resource_request put 'page://self/index'\n");
        $plainGet = "resource_request get 'page://self/item?id=1'\n├── resource_request get 'page://self/nowhere'\n└── close resource_response\n";
        file_put_contents($goldenDir . '/gets-one-page.stree.txt', $plainGet);
        file_put_contents($goldenDir . '/orphan-get.stree.txt', $plainGet);
        file_put_contents(
            $goldenDir . '/leaves-for-the-app.stree.txt',
            "link_request get 'page://self/index'\n├── resource_request get 'page://self/index'\n├── resource_request get 'page://self/item?id=1'\n├── resource_request post 'app://self/item'\n└── resource_request get 'app://self/news'\n",
        );
        file_put_contents(
            $goldenDir . '/outdated-snapshot.stree.txt',
            "link_request get 'app://self/item'\n├── resource_request get 'app://self/item'\n└── resource_request get 'app://self/news'\n",
        );

        $result = $this->runCli([
            '--out=' . $outDir,
            '--stories=' . $storiesFile,
            '--golden=' . $goldenDir,
            '--source-url=https://example.test/blob/main/{path}#L{line}',
        ]);

        $this->assertSame(0, $result['exit'], $result['output']);
        $index = (string) file_get_contents($outDir . '/index.md');
        $this->assertStringContainsString('| [post then item](post-then-item.md) | /<br>/nowhere (1)<br>/item `200` |', $index);
        $blob = 'https://example.test/blob/main/tests/Fake/app/src/Resource/Page/';
        $onPost = new ReflectionMethod(Index::class, 'onPost');
        $onGet = new ReflectionMethod(Item::class, 'onGet');
        $this->assertStringContainsString(sprintf(
            "**Flow**\n\n[/](%sIndex.php#L%d)<br>\n/nowhere<br>\n[/item](%sItem.php#L%d) `200`\n",
            $blob,
            $onPost->getStartLine(),
            $blob,
            $onGet->getStartLine(),
        ), (string) file_get_contents($outDir . '/post-then-item.md'));
        $onPut = (new ReflectionMethod(Index::class, 'onPut'))->getStartLine();
        $this->assertStringContainsString(
            sprintf("**Flow**\n\n[/](%sIndex.php#L%d)<br>\n[/](%sIndex.php#L%d) `200`\n", $blob, $onPut, $blob, $onPut),
            (string) file_get_contents($outDir . '/stays-on-index.md'),
        );
        $indexOnGet = (new ReflectionMethod(Index::class, 'onGet'))->getStartLine();
        $this->assertStringContainsString(
            sprintf("**Flow**\n\n[/](%sIndex.php#L%d)<br>\n/item `200`\n", $blob, $indexOnGet),
            (string) file_get_contents($outDir . '/not-accepted-yet.md'),
        );
        $this->assertStringContainsString('| [gets one page](gets-one-page.md) | /item `200` |', $index);
        $this->assertStringContainsString(
            sprintf("**Flow**\n\n[/item](%sItem.php#L%d) `200`\n\n", $blob, $onGet->getStartLine()),
            (string) file_get_contents($outDir . '/gets-one-page.md'),
        );
        $this->assertStringContainsString(
            sprintf("**Flow**\n\n[/item](%sItem.php#L%d)\n\n", $blob, $onGet->getStartLine()),
            (string) file_get_contents($outDir . '/orphan-get.md'),
        );
        $this->assertStringContainsString(
            sprintf("**Flow**\n\n[/item](%sItem.php#L%d) `200`\n\n", $blob, $onGet->getStartLine()),
            (string) file_get_contents($outDir . '/gets-one-page-before-its-snapshot.md'),
        );
        $appItem = sprintf(
            "[/item](%sItem.php#L%d)<br>\n/item<br>\n[/news](https://example.test/blob/main/tests/Fake/app/src/Resource/App/News.php#L%d) `200`\n",
            $blob,
            $onGet->getStartLine(),
            (new ReflectionMethod(News::class, 'onGet'))->getStartLine(),
        );
        $this->assertStringContainsString(
            sprintf("**Flow**\n\n[/](%sIndex.php#L%d)<br>\n%s", $blob, $indexOnGet, $appItem),
            (string) file_get_contents($outDir . '/leaves-for-the-app.md'),
        );
        $this->assertStringContainsString("**Flow**\n\n" . $appItem, (string) file_get_contents($outDir . '/outdated-snapshot.md'));
        $this->assertStringContainsString(
            sprintf("**Flow**\n\n[/](%sIndex.php#L%d)<br>\n/ `200`\n", $blob, $indexOnGet),
            (string) file_get_contents($outDir . '/returns-before-its-snapshot.md'),
        );

        $editor = $this->runCli([
            '--out=' . $outDir,
            '--stories=' . $storiesFile,
            '--golden=' . $goldenDir,
            '--source-url=phpstorm://open?file={file}&line={line}',
        ]);
        $this->assertSame(0, $editor['exit'], $editor['output']);
        $file = str_replace('\\', '/', (string) realpath((string) $onGet->getFileName()));
        $file = str_replace(['%2F', '%3A'], ['/', ':'], rawurlencode($file));
        $this->assertStringContainsString(
            sprintf('[/item](phpstorm://open?file=%s&line=%d) `200`', $file, $onGet->getStartLine()),
            (string) file_get_contents($outDir . '/post-then-item.md'),
        );

        $noPlaceholder = $this->runCli(['--source-url=https://example.test/blob/main/']);
        $this->assertSame(1, $noPlaceholder['exit']);
        $this->assertStringContainsString('--source-url must contain {path} or {file} placeholder', $noPlaceholder['output']);
    }

    public function testFlowReadsOnlyTheStoryRequestOfTheSnapshot(): void
    {
        $goldenDir = $this->tempDir . '/golden';
        $outDir = $this->tempDir . '/out';
        mkdir($goldenDir, 0777, true);

        $class = 'SeededStories_' . bin2hex(random_bytes(4));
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
                    'seeds before a link story' => [
                        'uri' => 'page://self/form#link=self:goItem',
                        'code' => 200,
                        'path' => '/item',
                        'body' => [],
                    ],
                    'seeds before one page' => [
                        'uri' => 'page://self/item?id=1',
                        'code' => 200,
                        'path' => '/item',
                        'body' => [],
                    ],
                    'starts without a scheme' => [
                        'uri' => '/index#link=self:goItem',
                        'code' => 200,
                        'path' => '/item',
                        'body' => [],
                    ],
                    'links from a plain snapshot' => [
                        'uri' => 'page://self/index#link=self:goItem',
                        'code' => 200,
                        'path' => '/item',
                        'body' => [],
                    ],
                    'one page from a link snapshot' => [
                        'uri' => 'page://self/index',
                        'code' => 200,
                        'path' => '/index',
                        'body' => [],
                    ],
                    'a value that reads as a request' => [
                        'uri' => 'page://self/form#link=self:goItem',
                        'code' => 200,
                        'path' => '/item',
                        'body' => [],
                    ],
                ];
            }
        }
        PHP);
        file_put_contents(
            $goldenDir . '/seeds-before-a-link-story.stree.txt',
            "resource_request post 'page://self/index'\n├── params.data: first line\nsecond line\n└── close resource_response\n"
            . "link_request get 'page://self/form#link=self:goItem'\n├── resource_request get 'page://self/form'\n│   ├── params.note: one\ntwo\n│   └── close resource_response\n└── resource_request get 'page://self/item?id=1'\n",
        );
        file_put_contents(
            $goldenDir . '/seeds-before-one-page.stree.txt',
            "resource_request post 'page://self/index'\n└── close resource_response\nresource_request get 'page://self/item?id=1'\n├── resource_request get 'page://self/nowhere'\n└── close resource_response\n",
        );
        file_put_contents(
            $goldenDir . '/starts-without-a-scheme.stree.txt',
            "link_request get 'page://self/index#link=self:goItem'\n├── resource_request get 'page://self/index'\n└── resource_request get 'page://self/item?id=1'\n",
        );
        file_put_contents(
            $goldenDir . '/links-from-a-plain-snapshot.stree.txt',
            "resource_request get 'page://self/index'\n├── resource_request get 'page://self/nowhere'\n└── close resource_response\n",
        );
        file_put_contents(
            $goldenDir . '/one-page-from-a-link-snapshot.stree.txt',
            "link_request get 'page://self/index#link=self:goItem'\n├── resource_request get 'page://self/index'\n└── resource_request get 'page://self/item?id=1'\n",
        );
        file_put_contents(
            $goldenDir . '/a-value-that-reads-as-a-request.stree.txt',
            "link_request get 'page://self/form#link=self:goItem'\n├── resource_request get 'page://self/form'\n│   ├── params.note: one\nresource_request two\n│   └── close resource_response\n└── resource_request get 'page://self/item?id=1'\n",
        );

        $result = $this->runCli([
            '--out=' . $outDir,
            '--stories=' . $storiesFile,
            '--golden=' . $goldenDir,
            '--source-url=https://example.test/blob/main/{path}#L{line}',
        ]);

        $this->assertSame(0, $result['exit'], $result['output']);
        $index = (string) file_get_contents($outDir . '/index.md');
        $this->assertStringContainsString('| [seeds before a link story](seeds-before-a-link-story.md) | /form<br>/item `200` |', $index);
        $this->assertStringContainsString('| [seeds before one page](seeds-before-one-page.md) | /item `200` |', $index);
        $this->assertStringContainsString('| [starts without a scheme](starts-without-a-scheme.md) | /<br>/item `200` |', $index);
        $this->assertStringContainsString('| [links from a plain snapshot](links-from-a-plain-snapshot.md) | /<br>/item `200` |', $index);
        $this->assertStringContainsString('| [one page from a link snapshot](one-page-from-a-link-snapshot.md) | / `200` |', $index);
        $this->assertStringContainsString('| [a value that reads as a request](a-value-that-reads-as-a-request.md) | /form<br>/item `200` |', $index);
        $blob = 'https://example.test/blob/main/tests/Fake/app/src/Resource/Page/';
        $formPage = sprintf('[/form](%sForm.php#L%d)', $blob, (new ReflectionMethod(Form::class, 'onGet'))->getStartLine());
        $indexPage = sprintf('[/](%sIndex.php#L%d)', $blob, (new ReflectionMethod(Index::class, 'onGet'))->getStartLine());
        $itemEnd = sprintf('[/item](%sItem.php#L%d) `200`', $blob, (new ReflectionMethod(Item::class, 'onGet'))->getStartLine());
        $this->assertStringContainsString("**Flow**\n\n{$formPage}<br>\n{$itemEnd}\n\n", (string) file_get_contents($outDir . '/seeds-before-a-link-story.md'));
        $this->assertStringContainsString("**Flow**\n\n{$itemEnd}\n\n", (string) file_get_contents($outDir . '/seeds-before-one-page.md'));
        $this->assertStringContainsString("**Flow**\n\n{$indexPage}<br>\n{$itemEnd}\n\n", (string) file_get_contents($outDir . '/starts-without-a-scheme.md'));
        $this->assertStringContainsString("**Flow**\n\n{$indexPage}<br>\n/item `200`\n\n", (string) file_get_contents($outDir . '/links-from-a-plain-snapshot.md'));
        $this->assertStringContainsString("**Flow**\n\n{$indexPage} `200`\n\n", (string) file_get_contents($outDir . '/one-page-from-a-link-snapshot.md'));
        $this->assertStringContainsString("**Flow**\n\n{$formPage}<br>\n{$itemEnd}\n\n", (string) file_get_contents($outDir . '/a-value-that-reads-as-a-request.md'));
    }

    public function testRunsThroughTheComposerBinProxyAndLinksOnlyTheAppsOwnCode(): void
    {
        $project = $this->tempDir . '/project';
        $onGet = "{\n    public function onGet(): void\n    {\n    }\n}\n";
        $onPost = "{\n    public function onPost(): void\n    {\n    }\n}\n";
        $files = [
            'composer.json' => '{"autoload": {"psr-4": {"ProxyApp\\\\": "src/"}}}',
            'vendor/autoload.php' => sprintf(<<<'PHP'
                <?php

                require %s;
                spl_autoload_register(static function (string $class): void {
                    foreach (['ProxyApp\\' => '/../src/', 'ProxyLib\\' => '/../lib/', 'ProxyShared\\' => '/../../shared/', 'ProxyVendor\\' => '/acme/'] as $prefix => $dir) {
                        if (str_starts_with($class, $prefix)) {
                            require __DIR__ . $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
                        }
                    }
                });
                PHP, var_export(dirname(__DIR__, 2) . '/vendor/autoload.php', true)),
            'vendor/bin/story-docs' => sprintf(
                "<?php\n\n\$GLOBALS['_composer_autoload_path'] = __DIR__ . '/..'.'/autoload.php';\n\nreturn include %s;\n",
                var_export(dirname(__DIR__, 2) . '/bin/story-docs', true),
            ),
            'vendor/acme/Base.php' => "<?php\n\nnamespace ProxyVendor;\n\nabstract class Base\n" . $onPost,
            'lib/Form.php' => "<?php\n\nnamespace ProxyLib;\n\nabstract class Form\n" . $onPost,
            '../shared/Base.php' => "<?php\n\nnamespace ProxyShared;\n\nabstract class Base\n" . $onPost,
            'src/Resource/Page/Index.php' => "<?php\n\nnamespace ProxyApp\\Resource\\Page;\n\nfinal class Index\n" . $onGet,
            'src/Resource/Page/Item.php' => "<?php\n\nnamespace ProxyApp\\Resource\\Page;\n\nfinal class Item\n" . $onGet,
            'src/Resource/Page/Next.php' => "<?php\n\nnamespace ProxyApp\\Resource\\Page;\n\nfinal class Next\n" . $onGet,
            'src/Resource/Page/Edit.php' => "<?php\n\nnamespace ProxyApp\\Resource\\Page;\n\nfinal class Edit extends \\ProxyLib\\Form\n{\n}\n",
            'src/Resource/Page/Save.php' => "<?php\n\nnamespace ProxyApp\\Resource\\Page;\n\nfinal class Save extends \\ProxyShared\\Base\n{\n}\n",
            'src/Resource/Page/Done.php' => "<?php\n\nnamespace ProxyApp\\Resource\\Page;\n\nfinal class Done extends \\ProxyVendor\\Base\n{\n}\n",
            'tests/Story/golden/proxy.stree.txt' => "link_request get 'page://self/index'\n├── resource_request get 'page://self/index'\n├── resource_request delete 'page://self/item'\n├── resource_request get 'page://other/next'\n├── resource_request post 'page://self/edit'\n├── resource_request post 'page://self/save'\n└── resource_request post 'page://self/done'\n",
        ];
        foreach ($files as $file => $content) {
            $path = $project . '/' . $file;
            if (! is_dir(dirname($path))) {
                mkdir(dirname($path), 0777, true);
            }

            file_put_contents($path, $content);
        }

        $result = $this->runCli(['--source-url={path}#L{line}'], $project . '/vendor/bin/story-docs');

        $this->assertSame(0, $result['exit'], $result['output']);
        $this->assertFileExists($project . '/docs/stories/proxy.md', $result['output']);
        $this->assertStringContainsString(
            "**Flow**\n\n[/](src/Resource/Page/Index.php#L7)<br>\n[/item](src/Resource/Page/Item.php#L5)<br>\n/next<br>\n[/edit](lib/Form.php#L7)<br>\n[/save](src/Resource/Page/Save.php#L5)<br>\n[/done](src/Resource/Page/Done.php#L5)\n",
            (string) file_get_contents($project . '/docs/stories/proxy.md'),
        );
    }

    public function testReadsTheAlpsOfTheProjectRootWhenItHasAlpsJsonOtherwiseOfDocs(): void
    {
        $project = $this->tempDir . '/project';
        $alps = static fn (string $id): string => json_encode(['alps' => ['descriptor' => [['id' => $id, 'type' => 'safe']]]], JSON_THROW_ON_ERROR);
        $files = [
            'vendor/autoload.php' => sprintf("<?php\n\nrequire %s;\n", var_export(dirname(__DIR__, 2) . '/vendor/autoload.php', true)),
            'vendor/bin/story-docs' => sprintf(
                "<?php\n\n\$GLOBALS['_composer_autoload_path'] = __DIR__ . '/..'.'/autoload.php';\n\nreturn include %s;\n",
                var_export(dirname(__DIR__, 2) . '/bin/story-docs', true),
            ),
            'tests/Story/golden/browse.stree.txt' => "link_request get 'page://self/index'\n└── close link_response\n    ├── code: 200\n",
            'docs/alps.json' => $alps('goDocs'),
            'docs/alps.svg' => '',
            'other/alps.json' => $alps('goOther'),
        ];
        foreach ($files as $file => $content) {
            $path = $project . '/' . $file;
            if (! is_dir(dirname($path))) {
                mkdir(dirname($path), 0777, true);
            }

            file_put_contents($path, $content);
        }

        $bin = $project . '/vendor/bin/story-docs';
        $index = $project . '/docs/stories/index.md';

        $docs = $this->runCli([], $bin);

        $this->assertSame(0, $docs['exit'], $docs['output']);
        $this->assertStringContainsString("# Story Docs\n\n[![ALPS Diagram](../alps.svg)](../alps.svg)", (string) file_get_contents($index));
        $this->assertStringEndsWith("\n- `goDocs`\n", (string) file_get_contents($index));

        file_put_contents($project . '/alps.json', $alps('goRoot'));
        file_put_contents($project . '/alps.svg', '');
        $root = $this->runCli([], $bin);

        $this->assertSame(0, $root['exit'], $root['output']);
        $this->assertStringContainsString("# Story Docs\n\n[![ALPS Diagram](../../alps.svg)](../../alps.svg)", (string) file_get_contents($index));
        $this->assertStringEndsWith("\n- `goRoot`\n", (string) file_get_contents($index));

        $explicit = $this->runCli(['--alps=' . $project . '/other'], $bin);

        $this->assertSame(0, $explicit['exit'], $explicit['output']);
        $this->assertStringContainsString("# Story Docs\n\nStory (1)", (string) file_get_contents($index));
        $this->assertStringEndsWith("\n- `goOther`\n", (string) file_get_contents($index));
    }

    public function testShowsTheScreenLogAtTheBottomOfTheStoryPage(): void
    {
        $goldenDir = $this->tempDir . '/golden';
        $htmlLogDir = $this->tempDir . '/log/html';
        $screenDir = $this->tempDir . '/log/screen/contact';
        $alpsDir = $this->tempDir . '/docs';
        $outDir = $alpsDir . '/stories';
        foreach ([$goldenDir, $htmlLogDir, $screenDir, $alpsDir] as $dir) {
            mkdir($dir, 0777, true);
        }

        file_put_contents($alpsDir . '/alps.json', json_encode([
            'alps' => [
                'descriptor' => [
                    ['id' => 'Top', 'title' => 'Top page'],
                    ['id' => 'Contact', 'title' => 'Contact form'],
                    ['id' => 'Done', 'title' => 'Thanks'],
                    ['id' => 'goTop', 'type' => 'safe', 'rt' => '#Top'],
                    ['id' => 'goContact', 'type' => 'safe', 'rt' => '#Contact', 'title' => 'See the contact form'],
                    ['id' => 'doSubmit', 'type' => 'unsafe', 'rt' => '#Done', 'title' => 'Send it'],
                ],
            ],
        ], JSON_THROW_ON_ERROR));
        file_put_contents(
            $goldenDir . '/contact.stree.txt',
            "link_request get 'page://self/index#link=self:goContact,self:doSubmit,self:doSubmit'\n"
            . "├── links[0]: self:goContact\n├── links[1]: self:doSubmit\n├── links[2]: self:doSubmit\n└── close link_response\n",
        );
        $html = static fn (string $command, string $status, string $headers, string $h1): string => "{$command}\n\nHTTP/1.1 {$status}\n{$headers}Content-Type: text/html; charset=utf-8\n\n<html><body><h1>{$h1}</h1></body></html>\n\n";
        file_put_contents(
            $htmlLogDir . '/contact.log',
            $html("curl -s -i 'http://127.0.0.1:8080/'", '200 OK', "Link: </contact>; rel=\"goContact\"; method=\"get\"\n", 'Top')
            . $html("curl -s -i 'http://127.0.0.1:8080/contact'", '200 OK', "Link: </>; rel=\"goTop\"; method=\"get\"\n", 'Contact')
            . $html("curl -s -i -X 'POST' -d '{}' 'http://127.0.0.1:8080/contact'", '400 Bad Request', '', 'Contact again')
            . $html("curl -s -i -X 'POST' -d '{}' 'http://127.0.0.1:8080/contact'", '303 See Other', "Location: /done\n", '')
            . $html("curl -s -i 'http://127.0.0.1:8080/done'", '200 OK', '', 'Done'),
        );
        foreach (['01.webp', '02.webp', '03.webp', '04.webp'] as $file) {
            file_put_contents($screenDir . '/' . $file, (string) base64_decode(self::ONE_PIXEL_WEBP, true));
        }

        file_put_contents($alpsDir . '/alps.html', '<html></html>');
        $args = ['--out=' . $outDir, '--golden=' . $goldenDir, '--html-log=' . $htmlLogDir, '--screen-log=' . $this->tempDir . '/log/screen', '--alps=' . $alpsDir];
        $result = $this->runCli($args);

        $this->assertSame(0, $result['exit'], $result['output']);
        $figure = static fn (string $file, string $alt, string $caption): string => "<figure style=\"margin:0\">\n"
            . "<a href=\"screens/contact/{$file}\"><img src=\"screens/contact/{$file}\" alt=\"{$alt}\" width=\"1\" loading=\"lazy\" "
            . "style=\"display:block;width:100%;height:auto;border:1px solid #d9e2ec;border-radius:6px\"></a>\n"
            . "<figcaption><p align=\"center\" style=\"margin:10px 0 0;font-size:15px;color:#52616b\">{$caption}</p></figcaption>\n</figure>\n";
        $transition = static fn (string $rel): string => "<p align=\"center\" style=\"margin:22px 0;font-size:14px;color:#52616b\">↓ {$rel}</p>\n";
        $descriptor = static fn (string $id): string => "<a href=\"../alps.html#{$id}\"><code>{$id}</code></a>";
        $this->assertStringEndsWith(
            "</details>\n\n<details open><summary>Screen Log (4 screens)</summary>\n<div style=\"margin-top:16px\">\n"
            . $figure('01.webp', 'Top: Top page', $descriptor('Top') . ': Top page')
            . $transition($descriptor('goContact') . ': See the contact form')
            . $figure('02.webp', 'Contact: Contact form', $descriptor('Contact') . ': Contact form')
            . $transition($descriptor('doSubmit') . ': Send it')
            . $figure('03.webp', 'Contact: Contact form', $descriptor('Contact') . ': Contact form <code>400</code>')
            . $transition($descriptor('doSubmit') . ': Send it')
            . $figure('04.webp', 'Done: Thanks', $descriptor('Done') . ': Thanks')
            . "</div>\n</details>\n",
            (string) file_get_contents($outDir . '/contact.md'),
        );
        $this->assertFileExists($outDir . '/screens/contact/04.webp');

        unlink($alpsDir . '/alps.html');
        $noHtml = $this->runCli($args);

        $this->assertSame(0, $noHtml['exit'], $noHtml['output']);
        $page = (string) file_get_contents($outDir . '/contact.md');
        $this->assertStringContainsString($figure('01.webp', 'Top: Top page', '<code>Top</code>: Top page') . $transition('<code>goContact</code>: See the contact form'), $page);
        $this->assertStringNotContainsString('alps.html', $page);

        unlink($screenDir . '/04.webp');
        $mismatch = $this->runCli($args);

        $this->assertSame(0, $mismatch['exit'], $mismatch['output']);
        $this->assertStringContainsString('contact: the screenshots in ' . $this->tempDir . '/log/screen/contact do not match the 4 screens of its HTML log', $mismatch['output']);
        $this->assertStringNotContainsString('Screen Log', (string) file_get_contents($outDir . '/contact.md'));
        $this->assertFileDoesNotExist($outDir . '/screens/contact/01.webp');

        file_put_contents($screenDir . '/04.webp', (string) base64_decode(self::ONE_PIXEL_WEBP, true));
        unlink($alpsDir . '/alps.json');
        $noAlps = $this->runCli($args);

        $this->assertSame(0, $noAlps['exit'], $noAlps['output']);
        $this->assertStringContainsString('story-docs: no alps.json in ' . $alpsDir . ', so the screens are captioned with their paths; set --alps=<dir>.', $noAlps['output']);
        $this->assertStringContainsString('<code>/done</code>', (string) file_get_contents($outDir . '/contact.md'));
    }

    public function testRefusesAScreenLogInTheScreensDirectoryItRewrites(): void
    {
        $goldenDir = $this->tempDir . '/golden';
        $outDir = $this->tempDir . '/docs/stories';
        $screenDir = $outDir . '/screens/contact';
        mkdir($goldenDir, 0777, true);
        mkdir($screenDir, 0777, true);
        file_put_contents($goldenDir . '/contact.stree.txt', "link_request get 'page://self/index'\n└── close link_response\n");
        file_put_contents($screenDir . '/01.webp', (string) base64_decode(self::ONE_PIXEL_WEBP, true));

        $result = $this->runCli(['--out=' . $outDir, '--golden=' . $goldenDir, '--screen-log=' . $outDir . '/screens/']);

        $this->assertSame(1, $result['exit'], $result['output']);
        $this->assertStringContainsString('story-docs: --screen-log must not be the screens directory of --out', $result['output']);
        $this->assertFileExists($screenDir . '/01.webp');
    }

    /**
     * @param list<string> $args
     *
     * @return array{exit: int, output: string}
     */
    private function runCli(array $args, string $bin = __DIR__ . '/../../bin/story-docs'): array
    {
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
