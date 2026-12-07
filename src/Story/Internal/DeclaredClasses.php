<?php

declare(strict_types=1);

namespace BEAR\Dev\Story\Internal;

use BEAR\Dev\Story\Exception\StoryException;

use function count;
use function file_get_contents;
use function is_array;
use function sprintf;
use function token_get_all;

use const T_CLASS;
use const T_NAME_QUALIFIED;
use const T_NAMESPACE;
use const T_STRING;
use const T_WHITESPACE;

/** @internal */
final class DeclaredClasses
{
    /** @return list<string> */
    public static function inFile(string $file): array
    {
        $source = file_get_contents($file);
        if ($source === false) {
            throw new StoryException(sprintf('Failed to read %s.', $file));
        }

        $tokens = token_get_all($source);
        $namespace = '';
        $classes = [];
        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];
            if (! is_array($token)) {
                continue;
            }

            if ($token[0] === T_NAMESPACE) {
                $namespace = self::nextNameToken($tokens, $i + 1, $count);
                continue;
            }

            if ($token[0] !== T_CLASS) {
                continue;
            }

            $name = self::nextNameToken($tokens, $i + 1, $count);
            if ($name === '') {
                continue;
            }

            $classes[] = $namespace !== '' ? $namespace . '\\' . $name : $name;
        }

        return $classes;
    }

    /** @param list<array{0: int, 1: string, 2: int}|string> $tokens */
    private static function nextNameToken(array $tokens, int $start, int $count): string
    {
        for ($i = $start; $i < $count; $i++) {
            $token = $tokens[$i];
            if (! is_array($token)) {
                return '';
            }

            if ($token[0] === T_WHITESPACE) {
                continue;
            }

            if ($token[0] === T_STRING || $token[0] === T_NAME_QUALIFIED) {
                return $token[1];
            }

            return '';
        }

        return '';
    }
}
