<?php

declare(strict_types=1);

namespace BEAR\Dev\Story\Internal;

use function array_pop;
use function array_shift;
use function array_slice;
use function count;
use function end;
use function implode;
use function is_string;
use function parse_url;
use function preg_match_all;
use function rawurlencode;
use function rtrim;
use function sprintf;
use function str_replace;

use const PHP_URL_PATH;

/**
 * @psalm-import-type StoryEntry from StoryDocs
 * @psalm-type FlowGroups = array{flows: array<array-key, list<StoryEntry>>, untagged: list<StoryEntry>}
 * @internal
 */
final class StoryIndexRenderer
{
    private const TOP_LEVEL_REQUEST_URI = "/^[├└]── resource_request \S+ '((?:[^']|'\\\\'')+)'/mu";
    private const POSIX_QUOTED_APOSTROPHE = "'\\''";

    public function __construct(
        private readonly string|null $alpsUrlTemplate = null,
    ) {
    }

    /** @param list<StoryEntry> $entries */
    public function render(array $entries): string
    {
        $groups = $this->groupByFlow($entries);
        $flowCount = count($groups['flows']);
        $lines = [
            '---',
            'title: "Story Docs"',
            '---',
            '',
            '# Story Docs',
            '',
            $this->renderSummaryLine($entries, $flowCount),
            '',
            '| Story | Flow |',
            '| --- | --- |',
        ];

        foreach ($groups['flows'] as $flow => $flowEntries) {
            $lines[] = $this->renderFlowHeaderRow((string) $flow);
            $this->appendStoryRows($lines, $flowEntries);
        }

        if ($groups['untagged'] !== []) {
            if ($flowCount > 0) {
                $lines[] = '| **Untagged** | |';
            }

            $this->appendStoryRows($lines, $groups['untagged']);
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * @param list<string>     $lines
     * @param list<StoryEntry> $entries
     */
    private function appendStoryRows(array &$lines, array $entries): void
    {
        foreach ($entries as $entry) {
            $link = sprintf('[%s](%s.md)', $this->escapeLinkText($entry['title']), $entry['slug']);
            $lines[] = sprintf('| %s | %s |', $link, $this->renderFlowCell($entry));
        }
    }

    private function renderFlowHeaderRow(string $flow): string
    {
        $label = '**' . $this->escapeLinkText($flow) . '**';
        if ($this->alpsUrlTemplate === null || $this->alpsUrlTemplate === '') {
            return '| ' . $label . ' | |';
        }

        $href = str_replace('{flow}', rawurlencode($flow), $this->alpsUrlTemplate);

        return sprintf('| %s [↗](%s "ALPS Diagram") | |', $label, $href);
    }

    /**
     * @param list<StoryEntry> $entries
     *
     * @return FlowGroups
     */
    private function groupByFlow(array $entries): array
    {
        $flows = [];
        $untagged = [];
        foreach ($entries as $entry) {
            if ($entry['flows'] === []) {
                $untagged[] = $entry;
                continue;
            }

            foreach ($entry['flows'] as $flow) {
                $flows[$flow][] = $entry;
            }
        }

        return ['flows' => $flows, 'untagged' => $untagged];
    }

    /** @param list<StoryEntry> $entries */
    private function renderSummaryLine(array $entries, int $flowCount): string
    {
        $summary = sprintf('Story (%d)', count($entries));
        if ($flowCount > 0) {
            return sprintf('%s · Flow (%d)', $summary, $flowCount);
        }

        return $summary;
    }

    /** @param StoryEntry $entry */
    private function renderFlowCell(array $entry): string
    {
        $start = $entry['uri'] !== null ? $this->uriPath($entry['uri']) : null;
        $code = $entry['code'];
        $endPath = $code !== null ? $entry['path'] : null;
        $paths = $this->streePaths($entry['stree']);
        if ($start === null && $endPath === null) {
            return $this->formatOrphanPaths($paths);
        }

        $end = $code !== null && $endPath !== null ? sprintf('%d %s', $code, $endPath) : null;

        return $this->formatFlowParts($start, $this->trimEndpoints($paths, $start, $endPath), $end);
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

    /** @param list<string> $paths */
    private function formatOrphanPaths(array $paths): string
    {
        if ($paths === []) {
            return '';
        }

        $start = array_shift($paths);
        $end = array_pop($paths);

        return $this->formatFlowParts($start, $paths, $end);
    }

    /** @param list<string> $middle */
    private function formatFlowParts(string|null $start, array $middle, string|null $end): string
    {
        $parts = [];
        if ($start !== null) {
            $parts[] = $this->codeSpan($start);
        }

        if ($middle !== []) {
            $parts[] = sprintf('%s (%d)', $this->codeSpan($middle[0]), count($middle));
        }

        if ($end !== null) {
            $parts[] = $this->codeSpan($end);
        }

        return implode(' → ', $parts);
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

    /** Inside a code span a backslash shows as-is, except before `|` in a table cell. */
    private function codeSpan(string $text): string
    {
        return '`' . $this->escapeCell($text) . '`';
    }

    private function escapeLinkText(string $text): string
    {
        return str_replace(['[', ']'], ['\\[', '\\]'], $this->escapeCell($text));
    }

    private function escapeCell(string $text): string
    {
        return rtrim(str_replace(["\r\n", "\n", '|'], [' ', ' ', '\\|'], $text));
    }
}
