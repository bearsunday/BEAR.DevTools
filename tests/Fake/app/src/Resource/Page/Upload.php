<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Resource\Page;

use BEAR\Resource\Annotation\Link;
use BEAR\Resource\ResourceObject;

use function array_map;

class Upload extends ResourceObject
{
    #[Link(rel: 'doAttach', href: '/upload', method: 'post')]
    public function onGet(): static
    {
        $this->body = ['page' => 'upload', 'names' => $this->names()];

        return $this;
    }

    #[Link(rel: 'doAttach', href: '/upload', method: 'post')]
    public function onPost(): static
    {
        $this->body = ['names' => $this->names()];

        return $this;
    }

    /** @return array<array-key, string> Field name => file name */
    private function names(): array
    {
        return array_map(static fn (array $file): string => $file['name'], $_FILES);
    }
}
