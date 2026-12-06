<?php

declare(strict_types=1);

namespace BEAR\Dev\Story;

use BEAR\Dev\Story\Internal\GoldenFiles;
use BEAR\Dev\Story\Internal\StoryTree;
use BEAR\Resource\ResourceInterface;
use BEAR\Resource\ResourceObject;
use LogicException;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

use function array_key_exists;
use function dirname;
use function explode;
use function file_get_contents;
use function is_array;
use function is_file;
use function is_int;
use function is_object;
use function is_string;
use function property_exists;
use function sprintf;

/**
 * Base class for URI-driven link story tests.
 *
 * Write story tests once against resource() (typically in ResourceStoryTest). Another transport test
 * extends that class and overrides newResource() to run the same stories over HTTP or a database.
 *
 * When newResource() returns a StoryResource, assertStory() also verifies the rendered semantic log tree
 * against its golden file. On mismatch or missing golden, the actual tree is written under receivedDir()
 * and the test fails without modifying tracked golden files.
 */
abstract class AbstractStoryTest extends TestCase
{
    /** @var array<string, StoryTree> */
    private static array $trees = [];
    private ResourceInterface|null $resource = null;

    abstract protected function newResource(): ResourceInterface;

    protected function resource(): ResourceInterface
    {
        return $this->resource ??= $this->newResource();
    }

    protected function resetResource(): void
    {
        $this->resource = null;
    }

    /** Project root directory; walks up from the test file to the nearest composer.json. */
    protected function projectRoot(): string
    {
        $dir = dirname($this->testFile());
        while (true) {
            if (is_file($dir . '/composer.json')) {
                return $dir;
            }

            $parent = dirname($dir);
            if ($parent === $dir) {
                return dirname($this->testFile(), 3);
            }

            $dir = $parent;
        }
    }

    /**
     * Golden and received snapshot locations; defaults to `golden/` next to the test and `var/tmp/story-received`.
     *
     * @internal
     */
    protected function goldenFiles(): GoldenFiles
    {
        return new GoldenFiles(
            dirname($this->testFile()) . '/golden',
            $this->projectRoot() . '/var/tmp/story-received',
        );
    }

    /** @param array<string, mixed> $body */
    protected function assertStory(string $uri, int $code, string $path, array $body = []): void
    {
        $resource = $this->resource();
        $this->assertEnd($resource->get($uri), $code, $path, $body);
        if (! $resource instanceof StoryResource) {
            return;
        }

        $this->assertTree($resource);
    }

    /** @param array<string, mixed> $body values the end body holds; a dot in a key reaches into nested arrays/objects */
    protected function assertEnd(ResourceObject $ro, int $code, string $path, array $body = []): void
    {
        $this->assertSame($code, $ro->code);
        $this->assertSame($path, $ro->uri->path);
        if ($body === []) {
            return;
        }

        if (! is_array($ro->body) && ! is_object($ro->body)) {
            $this->fail('Expected response body to be an array or object.');
        }

        foreach ($body as $key => $expected) {
            $actual = $this->resolveBodyValue($ro->body, $key);
            $this->assertSame($expected, $actual, $key);
        }
    }

    private function assertTree(StoryResource $resource): void
    {
        $root = $this->projectRoot();
        $tree = (self::$trees[$root] ??= new StoryTree($root))->render($resource->flushLog());
        $files = $this->goldenFiles();
        $storyName = $this->storyName();
        $golden = $files->goldenFile($storyName);
        $expected = is_file($golden) ? file_get_contents($golden) : false;
        if ($expected === $tree) {
            $files->clearReceived($storyName);
            $this->assertSame($expected, $tree);

            return;
        }

        $received = $files->writeReceived($storyName, $tree);
        if ($expected === false) {
            $this->fail(sprintf(
                'No golden file at %s. Review %s and move it to the golden path to accept.',
                $golden,
                $received,
            ));
        }

        $this->assertSame(
            $expected,
            $tree,
            sprintf('Golden mismatch. Review %s and replace %s if intended.', $received, $golden),
        );
    }

    /**
     * PHPUnit marks TestCase::name() and dataName() @internal with no public alternative for resolving a data set key.
     *
     * @psalm-suppress InternalMethod
     */
    private function storyName(): string
    {
        $dataName = $this->dataName();
        if (is_string($dataName) && $dataName !== '') {
            return $dataName;
        }

        if (is_int($dataName)) {
            return $this->name() . '-' . $dataName;
        }

        return $this->name();
    }

    private function testFile(): string
    {
        $file = (new ReflectionClass(static::class))->getFileName();
        if (! is_string($file)) {
            throw new LogicException(
                'Cannot determine file path for ' . static::class . '; override projectRoot() and goldenFiles().',
            );
        }

        return $file;
    }

    /** @param array<array-key, mixed>|object $body */
    private function resolveBodyValue(array|object $body, string $key): mixed
    {
        $current = $body;
        foreach (explode('.', $key) as $segment) {
            if (is_array($current)) {
                if (! array_key_exists($segment, $current)) {
                    $this->fail(sprintf('Missing body key "%s" at segment "%s".', $key, $segment));
                }

                $current = $current[$segment];
                continue;
            }

            if (is_object($current)) {
                if (! property_exists($current, $segment)) {
                    $this->fail(sprintf('Missing body property "%s" at segment "%s".', $key, $segment));
                }

                /** @psalm-suppress MixedPropertyFetch */
                $current = $current->{$segment};
                continue;
            }

            $this->fail(sprintf('Cannot traverse non-container body value for "%s" at segment "%s".', $key, $segment));
        }

        return $current;
    }
}
