<?php

declare(strict_types=1);

namespace BEAR\Dev\Story\Internal;

use BEAR\Dev\Story\Exception\InvalidStoryNameException;
use Normalizer;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

use function bin2hex;
use function file_get_contents;
use function is_dir;
use function random_bytes;
use function rmdir;
use function sys_get_temp_dir;
use function unlink;

final class GoldenFilesTest extends TestCase
{
    private string $tempDir = '';

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/bear-golden-files-' . bin2hex(random_bytes(4));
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

    public function testFileNameNormalizesUnicodeAndPunctuation(): void
    {
        $composed = 'カードで支払う 2 回目！';
        $file = GoldenFiles::fileName($composed);

        $this->assertSame('カードで支払う-2-回目.stree.txt', $file);
        $this->assertSame(
            $file,
            GoldenFiles::fileName((string) Normalizer::normalize($composed, Normalizer::FORM_D)),
        );
        $this->assertSame('か゚く.stree.txt', GoldenFiles::fileName('か゚く'));
        $this->assertSame("\u{01F0}ump.stree.txt", GoldenFiles::fileName("J\u{030C}ump"));
    }

    public function testFileNameRejectsEmptySlug(): void
    {
        $this->expectException(InvalidStoryNameException::class);

        GoldenFiles::fileName('!!!');
    }

    public function testAcceptMatchesRawAndSluggedFiltersAndClearRemovesReceived(): void
    {
        $goldenDir = $this->tempDir . '/golden';
        $receivedDir = $this->tempDir . '/received';
        $files = new GoldenFiles($goldenDir, $receivedDir);

        $first = $files->writeReceived('カードで支払う 2 回目', 'tree-1');
        $second = $files->writeReceived('other story', 'tree-2');

        $this->assertSame(['カードで支払う-2-回目.stree.txt'], $files->accept('カードで支払う 2 回目'));
        $this->assertFileDoesNotExist($first);
        $this->assertSame('tree-1', file_get_contents($goldenDir . '/カードで支払う-2-回目.stree.txt'));
        $this->assertFileExists($second);

        $files->clearReceived('other story');
        $this->assertFileDoesNotExist($second);
        $this->assertSame([], $files->accept());

        // Overwriting an existing golden and clearing a missing received file both succeed cleanly
        $files->writeReceived('カードで支払う 2 回目', 'tree-1-updated');
        $this->assertSame(['カードで支払う-2-回目.stree.txt'], $files->accept('カードで支払う-2-回目'));
        $this->assertSame('tree-1-updated', file_get_contents($goldenDir . '/カードで支払う-2-回目.stree.txt'));
        $files->clearReceived('does not exist');
    }

    public function testAcceptReturnsEmptyListWhenReceivedDirDoesNotExist(): void
    {
        $files = new GoldenFiles($this->tempDir . '/golden', $this->tempDir . '/missing-received');

        $this->assertSame([], $files->accept());
    }
}
