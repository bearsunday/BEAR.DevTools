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
use function preg_replace;
use function rawurlencode;
use function rtrim;
use function sprintf;
use function str_replace;
use function strtolower;
use function trim;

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
        $groups = self::groupByFlow($entries);
        $lines = [
            '# Story Report',
            '',
            self::renderSummaryLine($entries, count($groups['flows'])),
            '',
        ];

        if ($groups['flows'] === []) {
            $this->appendTable($lines, $entries);

            return rtrim(implode("\n", $lines)) . "\n";
        }

        self::appendFlowToc($lines, $groups['flows'], $groups['untagged']);
        foreach ($groups['flows'] as $flow => $flowEntries) {
            $lines[] = '## ' . $flow;
            $lines[] = '';
            $alpsLink = $this->renderAlpsDiagramLink($flow);
            if ($alpsLink !== null) {
                $lines[] = $alpsLink;
                $lines[] = '';
            }

            $this->appendTable($lines, $flowEntries);
        }

        if ($groups['untagged'] !== []) {
            $lines[] = '## Untagged';
            $lines[] = '';
            $this->appendTable($lines, $groups['untagged']);
        }

        return rtrim(implode("\n", $lines)) . "\n";
    }

    /**
     * @param list<ReportEntry> $entries
     *
     * @return array{flows: array<string, list<ReportEntry>>, untagged: list<ReportEntry>}
     */
    private static function groupByFlow(array $entries): array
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

    /**
     * @param list<string>                     $lines
     * @param array<string, list<ReportEntry>> $flows
     * @param list<ReportEntry>                $untagged
     */
    private static function appendFlowToc(array &$lines, array $flows, array $untagged): void
    {
        foreach ($flows as $flow => $flowEntries) {
            $lines[] = sprintf('- [`%s`](#%s) (%d)', $flow, self::anchor($flow), count($flowEntries));
        }

        if ($untagged !== []) {
            $lines[] = sprintf('- [Untagged](#untagged) (%d)', count($untagged));
        }

        $lines[] = '';
    }

    /**
     * @param list<string>      $lines
     * @param list<ReportEntry> $entries
     */
    private function appendTable(array &$lines, array $entries): void
    {
        $recordLabels = array_map(self::renderRecords(...), $entries);
        $columns = [
            'endState' => self::any($entries, static fn (array $e): bool => $e['code'] !== null && $e['path'] !== null),
            'description' => self::any($entries, static fn (array $e): bool => $e['description'] !== ''),
            'records' => count(array_unique($recordLabels)) > 1,
        ];

        $headers = self::tableHeaders($columns);
        $lines[] = '| ' . implode(' | ', $headers) . ' |';
        $lines[] = '| ' . implode(' | ', array_fill(0, count($headers), '---')) . ' |';

        foreach ($entries as $index => $entry) {
            $lines[] = self::renderRow($entry, $recordLabels[$index], $columns);
        }

        $lines[] = '';
    }

    /**
     * @param array{endState: bool, description: bool, records: bool} $columns
     *
     * @return list<string>
     */
    private static function tableHeaders(array $columns): array
    {
        $headers = ['Story'];
        if ($columns['endState']) {
            $headers[] = 'End state';
        }

        if ($columns['description']) {
            $headers[] = 'Description';
        }

        if ($columns['records']) {
            $headers[] = 'Records';
        }

        return $headers;
    }

    /**
     * @param ReportEntry                                             $entry
     * @param array{endState: bool, description: bool, records: bool} $columns
     */
    private static function renderRow(array $entry, string $records, array $columns): string
    {
        $cells = [sprintf('[%s](%s.md)', self::escapeCell($entry['title']), $entry['slug'])];
        if ($columns['endState']) {
            $cells[] = $entry['code'] !== null && $entry['path'] !== null
                ? sprintf('`%d` `%s`', $entry['code'], self::escapeCell($entry['path']))
                : '';
        }

        if ($columns['description']) {
            $cells[] = self::escapeCell($entry['description']);
        }

        if ($columns['records']) {
            $cells[] = $records;
        }

        return '| ' . implode(' | ', $cells) . ' |';
    }

    /** @param list<ReportEntry> $entries */
    private static function renderSummaryLine(array $entries, int $flowCount): string
    {
        $head = self::plural(count($entries), 'story', 'stories');
        if ($flowCount > 0) {
            $head .= ' · ' . self::plural($flowCount, 'flow', 'flows');
        }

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

    private function renderAlpsDiagramLink(string $flow): string|null
    {
        if ($this->alpsUrlTemplate === null || $this->alpsUrlTemplate === '') {
            return null;
        }

        return sprintf('[ALPS Diagram](%s)', str_replace('{flow}', rawurlencode($flow), $this->alpsUrlTemplate));
    }

    private static function plural(int $count, string $singular, string $plural): string
    {
        return sprintf('%d %s', $count, $count === 1 ? $singular : $plural);
    }

    private static function anchor(string $heading): string
    {
        $slug = strtolower((string) preg_replace('/[^a-zA-Z0-9_-]+/', '-', $heading));

        return trim($slug, '-');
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
