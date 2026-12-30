<?php

declare(strict_types=1);

namespace BEAR\Dev\Story\Internal;

use BEAR\Dev\Story\StoryResource;
use Closure;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\ExpectationFailedException;

use function file_get_contents;
use function is_file;
use function sprintf;

/**
 * Compares the tree of a story with its golden
 *
 * @internal
 */
final class GoldenTree
{
    /** @var array<string, StoryTree> */
    private static array $trees = [];

    public function __construct(
        private readonly string $projectRoot,
        private readonly GoldenFiles $files,
        private readonly string $storyName,
    ) {
    }

    /**
     * The end says that the story went wrong, and the tree says where
     *
     * @param Closure(): void $assertEnd
     */
    public function assert(StoryResource $resource, Closure $assertEnd): void
    {
        $tree = (self::$trees[$this->projectRoot] ??= new StoryTree($this->projectRoot))->render($resource->flushLog());
        try {
            $assertEnd();
        } catch (AssertionFailedError $e) {
            $comparison = $e instanceof ExpectationFailedException ? $e->getComparisonFailure() : null;

            throw new ExpectationFailedException($e->getMessage() . "\n\n" . $this->describe($tree), $comparison, $e);
        }

        $this->assertGolden($tree);
    }

    /** Leaves no received file: `story-accept` would make a story that ends wrong the golden one. */
    private function describe(string $tree): string
    {
        $golden = $this->files->goldenFile($this->storyName);
        if (! is_file($golden)) {
            return sprintf("The tree of the story (no golden file at %s):\n%s", $golden, $tree);
        }

        try {
            Assert::assertSame(file_get_contents($golden), $tree);
        } catch (ExpectationFailedException $e) {
            return sprintf('The tree of the story differs from %s:%s', $golden, (string) $e->getComparisonFailure()?->getDiff());
        }

        return sprintf('The tree of the story is the same as %s', $golden);
    }

    private function assertGolden(string $tree): void
    {
        $golden = $this->files->goldenFile($this->storyName);
        $expected = is_file($golden) ? file_get_contents($golden) : false;
        if ($expected === $tree) {
            $this->files->clearReceived($this->storyName);
            Assert::assertSame($expected, $tree);

            return;
        }

        $received = $this->files->writeReceived($this->storyName, $tree);
        if ($expected === false) {
            Assert::fail(sprintf(
                'No golden file at %s. Review %s and move it to the golden path to accept.',
                $golden,
                $received,
            ));
        }

        Assert::assertSame(
            $expected,
            $tree,
            sprintf('Golden mismatch. Review %s and replace %s if intended.', $received, $golden),
        );
    }
}
