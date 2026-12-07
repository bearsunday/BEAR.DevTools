<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Resource\App;

use BEAR\Resource\ResourceObject;

class News extends ResourceObject
{
    public function onGet(): static
    {
        $this->body = ['news' => [
            ['date' => 'Dec 07', 'title' => 'Holiday blend is back'],
            ['date' => 'Dec 01', 'title' => 'Free shipping over ¥5,000'],
        ]];

        return $this;
    }
}
