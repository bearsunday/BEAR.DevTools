<?php

declare(strict_types=1);

namespace BEAR\Dev\Story\Internal;

use BEAR\Dev\Story\Exception\StoryException;
use BEAR\Dev\Types;

use function array_filter;
use function array_map;
use function array_values;
use function copy;
use function count;
use function getimagesize;
use function glob;
use function in_array;
use function is_dir;
use function is_file;
use function mkdir;
use function preg_match_all;
use function rawurlencode;
use function sprintf;
use function unlink;

/**
 * The screenshots story-screens took of a story, copied next to its page and captioned with the ALPS state each shows
 *
 * A screen is captioned with the state a GET link to its path returns to, preferring the one the rel that led to it
 * returns to; else, when it succeeded, with the state of that rel; else with its path.
 *
 * @psalm-import-type StoryEntry from StoryDocs
 * @psalm-import-type LinkedRels from Types
 * @psalm-import-type LoggedScreen from Types
 * @psalm-import-type ScreenFigure from Types
 * @internal
 */
final class ScreenLog
{
    private const STORY_REL = '/^[├└]── links\[\d+\]: (?:self|new|crawl):([A-Za-z0-9_-]+)/mu';
    private const SCREENS_DIR = 'screens';

    /** @var list<string> */
    private array $notices = [];

    public function __construct(
        private readonly string $screenLogDir,
        private readonly HtmlLogScreens $htmlLogScreens,
        private readonly AlpsProfile $alps,
    ) {
    }

    /**
     * @param StoryEntry  $entry
     * @param string|null $alpsHtml The URL of alps.html, to link each state and rel to its descriptor
     *
     * @return list<ScreenFigure>
     */
    public function figures(array $entry, string $pagesDir, string|null $alpsHtml): array
    {
        $slug = $entry['slug'];
        $target = sprintf('%s/%s/%s', $pagesDir, self::SCREENS_DIR, $slug);
        $this->clear($target);
        $source = $this->screenLogDir . '/' . $slug;
        if ($entry['htmlLog'] === null || ! is_dir($source)) {
            return [];
        }

        $screens = $this->htmlLogScreens->screens($entry['htmlLog'], $this->rels($entry['stree']));
        $widths = $this->widths($source, $screens);
        if ($widths === null) {
            $this->notices[] = sprintf('%s: the screenshots in %s do not match the %d screens of its HTML log; run story-screens again.', $slug, $source, count($screens));

            return [];
        }

        if (! is_dir($target) && ! mkdir($target, 0777, true) && ! is_dir($target)) {
            throw new StoryException(sprintf('Failed to create the screen directory %s.', $target));
        }

        $linkedPaths = $this->htmlLogScreens->linkedPaths($entry['htmlLog']);
        $figures = [];
        foreach ($screens as $i => $screen) {
            $name = $screen['file'];
            if (! copy($source . '/' . $name, $target . '/' . $name)) {
                throw new StoryException(sprintf('Failed to copy %s/%s to %s.', $source, $name, $target));
            }

            $figures[] = $this->figure($screen, sprintf('%s/%s/%s', self::SCREENS_DIR, rawurlencode($slug), $name), $widths[$i], $linkedPaths, $alpsHtml);
        }

        return $figures;
    }

    /**
     * @param LoggedScreen $screen
     * @param LinkedRels   $linkedPaths
     *
     * @return ScreenFigure
     */
    private function figure(array $screen, string $src, int $width, array $linkedPaths, string|null $alpsHtml): array
    {
        $state = $this->state($screen, $linkedPaths);
        $rel = $screen['rel'];

        return [
            'src' => $src,
            'width' => $width,
            'path' => $screen['path'],
            'state' => $state,
            'title' => $state === null ? null : $this->alps->title($state),
            'stateHref' => $this->descriptorHref($state, $alpsHtml),
            'code' => $screen['code'],
            'rel' => $rel,
            'relTitle' => $rel === null ? null : $this->alps->title($rel),
            'relHref' => $this->descriptorHref($rel, $alpsHtml),
        ];
    }

    private function descriptorHref(string|null $id, string|null $alpsHtml): string|null
    {
        if ($id === null || $alpsHtml === null || ! $this->alps->describes($id)) {
            return null;
        }

        return $alpsHtml . '#' . rawurlencode($id);
    }

    /** @return list<string> */
    public function notices(): array
    {
        return $this->notices;
    }

    /** @return list<string> */
    private function rels(string|null $stree): array
    {
        if ($stree === null) {
            return [];
        }

        preg_match_all(self::STORY_REL, $stree, $matches);

        return $matches[1];
    }

    /**
     * The width of each screenshot, or null unless there is exactly one image per screen
     *
     * @param list<LoggedScreen> $screens
     *
     * @return list<int>|null
     */
    private function widths(string $source, array $screens): array|null
    {
        $files = glob($source . '/' . HtmlLogScreens::SCREEN_FILES);
        if ($files === false || count($files) !== count($screens)) {
            return null;
        }

        $widths = [];
        foreach ($screens as $screen) {
            $file = $source . '/' . $screen['file'];
            $size = is_file($file) ? getimagesize($file) : false;
            if ($size === false) {
                return null;
            }

            $widths[] = $size[0];
        }

        return $widths;
    }

    /**
     * @param LoggedScreen $screen
     * @param LinkedRels   $linkedPaths
     */
    private function state(array $screen, array $linkedPaths): string|null
    {
        $linkedStates = array_values(array_filter(
            array_map($this->alps->returnState(...), $linkedPaths[$screen['path']] ?? []),
            static fn (string|null $state): bool => $state !== null,
        ));
        $relState = $screen['rel'] === null ? null : $this->alps->returnState($screen['rel']);
        if ($relState !== null && in_array($relState, $linkedStates, true)) {
            return $relState;
        }

        if ($linkedStates !== []) {
            return $linkedStates[0];
        }

        $succeeded = $screen['code'] >= 200 && $screen['code'] < 300;

        return $succeeded ? $relState : null;
    }

    private function clear(string $dir): void
    {
        $files = glob($dir . '/' . HtmlLogScreens::SCREEN_FILES);
        foreach ($files === false ? [] : $files as $file) {
            unlink($file);
        }
    }
}
