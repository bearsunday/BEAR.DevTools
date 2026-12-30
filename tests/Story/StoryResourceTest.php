<?php

declare(strict_types=1);

namespace BEAR\Dev\Story;

use BEAR\AppMeta\Meta;
use BEAR\Dev\FakeBrokenFormatter;
use BEAR\Dev\Story\Exception\StoryException;
use BEAR\Dev\Story\Internal\GoldenFiles;
use BEAR\Dev\Story\Internal\GoldenTree;
use BEAR\Dev\Story\Internal\StoryModule;
use BEAR\EventSourcing\Resource\SemanticLogInvoker;
use BEAR\EventSourcing\Resource\SemanticLogLinker;
use BEAR\Package\Module;
use BEAR\Package\Module\ResourceObjectModule;
use BEAR\Resource\Code;
use BEAR\Resource\Exception\LinkException;
use BEAR\Resource\InvokerInterface;
use BEAR\Resource\LinkerInterface;
use BEAR\Resource\Module\ResourceModule;
use BEAR\Resource\ResourceInterface;
use BEAR\Resource\ResourceObject;
use BEAR\Resource\Uri;
use Koriym\FileUpload\Exception\FileNotFoundException;
use Koriym\SemanticLogger\SemanticLogger;
use Koriym\SemanticLogger\SemanticLoggerInterface;
use Override;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\ExpectationFailedException;
use Ray\Di\Injector;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

use function bin2hex;
use function file_put_contents;
use function glob;
use function is_dir;
use function json_decode;
use function json_encode;
use function mkdir;
use function random_bytes;
use function rmdir;
use function sys_get_temp_dir;
use function unlink;

