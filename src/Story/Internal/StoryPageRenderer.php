<?php

declare(strict_types=1);

namespace BEAR\Dev\Story\Internal;

use function array_map;
use function implode;
use function max;
use function preg_match_all;
use function rawurlencode;
use function rtrim;
use function sprintf;
use function str_repeat;
use function str_replace;
use function strlen;
use function substr_count;

/**
 * @psalm-import-type ReportEntry from StoryReport
 * @internal
 */
final class StoryPageRenderer
{
    private const MAX_OPEN_TREE_LINES = 40;
    private const MAX_INLINE_URI_LENGTH = 100;

    public function __construct(
        private readonly string|null $alpsUrlTemplate = null,
    ) {
    }

    /** @param ReportEntry $entry */
    public function render(array $entry): string
    {
        $lines = [
            '# ' . $entry['title'],
            '',
            '[← Story Report](index.md)',
            '',
        ];
        if ($entry['description'] !== '') {
            $lines[] = $entry['description'];
            $lines[] = '';
        }

        $this->appendMeta($lines, $entry);

        if ($entry['stree'] !== null) {
            $treeLines = self::lineCount($entry['stree']);
            $attrs = $treeLines <= self::MAX_OPEN_TREE_LINES ? ' open markdown="1"' : ' markdown="1"';
            self::appendDetails($lines, sprintf('Semantic Log (%s)', self::plural($treeLines, 'line', 'lines')), $entry['stree'], $attrs);
        }

        if ($entry['httpLog'] !== null) {
            self::appendDetails($lines, sprintf('HTTP Log (API, %s)', self::logScale($entry['httpLog'])), $entry['httpLog']);
        }

        if ($entry['htmlLog'] !== null) {
            self::appendDetails($lines, sprintf('HTTP Log (HTML, %s)', self::logScale($entry['htmlLog'])), $entry['htmlLog']);
        }

        return rtrim(implode("\n", $lines)) . "\n";
    }

    /**
     * @param list<string> $lines
     * @param ReportEntry  $entry
     */
    private function appendMeta(array &$lines, array $entry): void
    {
        $meta = [];
        $longUri = null;

        if ($entry['uri'] !== null) {
            if (strlen($entry['uri']) <= self::MAX_INLINE_URI_LENGTH) {
                $meta[] = '- **Story URI**: `' . $entry['uri'] . '`';
            }

            if (strlen($entry['uri']) > self::MAX_INLINE_URI_LENGTH) {
                $longUri = $entry['uri'];
            }
        }

        if ($entry['code'] !== null && $entry['path'] !== null) {
            $meta[] = sprintf('- **End**: `%d %s`', $entry['code'], $entry['path']);
        }

        if ($entry['flows'] !== []) {
            $label = $this->alpsUrlTemplate !== null && $this->alpsUrlTemplate !== '' ? 'Diagram' : 'Flow';
            $meta[] = sprintf('- **%s**: %s', $label, $this->renderFlows($entry['flows']));
        }

        if ($meta !== []) {
            foreach ($meta as $line) {
                $lines[] = $line;
            }

            $lines[] = '';
        }

        if ($longUri === null) {
            return;
        }

        $fence = self::fence($longUri);
        $lines[] = '**Story URI**';
        $lines[] = '';
        $lines[] = $fence . 'text';
        $lines[] = $longUri;
        $lines[] = $fence;
        $lines[] = '';
    }

    /** @param list<string> $lines */
    private static function appendDetails(array &$lines, string $summary, string $content, string $attrs = ' markdown="1"'): void
    {
        $trimmed = rtrim($content);
        $fence = self::fence($trimmed);
        $lines[] = sprintf('<details%s><summary>%s</summary>', $attrs, $summary);
        $lines[] = '';
        $lines[] = $fence . 'text';
        $lines[] = $trimmed;
        $lines[] = $fence;
        $lines[] = '';
        $lines[] = '</details>';
        $lines[] = '';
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

    private static function fence(string $content): string
    {
        preg_match_all('/`+/', $content, $matches);
        $max = 2;
        foreach ($matches[0] as $run) {
            $max = max($max, strlen($run));
        }

        return str_repeat('`', $max + 1);
    }

    private static function lineCount(string $content): int
    {
        $trimmed = rtrim($content);

        return $trimmed === '' ? 0 : substr_count($trimmed, "\n") + 1;
    }

    private static function logScale(string $content): string
    {
        $requests = preg_match_all('/^curl\s/m', $content);
        if ($requests > 0) {
            return self::plural($requests, 'request', 'requests');
        }

        return self::plural(self::lineCount($content), 'line', 'lines');
    }

    private static function plural(int $count, string $singular, string $plural): string
    {
        return sprintf('%d %s', $count, $count === 1 ? $singular : $plural);
    }
}
