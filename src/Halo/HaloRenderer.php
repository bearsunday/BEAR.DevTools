<?php

declare(strict_types=1);

namespace BEAR\Dev\Halo;

use BEAR\Dev\DevInvoker;
use BEAR\Resource\RenderInterface;
use BEAR\Resource\Request;
use BEAR\Resource\ResourceObject;
use LogicException;
use Override;
use Ray\Aop\WeavedInterface;
use Ray\Di\Di\Named;
use ReflectionClass;
use ReflectionObject;

use function array_walk_recursive;
use function assert;
use function class_exists;
use function file_get_contents;
use function highlight_string;
use function htmlspecialchars;
use function is_array;
use function is_object;
use function is_scalar;
use function is_string;
use function json_decode;
use function json_encode;
use function number_format;
use function preg_match;
use function preg_replace;
use function preg_replace_callback;
use function rawurlencode;
use function setcookie;
use function spl_object_hash;
use function str_replace;
use function strlen;
use function substr_replace;
use function time;

use const ENT_HTML5;
use const ENT_QUOTES;
use const ENT_SUBSTITUTE;
use const JSON_PRETTY_PRINT;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;
use const PHP_SAPI;
use const PREG_OFFSET_CAPTURE;

/** @internal */
final class HaloRenderer implements RenderInterface
{
    private const HALO_KEY = 'halo';
    private const HALO_COOKIE_KEY = '_bear_sunday_disable_halo';

    private const BADGE_INTERCEPTORS = '<span class="halo-badge">Interceptors</span>';
    private const BADGE_PROFILE = '<span class="halo-badge">Profile</span>';
    private const DIV_WELL = '<div style="padding:10px;">';

    /** HTML whitespace; PCRE's \s also matches the vertical tab */
    private const WS = '[\t\n\f\r ]';
    private const ATTRS = '(?:' . self::WS . '++|\/|[^\t\n\f\r \/>][^\t\n\f\r \/>=]*+(?:' . self::WS . '*+=' . self::WS . '*+(?:"[^"]*+"|\'[^\']*+\'|[^\t\n\f\r >]*+))?)*+';

    private const TAG_NAME_END = '(?=[\t\n\f\r \/>])';
    private const DOUBLE_ESCAPED = '[^<-]*+(?:(?:-(?!->)|<(?!\/script' . self::TAG_NAME_END . '))[^<-]*+)*+';

    /** A script's <!-- … --> may hold a <script>…</script> pair whose end tag does not end the script, as the HTML tokenizer reads it */
    private const ESCAPED = '<!--(?:-*+>|[^<-]*+(?:(?:-(?!->)|<(?!\/?script' . self::TAG_NAME_END . ')|<script' . self::TAG_NAME_END . self::DOUBLE_ESCAPED . '<\/script' . self::TAG_NAME_END . ')[^<-]*+)*+(?:-->|<script' . self::TAG_NAME_END . self::DOUBLE_ESCAPED . '(?:-->|\z)|\z|(?=<\/script' . self::TAG_NAME_END . ')))';
    private const SCRIPT = '<script' . self::TAG_NAME_END . self::ATTRS . '>[^<]*+(?:(?:<(?!\/script' . self::TAG_NAME_END . '|!--)|' . self::ESCAPED . ')[^<]*+)*+(?:<\/script[^>]*+(?:>|\z)|\z)';
    private const RAW_TEXT = '<(style|textarea|title)' . self::TAG_NAME_END . self::ATTRS . '>[^<]*+(?:<(?!\/\1' . self::TAG_NAME_END . ')[^<]*+)*+(?:<\/\1[^>]*+(?:>|\z)|\z)';

    /** Comments, bogus comments such as <!doctype> and <?xml?>, and the text of raw-text elements, whose tags are never matched */
    private const SKIP_TEXT = '(?:<!--(?:>|->|[^-]*+(?:-(?!->|-!>)[^-]*+)*+(?:--!?>|\z))|<(?:\?|!(?!--))[^>]*+(?:>|\z)|' . self::SCRIPT . '|' . self::RAW_TEXT . ')(*SKIP)(*FAIL)|';

    /** Other start tags are read whole, so a tag written in an attribute value is never matched */
    private const SKIP_START_TAG = '|<[a-z][^\t\n\f\r \/>]*+' . self::ATTRS . '>(*SKIP)(*FAIL)';
    private const HEAD_END_TAG = '/' . self::SKIP_TEXT . '<\/head' . self::TAG_NAME_END . self::ATTRS . '>' . self::SKIP_START_TAG . '/i';
    private const BODY_START_TAG = '/' . self::SKIP_TEXT . '<body' . self::TAG_NAME_END . self::ATTRS . '>' . self::SKIP_START_TAG . '/i';

