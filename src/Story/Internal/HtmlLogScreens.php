<?php

declare(strict_types=1);

namespace BEAR\Dev\Story\Internal;

use BEAR\Dev\Http\CreateResponse;
use BEAR\Dev\Http\HrefExtractor;
use BEAR\Dev\Types;
use BEAR\Resource\Code;
use BEAR\Resource\ResourceObject;
use BEAR\Resource\Uri;

use function array_shift;
use function count;
use function end;
use function explode;
use function in_array;
use function parse_url;
use function preg_match;
use function preg_match_all;
use function preg_replace;
use function preg_split;
use function sprintf;
use function str_replace;
use function str_starts_with;
use function strtolower;
use function substr;

use const PHP_URL_PATH;
use const PREG_OFFSET_CAPTURE;

/**
 * The screens of an HTML log written by HttpResource: its HTML responses, less the ones whose Location the next request follows
 *
 * @psalm-import-type LinkedRels from Types
 * @psalm-import-type LoggedRequest from Types
 * @psalm-import-type LoggedScreen from Types
 * @internal
 */
final class HtmlLogScreens
{
    private const REQUEST_SEPARATOR = "/\n\n(?=curl -s -i )/";
    private const STATUS_LINE = '/^HTTP\/\S+ \d{3}/m';

    /** escapeshellarg() quotes with ' on POSIX and with " on Windows */
    private const QUOTED_URL = '/[\'"](https?:\/\/[^\'"]*)[\'"]/';
    private const QUOTED_METHOD = '/ -X [\'"]([A-Z]+)[\'"] /';
    private const HREF_TEMPLATE_OR_QUERY = '/[?#{].*/s';
    private const HTML = 'text/html';

    /** Chrome writes the format that the extension of `--screenshot` names */
    private const SCREEN_EXTENSION = '.webp';

    /** The screenshot of each screen in the screen log, numbered from 1 in the order of the log */
    private const SCREEN_FILE = '%02d' . self::SCREEN_EXTENSION;
    public const SCREEN_FILES = '*' . self::SCREEN_EXTENSION;

    public function __construct(
        private readonly CreateResponse $createResponse,
        private readonly HrefExtractor $hrefExtractor,
    ) {
    }

    /**
     * @param list<string> $rels the rels the story follows, in order; each request takes the next one unless it follows a Location
     *
     * @return list<LoggedScreen>
     */
    public function screens(string $log, array $rels = []): array
    {
        $requests = $this->requests($log);
        $screens = [];
        $rel = null;
        foreach ($requests as $i => $request) {
            if ($i > 0 && ! $this->follows($requests[$i - 1]['ro'], $request)) {
                $rel = array_shift($rels);
            }

            $next = $requests[$i + 1] ?? null;
            if (! $this->isScreen($request['ro']) || ($next !== null && $this->follows($request['ro'], $next))) {
                continue;
            }

            $screens[] = [
                'file' => sprintf(self::SCREEN_FILE, count($screens) + 1),
                'path' => $request['path'],
                'code' => $request['ro']->code,
                'html' => (string) $request['ro']->view,
                'rel' => $rel,
            ];
        }

        return $screens;
    }

    /**
     * The rels of the GET links of the `Link` headers, by the path they point to, in the order met in the log
     *
     * @return LinkedRels
     */
    public function linkedPaths(string $log): array
    {
        $paths = [];
        foreach ($this->requests($log) as $request) {
            foreach ($this->hrefExtractor->linkHeaders($request['ro']) as $link) {
                $path = (string) preg_replace(self::HREF_TEMPLATE_OR_QUERY, '', $link->href);
                if ($link->method !== 'get' || in_array($link->rel, $paths[$path] ?? [], true)) {
                    continue;
                }

                $paths[$path][] = $link->rel;
            }
        }

        return $paths;
    }

    /** @return list<LoggedRequest> */
    private function requests(string $log): array
    {
        $blocks = preg_split(self::REQUEST_SEPARATOR, str_replace("\r\n", "\n", $log));
        $requests = [];
        foreach ($blocks === false ? [] : $blocks as $block) {
            if (preg_match(self::STATUS_LINE, $block, $status, PREG_OFFSET_CAPTURE) !== 1) {
                continue;
            }

            $command = substr($block, 0, $status[0][1]);
            if (preg_match_all(self::QUOTED_URL, $command, $urls) < 1) {
                continue;
            }

            $url = (string) end($urls[1]);
            $method = preg_match(self::QUOTED_METHOD, $command, $match) === 1 ? $match[1] : 'GET';
            $ro = ($this->createResponse)(new Uri($url), explode("\n", substr($block, $status[0][1])));
            $requests[] = ['method' => $method, 'path' => (string) parse_url($url, PHP_URL_PATH), 'ro' => $ro];
        }

        return $requests;
    }

    /**
     * Whether the next request is HttpResource following the Location of a 303, or of a 201
     *
     * @param LoggedRequest $next
     */
    private function follows(ResourceObject $ro, array $next): bool
    {
        $location = $this->header($ro, 'Location');
        $redirects = $ro->code === Code::SEE_OTHER || $ro->code === Code::CREATED;

        return $redirects && $location !== null && $next['method'] === 'GET' && parse_url($location, PHP_URL_PATH) === $next['path'];
    }

    private function isScreen(ResourceObject $ro): bool
    {
        $type = $this->header($ro, 'Content-Type');

        return $type !== null && str_starts_with(strtolower($type), self::HTML) && ($ro->code < 300 || $ro->code >= 400);
    }

    private function header(ResourceObject $ro, string $name): string|null
    {
        foreach ($ro->headers as $header => $value) {
            if (strtolower($header) === strtolower($name)) {
                return $value;
            }
        }

        return null;
    }
}
