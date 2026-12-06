<?php

declare(strict_types=1);

namespace BEAR\Dev\Story;

use BEAR\Dev\Story\Internal\StoryModule;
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
use RuntimeException;

use function bin2hex;
use function getmypid;
use function is_dir;
use function is_link;
use function mkdir;
use function random_bytes;
use function register_shutdown_function;
use function rmdir;
use function scandir;
use function sprintf;
use function sys_get_temp_dir;
use function unlink;

/**
 * In-process ResourceInterface that follows #[Link]-declared methods and records every request into a SemanticLogger.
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

    /** @param list<string> $redactedParams */
    public function __construct(AbstractModule $module, array $redactedParams = [])
    {
        $injector = new Injector(new StoryModule($module, $redactedParams), self::ownedTmpDir());
        $this->resource = $injector->getInstance(ResourceInterface::class);
        $this->logger = $injector->getInstance(SemanticLoggerInterface::class);
    }

    /**
     * Builds a StoryResource for a BEAR.Sunday application context.
     *
     * @param non-empty-string $appName
     * @param non-empty-string $context
     * @param list<string>     $redactedParams
     */
    public static function create(
        string $appName,
        string $context = 'app',
        array $redactedParams = [],
        AbstractModule|null $overrideModule = null,
    ): self {
        return new self(StoryModule::appModule($appName, $context, $overrideModule), $redactedParams);
    }

    /** @internal */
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

        $entries = scandir($dir);
        if ($entries === false) {
            return;
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $dir . '/' . $entry;
            if (is_dir($path) && ! is_link($path)) {
                self::removeOwnedDir($path);
                continue;
            }

            @unlink($path);
        }

        @rmdir($dir);
    }
}
