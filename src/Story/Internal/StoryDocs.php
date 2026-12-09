<?php

declare(strict_types=1);

namespace BEAR\Dev\Story\Internal;

use BEAR\Dev\Http\CreateResponse;
use BEAR\Dev\Http\HrefExtractor;
use BEAR\Dev\Story\Exception\StoryException;
use BEAR\Dev\Types;

use function array_values;
use function file_get_contents;
use function file_put_contents;
use function is_dir;
use function is_file;
use function is_string;
use function mkdir;
use function rtrim;
use function sprintf;
use function trim;

/**
 * @psalm-import-type LoadedStory from StoryLoader
 * @psalm-import-type StoryNotes from Types
 * @psalm-type StoryEntry = array{
 *     title: string,
 *     slug: string,
 *     uri: string|null,
 *     code: int|null,
 *     path: string|null,
 *     description: string,
 *     flows: list<string>,
 *     notes: StoryNotes,
 *     stree: string|null,
 *     httpLog: string|null,
 *     htmlLog: string|null
 * }
 * @internal
 */
final class StoryDocs
{
    private readonly string $goldenDir;
    private readonly string $httpLogDir;
    private readonly string $htmlLogDir;
    private readonly string $alpsDir;
    private readonly StoryIndexRenderer $indexRenderer;
    private readonly StoryPageRenderer $pageRenderer;
    private readonly ScreenLog|null $screenLog;
    private bool $screensShown = false;

    public function __construct(
        string $goldenDir,
        string $httpLogDir,
        string $htmlLogDir,
        string $alpsDir,
        SourceUrl $sourceUrl,
        string|null $alpsUrlTemplate = null,
        string|null $alpsEmbedUrlTemplate = null,
        string|null $screenLogDir = null,
    ) {
        $this->goldenDir = rtrim($goldenDir, '/\\');
        $this->httpLogDir = rtrim($httpLogDir, '/\\');
        $this->htmlLogDir = rtrim($htmlLogDir, '/\\');
        $this->alpsDir = rtrim($alpsDir, '/\\');
        $flow = new StoryFlow($sourceUrl, new PageIdentity());
        $this->indexRenderer = new StoryIndexRenderer($flow, $alpsUrlTemplate);
        $this->pageRenderer = new StoryPageRenderer($flow, $alpsUrlTemplate, $alpsEmbedUrlTemplate);
        $this->screenLog = $screenLogDir === null ? null : new ScreenLog(
            rtrim($screenLogDir, '/\\'),
            new HtmlLogScreens(new CreateResponse(), new HrefExtractor()),
            new AlpsProfile($this->alpsDir . '/alps.json'),
        );
    }

    /**
     * @param list<string> $methods Optional public static provider method names to load from $storiesFile
     *
     * @return list<string> generated markdown file basenames
     */
    public function generate(string $outDir, string|null $storiesFile = null, array $methods = []): array
    {
        $entries = $this->collectEntries($storiesFile, $methods);
        $this->assertNoReservedSlugs($entries);

        $target = rtrim($outDir, '/\\');
        if (! is_dir($target) && ! mkdir($target, 0777, true) && ! is_dir($target)) {
            throw new StoryException(sprintf('Failed to create Story Docs directory %s.', $target));
        }

        $alps = new AlpsDiagrams($this->alpsDir, $target);
        $generated = ['index.md'];
        $this->writeFile($target . '/index.md', $this->indexRenderer->render($entries, $alps));
        foreach ($entries as $entry) {
            $file = $entry['slug'] . '.md';
            $screens = $this->screenLog?->figures($entry, $target) ?? [];
            $this->screensShown = $this->screensShown || $screens !== [];
            $this->writeFile($target . '/' . $file, $this->pageRenderer->render($entry, $alps, $screens));
            $generated[] = $file;
        }

        return $generated;
    }

    /** @return list<string> what generate() could not show in the screen logs, and why */
    public function notices(): array
    {
        $notices = $this->screenLog?->notices() ?? [];
        if ($this->screensShown && ! is_file($this->alpsDir . '/alps.json')) {
            $notices[] = sprintf('no alps.json in %s, so the screens are captioned with their paths; set --alps=<dir>.', $this->alpsDir);
        }

        return $notices;
    }

    /**
     * @param list<string> $methods
     *
     * @return list<StoryEntry>
     */
    private function collectEntries(string|null $storiesFile, array $methods): array
    {
        $loaded = $storiesFile !== null ? StoryLoader::load($storiesFile, $methods) : [];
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
                $story['notes'],
            );
        }

        foreach (GoldenFiles::goldenSlugs($this->goldenDir) as $slug) {
            if (isset($entries[$slug])) {
                continue;
            }

            $entries[$slug] = $this->buildEntry($slug, $slug, null, null, null, '', [], []);
        }

        return array_values($entries);
    }

    /** @param list<StoryEntry> $entries */
    private function assertNoReservedSlugs(array $entries): void
    {
        foreach ($entries as $entry) {
            if ($entry['slug'] === 'index') {
                throw new StoryException(sprintf('Story "%s" resolves to reserved slug "index", which collides with index.md.', $entry['title']));
            }
        }
    }

    /**
     * @param list<string> $flows
     * @param StoryNotes   $notes
     *
     * @return StoryEntry
     */
    private function buildEntry(
        string $title,
        string $slug,
        string|null $uri,
        int|null $code,
        string|null $path,
        string $description,
        array $flows,
        array $notes,
    ): array {
        return [
            'title' => $title,
            'slug' => $slug,
            'uri' => $uri,
            'code' => $code,
            'path' => $path,
            'description' => $description,
            'flows' => $flows,
            'notes' => $notes,
            'stree' => $this->readOptional($this->goldenDir . '/' . $slug . '.stree.txt'),
            'httpLog' => $this->readOptional($this->httpLogDir . '/' . $slug . '.log'),
            'htmlLog' => $this->readOptional($this->htmlLogDir . '/' . $slug . '.log'),
        ];
    }

    private function readOptional(string $file): string|null
    {
        $content = is_file($file) ? file_get_contents($file) : false;

        return is_string($content) && trim($content) !== '' ? $content : null;
    }

    private function writeFile(string $path, string $content): void
    {
        if (file_put_contents($path, $content) === false) {
            throw new StoryException(sprintf('Failed to write Story Docs file %s.', $path));
        }
    }
}
