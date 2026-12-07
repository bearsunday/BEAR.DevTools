<?php

declare(strict_types=1);

namespace BEAR\Dev\Story\Internal;

use Koriym\SemanticLogger\AbstractContext;
use Koriym\SemanticLogger\LogJson;
use Koriym\SemanticLogger\SemanticLogger;
use PHPUnit\Framework\TestCase;

use function dirname;
use function is_dir;

final class StoryTreeTest extends TestCase
{
    public function testRenderIsPureAndStabilizesProjectRootLineAndNullBinding(): void
    {
        $root = $this->projectRoot();
        $tree = new StoryTree($root);
        $logJson = $this->sampleLog($root);

        $first = $tree->render($logJson);
        $second = $tree->render($logJson);

        $this->assertSame($first, $second);
        $this->assertStringContainsString('<root>/src/Sample.php', $first);
        $this->assertStringContainsString('line: [line]', $first);
        $this->assertStringContainsString('SampleInterface<Null>', $first);
        $this->assertStringNotContainsString('events:', $first);
    }

    private function sampleLog(string $root): LogJson
    {
        $logger = new SemanticLogger();
        $id = $logger->open(new class ($root) extends AbstractContext {
            public const TYPE = 'story_sample';
            public const SCHEMA_URL = 'https://example.com/story-sample.json';

            public string $file;
            public int $line = 42;
            public string $service = 'SampleInterface1a2b3c4dNull0';

            public function __construct(string $root)
            {
                $this->file = $root . '/src/Sample.php';
            }
        });
        $logger->close(new class extends AbstractContext {
            public const TYPE = 'story_sample_close';
            public const SCHEMA_URL = 'https://example.com/story-sample-close.json';

            public int $code = 200;
        }, $id);

        return $logger->flush();
    }

    private function projectRoot(): string
    {
        $packageRoot = dirname(__DIR__, 3);

        return is_dir($packageRoot . '/vendor') ? $packageRoot : dirname(__DIR__, 4);
    }
}
