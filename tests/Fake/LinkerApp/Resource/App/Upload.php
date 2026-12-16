<?php

declare(strict_types=1);

namespace BEAR\Dev\LinkerApp\Resource\App;

use BEAR\Resource\Annotation\Link;
use BEAR\Resource\ResourceObject;

use function array_keys;

class Upload extends ResourceObject
{
    #[Link(rel: 'doAttach', href: 'app://self/upload', method: 'post')]
    public function onPost(): static
    {
        $this->body = ['files' => array_keys($_FILES)];

        return $this;
    }
}