    public function __construct(
        #[Named('original')]
        private readonly RenderInterface $renderer,
        private readonly TemplateLocator $templateLocator,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    #[Override]
    public function render(ResourceObject $ro)
    {
        if (! $this->isHaloEnabled()) {
            // @codeCoverageIgnoreStart
            $ro->view = $this->renderer->render($ro);

            return $ro->view;
            // @codeCoverageIgnoreEnd
        }

        $originalView =  $this->renderer->render($ro);
        $templatePath = $this->templateLocator->get($ro);
        $haloView = $this->addHalo($originalView, $ro, $templatePath);
        $toolView = $this->addJsDevTools($haloView);
        $ro->view = $toolView;

        return $toolView;
    }

    private function isHaloEnabled(): bool
    {
        if (! isset($_GET[self::HALO_KEY])) {
            return isset($_COOKIE[self::HALO_COOKIE_KEY]); // @codeCoverageIgnore
        }

        if ($_GET[self::HALO_KEY] === '1') {
            $this->setHaloCookie();

            return true;
        }

        // @codeCoverageIgnoreStart
        setcookie(self::HALO_COOKIE_KEY, '', time() - 3600); // delete cookies

        return false;
        // @codeCoverageIgnoreEnd
    }

    private function addJsDevTools(string $body): string
    {
        $headEnd = $this->findTag(self::HEAD_END_TAG, $body, 0);
        if ($headEnd === null) {
            return $body;
        }

        $css = (string) file_get_contents(__DIR__ . '/halo.css');
        $js = (string) file_get_contents(__DIR__ . '/halo.js');
        $toolLoad = <<<EOT
<!-- BEAR.Sunday dev tools -->
<style>
{$css}</style>
<script>
{$js}</script>
<!-- /BEAR.Sunday dev tools -->

EOT;

        return substr_replace($body, "\n{$toolLoad}", $headEnd[1], 0);
    }

    private function addHalo(string $body, ResourceObject $ro, string $templateFile): string
    {
        return $this->addResourceMetaInfo($ro, $templateFile, $body);
    }

    private function addResourceMetaInfo(
        ResourceObject $ro,
        string $templateFile,
        string $body
    ): string {
        $resourceName = self::escape((string) $ro->uri);
        // code editor
        $ref = new ReflectionObject($ro);
        $codeFile = $ro instanceof WeavedInterface && $ref->getParentClass() ? $ref->getParentClass()->getFileName() : $ref->getFileName();
//        $codeFile = $this->makeRelativePath($codeFile);
        $codeLink = self::editorUrl((string) $codeFile);
        $codeTitle = self::escape((string) $codeFile);
        $templateLink = self::editorUrl($templateFile);
        $templateTitle = self::escape($templateFile);
        $var = $this->getStatus($ro->body);
        $resourceKey = spl_object_hash($ro);
        $escapedBody = (string) preg_replace('/<!-- BEAR\.Sunday dev tool load -->.*BEAR\.Sunday dev tool load -->/', '', $body);

        $resourceBody = (string) preg_replace_callback(
            '/<!-- resource(.*?)resource_tab_end -->/s',
            /** @param array<int|string, string> $matches */
            static function ($matches): string {
                // @codeCoverageIgnoreStart
                preg_match('/ <!-- resource_body_start -->(.*?)<!-- resource_body_end -->/s', $matches[1], $resourceBodyMatch);
                if (! isset($resourceBodyMatch[1])) {
                    throw new LogicException('Resource body not found');
                }

                return ''; // not used but needed for the callback signature

                // @codeCoverageIgnoreEnd
            },
            $escapedBody
        );
        $resourceBodyHtml = highlight_string($resourceBody, true);
        $info = $this->getResourceInfo($ro);
        $editTemplate = $templateFile ?
            "<a href=\"{$templateLink}\" title=\"Edit {$templateTitle}\">Template</a>" :
            '<span class="halo-disabled">Template</span>';
        $result = <<<EOT
<!-- resource:{$resourceName} -->
<div class="bearsunday">
<div class="halo-toolbar">
    <span class="halo-uri">{$resourceName}</span>
    <a data-halo-tab href="#{$resourceKey}_body" class="halo-tab-active">Body</a>
    <a data-halo-tab href="#{$resourceKey}_var">State</a>
    <a data-halo-tab href="#{$resourceKey}_html">View</a>
    <a data-halo-tab href="#{$resourceKey}_info">Info</a>
    <span class="halo-edit">
        <a href="{$codeLink}" title="Edit {$codeTitle}">Code</a>
        {$editTemplate}
    </span>
</div>

<div class="halo-frame">
    <div id="{$resourceKey}_body" class="halo-pane halo-pane-active">
    <!-- resource_body_start -->
EOT;
        $result = $this->insertAfterBodyTag($body, $result);
        $label = <<<EOT
<!-- resource_body_end -->
<!-- /resource:'{$resourceName}' -->
<!-- resource_tab_start -->
    </div>
    <div id="{$resourceKey}_var" class="halo-pane">
        <div class="halo-tab-wrap">
            <span class="halo-badge">State</span>{$var}
        </div>
    </div>
    <div id="{$resourceKey}_html" class="halo-pane">
        <div class="halo-tab-wrap">
            <span class="halo-badge">View</span>{$resourceBodyHtml}
        </div>
    </div>
    <div id="{$resourceKey}_info" class="halo-pane">
        <div class="halo-tab-wrap">{$info}</div>
    </div>
</div>
</div>
<!-- resource_tab_end -->
EOT;

        return $result . $label;
    }

    private function insertAfterBodyTag(string $body, string $halo): string
    {
        $headEnd = $this->findTag(self::HEAD_END_TAG, $body, 0);
        $bodyTag = $this->findTag(self::BODY_START_TAG, $body, $headEnd === null ? 0 : $headEnd[1] + strlen($headEnd[0]));
        if ($bodyTag === null) {
            return $halo . $body;
        }

        [$tag, $offset] = $bodyTag;

        return substr_replace($body, $halo, $offset + strlen($tag), 0);
    }

    /**
     * @param non-empty-string $pattern
     *
     * @return array{0: string, 1: int}|null The matched tag and its offset
     */
    private function findTag(string $pattern, string $html, int $offset): array|null
    {
        if (preg_match($pattern, $html, $match, PREG_OFFSET_CAPTURE, $offset) !== 1) {
            return null;
        }

        return $match[0];
    }

    private function getStatus(mixed $body): string
    {
        if (is_scalar($body)) {
            return self::escape((string) $body);
        }

        // @codeCoverageIgnoreStart
        if (! is_array($body)) {
            return '-';
        }

        array_walk_recursive(
            $body,
            static function (mixed &$value): void {
                if ($value instanceof Request) {
                    $value = '[' . $value->toUri() . ']';
                }

                if ($value instanceof ResourceObject) {
                    $value = $value->body;
                }

                if (! is_object($value)) {
                    return;
                }

                $value = '(object) ' . $value::class;
            }
        );
        // @codeCoverageIgnoreEnd

        return '<pre>' . self::escape((string) json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)) . '</pre>';
    }

