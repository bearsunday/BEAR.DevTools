<?php

declare(strict_types=1);

namespace BEAR\Dev\Story\Internal;

use function array_filter;
use function array_values;
use function count;
use function implode;
use function rawurlencode;
use function rtrim;
use function sprintf;
use function str_replace;

/**
 * @psalm-import-type StoryEntry from StoryDocs
 * @psalm-type FlowGroups = array{flows: array<array-key, list<StoryEntry>>, untagged: list<StoryEntry>}
 * @internal
 */
final class StoryIndexRenderer
{
    public function __construct(
        private readonly StoryFlow $flow,
        private readonly AlpsProfile $profile,
        private readonly FollowedLinks $followedLinks,
        private readonly string|null $alpsUrlTemplate = null,
    ) {
    }

    /** @param list<StoryEntry> $entries */
    public function render(array $entries, AlpsDiagrams $alps): string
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
        ];
        $this->appendDiagram($lines, $alps);
        $lines[] = $this->renderSummaryLine($entries, $flowCount);
        $lines[] = '';
        $lines[] = '| Story | Flow |';
        $lines[] = '| --- | --- |';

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

        $this->appendUnfollowed($lines, $entries, $alps);

        return implode("\n", $lines) . "\n";
    }

    /**
     * @param list<string>     $lines
     * @param list<StoryEntry> $entries
     */
    private function appendUnfollowed(array &$lines, array $entries, AlpsDiagrams $alps): void
    {
        $transitions = $this->profile->transitions();
        if ($transitions === []) {
            return;
        }

        $followed = [];
        foreach ($entries as $entry) {
            foreach ($this->followedLinks->rels((string) $entry['stree']) as $rel) {
                $followed[$rel] = true;
            }
        }

        $unfollowed = array_values(array_filter($transitions, static fn (string $id): bool => ! isset($followed[$id])));
        $lines[] = '';
        $lines[] = sprintf('## Unfollowed Transitions (%d)', count($unfollowed));
        $lines[] = '';
        $html = $alps->html();
        foreach ($unfollowed as $id) {
            $code = '`' . $id . '`';
            $item = $html === null ? $code : sprintf('[%s](%s#%s)', $code, $html, rawurlencode($id));
            $title = $this->profile->title($id);
            $lines[] = '- ' . $item . ($title === null ? '' : ' ' . $this->escapeCell($title));
        }
    }

    /** @param list<string> $lines */
    private function appendDiagram(array &$lines, AlpsDiagrams $alps): void
    {
        $svg = $alps->svg();
        if ($svg === null) {
            return;
        }

        $lines[] = sprintf('[![ALPS Diagram](%s)](%s)', $svg, $alps->html() ?? $svg);
        $lines[] = '';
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
        return implode('<br>', $this->flow->summary($entry));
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
