<?php

declare(strict_types=1);

namespace BEAR\Dev\Story\Internal;

use BEAR\Dev\Story\Exception\StoryException;
use ReflectionClass;
use ReflectionMethod;

use function array_keys;
use function array_slice;
use function class_exists;
use function count;
use function file_get_contents;
use function in_array;
use function is_array;
use function is_file;
use function is_int;
use function is_string;
use function sprintf;
use function token_get_all;

use const T_CLASS;
use const T_NAME_QUALIFIED;
use const T_NAMESPACE;
use const T_STRING;
use const T_WHITESPACE;

/**
 * @psalm-type LoadedStory = array{
 *     title: string,
 *     slug: string,
 *     uri: string,
 *     code: int,
 *     path: string,
 *     description: string,
 *     flows: list<string>,
 *     alps: string
 * }
 * @internal
 */
final class StoryLoader
{
    private const REQUIRED_PREFIX = ['uri', 'code', 'path', 'body'];
    private const ALLOWED_META = ['description', 'flow', 'alps'];

    /**
     * @param list<string> $methods Optional public static provider method names to load
     *
     * @return array<string, LoadedStory> keyed by slug
     */
    public static function load(string $file, array $methods = []): array
    {
        if (! is_file($file)) {
            throw new StoryException(sprintf('Stories file not found: %s', $file));
        }

        $classes = self::declaredClasses($file);
        if ($classes === []) {
            throw new StoryException(sprintf('No class declared in %s', $file));
        }

        $stories = [];
        $matched = [];
        foreach ($classes as $class) {
            if (! class_exists($class, false)) {
                /** @psalm-suppress UnresolvableInclude */
                require_once $file;
            }

            if (! class_exists($class)) {
                continue;
            }

            self::collectFromClass($class, $methods, $stories, $matched);
        }

        foreach ($methods as $requested) {
            if (! isset($matched[$requested])) {
                throw new StoryException(sprintf('Story provider method "%s" not found in %s.', $requested, $file));
            }
        }

        return $stories;
    }

    /**
     * @param class-string               $class
     * @param list<string>               $methods
     * @param array<string, LoadedStory> $stories
     * @param array<string, true>        $matched
     */
    private static function collectFromClass(string $class, array $methods, array &$stories, array &$matched): void
    {
        $reflection = new ReflectionClass($class);
        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if (! $method->isStatic() || $method->getNumberOfRequiredParameters() > 0) {
                continue;
            }

            $name = $method->getName();
            if ($methods !== [] && ! in_array($name, $methods, true)) {
                continue;
            }

            $matched[$name] = true;
            $rows = $method->invoke(null);
            if (! is_array($rows)) {
                continue;
            }

            self::collectRows($rows, $class . '::' . $name, $stories);
        }
    }

    /**
     * @param array<array-key, mixed>    $rows
     * @param array<string, LoadedStory> $stories
     */
    private static function collectRows(array $rows, string $source, array &$stories): void
    {
        foreach ($rows as $title => $row) {
            if (! is_string($title) || ! is_array($row) || ! isset($row['uri'])) {
                continue;
            }

            $loaded = self::parseRow($title, $row, $source);
            $slug = $loaded['slug'];
            if (isset($stories[$slug]) && $stories[$slug] !== $loaded) {
                throw new StoryException(sprintf('Conflicting duplicate story "%s" in %s.', $title, $source));
            }

            $stories[$slug] = $loaded;
        }
    }

    /**
     * @param array<array-key, mixed> $row
     *
     * @return LoadedStory
     */
    private static function parseRow(string $title, array $row, string $source): array
    {
        $keys = array_keys($row);
        if (array_slice($keys, 0, 4) !== self::REQUIRED_PREFIX) {
            throw new StoryException(sprintf(
                'Story "%s" in %s must start with keys uri, code, path, body in order (use --method=<name> to select specific provider methods).',
                $title,
                $source,
            ));
        }

        self::assertAllowedMetaKeys($title, array_slice($keys, 4), $source);

        if (! is_string($row['uri']) || ! is_int($row['code']) || ! is_string($row['path'])) {
            throw new StoryException(sprintf('Story "%s" in %s has invalid uri, code, or path types.', $title, $source));
        }

        $description = $row['description'] ?? '';
        $alps = $row['alps'] ?? '';
        if (! is_string($description) || ! is_string($alps)) {
            throw new StoryException(sprintf('Story "%s" in %s must have string description and alps.', $title, $source));
        }

        return [
            'title' => $title,
            'slug' => GoldenFiles::slugName($title),
            'uri' => $row['uri'],
            'code' => $row['code'],
            'path' => $row['path'],
            'description' => $description,
            'flows' => self::parseFlows($title, $row['flow'] ?? [], $source),
            'alps' => $alps,
        ];
    }

    /** @param list<int|string> $extraKeys */
    private static function assertAllowedMetaKeys(string $title, array $extraKeys, string $source): void
    {
        foreach ($extraKeys as $key) {
            if (! is_string($key) || ! in_array($key, self::ALLOWED_META, true)) {
                throw new StoryException(sprintf(
                    'Unknown story metadata key "%s" in story "%s" (%s).',
                    (string) $key,
                    $title,
                    $source,
                ));
            }
        }
    }

    /** @return list<string> */
    private static function parseFlows(string $title, mixed $raw, string $source): array
    {
        if (is_string($raw)) {
            return $raw === '' ? [] : [$raw];
        }

        if (! is_array($raw)) {
            throw new StoryException(sprintf('Story "%s" in %s has invalid flow metadata.', $title, $source));
        }

        $flows = [];
        foreach ($raw as $item) {
            if (! is_string($item) || $item === '') {
                throw new StoryException(sprintf('Story "%s" in %s has non-string flow tag.', $title, $source));
            }

            $flows[] = $item;
        }

        return $flows;
    }

    /** @return list<string> */
    private static function declaredClasses(string $file): array
    {
        $source = file_get_contents($file);
        if ($source === false) {
            throw new StoryException(sprintf('Failed to read %s.', $file));
        }

        $tokens = token_get_all($source);
        $namespace = '';
        $classes = [];
        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];
            if (! is_array($token)) {
                continue;
            }

            if ($token[0] === T_NAMESPACE) {
                $namespace = self::nextNameToken($tokens, $i + 1, $count);
                continue;
            }

            if ($token[0] !== T_CLASS) {
                continue;
            }

            $name = self::nextNameToken($tokens, $i + 1, $count);
            if ($name === '') {
                continue;
            }

            $classes[] = $namespace !== '' ? $namespace . '\\' . $name : $name;
        }

        return $classes;
    }

    /** @param list<array{0: int, 1: string, 2: int}|string> $tokens */
    private static function nextNameToken(array $tokens, int $start, int $count): string
    {
        for ($i = $start; $i < $count; $i++) {
            $token = $tokens[$i];
            if (! is_array($token)) {
                return '';
            }

            if ($token[0] === T_WHITESPACE) {
                continue;
            }

            if ($token[0] === T_STRING || $token[0] === T_NAME_QUALIFIED) {
                return $token[1];
            }

            return '';
        }

        return '';
    }
}
