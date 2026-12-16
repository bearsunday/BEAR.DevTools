<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Resource\Page;

use BEAR\Resource\Annotation\Link;
use BEAR\Resource\ResourceObject;

use function array_column;

class Upload extends ResourceObject
{
    #[Link(rel: 'doAttach', href: '/upload', method: 'post')]
    public function onGet(): static
    {
        $this->body = ['page' => 'upload'];

        return $this;
    }

    public function onPost(): static
    {
        $this->body = ['names' => array_column($_FILES, 'name')];

        return $this;
    }
}
