<?php

declare(strict_types=1);

namespace BEAR\Dev\Story\Internal;

use BEAR\Dev\Types;
use Closure;

use function array_map;
use function array_pop;
use function array_reverse;
use function array_shift;
use function array_slice;
use function count;
use function end;
use function is_string;
use function parse_url;
use function preg_match;
use function preg_match_all;
use function preg_replace;
use function reset;
use function sprintf;
use function str_replace;
use function str_starts_with;
use function strtr;
use function substr;

use const PHP_URL_FRAGMENT;
use const PHP_URL_HOST;
use const PHP_URL_PATH;
use const PHP_URL_SCHEME;
use const PREG_OFFSET_CAPTURE;
use const PREG_SET_ORDER;

/**
 * The pages a story passes through, one Markdown line each; the end page carries the status code.
 *
 * @psalm-import-type StoryEntry from StoryDocs
 * @psalm-import-type FlowPage from Types
 * @psalm-import-type FlowRoute from Types
 * @internal
 */
final class StoryFlow
{
    private const TOP_LEVEL_REQUEST = "/^[├└]── resource_request (\S+) '((?:[^']|'\\\\'')+)'/mu";
    private const ROOT_REQUEST = "/\Aresource_request (\S+) '((?:[^']|'\\\\'')+)'/u";
    private const LINK_ROOT = 'link_request ';

    /** A value with a line break continues at the start of the next line, so a root is told by its request. */
    private const ROOT = '/^(?:resource|link)_request /mu';
    private const POSIX_QUOTED_APOSTROPHE = "'\\''";
    private const DIRECTORY_INDEX = '#/index\z#';

    /** AbstractStoryTest::assertStory() requests the story URI with GET. */
    private const STORY_METHOD = 'get';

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

    public function __construct(
        private readonly SourceUrl $sourceUrl,
    ) {
    }

    /**
     * @param StoryEntry $entry
     *
     * @return list<string>
     */
    public function lines(array $entry): array
    {
        $route = $this->route($entry);

        return $this->join($route, array_map($this->link(...), $route['middle']), $this->link(...));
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

        return $this->join($route, $first, $this->text(...));
    }

    /**
     * @param FlowRoute                $route
     * @param list<string>             $middle
     * @param Closure(FlowPage):string $format
     *
     * @return list<string>
     */
    private function join(array $route, array $middle, Closure $format): array
    {
        $end = array_map($format, $route['end']);
        if ($end !== [] && $route['code'] !== null) {
            $end[0] .= sprintf(' `%d`', $route['code']);
        }

        return [...array_map($format, $route['start']), ...$middle, ...$end];
    }

    /** @param FlowPage $page */
    private function link(array $page): string
    {
        $url = $page['uri'] === null ? null : $this->sourceUrl->of($page['uri'], $page['method']);

        return $url === null ? $this->text($page) : sprintf('[%s](%s)', $this->text($page), $url);
    }

    /**
     * @param StoryEntry $entry
     *
     * @return FlowRoute
     */
    private function route(array $entry): array
    {
        $stree = $this->storyTree($entry['stree']);
        $single = $this->singleRequest($entry, $stree);
        if ($single !== null) {
            return ['start' => [], 'middle' => [], 'end' => [$single], 'code' => $entry['code']];
        }

        $requested = $this->linkedPages((string) $stree);
        $endPath = $entry['code'] !== null ? $entry['path'] : null;
        if ($entry['uri'] === null && $endPath === null) {
            $pages = $requested;
            $first = array_shift($pages);
            $last = array_pop($pages);

            return ['start' => $this->optional($first), 'middle' => $pages, 'end' => $this->optional($last), 'code' => null];
        }

        [$start, $pages] = $this->startPage($requested, $entry['uri']);
        [$end, $pages] = $this->endPage($pages, $requested, $endPath);

        return ['start' => $start, 'middle' => $pages, 'end' => $end, 'code' => $entry['code']];
    }

    /**
     * @param list<FlowPage> $pages
     *
     * @return array{list<FlowPage>, list<FlowPage>} the start page and the pages after it
     */
    private function startPage(array $pages, string|null $uri): array
    {
        if ($uri === null) {
            return [[], $pages];
        }

        $story = $this->storyPage($uri);
        $first = $this->sameResource(reset($pages), $story);

        return $first === null ? [[$story], $pages] : [[$first], array_slice($pages, 1)];
    }

    /**
     * @param list<FlowPage> $pages
     * @param list<FlowPage> $requested
     *
     * @return array{list<FlowPage>, list<FlowPage>} the end page and the pages before it
     */
    private function endPage(array $pages, array $requested, string|null $path): array
    {
        if ($path === null) {
            return [[], $pages];
        }

        $last = $this->samePage(end($pages), $path);

        return $last === null
            ? [[$this->lastRequest($requested, $path)], $pages]
            : [[$last], array_slice($pages, 0, -1)];
    }

