<?php

declare(strict_types=1);

namespace BEAR\Dev\Story;

use BEAR\Dev\Http\HttpResource;
use BEAR\Resource\Code;
use BEAR\Resource\ResourceInterface;
use Override;

use function dirname;

final class StoryFilesHttpTest extends AbstractStoryTest
{
    #[Override]
    protected function newResource(): ResourceInterface
    {
        return HttpResource::create(dirname(__DIR__) . '/Http/index.php', $this->storyLog(dirname(__DIR__) . '/Http/log'));
    }

    public function testAFileIsSentAsMultipartWithTheFirstLinkThatPosts(): void
    {
        $this->assertStory('/upload#link=self:doAttach', Code::OK, '/upload', ['names.file' => 'upload.txt'], ['file' => 'tests/Fake/upload.txt']);
    }

    public function testAFileIsSentOnceWhenAnotherPostFollows(): void
    {
        $this->assertStory('/upload#link=self:doAttach,new:doAttach', Code::OK, '/upload', ['names.file' => 'upload.txt', 'doAttach.names' => []], ['file' => 'tests/Fake/upload.txt']);
    }
}
