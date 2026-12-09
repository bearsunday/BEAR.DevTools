<?php

declare(strict_types=1);

namespace BEAR\Dev\Story\Internal;

use BEAR\Dev\Types;
use PHPUnit\Framework\TestCase;

use function preg_match;

/** @psalm-import-type ScreenFigure from Types */
final class ScreenLogRendererTest extends TestCase
{
    public function testCaptionsLinkOnlyTheIdsGivenAnHref(): void
    {
        $lines = (new ScreenLogRenderer())->lines([
            $this->figure('/', 'Top', 'Top page', '../alps.html#Top', 200, null, null, null),
            $this->figure('/cart', 'Cart', 'Q&A cart', '../alps.html#Cart', 200, 'doAddCartItem', 'Add to cart', '../alps.html#doAddCartItem'),
            $this->figure('/next', 'Next', null, null, 200, 'next', null, null),
            $this->figure('/missing', null, null, null, 404, null, null, null),
        ]);

        $this->assertSame(
            [
                '<a href="../alps.html#Top"><code>Top</code></a>: Top page',
                '↓ <a href="../alps.html#doAddCartItem"><code>doAddCartItem</code></a>: Add to cart',
                '<a href="../alps.html#Cart"><code>Cart</code></a>: Q&amp;A cart',
                '↓ <code>next</code>',
                '<code>Next</code>',
                '↓',
                '<code>/missing</code> <code>404</code>',
            ],
            $this->captions($lines),
        );
    }

    public function testNoScreensNoSection(): void
    {
        $this->assertSame([], (new ScreenLogRenderer())->lines([]));
    }

    /** @return ScreenFigure */
    private function figure(string $path, string|null $state, string|null $title, string|null $stateHref, int $code, string|null $rel, string|null $relTitle, string|null $relHref): array
    {
        return [
            'src' => 'screens/story/01.webp',
            'width' => 1280,
            'path' => $path,
            'state' => $state,
            'title' => $title,
            'stateHref' => $stateHref,
            'code' => $code,
            'rel' => $rel,
            'relTitle' => $relTitle,
            'relHref' => $relHref,
        ];
    }

    /**
     * The text of each screen caption and each step between two screens
     *
     * @param list<string> $lines
     *
     * @return list<string>
     */
    private function captions(array $lines): array
    {
        $texts = [];
        foreach ($lines as $line) {
            if (preg_match('#<p align="center" style="[^"]*">(.*)</p>#u', $line, $match) !== 1) {
                continue;
            }

            $texts[] = $match[1];
        }

        return $texts;
    }
}
