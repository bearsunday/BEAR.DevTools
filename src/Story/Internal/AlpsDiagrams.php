<?php

declare(strict_types=1);

namespace BEAR\Dev\Story\Internal;

use function array_filter;
use function array_map;
use function array_shift;
use function array_values;
use function count;
use function explode;
use function implode;
use function is_file;
use function rawurlencode;
use function realpath;
use function str_repeat;
use function str_replace;

/**
 * The files asd writes for an ALPS profile in one directory, as URLs relative to the Story Docs pages.
 * Each method returns null when its file is not in the directory.
 *
 * @internal
 */
final class AlpsDiagrams
{
    private readonly string $baseUrl;

    public function __construct(
        private readonly string $dir,
        string $pagesDir,
    ) {
        $this->baseUrl = $this->relativeUrl($this->segments($pagesDir), $this->segments($dir));
    }

    public function svg(): string|null
    {
        return $this->url('alps.svg');
    }

    public function html(): string|null
    {
        return $this->url('alps.html');
    }

    public function flowSvg(string $flow): string|null
    {
        return $this->url('alps.' . $flow . '.svg');
    }

    private function url(string $file): string|null
    {
        return is_file($this->dir . '/' . $file) ? $this->baseUrl . rawurlencode($file) : null;
    }

    /** @return list<string> */
    private function segments(string $dir): array
    {
        $path = realpath($dir);

        return array_values(array_filter(
            explode('/', str_replace('\\', '/', $path === false ? $dir : $path)),
            static fn (string $segment): bool => $segment !== '',
        ));
    }

    /**
     * @param list<string> $from
     * @param list<string> $to
     */
    private function relativeUrl(array $from, array $to): string
    {
        while ($from !== [] && $to !== [] && $from[0] === $to[0]) {
            array_shift($from);
            array_shift($to);
        }

        return str_repeat('../', count($from)) . implode('', array_map(
            static fn (string $segment): string => rawurlencode($segment) . '/',
            $to,
        ));
    }
}