    private function getResourceInfo(ResourceObject $ro): string
    {
        $info = '';
        $info .= $this->getInterceptorInfo($ro);
        $info .= $this->getProfileInfo($ro);

        return $info;
    }

    private function getInterceptorInfo(ResourceObject $ro): string
    {
        $result = self::BADGE_INTERCEPTORS . self::DIV_WELL;
        if (! isset($ro->headers[DevInvoker::HEADER_INTERCEPTORS])) {
            return $result . 'n/a</div>';
        }

        $interceptors = json_decode($ro->headers[DevInvoker::HEADER_INTERCEPTORS], true);
        assert(is_array($interceptors));
        unset($ro->headers[DevInvoker::HEADER_INTERCEPTORS]);
        $result .= '<ul>';
        foreach ($interceptors as $method => $methodInterceptors) {
            if (! is_array($methodInterceptors)) {
                continue; // @codeCoverageIgnore
            }

            foreach ($methodInterceptors as $interceptor) {
                if (! is_string($interceptor) || ! class_exists($interceptor)) {
                    continue; // @codeCoverageIgnore
                }

                $interceptorLink = self::editorUrl((string) (new ReflectionClass($interceptor))->getFileName());
                $methodName = self::escape((string) $method);
                $interceptorName = self::escape($interceptor);
                $result .= <<<EOT
<li>{$methodName}: <a href="{$interceptorLink}">{$interceptorName}</a></li>
EOT;
            }
        }

        return $result . '</ul></div>';
    }

    private function getProfileInfo(ResourceObject $ro): string
    {
        // memory, time
        $html = self::BADGE_PROFILE . self::DIV_WELL . '<ul>';
        $time = isset($ro->headers[DevInvoker::HEADER_EXECUTION_TIME]) ?
            number_format((float) $ro->headers[DevInvoker::HEADER_EXECUTION_TIME], 3) : 0;

        $memory = isset($ro->headers[DevInvoker::HEADER_MEMORY_USAGE]) ?
            number_format((float) $ro->headers[DevInvoker::HEADER_MEMORY_USAGE]) : 0;

        $html .= <<<EOT
    <li>Time: {$time} sec</li>
    <li>Memory: {$memory} bytes</li>
EOT;
        // profile id
        if (isset($ro->headers[DevInvoker::HEADER_PROFILE_ID])) {
            $profileId = $ro->headers[DevInvoker::HEADER_PROFILE_ID];
            $profileLink = self::escape('/xhprof_html/index.php?run=' . rawurlencode($profileId) . '&source=resource');
            $profileName = self::escape($profileId);
            $html .= <<<EOT
    <li><span title="XHProf">XH</span> <a href="{$profileLink}">{$profileName}</a></li>
EOT;
        }

        $html .= '</ul>';

        return $html . '</div>';
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }

    private static function editorUrl(string $file): string
    {
        // Keep path separators and drive letters readable (`/`, `\`, `C:`); encode the rest.
        $path = str_replace(['%2F', '%5C', '%3A'], ['/', '\\', ':'], rawurlencode($file));

        return self::escape('phpstorm://open?file=' . $path);
    }

    public function setHaloCookie(): void
    {
        if (PHP_SAPI === 'cli') {
            return;
        }

        setcookie(self::HALO_COOKIE_KEY, '1'); // @codeCoverageIgnore
    }
}
