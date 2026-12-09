<?php

declare(strict_types=1);

namespace BEAR\Dev\Story\Internal;

use BEAR\Dev\Types;

use function array_map;
use function count;
use function htmlspecialchars;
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

use const ENT_QUOTES;

/**
 * @psalm-import-type StoryEntry from StoryDocs
 * @psalm-import-type StoryNotes from Types
 * @psalm-import-type ScreenFigure from Types
 * @internal
 */
final class StoryPageRenderer
{
    private const DETAILS_OPEN = '<details open markdown="1">';
    private const DETAILS_CLOSED = '<details markdown="1">';
    private const SCREEN_IMAGE_STYLE = 'display:block;width:100%;height:auto;border:1px solid #d9e2ec;border-radius:6px';
    private const SCREEN_CAPTION_STYLE = 'margin:10px 0 0;font-size:15px;color:#52616b';
    private const TRANSITION_STYLE = 'margin:22px 0;font-size:14px;color:#52616b';

    public function __construct(
        private readonly StoryFlow $flow,
        private readonly string|null $alpsUrlTemplate = null,
        private readonly string|null $alpsEmbedUrlTemplate = null,
    ) {
    }

    /**
     * @param StoryEntry         $entry
     * @param list<ScreenFigure> $screens
     */
    public function render(array $entry, AlpsDiagrams $alps, array $screens): string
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

        $this->appendNotes($lines, $entry['notes']);
        $this->appendDiagram($lines, $entry['flows'], $alps);
        $this->appendFlow($lines, $entry);
        self::appendStoryUri($lines, $entry['uri']);

        if ($entry['stree'] !== null) {
            $summary = sprintf('Semantic Log (%s)', self::plural(self::lineCount($entry['stree']), 'line', 'lines'));
            self::appendDetails($lines, self::DETAILS_OPEN, $summary, $entry['stree']);
        }

        if ($entry['httpLog'] !== null) {
            self::appendDetails($lines, self::DETAILS_CLOSED, sprintf('HTTP Log (API, %s)', self::logScale($entry['httpLog'])), $entry['httpLog']);
        }

        if ($entry['htmlLog'] !== null) {
            self::appendDetails($lines, self::DETAILS_CLOSED, sprintf('HTTP Log (HTML, %s)', self::logScale($entry['htmlLog'])), $entry['htmlLog']);
        }

        $this->appendScreenLog($lines, $screens);

