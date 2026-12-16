<?php

declare(strict_types=1);

namespace BEAR\Skeleton\Story;

use BEAR\Dev\Http\HttpResource;
use BEAR\Dev\Story\AbstractStoryTest;
use BEAR\Resource\ResourceInterface;
use Override;
use PHPUnit\Framework\Attributes\DataProviderExternal;

use function dirname;

final class HtmlStoryTest extends AbstractStoryTest
{
    #[Override]
    protected function newResource(): ResourceInterface
    {
        return HttpResource::create(
            dirname(__DIR__) . '/Http/html-index.php',
            $this->storyLog(dirname(__DIR__) . '/Http/log/html'),
            ['Sec-Fetch-Site' => 'same-origin'],
        );
    }

    /** @param array<string, mixed> $body */
    #[DataProviderExternal(Stories::class, 'followable')]
    public function testStory(string $uri, int $code, string $path, array $body, mixed ...$meta): void
    {
        unset($body); // HTML responses leave $ro->body empty and put the rendered HTML in $ro->view.
        $this->assertStory($uri, $code, $path, files: $meta['files'] ?? []);
    }
}
