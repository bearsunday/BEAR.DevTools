<?php

declare(strict_types=1);

namespace BEAR\Dev\Story\Internal;

use function array_map;
use function array_pop;
use function array_shift;
use function array_slice;
use function count;
use function end;
use function is_string;
use function parse_url;
use function preg_match_all;
use function sprintf;
use function str_replace;
use function strtr;

use const PHP_URL_PATH;

/**
 * The pages a story passes through, one Markdown line each; the end page carries the status code.
 *
 * @psalm-import-type StoryEntry from StoryDocs
 * @psalm-type FlowRoute = array{start: list<string>, middle: list<string>, end: list<string>, code: int|null}
 * @internal
 */
final class StoryFlow
{
    private const TOP_LEVEL_REQUEST_URI = "/^[├└]── resource_request \S+ '((?:[^']|'\\\\'')+)'/mu";
    private const POSIX_QUOTED_APOSTROPHE = "'\\''";

    /** Keeps a path literal in a table cell and a paragraph, under both kramdown and GitHub. */
    private const MARKDOWN_ESCAPES = [
        '\\' => '\\\\',
        '`' => '\\`',
        '*' => '\\*',
        '_' => '\\_',
        '[' => '\\[',
        ']' => '\\]',
        '|' => '\\|',
        '-' => '\\-',
        '.' => '\\.',
        "'" => "\\'",
        '"' => '\\"',
        '$' => '\\$',
        '{' => '\\{',
        '<' => '&lt;',
        '>' => '&gt;',
        '&' => '&amp;',
        '~' => '&#126;',
        "\r\n" => ' ',
        "\n" => ' ',
        "\r" => ' ',
    ];

    /**
     * @param StoryEntry $entry
     *
     * @return list<string>
     */
    public function lines(array $entry): array
    {
        $route = $this->route($entry);

        return $this->join($route, array_map($this->text(...), $route['middle']));
    }

    /**
     * The middle pages shrink to the first one and their count.
     *
     * @param StoryEntry $entry
     *
     * @return list<string>
     */
    public function summary(array $entry): array
    {
        $route = $this->route($entry);
        $middle = $route['middle'];
        $first = $middle === [] ? [] : [sprintf('%s (%d)', $this->text($middle[0]), count($middle))];

        return $this->join($route, $first);
    }

    /**
     * @param FlowRoute    $route
     * @param list<string> $middle
     *
     * @return list<string>
     */
    private function join(array $route, array $middle): array
    {
        $end = array_map($this->text(...), $route['end']);
        if ($end !== [] && $route['code'] !== null) {
            $end[0] .= sprintf(' `%d`', $route['code']);
        }

        return [...array_map($this->text(...), $route['start']), ...$middle, ...$end];
    }

    /**
     * @param StoryEntry $entry
     *
     * @return FlowRoute
     */
    private function route(array $entry): array
    {
        $paths = $this->streePaths($entry['stree']);
        $start = $entry['uri'] !== null ? $this->uriPath($entry['uri']) : null;
        $endPath = $entry['code'] !== null ? $entry['path'] : null;
        if ($start === null && $endPath === null) {
            $first = array_shift($paths);
            $last = array_pop($paths);

            return ['start' => $this->optional($first), 'middle' => $paths, 'end' => $this->optional($last), 'code' => null];
        }

        return [
            'start' => $this->optional($start),
            'middle' => $this->trimEndpoints($paths, $start, $endPath),
            'end' => $this->optional($endPath),
            'code' => $entry['code'],
        ];
    }

    /** @return list<string> */
    private function optional(string|null $path): array
    {
        return $path === null ? [] : [$path];
    }

    /**
     * @param list<string> $paths
     *
     * @return list<string>
     */
    private function trimEndpoints(array $paths, string|null $start, string|null $endPath): array
    {
        if ($start !== null && $this->rootPath($paths[0] ?? '') === $this->rootPath($start)) {
            array_shift($paths);
        }

        if ($endPath !== null && $this->rootPath(array_slice($paths, -1)[0] ?? '') === $this->rootPath($endPath)) {
            array_pop($paths);
        }

        return $paths;
    }

    /** @return list<string> */
    private function streePaths(string|null $stree): array
    {
        if ($stree === null) {
            return [];
        }

        preg_match_all(self::TOP_LEVEL_REQUEST_URI, $stree, $matches);
        $paths = [];
        foreach ($matches[1] as $quotedUri) {
            $path = $this->uriPath(str_replace(self::POSIX_QUOTED_APOSTROPHE, "'", $quotedUri));
            if ($paths !== [] && $this->rootPath(end($paths)) === $this->rootPath($path)) {
                continue;
            }

            $paths[] = $path;
        }

        return $paths;
    }

    private function uriPath(string $uri): string
    {
        $path = parse_url($uri, PHP_URL_PATH);

        return is_string($path) && $path !== '' ? $path : '/';
    }

    /** A request to `/` runs the `/index` resource. */
    private function rootPath(string $path): string
    {
        return $path === '/index' ? '/' : $path;
    }

    private function text(string $path): string
    {
        return strtr($this->rootPath($path), self::MARKDOWN_ESCAPES);
    }
}
