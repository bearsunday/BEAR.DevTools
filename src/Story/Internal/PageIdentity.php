<?php

declare(strict_types=1);

namespace BEAR\Dev\Story\Internal;

use BEAR\Dev\Types;

use function is_string;
use function parse_url;
use function preg_replace;
use function sprintf;

use const PHP_URL_HOST;
use const PHP_URL_SCHEME;

/**
 * When two requests show one page of a Flow.
 *
 * @psalm-import-type FlowPage from Types
 * @internal
 */
final class PageIdentity
{
    private const DIRECTORY_INDEX = '#/index\z#';

    /**
     * @param FlowPage|false $page
     *
     * @return FlowPage|null
     */
    public function samePage(array|false $page, string $path): array|null
    {
        return $page !== false && $this->directoryPath($page['path']) === $this->directoryPath($path) ? $page : null;
    }

    /**
     * @param FlowPage|false $page
     * @param FlowPage       $other
     *
     * @return FlowPage|null
     */
    public function sameResource(array|false $page, array $other): array|null
    {
        return $page !== false && $this->sameOrigin($page, $other) ? $this->samePage($page, $other['path']) : null;
    }

    /** A request to a directory, such as `/` or `/blog/`, runs its `index` resource. */
    public function directoryPath(string $path): string
    {
        return (string) preg_replace(self::DIRECTORY_INDEX, '/', $path);
    }

    /**
     * A story URI without scheme and host runs on the app's context scheme, so it matches any origin.
     *
     * @param FlowPage $page
     * @param FlowPage $other
     */
    private function sameOrigin(array $page, array $other): bool
    {
        $origin = $this->origin($page);
        $otherOrigin = $this->origin($other);

        return $origin === null || $otherOrigin === null || $origin === $otherOrigin;
    }

    /** @param FlowPage $page */
    private function origin(array $page): string|null
    {
        $uri = (string) $page['uri'];
        $scheme = parse_url($uri, PHP_URL_SCHEME);

        return is_string($scheme) ? sprintf('%s://%s', $scheme, (string) parse_url($uri, PHP_URL_HOST)) : null;
    }
}
