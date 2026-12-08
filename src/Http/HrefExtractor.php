<?php

declare(strict_types=1);

namespace BEAR\Dev\Http;

use BEAR\Dev\Html\HtmlAffordance;
use BEAR\Dev\Html\HtmlTagScanner;
use BEAR\Dev\Html\LinkHeader;
use BEAR\Resource\ResourceObject;
use stdClass;

use function html_entity_decode;
use function in_array;
use function is_array;
use function is_string;
use function preg_match;
use function preg_quote;
use function preg_split;
use function strtolower;
use function trim;

use const ENT_HTML5;
use const ENT_QUOTES;

/** @internal */
final class HrefExtractor
{
    /** The rel's href from HAL `_links`, then an HTML `<a>`, `<area>` or `<link>`, then the `Link` header */
    public function href(string $rel, ResourceObject $ro): string|null
    {
        return $this->halLink($rel, $ro)->href
            ?? $this->anchorHref($rel, $ro->view)
            ?? $this->linkHeaderLink($rel, $ro->headers)?->href;
    }

    /** The rel's link and the method it declares, from HAL `_links`, then the HTML links and forms, then the `Link` header */
    public function link(string $rel, ResourceObject $ro): LinkHeader|null
    {
        return $this->halLink($rel, $ro)
            ?? $this->semanticHtmlLink($rel, $ro->view)
            ?? $this->linkHeaderLink($rel, $ro->headers);
    }

    /**
     * The fields the form the rel's link is read from sends, its hidden inputs and default button; none for a link read
     * from elsewhere
     *
     * @return array<string, mixed>
     */
    public function hidden(string $rel, ResourceObject $ro): array
    {
        if ($this->halLink($rel, $ro) !== null) {
            return [];
        }

        return $this->htmlAffordance($rel, $ro->view)->hidden ?? [];
    }

    private function halLink(string $rel, ResourceObject $ro): LinkHeader|null
    {
        $body = is_array($ro->body) ? $ro->body : [];
        $links = $body['_links'] ?? null;
        if ($links instanceof stdClass) {
            $links = (array) $links;
        }

        if (! is_array($links) || ! isset($links[$rel])) {
            return null;
        }

        $link = $links[$rel];
        if ($link instanceof stdClass) {
            $link = (array) $link;
        }

        if (! is_array($link)) {
            return null;
        }

        $href = $link['href'] ?? null;
        $method = $link['method'] ?? null;

        return is_string($href) ? new LinkHeader($rel, $href, is_string($method) ? $method : 'get') : null;
    }

    private function semanticHtmlLink(string $rel, string|null $view): LinkHeader|null
    {
        $affordance = $this->htmlAffordance($rel, $view);

        return $affordance === null ? null : new LinkHeader($rel, $affordance->href, $affordance->method);
    }

    private function anchorHref(string $rel, string|null $view): string|null
    {
        if (! is_string($view) || $view === '') {
            return null;
        }

        foreach (HtmlTagScanner::scan($view, ['a', 'area', 'link']) as ['attrs' => $attrs]) {
            $href = $attrs['href'] ?? '';
            if ($href !== '' && ($this->containsToken($attrs['rel'] ?? '', $rel) || $this->containsToken($attrs['class'] ?? '', $rel))) {
                return $href;
            }
        }

        return null;
    }

    private function htmlAffordance(string $rel, string|null $view): HtmlAffordance|null
    {
        if (! is_string($view) || $view === '') {
            return null;
        }

        foreach (HtmlAffordance::listFromHtml($view) as $affordance) {
            if ($affordance->hasToken($rel)) {
                return $affordance;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $headers */
    private function linkHeaderLink(string $rel, array $headers): LinkHeader|null
    {
        $header = $this->headerValue($headers, 'Link');
        if ($header === null) {
            return null;
        }

        $links = preg_split('/,\s*(?=<)/', $header);
        if (! is_array($links)) {
            return null;
        }

        foreach ($links as $link) {
            if (preg_match('/^\s*<([^>]*)>\s*(.*)$/', $link, $match) !== 1) {
                continue;
            }

            $linkRel = $this->linkHeaderParam($match[2], 'rel');
            if ($linkRel === null || ! $this->containsToken($linkRel, $rel)) {
                continue;
            }

            return new LinkHeader($rel, html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5), $this->linkHeaderParam($match[2], 'method') ?? 'get');
        }

        return null;
    }

    private function linkHeaderParam(string $attrs, string $name): string|null
    {
        if (preg_match('/(?:^|;)\s*' . preg_quote($name, '/') . '\s*=\s*(?:"([^"]*)"|([^;\s]+))/i', $attrs, $match) !== 1) {
            return null;
        }

        if ($match[1] !== '') {
            return $match[1];
        }

        return $match[2] ?? null;
    }

    private function containsToken(string $value, string $token): bool
    {
        $value = trim($value);
        if ($value === '' || $token === '') {
            return false;
        }

        $tokens = preg_split('/\s+/', $value);
        if (! is_array($tokens)) {
            return false;
        }

        return in_array($token, $tokens, true);
    }

    /** @param array<string, mixed> $headers */
    private function headerValue(array $headers, string $name): string|null
    {
        foreach ($headers as $header => $value) {
            if (! is_string($value)) {
                continue;
            }

            if (strtolower($header) === strtolower($name)) {
                return $value;
            }
        }

        return null;
    }
}
