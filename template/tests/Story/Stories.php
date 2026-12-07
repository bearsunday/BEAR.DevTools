<?php

declare(strict_types=1);

namespace BEAR\Skeleton\Story;

/**
 * @psalm-type Story = array{
 *     uri: string,
 *     code: int,
 *     path: string,
 *     body: array<string, mixed>,
 *     description?: string,
 *     flow?: string|list<string>
 * }
 */
final class Stories
{
    /** @return array<string, Story> */
    public static function followable(): array
    {
        return [
            'index follows goIndex link' => [
                'uri' => 'page://self/index#link=self:goIndex',
                'code' => 200,
                'path' => '/index',
                'body' => ['greeting' => 'Hello BEAR'],
                'description' => 'Starts at the index page and follows its goIndex link.',
                'flow' => 'flow-greeting',
            ],
        ];
    }
}
