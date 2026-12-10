<?php

declare(strict_types=1);

namespace BEAR\Dev\Story\Internal;

use function array_merge;
use function array_slice;
use function in_array;
use function preg_match;
use function preg_match_all;
use function preg_split;
use function str_starts_with;
use function substr;

use const PREG_OFFSET_CAPTURE;

/**
 * The rels a golden follows, in order
 *
 * A chain stops at its first response of 400 or more; the links after it are not followed.
 *
 * @internal
 */
final class FollowedLinks
{
    /** A value with a line break continues at the start of the next line, so a root is told by its request. */
    private const ROOT = "/^(?:resource|link)_request \S+ '/mu";
    private const LINK_ROOT = 'link_request ';
    private const LINK = '/^├── links\[\d+\]: [a-z]+:(\S+)$/mu';
    private const TOP_LEVEL_REQUEST = '/^[├└]── resource_request /mu';
    private const RESPONSE_CODE = '/^[│ ]   └── close resource_response\n[│ ]       [├└]── code: (\d+)$/mu';
    private const LINK_RESPONSE_CODE = '/^└── close link_response\n    [├└]── code: (\d+)$/mu';
    private const STOP_CODE = 400;

    /** The responses whose Location the linker requests with GET before the next link */
    private const LOCATION_CODES = [201, 303];

    /** @return list<string> */
    public function rels(string $stree): array
    {
        $rels = [];
        foreach ($this->roots($stree) as $root) {
            if (! str_starts_with($root, self::LINK_ROOT)) {
                continue;
            }

            $rels = array_merge($rels, $this->followed($root));
        }

        return $rels;
    }

    /** @return list<string> */
    private function followed(string $root): array
    {
        preg_match_all(self::LINK, $root, $links);
        if (preg_match(self::LINK_RESPONSE_CODE, $root, $end) === 1 && (int) $end[1] < self::STOP_CODE) {
            return $links[1];
        }

        $codes = $this->codes($root);
        $consumed = 0;
        foreach ($codes as $i => $code) {
            $isLocation = $i > 0 && in_array($codes[$i - 1], self::LOCATION_CODES, true);
            if ($i > 0 && ! $isLocation) {
                $consumed++;
            }

            if ($code !== null && $code >= self::STOP_CODE) {
                return array_slice($links[1], 0, $consumed);
            }
        }

        return $links[1];
    }

    /** @return list<int|null> the code of each top-level request; null when it has no response */
    private function codes(string $root): array
    {
        $requests = array_slice((array) preg_split(self::TOP_LEVEL_REQUEST, $root), 1);
        $codes = [];
        foreach ($requests as $request) {
            $codes[] = preg_match(self::RESPONSE_CODE, (string) $request, $match) === 1 ? (int) $match[1] : null;
        }

        return $codes;
    }

    /** @return list<string> */
    private function roots(string $stree): array
    {
        preg_match_all(self::ROOT, $stree, $matches, PREG_OFFSET_CAPTURE);
        $roots = [];
        $starts = $matches[0];
        foreach ($starts as $i => [, $offset]) {
            $next = $starts[$i + 1][1] ?? null;
            $roots[] = $next === null ? substr($stree, $offset) : substr($stree, $offset, $next - $offset);
        }

        return $roots;
    }
}