use const JSON_THROW_ON_ERROR;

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
    protected function goldenFiles(): GoldenFiles
    {
        return new GoldenFiles($this->tempDir . '/golden', $this->tempDir . '/received');
    }

    #[Override]
    protected function newResource(): ResourceInterface
    {
        $this->newResourceCalls++;
        $meta = new Meta('MyVendor\\MyProject');
        $appModule = (new Module())($meta, 'app');
        $appModule->install(new ResourceObjectModule($meta->getResourceListGenerator()));
        if ($this->useStoryResource) {
            return new StoryResource($appModule);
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

    public function testAssertStoryCoversMissingMismatchAndMatchPaths(): void
    {
        $this->useStoryResource = true;
        $received = $this->tempDir . '/received/' . GoldenFiles::fileName(__FUNCTION__);
        $golden = $this->tempDir . '/golden/' . GoldenFiles::fileName(__FUNCTION__);

        // 1. Missing golden -> writes received and fails
        try {
            $this->assertStory('page://self/form', Code::OK, '/form', ['page' => 'form']);
            $this->fail('Expected missing golden failure.');
        } catch (AssertionFailedError $e) {
            $this->assertStringContainsString('No golden file at', $e->getMessage());
            $this->assertFileExists($received);
        }

        // 2. Mismatched golden -> overwrites received and fails
        mkdir($this->tempDir . '/golden', 0777, true);
        file_put_contents($golden, "different golden\n");
        try {
            $this->assertStory('page://self/form', Code::OK, '/form', ['page' => 'form']);
            $this->fail('Expected golden mismatch failure.');
        } catch (AssertionFailedError $e) {
            $this->assertStringContainsString('Golden mismatch.', $e->getMessage());
            $this->assertFileExists($received);
        }

        // 3. Accept received -> matches golden and clears received
        $accepted = $this->goldenFiles()->accept();
        $this->assertSame([GoldenFiles::fileName(__FUNCTION__)], $accepted);
        file_put_contents($received, "stale received\n");

        $this->assertStory('page://self/form', Code::OK, '/form', ['page' => 'form']);
        $this->assertFileDoesNotExist($received);
    }

    public function testAWrongEndShowsTheTreeWithoutLeavingItToAccept(): void
    {
        $this->useStoryResource = true;
        $received = $this->tempDir . '/received/' . GoldenFiles::fileName(__FUNCTION__);
        $golden = $this->tempDir . '/golden/' . GoldenFiles::fileName(__FUNCTION__);

        // 1. No golden -> the whole tree
        $message = $this->messageOfAWrongEnd(Code::CREATED, ['page' => 'form']);
        $this->assertStringContainsString('200 is identical to 201', $message);
        $this->assertStringContainsString('no golden file at ' . $golden, $message);
        $this->assertStringContainsString("resource_request get 'page://self/form'", $message);
        $this->assertFileDoesNotExist($received);

        // 2. Another golden -> the difference, and what an earlier run left to accept is gone
        $this->goldenFiles()->writeReceived(__FUNCTION__, "earlier tree\n");
        mkdir($this->tempDir . '/golden', 0777, true);
        file_put_contents($golden, "different golden\n");
        $message = $this->messageOfAWrongEnd(Code::CREATED, ['page' => 'form']);
        $this->assertStringContainsString('200 is identical to 201', $message);
        $this->assertStringContainsString('differs from ' . $golden, $message);
        $this->assertStringContainsString("-'different golden", $message);
        $this->assertStringContainsString("resource_request get 'page://self/form'", $message);
        $this->assertFileDoesNotExist($received);

        // 3. The golden of the story -> only the end is wrong, here a body key that is missing
        try {
            $this->assertStory('page://self/form', Code::OK, '/form');
            $this->fail('Expected golden mismatch failure.');
        } catch (AssertionFailedError) {
            $this->goldenFiles()->accept();
        }

        $message = $this->messageOfAWrongEnd(Code::OK, ['nope' => 1]);
        $this->assertStringContainsString('Missing body key "nope"', $message);
        $this->assertStringContainsString('is the same as ' . $golden, $message);
    }

    public function testAWrongEndIsToldWhenItsTreeCannotBeShown(): void
    {
        $this->useStoryResource = true;
        mkdir($this->tempDir . '/vendor/composer', 0777, true);
        file_put_contents($this->tempDir . '/vendor/composer/installed.json', json_encode([
            'packages' => [['extra' => ['stree' => ['formatters' => ['resource_request' => FakeBrokenFormatter::class]]]]],
        ], JSON_THROW_ON_ERROR));
        $resource = $this->resource();
        $this->assertInstanceOf(StoryResource::class, $resource);
        $resource->get('page://self/form');

        $this->expectException(ExpectationFailedException::class);
        $this->expectExceptionMessage("the end is wrong\n\nThe tree of the story cannot be shown: broken formatter");
        (new GoldenTree($this->tempDir, $this->goldenFiles(), __FUNCTION__))->assert(
            $resource,
            static fn () => self::fail('the end is wrong'),
        );
    }

    /** @param array<string, mixed> $body */
    private function messageOfAWrongEnd(int $code, array $body): string
    {
        try {
            $this->assertStory('page://self/form', $code, '/form', $body);
        } catch (AssertionFailedError $e) {
            return $e->getMessage();
        }

        $this->fail('Expected the end to be wrong.');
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

    public function testAssertStorySkipsTreeCheckWhenResourceIsNotStoryResource(): void
    {
        $this->useStoryResource = false;
        $this->assertStory('page://self/form', Code::OK, '/form', ['page' => 'form']);
        $this->assertDirectoryDoesNotExist($this->tempDir . '/received');
    }

    public function testFilesReachTheHandlerInFilesAndFilesIsRestored(): void
    {
        $this->useStoryResource = true;
        $_FILES = ['kept' => ['name' => 'kept.txt']];

        try {
            // The body is asserted before the golden, which this test does not keep.
            $this->assertStory(
                'page://self/upload#link=self:doAttach',
                Code::OK,
                '/upload',
                ['names' => ['file' => 'upload.txt']],
                ['file' => 'tests/Fake/upload.txt'],
            );
            $this->fail('Expected missing golden failure.');
        } catch (AssertionFailedError $e) {
            $this->assertStringContainsString('No golden file at', $e->getMessage());
        } finally {
            $files = $_FILES;
            $_FILES = [];
        }

        $this->assertSame(['kept' => ['name' => 'kept.txt']], $files);
    }

    public function testAFileIsSentOnceWhenAnotherPostFollows(): void
    {
        $this->useStoryResource = true;

        try {
            $this->assertStory(
                'page://self/upload#link=self:doAttach,new:doAttach',
                Code::OK,
                '/upload',
                ['names' => ['file' => 'upload.txt'], 'doAttach' => ['names' => []]],
                ['file' => 'tests/Fake/upload.txt'],
            );
            $this->fail('Expected missing golden failure.');
        } catch (AssertionFailedError $e) {
            $this->assertStringContainsString('No golden file at', $e->getMessage());
        } finally {
            $_FILES = [];
        }
    }

    public function testTheRequestBeforeThePostDoesNotSeeTheFile(): void
    {
        $this->useStoryResource = true;

        try {
            $this->assertStory(
                'page://self/upload#link=new:doAttach',
                Code::OK,
                '/upload',
                ['names' => [], 'doAttach' => ['names' => ['file' => 'upload.txt']]],
                ['file' => 'tests/Fake/upload.txt'],
            );
            $this->fail('Expected missing golden failure.');
        } catch (AssertionFailedError $e) {
            $this->assertStringContainsString('No golden file at', $e->getMessage());
        } finally {
            $_FILES = [];
        }
    }

    public function testAnEmbedOfThePostSharesTheFiles(): void
    {
        $this->useStoryResource = true;

        try {
            $this->assertStory(
                'page://self/upload-embed#link=self:doPost',
                Code::OK,
                '/upload-embed',
                ['names' => ['file' => 'upload.txt'], 'doAttach' => ['names' => ['file' => 'upload.txt']]],
                ['file' => 'tests/Fake/upload.txt'],
            );
            $this->fail('Expected missing golden failure.');
        } catch (AssertionFailedError $e) {
            $this->assertStringContainsString('No golden file at', $e->getMessage());
        } finally {
            $_FILES = [];
        }
    }

    public function testAFileFieldOfDigitsReachesTheHandler(): void
    {
        $this->useStoryResource = true;

        try {
            $this->assertStory(
                'page://self/upload#link=self:doAttach',
                Code::OK,
                '/upload',
                ['names' => [7 => 'upload.txt']],
                ['7' => 'tests/Fake/upload.txt'],
            );
            $this->fail('Expected missing golden failure.');
        } catch (AssertionFailedError $e) {
            $this->assertStringContainsString('No golden file at', $e->getMessage());
        } finally {
            $_FILES = [];
        }
    }

    /** @return array<string, array{string}> */
    public static function fieldNames(): array
    {
        return ['a name' => ['file'], 'a name of digits' => ['7']];
    }

    #[DataProvider('fieldNames')]
    public function testAFileAndALinkQueryOfTheSameNameAreRefused(string $field): void
    {
        $this->useStoryResource = true;
        $this->expectException(LinkException::class);
        $this->expectExceptionMessage("sends {$field}, which a file of the same name would replace");

        $this->assertStory("page://self/upload#link=self:doAttach?{$field}=t", Code::OK, '/upload', [], [$field => 'tests/Fake/upload.txt']);
    }

    public function testTheStoryAfterARefusedOneHidesTheFileAgain(): void
    {
        $this->useStoryResource = true;
        try {
            $this->assertStory('page://self/upload#link=self:doAttach?file=t', Code::OK, '/upload', [], ['file' => 'tests/Fake/upload.txt']);
            $this->fail('Expected the refused story.');
        } catch (LinkException) {
        }

        try {
            $this->assertStory(
                'page://self/upload#link=new:doAttach',
                Code::OK,
                '/upload',
                ['names' => [], 'doAttach' => ['names' => ['file' => 'upload.txt']]],
                ['file' => 'tests/Fake/upload.txt'],
            );
            $this->fail('Expected missing golden failure.');
        } catch (AssertionFailedError $e) {
            $this->assertStringContainsString('No golden file at', $e->getMessage());
        } finally {
            $_FILES = [];
        }
    }

    public function testAMissingSecondFileLeavesNoTempCopyAndRestoresFiles(): void
    {
        $_FILES = ['kept' => ['name' => 'kept.txt']];
        $before = glob(sys_get_temp_dir() . '/upload_test*');

        try {
            $this->assertStory(
                'page://self/upload#link=self:doAttach',
                Code::OK,
                '/upload',
                [],
                ['one' => 'tests/Fake/upload.txt', 'two' => 'tests/Fake/missing.txt'],
            );
            $this->fail('Expected FileNotFoundException.');
        } catch (FileNotFoundException) {
            $this->assertSame(['kept' => ['name' => 'kept.txt']], $_FILES);
            $this->assertSame($before, glob(sys_get_temp_dir() . '/upload_test*'));
        } finally {
            $_FILES = [];
        }
    }

    public function testAPathWithOneLeadingBackslashIsUnderTheProjectRoot(): void
    {
        $this->expectException(FileNotFoundException::class);
        $this->expectExceptionMessage($this->projectRoot() . '/\\missing.txt');

        $this->assertStory('page://self/upload#link=self:doAttach', Code::OK, '/upload', [], ['file' => '\\missing.txt']);
    }

    /** @return array<string, array{string}> */
    public static function fieldsPhpChanges(): array
    {
        return ['bracket' => ['images[0]'], 'dot' => ['a.b'], 'space' => ['a b']];
    }

    #[DataProvider('fieldsPhpChanges')]
    public function testAFileFieldThatPhpChangesIsRefused(string $field): void
    {
        $before = glob(sys_get_temp_dir() . '/upload_test*');

        try {
            $this->assertStory(
                'page://self/upload#link=self:doAttach',
                Code::OK,
                '/upload',
                [],
                ['one' => 'tests/Fake/upload.txt', $field => 'tests/Fake/upload.txt'],
            );
            $this->fail('Expected StoryException.');
        } catch (StoryException $e) {
            $this->assertStringContainsString($field, $e->getMessage());
            $this->assertSame($before, glob(sys_get_temp_dir() . '/upload_test*'));
        }
    }

    public function testAStoryWithoutALinkRefusesItsFiles(): void
    {
        try {
            $this->assertStory('page://self/upload', Code::OK, '/upload', [], ['file' => 'tests/Fake/upload.txt']);
            $this->fail('Expected StoryException.');
        } catch (StoryException $e) {
            $this->assertStringContainsString('has no link to send its files with', $e->getMessage());
        }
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
