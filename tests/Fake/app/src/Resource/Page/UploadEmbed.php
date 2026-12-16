<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Resource\Page;

use BEAR\Resource\Annotation\Embed;
use BEAR\Resource\Annotation\Link;
use BEAR\Resource\ResourceObject;

class UploadEmbed extends ResourceObject
{
    #[Link(rel: 'doPost', href: '/upload-embed', method: 'post')]
    public function onGet(): static
    {
        $this->body = [];

        return $this;
    }

    #[Embed(rel: '_self', src: '/upload#link=new:doAttach')]
    public function onPost(): static
    {
        return $this;
    }
}
