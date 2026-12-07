<?php

declare(strict_types=1);

namespace BEAR\Dev\Story\Internal;

use function array_fill;
use function array_filter;
use function array_keys;
use function array_map;
use function array_unique;
use function count;
use function implode;
use function is_string;
use function parse_url;
use function rawurlencode;
use function rtrim;
use function sprintf;
use function str_replace;

use const PHP_URL_PATH;

/**
 * @psalm-import-type ReportEntry from StoryReport
 * @internal
 */
final class StoryIndexRenderer
{
    public function __construct(
        private readonly string|null $alpsUrlTemplate = null,
    ) {
    }

    /** @param list<ReportEntry> $entries */
    public function render(array $entries): string
    {
        $recordLabels = array_map(self::renderRecords(...), $entries);
        $columns = [
            'start' => self::any($entries, static fn (array $e): bool => $e['uri'] !== null),
            'end' => self::any($entries, static fn (array $e): bool => $e['code'] !== null && $e['path'] !== null),
            'diagram' => self::any($entries, static fn (array $e): bool => $e['flows'] !== []),
            'records' => count(array_unique($recordLabels)) > 1,
        ];

        $headers = $this->tableHeaders($columns);
        $lines = [
            '---',
            'title: "Story Report"',
            '---',
            '',
            '# Story Report',
            '',
            self::renderSummaryLine($entries),
            '',
            '| ' . implode(' | ', $headers) . ' |',
            '| ' . implode(' | ', array_fill(0, count($headers), '---')) . ' |',
        ];

        foreach ($entries as $index => $entry) {
            $lines[] = $this->renderRow($entry, $recordLabels[$index], $columns);
        }

        return rtrim(implode("\n", $lines)) . "\n";
    }

    /**
     * @param array{start: bool, end: bool, diagram: bool, records: bool} $columns
     *
     * @return list<string>
     */
    private function tableHeaders(array $columns): array
    {
        $headers = ['Story'];
        if ($columns['start']) {
            $headers[] = 'Start';
        }

        if ($columns['end']) {
            $headers[] = 'End';
        }

        if ($columns['diagram']) {
            $headers[] = $this->hasAlpsUrl() ? 'Diagram' : 'Flow';
        }

        if ($columns['records']) {
            $headers[] = 'Records';
        }

        return $headers;
    }

    /**
     * @param ReportEntry                                                 $entry
     * @param array{start: bool, end: bool, diagram: bool, records: bool} $columns
     */
    private function renderRow(array $entry, string $records, array $columns): string
    {
        $cells = [sprintf('[%s](%s.md)', self::escapeCell($entry['title']), $entry['slug'])];
        if ($columns['start']) {
            $cells[] = $entry['uri'] !== null
                ? '`' . self::escapeCell(self::startPath($entry['uri'])) . '`'
                : '';
        }

        if ($columns['end']) {
            $cells[] = $entry['code'] !== null && $entry['path'] !== null
                ? sprintf('`%d %s`', $entry['code'], self::escapeCell($entry['path']))
                : '';
        }

        if ($columns['diagram']) {
            $cells[] = $this->renderFlows($entry['flows']);
        }

        if ($columns['records']) {
            $cells[] = $records;
        }

        return '| ' . implode(' | ', $cells) . ' |';
    }

    /** @param list<ReportEntry> $entries */
    private static function renderSummaryLine(array $entries): string
    {
        $head = self::plural(count($entries), 'story', 'stories');
        $counts = [
            'Semantic' => count(array_filter($entries, static fn (array $e): bool => $e['stree'] !== null)),
            'HTTP (API)' => count(array_filter($entries, static fn (array $e): bool => $e['httpLog'] !== null)),
            'HTTP (HTML)' => count(array_filter($entries, static fn (array $e): bool => $e['htmlLog'] !== null)),
        ];
        $parts = [];
        foreach ($counts as $label => $total) {
            if ($total === 0) {
                continue;
            }

            $parts[] = sprintf('%d %s', $total, $label);
        }

        return $parts === [] ? $head : sprintf('%s (%s)', $head, implode(', ', $parts));
    }

    /** @param ReportEntry $entry */
    private static function renderRecords(array $entry): string
    {
        $map = [
            'Semantic' => $entry['stree'],
            'HTTP (API)' => $entry['httpLog'],
            'HTTP (HTML)' => $entry['htmlLog'],
        ];

        return implode(', ', array_keys(array_filter($map, static fn (string|null $v): bool => $v !== null)));
    }

    /** @param list<string> $flows */
    private function renderFlows(array $flows): string
    {
        $template = $this->alpsUrlTemplate;

        return implode(', ', array_map(
            static fn (string $flow): string => $template !== null && $template !== ''
                ? sprintf('[`%s`](%s)', $flow, str_replace('{flow}', rawurlencode($flow), $template))
                : '`' . $flow . '`',
            $flows,
        ));
    }

    private function hasAlpsUrl(): bool
    {
        return $this->alpsUrlTemplate !== null && $this->alpsUrlTemplate !== '';
    }

    private static function startPath(string $uri): string
    {
        $path = parse_url($uri, PHP_URL_PATH);

        return is_string($path) && $path !== '' ? $path : '/';
    }

    private static function plural(int $count, string $singular, string $plural): string
    {
        return sprintf('%d %s', $count, $count === 1 ? $singular : $plural);
    }

    /**
     * @param list<ReportEntry>           $entries
     * @param callable(ReportEntry): bool $predicate
     */
    private static function any(array $entries, callable $predicate): bool
    {
        foreach ($entries as $entry) {
            if ($predicate($entry)) {
                return true;
            }
        }

        return false;
    }

    private static function escapeCell(string $text): string
    {
        return str_replace(["\r\n", "\n", '|'], [' ', ' ', '\\|'], $text);
    }
}
