<?php

declare(strict_types=1);

namespace BEAR\Dev\Story\Internal;

use function array_merge;
use function preg_match;
use function preg_match_all;
use function str_starts_with;
use function substr;

use const PREG_OFFSET_CAPTURE;

/**
 * The rels of the link chains in a golden that end below 400
 *
 * @internal
 */
final class FollowedLinks
{
    /** A value with a line break continues at the start of the next line, so a root is told by its request. */
    private const ROOT = "/^(?:resource|link)_request \S+ '/mu";
    private const LINK_ROOT = 'link_request ';

    /** A crawl link is logged by its key, not by the rel it follows */
    private const LINK = '/^├── links\[\d+\]: (?:self|new):(\S+)$/mu';

    /** A chain that ends in an exception has no code */
    private const LINK_RESPONSE_CODE = '/^└── close link_response\n    [├└]── code: (\d+)$/mu';
    private const STOP_CODE = 400;

    /** @return list<string> */
    public function rels(string $stree): array
    {
        $rels = [];
        foreach ($this->roots($stree) as $root) {
            if (! str_starts_with($root, self::LINK_ROOT) || ! $this->endsBelowStopCode($root)) {
                continue;
            }

            preg_match_all(self::LINK, $root, $links);
            $rels = array_merge($rels, $links[1]);
        }

        return $rels;
    }

    private function endsBelowStopCode(string $root): bool
    {
        return preg_match(self::LINK_RESPONSE_CODE, $root, $end) === 1 && (int) $end[1] < self::STOP_CODE;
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
