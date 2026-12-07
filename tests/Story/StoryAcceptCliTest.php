<?php

declare(strict_types=1);

namespace BEAR\Dev\Story;

use BEAR\Dev\Story\Internal\GoldenFiles;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

use function bin2hex;
use function dirname;
use function escapeshellarg;
use function exec;
use function file_get_contents;
use function file_put_contents;
use function implode;
use function is_dir;
use function mkdir;
use function random_bytes;
use function rmdir;
use function sprintf;
use function sys_get_temp_dir;
use function unlink;
use function var_export;

use const PHP_BINARY;

final class StoryAcceptCliTest extends TestCase
{
    private string $tempDir = '';

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/bear-story-cli-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        if ($this->tempDir === '' || ! is_dir($this->tempDir)) {
            return;
        }

        $entries = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->tempDir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($entries as $entry) {
            if (! $entry instanceof SplFileInfo) {
                continue;
            }

            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }

        rmdir($this->tempDir);
    }

    public function testPromotesMatchingReceivedFilesAndFailsWhenFilterMatchesNothing(): void
    {
        $goldenDir = $this->tempDir . '/golden';
        $receivedDir = $this->tempDir . '/received';
        $files = new GoldenFiles($goldenDir, $receivedDir);
        $files->writeReceived('create item', 'tree-1');
        $files->writeReceived('delete item', 'tree-2');

        $result = $this->runCli($goldenDir, $receivedDir, 'create');
        $this->assertSame(0, $result['exit']);
        $this->assertStringContainsString('create-item.stree.txt', $result['output']);
        $this->assertSame('tree-1', file_get_contents($goldenDir . '/create-item.stree.txt'));
        $this->assertFileDoesNotExist($goldenDir . '/delete-item.stree.txt');

        $miss = $this->runCli($goldenDir, $receivedDir, 'nonexistent');
        $this->assertSame(1, $miss['exit']);
        $this->assertStringContainsString('No received story goldens matched "nonexistent"', $miss['output']);

        $all = $this->runCli($goldenDir, $receivedDir);
        $this->assertSame(0, $all['exit']);
        $this->assertSame('tree-2', file_get_contents($goldenDir . '/delete-item.stree.txt'));

        $empty = $this->runCli($goldenDir, $receivedDir);
        $this->assertSame(0, $empty['exit']);
        $this->assertStringContainsString('No received story goldens to accept.', $empty['output']);
    }

    public function testHelpPrintsUsageAndDocsUrl(): void
    {
        $bin = dirname(__DIR__, 2) . '/bin/story-accept';
        $lines = [];
        $exit = 0;
        exec(sprintf('%s %s --help 2>&1', escapeshellarg(PHP_BINARY), escapeshellarg($bin)), $lines, $exit);
        $output = implode("\n", $lines);

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('Usage: story-accept', $output);
        $this->assertStringContainsString('https://bearsunday.github.io/BEAR.DevTools/story-testing', $output);
    }

    public function testDefaultsToTheProjectOfTheComposerBinProxy(): void
    {
        $project = $this->tempDir . '/project';
        mkdir($project . '/vendor/bin', 0777, true);
        file_put_contents($project . '/vendor/autoload.php', sprintf("<?php\n\nrequire %s;\n", var_export(dirname(__DIR__, 2) . '/vendor/autoload.php', true)));
        file_put_contents($project . '/vendor/bin/story-accept', sprintf(
            "<?php\n\n\$GLOBALS['_composer_autoload_path'] = __DIR__ . '/..'.'/autoload.php';\n\nreturn include %s;\n",
            var_export(dirname(__DIR__, 2) . '/bin/story-accept', true),
        ));
        (new GoldenFiles($project . '/tests/Story/golden', $project . '/var/tmp/story-received'))->writeReceived('create item', 'tree-1');

        $lines = [];
        $exit = 0;
        exec(sprintf('%s %s 2>&1', escapeshellarg(PHP_BINARY), escapeshellarg($project . '/vendor/bin/story-accept')), $lines, $exit);

        $this->assertSame(0, $exit, implode("\n", $lines));
        $this->assertSame('tree-1', file_get_contents($project . '/tests/Story/golden/create-item.stree.txt'));
    }

    /** @return array{exit: int, output: string} */
    private function runCli(string $goldenDir, string $receivedDir, string|null $filter = null): array
    {
        $bin = dirname(__DIR__, 2) . '/bin/story-accept';
        $command = sprintf(
            '%s %s %s %s',
            escapeshellarg(PHP_BINARY),
            escapeshellarg($bin),
            escapeshellarg('--golden=' . $goldenDir),
            escapeshellarg('--received=' . $receivedDir),
        );
        if ($filter !== null) {
            $command .= ' ' . escapeshellarg($filter);
        }

        $lines = [];
        $exit = 0;
        exec($command . ' 2>&1', $lines, $exit);

        return ['exit' => $exit, 'output' => implode("\n", $lines)];
    }
}
