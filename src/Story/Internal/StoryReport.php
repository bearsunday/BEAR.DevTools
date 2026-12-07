<?php

declare(strict_types=1);

namespace BEAR\Dev\Story\Internal;

use BEAR\Dev\Story\Exception\StoryException;

use function array_filter;
use function array_keys;
use function array_map;
use function array_values;
use function count;
use function file_get_contents;
use function file_put_contents;
use function implode;
use function is_dir;
use function is_file;
use function is_string;
use function mkdir;
use function rawurlencode;
use function rtrim;
use function sprintf;
use function str_contains;
use function str_replace;
use function trim;

/**
 * @psalm-import-type LoadedStory from StoryLoader
 * @psalm-type ReportEntry = array{
 *     title: string,
 *     slug: string,
 *     uri: string|null,
 *     code: int|null,
 *     path: string|null,
 *     description: string,
 *     flows: list<string>,
 *     stree: string|null,
 *     httpLog: string|null,
 *     htmlLog: string|null
 * }
 * @internal
 */
final class StoryReport
{
    private readonly string $goldenDir;
    private readonly string $httpLogDir;
    private readonly string $htmlLogDir;

    public function __construct(
        string $goldenDir,
        string $httpLogDir,
        string $htmlLogDir,
        private readonly string|null $alpsUrlTemplate = null,
    ) {
        $this->goldenDir = rtrim($goldenDir, '/\\');
        $this->httpLogDir = rtrim($httpLogDir, '/\\');
        $this->htmlLogDir = rtrim($htmlLogDir, '/\\');
    }

    /** @return list<string> generated markdown file basenames */
    public function generate(string $outDir, string|null $storiesFile = null): array
    {
        $entries = $this->collectEntries($storiesFile);
        $target = rtrim($outDir, '/\\');
        if (! is_dir($target) && ! mkdir($target, 0777, true) && ! is_dir($target)) {
            throw new StoryException(sprintf('Failed to create report directory %s.', $target));
        }

        $generated = ['index.md'];
        $this->writeFile($target . '/index.md', $this->renderIndex($entries));
        foreach ($entries as $entry) {
            $file = $entry['slug'] . '.md';
            $this->writeFile($target . '/' . $file, $this->renderStory($entry));
            $generated[] = $file;
        }

        return $generated;
    }

    /** @return list<ReportEntry> */
    private function collectEntries(string|null $storiesFile): array
    {
        $loaded = $storiesFile !== null ? StoryLoader::load($storiesFile) : [];
        $entries = [];
        foreach ($loaded as $slug => $story) {
            $entries[$slug] = $this->buildEntry(
                $story['title'],
                $slug,
                $story['uri'],
                $story['code'],
                $story['path'],
                $story['description'],
                $story['flows'],
            );
        }

        foreach (GoldenFiles::goldenSlugs($this->goldenDir) as $slug) {
            if (isset($entries[$slug])) {
                continue;
            }

            $entries[$slug] = $this->buildEntry($slug, $slug, null, null, null, '', []);
        }

        return array_values($entries);
    }

    /**
     * @param list<string> $flows
     *
     * @return ReportEntry
     */
    private function buildEntry(
        string $title,
        string $slug,
        string|null $uri,
        int|null $code,
        string|null $path,
        string $description,
        array $flows,
    ): array {
        return [
            'title' => $title,
            'slug' => $slug,
            'uri' => $uri,
            'code' => $code,
            'path' => $path,
            'description' => $description,
            'flows' => $flows,
            'stree' => $this->readOptional($this->goldenDir . '/' . $slug . '.stree.txt'),
            'httpLog' => $this->readOptional($this->httpLogDir . '/' . $slug . '.log'),
            'htmlLog' => $this->readOptional($this->htmlLogDir . '/' . $slug . '.log'),
        ];
    }

