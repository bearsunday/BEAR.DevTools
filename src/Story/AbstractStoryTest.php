<?php

declare(strict_types=1);

namespace BEAR\Dev\Story;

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
 * Subclasses that verify semantic log trees override recordsTree() to return true and return a
 * StoryResource from newResource(). When a run differs from its golden file (or has none yet), the
 * actual tree is written under receivedDir() and the test fails without modifying tracked golden files.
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

    /** Override to return true when this test class verifies golden semantic log trees. */
    protected function recordsTree(): bool
    {
        return false;
    }

    /** Project root directory; defaults to three levels above `tests/Story/<Test>.php`. */
    protected function projectRoot(): string
    {
        return dirname($this->testFile(), 3);
    }

    /** Directory holding approved `*.stree.txt` goldens; defaults to `golden/` next to the test class. */
    protected function goldenDir(): string
    {
        return dirname($this->testFile()) . '/golden';
    }

    /** Directory receiving actual `*.stree.txt` outputs on mismatch or missing golden. */
    protected function receivedDir(): string
    {
        return $this->projectRoot() . '/var/tmp/story-received';
    }

    /** @param array<string, mixed> $body */
    protected function assertStory(string $uri, int $code, string $path, array $body = []): void
    {
        $this->assertEnd($this->resource()->get($uri), $code, $path, $body);
        if (! $this->recordsTree()) {
            return;
        }

        $this->assertTree();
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

    protected function assertTree(): void
    {
        $resource = $this->resource;
        if (! $resource instanceof StoryResource) {
            $this->fail(
                'Cannot assert story tree: newResource() must return a StoryResource when recordsTree() is true.',
            );
        }

        $root = $this->projectRoot();
        $tree = (self::$trees[$root] ??= new StoryTree($root))->render($resource->flushLog());
        $files = new GoldenFiles($this->goldenDir(), $this->receivedDir());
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
                'Cannot determine file path for ' . static::class . '; override projectRoot() and goldenDir().',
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
