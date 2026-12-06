<?php

declare(strict_types=1);

namespace BEAR\Dev\Story;

use BEAR\Resource\AbstractUri;
use BEAR\Resource\Method;
use BEAR\Resource\RequestInterface;
use BEAR\Resource\ResourceInterface;
use BEAR\Resource\ResourceObject;
use BEAR\Resource\Types;
use Koriym\SemanticLogger\LogJson;
use Koriym\SemanticLogger\SemanticLoggerInterface;
use Override;
use Ray\Di\AbstractModule;
use Ray\Di\Injector;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

use function bin2hex;
use function getmypid;
use function is_dir;
use function mkdir;
use function random_bytes;
use function register_shutdown_function;
use function rmdir;
use function sprintf;
use function sys_get_temp_dir;
use function unlink;

/**
 * In-process ResourceInterface wired to a StoryModule and its DI-managed SemanticLoggerInterface.
 *
 * Manages a private per-process temporary directory for Ray.Di generated classes and cleans up only that
 * owned directory on process shutdown.
 *
 * @psalm-import-type Query from Types
 */
final class StoryResource implements ResourceInterface
{
    private static string|null $ownedTmpDir = null;
    private readonly ResourceInterface $resource;
    private readonly SemanticLoggerInterface $logger;

    public function __construct(AbstractModule $storyModule)
    {
        $injector = new Injector($storyModule, self::ownedTmpDir());
        $this->resource = $injector->getInstance(ResourceInterface::class);
        $this->logger = $injector->getInstance(SemanticLoggerInterface::class);
    }

    public function flushLog(): LogJson
    {
        return $this->logger->flush();
    }

    /** @param AbstractUri|string $uri */
    #[Override]
    public function newInstance($uri): ResourceObject
    {
        return $this->resource->newInstance($uri);
    }

    #[Override]
    public function object(ResourceObject $ro): RequestInterface
    {
        return $this->resource->object($ro);
    }

    /** @param AbstractUri|string $uri */
    #[Override]
    public function uri($uri): RequestInterface
    {
        return $this->resource->uri($uri);
    }

    /** @param Query $query */
    #[Override]
    public function newRequest(Method $method, string $uri, array $query = []): RequestInterface
    {
        return $this->resource->newRequest($method, $uri, $query);
    }

    /** @param Query $query */
    #[Override]
    public function crawl(string $uri, string $linkKey, array $query = []): ResourceObject
    {
        return $this->resource->crawl($uri, $linkKey, $query);
    }

    /** @param Query $query */
    #[Override]
    public function href(string $rel, array $query = [], ResourceObject|null $ro = null): ResourceObject
    {
        return $this->resource->href($rel, $query, $ro);
    }

    /** @param Query $query */
    #[Override]
    public function get(string $uri, array $query = []): ResourceObject
    {
        return $this->resource->get($uri, $query);
    }

    /** @param Query $query */
    #[Override]
    public function post(string $uri, array $query = []): ResourceObject
    {
        return $this->resource->post($uri, $query);
    }

    /** @param Query $query */
    #[Override]
    public function put(string $uri, array $query = []): ResourceObject
    {
        return $this->resource->put($uri, $query);
    }

    /** @param Query $query */
    #[Override]
    public function patch(string $uri, array $query = []): ResourceObject
    {
        return $this->resource->patch($uri, $query);
    }

    /** @param Query $query */
    #[Override]
    public function delete(string $uri, array $query = []): ResourceObject
    {
        return $this->resource->delete($uri, $query);
    }

    /** @param Query $query */
    #[Override]
    public function head(string $uri, array $query = []): ResourceObject
    {
        return $this->resource->head($uri, $query);
    }

    /** @param Query $query */
    #[Override]
    public function options(string $uri, array $query = []): ResourceObject
    {
        return $this->resource->options($uri, $query);
    }

    private static function ownedTmpDir(): string
    {
        if (self::$ownedTmpDir !== null && is_dir(self::$ownedTmpDir)) {
            return self::$ownedTmpDir;
        }

        $pid = getmypid();
        $dir = sprintf(
            '%s/bear-story-%d-%s',
            sys_get_temp_dir(),
            $pid === false ? 0 : $pid,
            bin2hex(random_bytes(6)),
        );
        if (! mkdir($dir, 0700, true) && ! is_dir($dir)) {
            throw new RuntimeException(sprintf('Failed to create temporary directory %s.', $dir));
        }

        self::$ownedTmpDir = $dir;
        register_shutdown_function(static function () use ($dir): void {
            self::removeOwnedDir($dir);
        });

        return $dir;
    }

    private static function removeOwnedDir(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }

        $entries = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($entries as $entry) {
            if (! $entry instanceof SplFileInfo) {
                continue;
            }

            $entry->isDir() ? @rmdir($entry->getPathname()) : @unlink($entry->getPathname());
        }

        @rmdir($dir);
    }
}
