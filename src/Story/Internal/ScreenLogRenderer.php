<?php

declare(strict_types=1);

namespace BEAR\Dev\Story\Internal;

use BEAR\Dev\Types;

use function count;
use function htmlspecialchars;
use function rawurlencode;
use function sprintf;

use const ENT_QUOTES;

/**
 * The Screen Log section of a story page
 *
 * GitHub drops figure, figcaption and style from Markdown, so the captions are centered with the align of a p.
 *
 * @psalm-import-type ScreenFigure from Types
 * @internal
 */
final class ScreenLogRenderer
{
    private const SCREEN_IMAGE_STYLE = 'display:block;width:100%;height:auto;border:1px solid #d9e2ec;border-radius:6px';
    private const SCREEN_CAPTION_STYLE = 'margin:10px 0 0;font-size:15px;color:#52616b';
    private const TRANSITION_STYLE = 'margin:22px 0;font-size:14px;color:#52616b';

    /**
     * @param list<ScreenFigure> $screens
     * @param string|null        $alpsHtml The URL of alps.html, to link each state and rel to its descriptor
     *
     * @return list<string>
     */
    public function lines(array $screens, string|null $alpsHtml): array
    {
        if ($screens === []) {
            return [];
        }

        $count = count($screens);
        $lines = [
            sprintf('<details open><summary>Screen Log (%d %s)</summary>', $count, $count === 1 ? 'screen' : 'screens'),
            '<div style="margin-top:16px">',
        ];
        foreach ($screens as $i => $screen) {
            if ($i > 0) {
                $lines[] = $this->transition($screen, $alpsHtml);
            }

            $lines[] = '<figure style="margin:0">';
            $lines[] = $this->image($screen);
            $lines[] = sprintf('<figcaption><p align="center" style="%s">%s</p></figcaption>', self::SCREEN_CAPTION_STYLE, $this->caption($screen, $alpsHtml));
            $lines[] = '</figure>';
        }

        $lines[] = '</div>';
        $lines[] = '</details>';
        $lines[] = '';

        return $lines;
    }

    /** @param ScreenFigure $screen */
    private function image(array $screen): string
    {
        $src = $this->html($screen['src']);
        $label = $screen['state'] ?? $screen['path'];
        $alt = $screen['title'] === null ? $label : $label . ': ' . $screen['title'];

        return sprintf(
            '<a href="%s"><img src="%s" alt="%s" width="%d" loading="lazy" style="%s"></a>',
            $src,
            $src,
            $this->html($alt),
            $screen['width'],
            self::SCREEN_IMAGE_STYLE,
        );
    }

    /** @param ScreenFigure $screen */
    private function caption(array $screen, string|null $alpsHtml): string
    {
        $caption = $screen['state'] === null
            ? '<code>' . $this->html($screen['path']) . '</code>'
            : $this->descriptor($screen['state'], $screen['title'], $alpsHtml);

        return $screen['code'] === 200 ? $caption : sprintf('%s <code>%d</code>', $caption, $screen['code']);
    }

    /**
     * The rel that led to the screen, shown between it and the one before
     *
     * @param ScreenFigure $screen
     */
    private function transition(array $screen, string|null $alpsHtml): string
    {
        $rel = $screen['rel'] === null ? '' : ' ' . $this->descriptor($screen['rel'], $screen['relTitle'], $alpsHtml);

        return sprintf('<p align="center" style="%s">↓%s</p>', self::TRANSITION_STYLE, $rel);
    }

    private function descriptor(string $id, string|null $title, string|null $alpsHtml): string
    {
        $code = '<code>' . $this->html($id) . '</code>';
        if ($alpsHtml !== null) {
            $code = sprintf('<a href="%s">%s</a>', $this->html($alpsHtml . '#' . rawurlencode($id)), $code);
        }

        return $title === null ? $code : $code . ': ' . $this->html($title);
    }

    private function html(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }
}
