<?php

declare(strict_types=1);

namespace BEAR\Dev\Story;

use BEAR\Dev\Http\HttpResource;
use BEAR\Dev\Story\Exception\StoryException;
use BEAR\Dev\Story\Internal\GoldenFiles;
use BEAR\Dev\Story\Internal\StoryTree;
use BEAR\Resource\LinkType;
use BEAR\Resource\ResourceInterface;
use BEAR\Resource\ResourceObject;
use Koriym\FileUpload\AbstractFileUpload;
use Koriym\FileUpload\FileUpload;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

use function array_key_exists;
use function array_map;
use function dirname;
use function explode;
use function file_get_contents;
use function is_array;
use function is_file;
use function is_int;
use function is_object;
use function is_string;
use function preg_match;
use function property_exists;
use function sprintf;
use function strpbrk;
use function unlink;

/** Base class for URI-driven link story tests. */
abstract class AbstractStoryTest extends TestCase
{
    /** `/a`, `\\server\share\a`, `C:\a`, `C:/a` */
    private const ABSOLUTE_PATH = '#\A(?:/|\\\\\\\\|[A-Za-z]:[/\\\\])#';

    /** PHP nests a multipart field name at `[` and turns `.` and spaces into `_`. */
    private const FIELD_NAME_PHP_CHANGES = '[. ';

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

    /** Per-story log file path `<dir>/<slug>.log` for HttpResource::create(). */
    protected function storyLog(string $dir): string
    {
        return GoldenFiles::logFile($dir, $this->storyName());
    }

    /** Project root directory (nearest composer.json). */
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

    /** @internal */
    protected function goldenFiles(): GoldenFiles
    {
        return new GoldenFiles(
            dirname($this->testFile()) . '/golden',
            $this->projectRoot() . '/var/tmp/story-received',
        );
    }

    /**
     * @param array<string, mixed>  $body
     * @param array<string, string> $files Field name => file path, relative to projectRoot(); sent with the first link that posts.
     *                                     A field name is plain: `images[0]` throws StoryException.
     */
    protected function assertStory(string $uri, int $code, string $path, array $body = [], array $files = []): void
    {
        $resource = $this->resource();
        $ro = $this->get($resource, $uri, $files);
        if (! $resource instanceof StoryResource) {
            $this->assertEnd($ro, $code, $path, $body);

            return;
        }

        try {
            $this->assertEnd($ro, $code, $path, $body);
        } catch (AssertionFailedError $e) {
            $comparison = $e instanceof ExpectationFailedException ? $e->getComparisonFailure() : null;

            throw new ExpectationFailedException($this->withTree($e, $resource), $comparison, $e);
        }

        $this->assertTree($resource);
    }

    /**
     * The end says that the story went wrong, and the tree says where
     *
     * The tree is not written as received: `story-accept` would make a story that ends wrong the golden one.
     */
    private function withTree(AssertionFailedError $end, StoryResource $resource): string
    {
        $tree = $this->renderTree($resource);
        $golden = $this->goldenFiles()->goldenFile($this->storyName());
        if (! is_file($golden)) {
            return sprintf("%s\n\nThe tree of the story (no golden file at %s):\n%s", $end->getMessage(), $golden, $tree);
        }

        try {
            $this->assertSame(file_get_contents($golden), $tree);
        } catch (ExpectationFailedException $e) {
            return sprintf("%s\n\nThe tree of the story differs from %s:%s", $end->getMessage(), $golden, (string) $e->getComparisonFailure()?->getDiff());
        }

        return sprintf("%s\n\nThe tree of the story is the same as %s", $end->getMessage(), $golden);
    }

    /** @param array<string, string> $files */
    private function get(ResourceInterface $resource, string $uri, array $files): ResourceObject
    {
        if ($files === []) {
            return $resource->get($uri);
        }

        if (LinkType::listFromUri($uri) === []) {
            throw new StoryException(sprintf('The story %s has no link to send its files with. A file goes with the first link that posts.', $uri));
        }

        $uploads = [];
        $saved = $_FILES;
        try {
            foreach ($files as $field => $file) {
                if (strpbrk((string) $field, self::FIELD_NAME_PHP_CHANGES) !== false) {
                    throw new StoryException(sprintf('The file field "%s" is not plain. A story sends a file under a name without "[", "." or a space.', $field));
                }

                $uploads[$field] = $this->upload($file);
            }

            if ($resource instanceof HttpResource) {
                return $resource->get($uri, $uploads);
            }

            $_FILES = array_map(
                static fn (AbstractFileUpload $upload): array => $upload->toArray() + ['full_path' => $upload->name],
                $uploads,
            );

            return $resource->get($uri);
        } finally {
            $_FILES = $saved;
            foreach ($uploads as $upload) {
                @unlink($upload->tmpName);
            }
        }
    }

    /** The upload is a copy, which a handler may move */
    private function upload(string $file): AbstractFileUpload
    {
        return FileUpload::fromFile(preg_match(self::ABSOLUTE_PATH, $file) === 1 ? $file : $this->projectRoot() . '/' . $file);
    }

    /** @param array<string, mixed> $body Dot-notation keys traverse nested arrays/objects */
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
        $tree = $this->renderTree($resource);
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

    private function renderTree(StoryResource $resource): string
    {
        $root = $this->projectRoot();

        return (self::$trees[$root] ??= new StoryTree($root))->render($resource->flushLog());
    }

    /** @psalm-suppress InternalMethod PHPUnit exposes no public data-set key accessor */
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
            throw new StoryException(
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
