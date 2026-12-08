<?php

declare(strict_types=1);

namespace BEAR\Dev\Story\Internal;

use ReflectionClass;
use ReflectionMethod;

use function array_keys;
use function array_map;
use function class_exists;
use function explode;
use function file_get_contents;
use function implode;
use function is_array;
use function is_file;
use function is_string;
use function json_decode;
use function parse_url;
use function preg_match;
use function rawurlencode;
use function realpath;
use function rtrim;
use function str_ends_with;
use function str_replace;
use function str_starts_with;
use function strlen;
use function strtolower;
use function strtr;
use function substr;
use function ucfirst;
use function ucwords;

use const PHP_URL_HOST;
use const PHP_URL_PATH;
use const PHP_URL_SCHEME;

/**
 * The `--source-url` link of the resource method a request runs.
 *
 * @internal
 */
final class SourceUrl
{
    private const RESOURCE_CLASS_SUFFIX = '/\A[A-Za-z_]\w*(?:\\\\[A-Za-z_]\w*)*\z/';
    private const APP_HOST = 'self';

    /** @var list<string> */
    private readonly array $namespaces;
    private readonly string $root;
    private readonly string $vendor;

    public function __construct(
        private readonly string|null $template,
        string $projectRoot,
        string $vendorDir,
    ) {
        $this->root = $this->dir($projectRoot);
        $this->vendor = $this->dir($vendorDir);
        $this->namespaces = $template === null ? [] : $this->namespaces($projectRoot . '/composer.json');
    }

    public function of(string $uri, string|null $method): string|null
    {
        $class = $this->template === null ? null : $this->resourceClass($uri);
        if ($this->template === null || $class === null) {
            return null;
        }

        $source = $this->source(new ReflectionClass($class), $method);
        $path = $this->realPath($source->getFileName());
        if (! str_starts_with($path, $this->root)) {
            return null;
        }

        return strtr($this->template, [
            '{path}' => implode('/', array_map(rawurlencode(...), explode('/', substr($path, strlen($this->root))))),
            '{file}' => str_replace(['%2F', '%3A'], ['/', ':'], rawurlencode($path)),
            '{line}' => (string) $source->getStartLine(),
        ]);
    }

    /**
     * A method declared outside the project or in its vendor directory gives way to the class.
     *
     * @param ReflectionClass<object> $class
     *
     * @return ReflectionClass<object>|ReflectionMethod
     */
    private function source(ReflectionClass $class, string|null $method): ReflectionClass|ReflectionMethod
    {
        $onMethod = 'on' . ucfirst(strtolower((string) $method));
        if ($method === null || ! $class->hasMethod($onMethod)) {
            return $class;
        }

        $reflection = $class->getMethod($onMethod);
        $path = $this->realPath($reflection->getFileName());

        return str_starts_with($path, $this->root) && ! str_starts_with($path, $this->vendor) ? $reflection : $class;
    }

    /**
     * Maps a URI to its class the way BEAR.Resource's AppAdapter does.
     *
     * @return class-string|null
     */
    private function resourceClass(string $uri): string|null
    {
        $scheme = parse_url($uri, PHP_URL_SCHEME);
        $path = parse_url($uri, PHP_URL_PATH);
        if (! is_string($scheme) || ! is_string($path) || $path === '' || parse_url($uri, PHP_URL_HOST) !== self::APP_HOST) {
            return null;
        }

        if (str_ends_with($path, '/')) {
            $path .= 'index';
        }

        $suffix = str_replace(['-', '/'], ['', '\\'], ucfirst($scheme) . ucwords($path, '/-'));
        if (preg_match(self::RESOURCE_CLASS_SUFFIX, $suffix) !== 1) {
            return null;
        }

        foreach ($this->namespaces as $namespace) {
            $class = $namespace . 'Resource\\' . $suffix;
            if (class_exists($class)) {
                return $class;
            }
        }

        return null;
    }

    /** @return list<string> the psr-4 namespaces of `autoload` and `autoload-dev` */
    private function namespaces(string $composerJson): array
    {
        $composer = is_file($composerJson) ? json_decode((string) file_get_contents($composerJson), true) : null;
        $namespaces = [];
        foreach (['autoload', 'autoload-dev'] as $section) {
            $entries = is_array($composer) && is_array($composer[$section] ?? null) ? ($composer[$section]['psr-4'] ?? null) : null;
            foreach (array_keys(is_array($entries) ? $entries : []) as $namespace) {
                if (! is_string($namespace) || $namespace === '') {
                    continue;
                }

                $namespaces[] = $namespace;
            }
        }

        return $namespaces;
    }

    private function realPath(string|false $file): string
    {
        $real = is_string($file) ? realpath($file) : false;

        return is_string($real) ? str_replace('\\', '/', $real) : '';
    }

    private function dir(string $path): string
    {
        return rtrim(str_replace('\\', '/', realpath($path) ?: $path), '/') . '/';
    }
}