        return rtrim(implode("\n", $lines)) . "\n";
    }

    /**
     * GitHub drops figure, figcaption and style from Markdown, so the captions are centered with the align of a p
     *
     * @param list<string>       $lines
     * @param list<ScreenFigure> $screens
     */
    private function appendScreenLog(array &$lines, array $screens): void
    {
        if ($screens === []) {
            return;
        }

        $lines[] = sprintf('<details open><summary>Screen Log (%s)</summary>', self::plural(count($screens), 'screen', 'screens'));
        $lines[] = '<div style="margin-top:16px">';
        foreach ($screens as $i => $screen) {
            if ($i > 0) {
                $lines[] = $this->transition($screen);
            }

            $src = $this->html($screen['src']);
            $alt = $screen['title'] === null ? $screen['label'] : $screen['label'] . ': ' . $screen['title'];
            $lines[] = '<figure style="margin:0">';
            $lines[] = sprintf(
                '<a href="%s"><img src="%s" alt="%s" width="%d" height="%d" loading="lazy" style="%s"></a>',
                $src,
                $src,
                $this->html($alt),
                $screen['width'],
                $screen['height'],
                self::SCREEN_IMAGE_STYLE,
            );
            $lines[] = sprintf('<figcaption><p align="center" style="%s">%s</p></figcaption>', self::SCREEN_CAPTION_STYLE, $this->caption($screen));
            $lines[] = '</figure>';
        }

        $lines[] = '</div>';
        $lines[] = '</details>';
        $lines[] = '';
    }

    /** @param ScreenFigure $screen */
    private function caption(array $screen): string
    {
        $caption = '<code>' . $this->html($screen['label']) . '</code>';
        if ($screen['title'] !== null) {
            $caption .= ': ' . $this->html($screen['title']);
        }

        return $screen['code'] === 200 ? $caption : sprintf('%s <code>%d</code>', $caption, $screen['code']);
    }

    /**
     * The rel that led to the screen, shown between it and the one before
     *
     * @param ScreenFigure $screen
     */
    private function transition(array $screen): string
    {
        if ($screen['rel'] === null) {
            return sprintf('<p align="center" style="%s">↓</p>', self::TRANSITION_STYLE);
        }

        $title = $screen['relTitle'] === null ? '' : $this->html($screen['relTitle']) . ' ';

        return sprintf('<p align="center" style="%s">↓ %s<code>%s</code></p>', self::TRANSITION_STYLE, $title, $this->html($screen['rel']));
    }

    private function html(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }

    /**
     * @param list<string> $lines
     * @param StoryNotes   $notes
     */
    private function appendNotes(array &$lines, array $notes): void
    {
        if ($notes === []) {
            return;
        }

        $lines[] = '**Notes**';
        $lines[] = '';
        foreach ($notes as $name => $value) {
            $lines[] = sprintf('- **%s**: %s', $name, $value);
        }

        $lines[] = '';
    }

    /**
     * @param list<string> $lines
     * @param StoryEntry   $entry
     */
    private function appendFlow(array &$lines, array $entry): void
    {
        $flow = $this->flow->lines($entry);
        if ($flow === []) {
            return;
        }

        $lines[] = '**Flow**';
        $lines[] = '';
        $lines[] = implode("<br>\n", $flow);
        $lines[] = '';
    }

    /**
     * @param list<string> $lines
     * @param list<string> $flows
     */
    private function appendDiagram(array &$lines, array $flows, AlpsDiagrams $alps): void
    {
        if ($flows === []) {
            return;
        }

        $images = $this->diagramImages($flows, $alps);
        $lines[] = $this->hasAlpsUrl() || $images !== [] ? '**Diagram**' : '**Tag**';
        $lines[] = '';
        $lines[] = $this->renderFlows($flows);
        $lines[] = '';
        foreach ($images as $image) {
            $lines[] = $image;
            $lines[] = '';
        }

        $this->appendEmbeddedDiagram($lines, $flows);
    }

    /** @param list<string> $lines */
    private static function appendStoryUri(array &$lines, string|null $uri): void
    {
        if ($uri === null) {
            return;
        }

        $fence = self::fence($uri);
        $lines[] = '**Story URI**';
        $lines[] = '';
        $lines[] = $fence . 'text';
        $lines[] = $uri;
        $lines[] = $fence;
        $lines[] = '';
    }

    private function hasAlpsUrl(): bool
    {
        return $this->alpsUrlTemplate !== null && $this->alpsUrlTemplate !== '';
    }

    private function hasEmbed(): bool
    {
        return $this->alpsEmbedUrlTemplate !== null && $this->alpsEmbedUrlTemplate !== '';
    }

    /**
     * The embedded diagram takes the place of the images.
     *
     * @param list<string> $flows
     *
     * @return list<string>
     */
    private function diagramImages(array $flows, AlpsDiagrams $alps): array
    {
        if ($this->hasEmbed()) {
            return [];
        }

        $images = [];
        foreach ($flows as $flow) {
            $svg = $alps->flowSvg($flow);
            if ($svg === null) {
                continue;
            }

            $link = $this->hasAlpsUrl() ? str_replace('{flow}', rawurlencode($flow), (string) $this->alpsUrlTemplate) : $svg;
            $images[] = sprintf('[![ALPS Diagram: %s](%s)](%s)', $flow, $svg, $link);
        }

        return $images;
    }

    /**
     * @param list<string> $lines
     * @param list<string> $flows
     */
    private function appendEmbeddedDiagram(array &$lines, array $flows): void
    {
        if ($this->alpsEmbedUrlTemplate === null || $this->alpsEmbedUrlTemplate === '') {
            return;
        }

        $joined = implode(',', array_map(rawurlencode(...), $flows));
        $src = htmlspecialchars(str_replace('{flow}', $joined, $this->alpsEmbedUrlTemplate), ENT_QUOTES, 'UTF-8');
        $title = htmlspecialchars('ALPS Diagram: ' . implode(', ', $flows), ENT_QUOTES, 'UTF-8');
        $lines[] = sprintf(
            '<iframe src="%s" title="%s" loading="lazy" style="display:block;width:100%%;height:120px;border:0;margin-bottom:16px"></iframe>',
            $src,
            $title,
        );
        $lines[] = '';
    }

    /** @param list<string> $lines */
    private static function appendDetails(array &$lines, string $detailsTag, string $summary, string $content): void
    {
        $trimmed = rtrim($content);
        $fence = self::fence($trimmed);
        $lines[] = sprintf('%s<summary>%s</summary>', $detailsTag, $summary);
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

    private static function yamlQuote(string $value): string
    {
        return '"' . str_replace(['\\', '"', "\r\n", "\n", "\r"], ['\\\\', '\\"', ' ', ' ', ' '], $value) . '"';
    }
}
