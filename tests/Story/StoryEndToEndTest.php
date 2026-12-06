<?php

declare(strict_types=1);

namespace BEAR\Dev\Story;

use BEAR\AppMeta\Meta;
use BEAR\Package\Module;
use BEAR\Package\Module\ResourceObjectModule;
use BEAR\Resource\Code;
use BEAR\Resource\ResourceInterface;
use Override;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\DataProvider;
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
    protected function recordsTree(): bool
    {
        return true;
    }

    #[Override]
    protected function projectRoot(): string
    {
        return dirname(__DIR__, 2);
    }

    #[Override]
    protected function goldenDir(): string
    {
        return $this->tempDir . '/golden';
    }

    #[Override]
    protected function receivedDir(): string
    {
        return $this->tempDir . '/received';
    }

    #[Override]
    protected function newResource(): ResourceInterface
    {
        $meta = new Meta('MyVendor\\MyProject');
        $appModule = (new Module())($meta, 'app');
        $appModule->install(new ResourceObjectModule($meta->getResourceListGenerator()));

        return new StoryResource(new StoryModule($appModule, ['name']));
    }

    /** @return array<string, array{uri: string, path: string, body: array<string, mixed>}> */
    public static function namedStories(): array
    {
        return [
            'create, return and update' => [
                'uri' => 'page://self/form#link=self:doCreate?name=koriym,self:goForm,self:doUpdate?id=3',
                'path' => '/item',
                'body' => ['id' => 3],
            ],
        ];
    }

    /** @param array<string, mixed> $body */
    #[DataProvider('namedStories')]
    public function testFollowsLinkChainRedactsParamsAndApprovesGolden(string $uri, string $path, array $body): void
    {
        $receivedFile = $this->receivedDir() . '/create-return-and-update.stree.txt';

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

        $accepted = (new GoldenFiles($this->goldenDir(), $this->receivedDir()))->accept('create, return and update');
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
        $receivedFile = $this->receivedDir() . '/' . $expectedFile;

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
}
