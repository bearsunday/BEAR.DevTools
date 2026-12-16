<?php

declare(strict_types=1);

namespace BEAR\Dev\Http;

use Koriym\FileUpload\FileUpload;
use PHPUnit\Framework\TestCase;

use function dirname;

final class MultipartFormTest extends TestCase
{
    public function testUploadsAreTheFilesAtTheTopLevel(): void
    {
        $upload = FileUpload::fromFile(dirname(__DIR__) . '/Fake/upload.txt');
        $query = ['file' => $upload, 'filter' => (object) ['id' => 5], 'images' => [$upload], 'a' => 1];

        $this->assertSame(['file' => $upload], (new MultipartForm())->uploads($query));
    }
}
