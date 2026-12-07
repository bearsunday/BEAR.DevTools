<?php

declare(strict_types=1);

namespace BEAR\Dev\Story;

use BEAR\Dev\Http\HttpResource;
use BEAR\Dev\Story\Internal\GoldenFiles;
use BEAR\Resource\Code;
use BEAR\Resource\ResourceInterface;
use Override;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\DataProvider;
use Ray\Di\AbstractModule;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

use function bin2hex;
use function dirname;
use function file_get_contents;
use function is_dir;
use function random_bytes;
use function rmdir;
use function sys_get_temp_dir;
use function unlink;

final class StoryEndToEndTest extends AbstractStoryTest
{
    private string $tempDir = '';

    #[Override]
    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/bear-story-e2e-' . bin2hex(random_bytes(4));
    }

    #[Override]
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

    #[Override]
    protected function goldenFiles(): GoldenFiles
    {
        return new GoldenFiles($this->tempDir . '/golden', $this->tempDir . '/received');
    }

    #[Override]
    protected function newResource(): ResourceInterface
    {
        return StoryResource::create('MyVendor\MyProject', 'app', ['name']);
    }

    /** @return array<string, array{uri: string, path: string, body: array<string, mixed>, description: string, flow: string}> */
    public static function namedStories(): array
    {
        return [
            'create, return and update' => [
                'uri' => 'page://self/form#link=self:doCreate?name=koriym,self:goForm,self:doUpdate?id=3',
                'path' => '/item',
                'body' => ['id' => 3],
                'description' => 'Creates an item, returns to form, and updates it.',
                'flow' => 'flow-item-lifecycle',
            ],
        ];
    }

    /** @param array<string, mixed> $body */
    #[DataProvider('namedStories')]
    public function testFollowsLinkChainRedactsParamsAndApprovesGolden(string $uri, string $path, array $body, mixed ...$meta): void
    {
        unset($meta);
        $receivedFile = $this->tempDir . '/received/create-return-and-update.stree.txt';

        try {
            $this->assertStory($uri, Code::OK, $path, $body);
            $this->fail('Expected missing golden failure on first run.');
        } catch (AssertionFailedError $e) {
            $this->assertStringContainsString('No golden file at', $e->getMessage());
        }

        $this->assertFileExists($receivedFile);
        $tree = (string) file_get_contents($receivedFile);
        $this->assertStringContainsString('link_request get', $tree);
        $this->assertStringContainsString('method: POST', $tree);
        $this->assertStringContainsString('params.name: [FILTERED]', $tree);
        $this->assertStringContainsString('method: PUT', $tree);
        $this->assertStringContainsString('close link_response', $tree);
        $this->assertStringNotContainsString('events:', $tree);

        $accepted = $this->goldenFiles()->accept('create, return and update');
        $this->assertSame(['create-return-and-update.stree.txt'], $accepted);

        $this->assertStory($uri, Code::OK, $path, $body);
        $this->assertFileDoesNotExist($receivedFile);
    }

    /** @return list<array{string}> */
    public static function numericStories(): array
    {
        return [
            ['page://self/form'],
        ];
    }

    #[DataProvider('numericStories')]
    public function testNumericDataSetKeyIncludesMethodAndIndex(string $uri): void
    {
        $expectedFile = GoldenFiles::fileName(__FUNCTION__ . '-0');
        $receivedFile = $this->tempDir . '/received/' . $expectedFile;

        try {
            $this->assertStory($uri, Code::OK, '/form', ['page' => 'form']);
            $this->fail('Expected missing golden failure.');
        } catch (AssertionFailedError $e) {
            $this->assertStringContainsString($expectedFile, $e->getMessage());
        }

        $this->assertFileExists($receivedFile);
    }

    public function testStoryResourceDelegatesDirectResourceCalls(): void
    {
        $resource = $this->resource();
        $created = $resource->post('page://self/item', ['name' => 'alice']);
        $this->assertSame(Code::CREATED, $created->code);

        $updated = $resource->put('page://self/item', ['id' => 5]);
        $this->assertSame(Code::SEE_OTHER, $updated->code);

        $instance = $resource->newInstance('page://self/form');
        $this->assertSame('/form', $instance->uri->path);

        $viaUri = $resource->uri('page://self/form')();
        $this->assertSame(Code::OK, $viaUri->code);

        $viaObject = $resource->object($instance)();
        $this->assertSame(Code::OK, $viaObject->code);
    }

    public function testCreateAppliesOverrideModule(): void
    {
        $override = new class extends AbstractModule {
            #[Override]
            protected function configure(): void
            {
            }
        };

        $resource = StoryResource::create('MyVendor\MyProject', 'app', [], $override);
        $ro = $resource->get('page://self/form');

        $this->assertSame(Code::OK, $ro->code);
    }

    public function testStoryLogWritesPerStoryHttpLogFile(): void
    {
        $logFile = $this->storyLog($this->tempDir . '/http');
        $resource = HttpResource::create(dirname(__DIR__) . '/Http/index.php', $logFile);
        $ro = $resource->get('/form');

        $this->assertSame(Code::OK, $ro->code);
        $this->assertFileExists($logFile);
        $this->assertStringEndsWith('/teststorylogwritesperstoryhttplogfile.log', $logFile);
        $this->assertStringContainsString('curl -s -i', (string) file_get_contents($logFile));
    }
}
