<?php

declare(strict_types=1);

namespace BEAR\Dev\Story\Internal;

use Koriym\SemanticLogger\LogJson;
use Koriym\SemanticLogger\Stree\FormatterRegistry;
use Koriym\SemanticLogger\Stree\RenderConfig;
use Koriym\SemanticLogger\Stree\TreeRenderer;

use function assert;
use function is_array;
use function is_dir;
use function json_decode;
use function json_encode;
use function preg_replace;
use function rtrim;
use function str_replace;

use const JSON_THROW_ON_ERROR;

/**
 * Pure renderer that formats and stabilizes a flushed LogJson into a snapshot tree.
 *
 * @internal
 */
final class StoryTree
{
    /** The line a throw sits on moves with any edit above it in that file; the file it names stays */
    private const SOURCE_LINE = '/(\bline: )\d+$/m';

    /** The class generated for a null binding; the interface before it names the binding */
    private const NULL_BINDING = '/(?<=Interface)[0-9a-f]{8}Null\d+/';

    private readonly string $projectRoot;
    private readonly TreeRenderer $renderer;

    public function __construct(string $projectRoot)
    {
        $this->projectRoot = rtrim($projectRoot, '/\\');
        $vendorDir = $this->projectRoot . '/vendor';
        $installedJson = $vendorDir . '/composer/installed.json';
        $schemaDir = $vendorDir . '/bear/event-sourcing/docs/schemas';
        $this->renderer = new TreeRenderer(new RenderConfig(
            showFullTree: true,
            timeThreshold: 0.0,
            maxLines: 0,
            formatters: FormatterRegistry::fromInstalledPackages($installedJson),
            snapshot: true,
            schemaDir: is_dir($schemaDir) ? $schemaDir : null,
        ));
    }

    public function render(LogJson $logJson): string
    {
        // LogJson::render() leaves out nested context values that stree prints, so render the JSON form stree reads.
        $log = json_decode(json_encode($logJson, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
        assert(is_array($log));

        return $this->stabilize($this->renderer->renderTree($log));
    }

    private function stabilize(string $tree): string
    {
        $roots = [$this->projectRoot, str_replace('\\', '/', $this->projectRoot)];
        $tree = str_replace($roots, '<root>', $tree);
        $tree = (string) preg_replace(self::SOURCE_LINE, '$1[line]', $tree);
        $tree = (string) preg_replace(self::NULL_BINDING, '<Null>', $tree);

        return $tree;
    }
}
