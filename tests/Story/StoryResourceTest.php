<?php

declare(strict_types=1);

namespace BEAR\Dev\Story;

use BEAR\AppMeta\Meta;
use BEAR\EventSourcing\Resource\SemanticLogInvoker;
use BEAR\EventSourcing\Resource\SemanticLogLinker;
use BEAR\Package\Module;
use BEAR\Package\Module\ResourceObjectModule;
use BEAR\Resource\Code;
use BEAR\Resource\InvokerInterface;
use BEAR\Resource\LinkerInterface;
use BEAR\Resource\Module\ResourceModule;
use BEAR\Resource\ResourceInterface;
use BEAR\Resource\ResourceObject;
use BEAR\Resource\Uri;
use Koriym\SemanticLogger\SemanticLogger;
use Koriym\SemanticLogger\SemanticLoggerInterface;
use Override;
use PHPUnit\Framework\AssertionFailedError;
use Ray\Di\Injector;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

use function bin2hex;
use function dirname;
use function file_put_contents;
use function is_dir;
use function json_decode;
use function mkdir;
use function random_bytes;
use function rmdir;
use function sys_get_temp_dir;
use function unlink;

final class StoryResourceTest extends AbstractStoryTest
{
    private string $tempDir = '';
    private int $newResourceCalls = 0;
    private bool $useStoryResource = false;

    #[Override]
    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/bear-story-resource-' . bin2hex(random_bytes(4));
        $this->newResourceCalls = 0;
        $this->useStoryResource = false;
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
    protected function projectRoot(): string
    {
        $packageRoot = dirname(__DIR__, 2);

        return is_dir($packageRoot . '/vendor') ? $packageRoot : dirname(__DIR__, 3);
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
        $this->newResourceCalls++;
        $meta = new Meta('MyVendor\\MyProject');
        $appModule = (new Module())($meta, 'app');
        $appModule->install(new ResourceObjectModule($meta->getResourceListGenerator()));
        if ($this->useStoryResource) {
            return new StoryResource(new StoryModule($appModule));
        }

        return (new Injector($appModule))->getInstance(ResourceInterface::class);
    }

    public function testResourceIsCreatedLazilyAndRecreatedAfterReset(): void
    {
        $this->assertSame(0, $this->newResourceCalls);
        $first = $this->resource();
        $this->assertSame($first, $this->resource());
        $this->assertSame(1, $this->newResourceCalls);

        $this->resetResource();
        $this->resource();
        $this->assertSame(2, $this->newResourceCalls);
    }

    public function testAssertEndMatchesNestedArraysStdClassObjectsAndNullBody(): void
    {
        $arrayRo = $this->makeRo([
            'product' => [
                'code' => 'sample-001',
                'note' => null,
            ],
        ]);
        $this->assertEnd($arrayRo, Code::OK, '/products/detail', [
            'product.code' => 'sample-001',
            'product.note' => null,
        ]);

        // HttpResource (CreateResponse) decodes nested JSON objects as stdClass
        $httpRo = $this->makeRo((array) json_decode('{"customer":{"id":"c-1","note":null}}'));
        $this->assertEnd($httpRo, Code::OK, '/products/detail', [
            'customer.id' => 'c-1',
            'customer.note' => null,
        ]);

        // Empty body expectation must pass even when body is null
        $nullBodyRo = $this->makeRo(null);
        $this->assertEnd($nullBodyRo, Code::OK, '/products/detail');
    }

    public function testAssertEndFailsOnMissingKeyEvenWhenExpectedIsNull(): void
    {
        $ro = $this->makeRo(['product' => ['code' => 'sample-001']]);

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('Missing body key "product.note"');

        $this->assertEnd($ro, Code::OK, '/products/detail', ['product.note' => null]);
    }

    public function testAssertEndFailsOnMissingNestedStdClassProperty(): void
    {
        $ro = $this->makeRo((array) json_decode('{"customer":{"id":"c-1"}}'));

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('Missing body property "customer.missing"');

        $this->assertEnd($ro, Code::OK, '/products/detail', ['customer.missing' => null]);
    }

    public function testAssertEndFailsWhenTraversingNonContainer(): void
    {
        $ro = $this->makeRo(['product' => 'scalar']);

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('Cannot traverse non-container body value for "product.code"');

        $this->assertEnd($ro, Code::OK, '/products/detail', ['product.code' => null]);
    }

    public function testAssertEndFailsWhenBodyIsNullButKeysAreExpected(): void
    {
        $ro = $this->makeRo(null);

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('Expected response body to be an array or object.');

        $this->assertEnd($ro, Code::OK, '/products/detail', ['x' => null]);
    }

    public function testAssertTreeFailsWhenResourceIsNotStoryResource(): void
    {
        $this->resource();

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('newResource() must return a StoryResource');

        $this->assertTree();
    }

    public function testAssertTreeCoversMissingMismatchAndMatchPaths(): void
    {
        $this->useStoryResource = true;
        $this->resource();
        $received = $this->receivedDir() . '/' . GoldenFiles::fileName(__FUNCTION__);
        $golden = $this->goldenDir() . '/' . GoldenFiles::fileName(__FUNCTION__);

        // 1. Missing golden -> writes received and fails
        try {
            $this->assertTree();
            $this->fail('Expected missing golden failure.');
        } catch (AssertionFailedError $e) {
            $this->assertStringContainsString('No golden file at', $e->getMessage());
            $this->assertFileExists($received);
        }

        // 2. Mismatched golden -> overwrites received and fails
        mkdir($this->goldenDir(), 0777, true);
        file_put_contents($golden, "different golden\n");
        try {
            $this->assertTree();
            $this->fail('Expected golden mismatch failure.');
        } catch (AssertionFailedError $e) {
            $this->assertStringContainsString('Golden mismatch.', $e->getMessage());
            $this->assertFileExists($received);
        }

        // 3. Accept received -> matches golden and clears received
        $accepted = (new GoldenFiles($this->goldenDir(), $this->receivedDir()))->accept();
        $this->assertSame([GoldenFiles::fileName(__FUNCTION__)], $accepted);
        file_put_contents($received, "stale received\n");

        $this->assertTree();
        $this->assertFileDoesNotExist($received);
    }

    public function testStoryModuleBindsSingletonLoggerInvokerAndLinker(): void
    {
        $module = new StoryModule(new ResourceModule('BEAR\\Dev'), ['extraSecret']);
        $injector = new Injector($module);

        $this->assertInstanceOf(SemanticLogInvoker::class, $injector->getInstance(InvokerInterface::class));
        $this->assertInstanceOf(SemanticLogLinker::class, $injector->getInstance(LinkerInterface::class));
        $logger = $injector->getInstance(SemanticLoggerInterface::class);
        $this->assertInstanceOf(SemanticLogger::class, $logger);
        $this->assertSame($logger, $injector->getInstance(SemanticLoggerInterface::class));
    }

    public function testAssertStorySkipsTreeCheckWhenRecordsTreeIsFalse(): void
    {
        $this->useStoryResource = false;
        $this->assertStory('page://self/form', Code::OK, '/form', ['page' => 'form']);
        $this->assertDirectoryDoesNotExist($this->receivedDir());
    }

    private function makeRo(mixed $body): ResourceObject
    {
        $ro = new class extends ResourceObject {
        };
        $ro->code = Code::OK;
        $ro->uri = new Uri('page://self/products/detail?id=1');
        $ro->body = $body;

        return $ro;
    }
}