    /**
     * @param FlowPage|null $page
     *
     * @return list<FlowPage>
     */
    private function optional(array|null $page): array
    {
        return $page === null ? [] : [$page];
    }

    /**
     * @param FlowPage|false $page
     *
     * @return FlowPage|null
     */
    private function samePage(array|false $page, string $path): array|null
    {
        return $page !== false && $this->directoryPath($page['path']) === $this->directoryPath($path) ? $page : null;
    }

    /**
     * @param FlowPage|false $page
     * @param FlowPage       $other
     *
     * @return FlowPage|null
     */
    private function sameResource(array|false $page, array $other): array|null
    {
        return $page !== false && $this->sameOrigin($page, $other) ? $this->samePage($page, $other['path']) : null;
    }

    /**
     * A story URI without scheme and host runs on the app's context scheme, so it matches any origin.
     *
     * @param FlowPage $page
     * @param FlowPage $other
     */
    private function sameOrigin(array $page, array $other): bool
    {
        $origin = $this->origin($page);
        $otherOrigin = $this->origin($other);

        return $origin === null || $otherOrigin === null || $origin === $otherOrigin;
    }

    /** @param FlowPage $page */
    private function origin(array $page): string|null
    {
        $uri = (string) $page['uri'];
        $scheme = parse_url($uri, PHP_URL_SCHEME);

        return is_string($scheme) ? sprintf('%s://%s', $scheme, (string) parse_url($uri, PHP_URL_HOST)) : null;
    }

    /**
     * @param list<FlowPage> $requested
     *
     * @return FlowPage
     */
    private function lastRequest(array $requested, string $path): array
    {
        foreach (array_reverse($requested) as $page) {
            if ($this->samePage($page, $path) !== null) {
                return ['path' => $path, 'uri' => $page['uri'], 'method' => $page['method']];
            }
        }

        return ['path' => $path, 'uri' => null, 'method' => null];
    }

    /**
     * A story without links stays on the page it requests; its stree logs that request at the root,
     * with the requests the page makes under it.
     *
     * @param StoryEntry $entry
     *
     * @return FlowPage|null
     */
    private function singleRequest(array $entry, string|null $stree): array|null
    {
        $uri = $entry['uri'];
        if ($uri !== null && (string) parse_url($uri, PHP_URL_FRAGMENT) !== '') {
            return null;
        }

        if ($stree !== null) {
            return preg_match(self::ROOT_REQUEST, $stree, $match) === 1 ? $this->page($match[1], $match[2]) : null;
        }

        return $uri === null ? null : $this->samePage($this->storyPage($uri), (string) $entry['path']);
    }

    /** A request made before assertStory(), such as one that seeds data, is logged as an earlier root. */
    private function storyTree(string|null $stree): string|null
    {
        if ($stree === null) {
            return null;
        }

        preg_match_all(self::ROOT, $stree, $roots, PREG_OFFSET_CAPTURE);
        $last = end($roots[0]);

        return $last === false ? $stree : substr($stree, $last[1]);
    }

    /**
     * The requests a link story makes under its root. Consecutive requests to one page make one page
     * that keeps the last request.
     *
     * @return list<FlowPage>
     */
    private function linkedPages(string $stree): array
    {
        if (! str_starts_with($stree, self::LINK_ROOT)) {
            return [];
        }

        preg_match_all(self::TOP_LEVEL_REQUEST, $stree, $matches, PREG_SET_ORDER);
        $pages = [];
        foreach ($matches as [, $method, $quotedUri]) {
            $page = $this->page($method, $quotedUri);
            if ($this->sameResource(end($pages), $page) !== null) {
                array_pop($pages);
            }

            $pages[] = $page;
        }

        return $pages;
    }

    /** @return FlowPage */
    private function page(string $method, string $quotedUri): array
    {
        $uri = str_replace(self::POSIX_QUOTED_APOSTROPHE, "'", $quotedUri);

        return ['path' => $this->uriPath($uri), 'uri' => $uri, 'method' => $method];
    }

    /** @return FlowPage */
    private function storyPage(string $uri): array
    {
        return ['path' => $this->uriPath($uri), 'uri' => $uri, 'method' => self::STORY_METHOD];
    }

    private function uriPath(string $uri): string
    {
        $path = parse_url($uri, PHP_URL_PATH);

        return is_string($path) && $path !== '' ? $path : '/';
    }

    /** A request to a directory, such as `/` or `/blog/`, runs its `index` resource. */
    private function directoryPath(string $path): string
    {
        return (string) preg_replace(self::DIRECTORY_INDEX, '/', $path);
    }

    /** @param FlowPage $page */
    private function text(array $page): string
    {
        return strtr($this->directoryPath($page['path']), self::MARKDOWN_ESCAPES);
    }
}