    /** @param list<ReportEntry> $entries */
    private function renderIndex(array $entries): string
    {
        $lines = [
            '# Story Report',
            '',
            $this->renderSummaryLine($entries),
            '',
            '| Story | Flow | Description | Logs |',
            '| --- | --- | --- | --- |',
        ];
        foreach ($entries as $entry) {
            $link = sprintf('[%s](%s.md)', self::escapeCell($entry['title']), rawurlencode($entry['slug']));
            $flows = $this->renderFlows($entry['flows']);
            $desc = self::escapeCell($entry['description']);
            $logs = $this->renderLogBadges($entry);
            $lines[] = sprintf('| %s | %s | %s | %s |', $link, $flows, $desc, $logs);
        }

        return implode("\n", $lines) . "\n";
    }

    /** @param ReportEntry $entry */
    private function renderStory(array $entry): string
    {
        $lines = [
            '[← All Stories](index.md)',
            '',
            '# ' . $entry['title'],
            '',
        ];
        if ($entry['description'] !== '') {
            $lines[] = $entry['description'];
            $lines[] = '';
        }

        $meta = $this->renderMetaLines($entry);
        if ($meta !== []) {
            foreach ($meta as $line) {
                $lines[] = $line;
            }

            $lines[] = '';
        }

        $this->appendDetails($lines, 'Semantic Log (stree)', 'text', $entry['stree'], ' open');
        $this->appendDetails($lines, 'HTTP Log', 'http', $entry['httpLog']);
        $this->appendDetails($lines, 'HTML Log', 'http', $entry['htmlLog']);

        return rtrim(implode("\n", $lines)) . "\n";
    }

    /**
     * @param ReportEntry $entry
     *
     * @return list<string>
     */
    private function renderMetaLines(array $entry): array
    {
        $meta = [];
        if ($entry['flows'] !== []) {
            $meta[] = '- **ALPS**: ' . $this->renderFlows($entry['flows']);
        }

        if ($entry['uri'] !== null) {
            $meta[] = '- **URI**: `' . $entry['uri'] . '`';
        }

        if ($entry['code'] !== null && $entry['path'] !== null) {
            $meta[] = sprintf('- **Expected**: `%d %s`', $entry['code'], $entry['path']);
        }

        return $meta;
    }

    /** @param list<string> $lines */
    private function appendDetails(array &$lines, string $summary, string $lang, string|null $content, string $attrs = ''): void
    {
        if ($content === null) {
            return;
        }

        $fence = str_contains($content, '```') ? '~~~~' : '```';
        $lines[] = sprintf('<details%s><summary>%s</summary>', $attrs, $summary);
        $lines[] = '';
        $lines[] = $fence . $lang;
        $lines[] = rtrim($content);
        $lines[] = $fence;
        $lines[] = '';
        $lines[] = '</details>';
        $lines[] = '';
    }

    /** @param list<ReportEntry> $entries */
    private function renderSummaryLine(array $entries): string
    {
        return sprintf(
            '%d stories (%d stree, %d HTTP, %d HTML)',
            count($entries),
            count(array_filter($entries, static fn (array $e): bool => $e['stree'] !== null)),
            count(array_filter($entries, static fn (array $e): bool => $e['httpLog'] !== null)),
            count(array_filter($entries, static fn (array $e): bool => $e['htmlLog'] !== null)),
        );
    }

    /** @param ReportEntry $entry */
    private function renderLogBadges(array $entry): string
    {
        $map = ['`stree`' => $entry['stree'], '`HTTP`' => $entry['httpLog'], '`HTML`' => $entry['htmlLog']];

        return implode(' ', array_keys(array_filter($map, static fn (string|null $v): bool => $v !== null)));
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

    private function readOptional(string $file): string|null
    {
        $content = is_file($file) ? file_get_contents($file) : false;

        return is_string($content) && trim($content) !== '' ? $content : null;
    }

    private function writeFile(string $path, string $content): void
    {
        if (file_put_contents($path, $content) === false) {
            throw new StoryException(sprintf('Failed to write report file %s.', $path));
        }
    }

    private static function escapeCell(string $text): string
    {
        return str_replace(["\r\n", "\n", '|'], [' ', ' ', '\\|'], $text);
    }
}
