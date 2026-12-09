<?php

declare(strict_types=1);

namespace BEAR\Dev\Story\Internal;

use BEAR\Dev\Types;

use function file_get_contents;
use function is_array;
use function is_file;
use function is_string;
use function json_decode;
use function strrchr;
use function substr;

/**
 * The titles and return states of the descriptors of an ALPS JSON profile; none when the file is missing or unreadable
 *
 * @psalm-import-type AlpsDescriptor from Types
 * @internal
 */
final class AlpsProfile
{
    /** @var array<string, AlpsDescriptor> */
    private array $descriptors = [];

    public function __construct(string $file)
    {
        $json = is_file($file) ? file_get_contents($file) : false;
        $profile = is_string($json) ? json_decode($json, true) : null;
        if (! is_array($profile) || ! is_array($profile['alps'] ?? null)) {
            return;
        }

        $this->collect($profile['alps']);
    }

    public function describes(string $id): bool
    {
        return isset($this->descriptors[$id]);
    }

    public function title(string $id): string|null
    {
        return $this->descriptors[$id]['title'] ?? null;
    }

    /** The id of the state a transition returns to */
    public function returnState(string $transition): string|null
    {
        $rt = $this->descriptors[$transition]['rt'] ?? null;
        $fragment = $rt === null ? false : strrchr($rt, '#');

        return $fragment === false ? $rt : substr($fragment, 1);
    }

    /** @param array<array-key, mixed> $parent */
    private function collect(array $parent): void
    {
        $children = $parent['descriptor'] ?? null;
        if (! is_array($children)) {
            return;
        }

        foreach ($children as $descriptor) {
            if (! is_array($descriptor)) {
                continue;
            }

            $id = $descriptor['id'] ?? null;
            if (is_string($id) && ! isset($this->descriptors[$id])) {
                $this->descriptors[$id] = [
                    'title' => is_string($descriptor['title'] ?? null) ? $descriptor['title'] : null,
                    'rt' => is_string($descriptor['rt'] ?? null) ? $descriptor['rt'] : null,
                ];
            }

            $this->collect($descriptor);
        }
    }
}
