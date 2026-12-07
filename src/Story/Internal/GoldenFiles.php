<?php

declare(strict_types=1);

namespace BEAR\Dev\Story\Internal;

use BEAR\Dev\Story\Exception\InvalidStoryNameException;
use BEAR\Dev\Story\Exception\StoryException;
use Normalizer;

use function basename;
use function copy;
use function file_put_contents;
use function glob;
use function is_dir;
use function is_file;
use function is_string;
use function mb_strtolower;
use function mkdir;
use function preg_replace;
use function rename;
use function rtrim;
use function sort;
use function sprintf;
use function str_contains;
use function substr;
use function trim;
use function unlink;

/** @internal */
final class GoldenFiles
{
    private readonly string $goldenDir;
    private readonly string $receivedDir;

    public function __construct(string $goldenDir, string $receivedDir)
    {
        $this->goldenDir = rtrim($goldenDir, '/');
        $this->receivedDir = rtrim($receivedDir, '/');
    }

    /** Letters, their marks and digits of any script stay, other runs become `-`, in NFC */
    public static function slugName(string $storyName): string
    {
        $slug = self::slug($storyName);
        if ($slug === '') {
            throw new InvalidStoryNameException(sprintf(
                'Story name "%s" produces an empty golden file name.',
                $storyName,
            ));
        }

        return $slug;
    }

    public static function fileName(string $storyName): string
    {
        return self::slugName($storyName) . '.stree.txt';
    }

    public static function logFile(string $dir, string $storyName): string
    {
        $trimmed = rtrim($dir, '/\\');
        if (! is_dir($trimmed) && ! mkdir($trimmed, 0777, true) && ! is_dir($trimmed)) {
            throw new StoryException(sprintf('Failed to create log directory %s.', $trimmed));
        }

        return $trimmed . '/' . self::slugName($storyName) . '.log';
    }

    /** @return list<string> */
    public static function goldenSlugs(string $goldenDir): array
    {
        $files = (array) glob(rtrim($goldenDir, '/\\') . '/*.stree.txt');
        sort($files);
        $slugs = [];
        foreach ($files as $file) {
            if (! is_string($file) || ! is_file($file)) {
                continue;
            }

            $slugs[] = substr(basename($file), 0, -10);
        }

        return $slugs;
    }

    public function goldenFile(string $storyName): string
    {
        return $this->goldenDir . '/' . self::fileName($storyName);
    }

    public function writeReceived(string $storyName, string $tree): string
    {
        $file = $this->receivedFile($storyName);
        if (! is_dir($this->receivedDir) && ! mkdir($this->receivedDir, 0777, true) && ! is_dir($this->receivedDir)) {
            throw new StoryException(sprintf('Failed to create received directory %s.', $this->receivedDir));
        }

        if (file_put_contents($file, $tree) === false) {
            throw new StoryException(sprintf('Failed to write received snapshot %s.', $file));
        }

        return $file;
    }

    public function clearReceived(string $storyName): void
    {
        $file = $this->receivedFile($storyName);
        if (! is_file($file)) {
            return;
        }

        unlink($file);
    }

    /** @return list<string> */
    public function accept(string|null $filter = null): array
    {
        $files = (array) glob($this->receivedDir . '/*.stree.txt');
        sort($files);
        $accepted = [];
        foreach ($files as $received) {
            if (! is_string($received) || ! is_file($received)) {
                continue;
            }

            $name = basename($received);
            if (! self::matchesFilter($name, $filter)) {
                continue;
            }

            if (! is_dir($this->goldenDir) && ! mkdir($this->goldenDir, 0777, true) && ! is_dir($this->goldenDir)) {
                throw new StoryException(sprintf('Failed to create golden directory %s.', $this->goldenDir));
            }

            self::moveFile($received, $this->goldenDir . '/' . $name);
            $accepted[] = $name;
        }

        return $accepted;
    }

    private function receivedFile(string $storyName): string
    {
        return $this->receivedDir . '/' . self::fileName($storyName);
    }

    private static function matchesFilter(string $fileName, string|null $filter): bool
    {
        if ($filter === null || $filter === '') {
            return true;
        }

        if (str_contains($fileName, $filter)) {
            return true;
        }

        $slug = self::slug($filter);

        return $slug !== '' && str_contains($fileName, $slug);
    }

    private static function slug(string $text): string
    {
        $lower = mb_strtolower($text);
        // Lower-casing a letter can leave its kept mark uncomposed, so normalize after it
        $normalized = Normalizer::normalize($lower, Normalizer::FORM_C);
        $composed = is_string($normalized) ? $normalized : $lower;

        return trim((string) preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '-', $composed), '-');
    }

    private static function moveFile(string $from, string $to): void
    {
        if (@rename($from, $to)) {
            return;
        }

        if (! copy($from, $to) || ! unlink($from)) {
            throw new StoryException(sprintf('Failed to move %s to %s.', $from, $to));
        }
    }
}
