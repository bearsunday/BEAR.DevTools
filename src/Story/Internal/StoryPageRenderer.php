<?php

declare(strict_types=1);

namespace BEAR\Dev\Story\Internal;

use function array_map;
use function htmlspecialchars;
use function implode;
use function is_string;
use function max;
use function parse_url;
use function preg_match_all;
use function rawurlencode;
use function rtrim;
use function sprintf;
use function str_repeat;
use function str_replace;
use function strlen;
use function substr_count;

use const ENT_QUOTES;
use const PHP_URL_PATH;

/**
 * @psalm-import-type StoryEntry from StoryDocs
 * @internal
 */
final class StoryPageRenderer
{
    private const MAX_OPEN_TREE_LINES = 40;
    private const MAX_INLINE_URI_LENGTH = 100;

    public function __construct(
        private readonly string|null $alpsUrlTemplate = null,
        private readonly string|null $alpsEmbedUrlTemplate = null,
    ) {
    }

    /** @param StoryEntry $entry */
    public function render(array $entry): string
    {
        $lines = [
            '---',
            'title: ' . self::yamlQuote($entry['title']),
            '---',
            '',
            '[Story Docs](index.md)',
            '',
            '# ' . $entry['title'],
            '',
        ];
        if ($entry['description'] !== '') {
            $lines[] = $entry['description'];
            $lines[] = '';
        }

        $this->appendMeta($lines, $entry);
        $this->appendEmbeddedDiagram($lines, $entry['flows']);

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
     * @param StoryEntry   $entry
     */
    private function appendMeta(array &$lines, array $entry): void
    {
        $meta = $this->collectMetaLines($entry);
        if ($meta !== []) {
            foreach ($meta as $line) {
                $lines[] = $line;
            }

            $lines[] = '';
        }

        if ($entry['uri'] === null || strlen($entry['uri']) <= self::MAX_INLINE_URI_LENGTH) {
            return;
        }

        self::appendLongUri($lines, $entry['uri']);
    }

    /**
     * @param StoryEntry $entry
     *
     * @return list<string>
     */
    private function collectMetaLines(array $entry): array
    {
        $meta = [];
        if ($entry['uri'] !== null && strlen($entry['uri']) <= self::MAX_INLINE_URI_LENGTH) {
            $meta[] = '- **Story URI**: `' . $entry['uri'] . '`';
        }

        if ($entry['uri'] !== null) {
            $meta[] = '- **Start**: `' . self::startPath($entry['uri']) . '`';
        }

        if ($entry['code'] !== null && $entry['path'] !== null) {
            $meta[] = sprintf('- **End**: `%d %s`', $entry['code'], $entry['path']);
        }

        if ($entry['flows'] !== []) {
            $meta[] = sprintf('- **%s**: %s', $this->flowLabel(), $this->renderFlows($entry['flows']));
        }

        return $meta;
    }

    /** @param list<string> $lines */
    private static function appendLongUri(array &$lines, string $uri): void
    {
        $fence = self::fence($uri);
        $lines[] = '**Story URI**';
        $lines[] = '';
        $lines[] = $fence . 'text';
        $lines[] = $uri;
        $lines[] = $fence;
        $lines[] = '';
    }

    private function flowLabel(): string
    {
        return $this->alpsUrlTemplate !== null && $this->alpsUrlTemplate !== '' ? 'Diagram' : 'Flow';
    }

    /**
     * @param list<string> $lines
     * @param list<string> $flows
     */
    private function appendEmbeddedDiagram(array &$lines, array $flows): void
    {
        if ($flows === [] || $this->alpsEmbedUrlTemplate === null || $this->alpsEmbedUrlTemplate === '') {
            return;
        }

        $joined = implode(',', array_map(rawurlencode(...), $flows));
        $src = htmlspecialchars(str_replace('{flow}', $joined, $this->alpsEmbedUrlTemplate), ENT_QUOTES, 'UTF-8');
        $title = htmlspecialchars('ALPS Diagram: ' . implode(', ', $flows), ENT_QUOTES, 'UTF-8');
        $lines[] = sprintf(
            '<iframe src="%s" title="%s" loading="lazy" style="width:100%%;height:120px;border:0"></iframe>',
            $src,
            $title,
        );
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

    private static function startPath(string $uri): string
    {
        $path = parse_url($uri, PHP_URL_PATH);

        return is_string($path) && $path !== '' ? $path : '/';
    }

    private static function yamlQuote(string $value): string
    {
        return '"' . str_replace(['\\', '"', "\r\n", "\n", "\r"], ['\\\\', '\\"', ' ', ' ', ' '], $value) . '"';
    }
}
