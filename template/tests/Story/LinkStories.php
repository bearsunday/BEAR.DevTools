<?php

declare(strict_types=1);

namespace BEAR\Skeleton\Story;

final class LinkStories
{
    /** @return array<string, array{uri: string, code: int, path: string, body: array<string, mixed>}> */
    public static function followable(): array
    {
        return [
            'index follows goIndex link' => [
                'uri' => 'page://self/index#link=self:goIndex',
                'code' => 200,
                'path' => '/index',
                'body' => ['greeting' => 'Hello BEAR'],
            ],
        ];
    }
}
