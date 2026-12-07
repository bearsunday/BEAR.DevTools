<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Resource\Page;

use BEAR\Resource\Annotation\Embed;
use BEAR\Resource\ResourceObject;

class Shop extends ResourceObject
{
    #[Embed(src: 'app://self/products', rel: 'products')]
    #[Embed(src: 'app://self/cart', rel: 'cart')]
    #[Embed(src: 'app://self/news', rel: 'news')]
    public function onGet(): static
    {
        $this->body['title'] = 'BEAR Coffee Roasters';

        return $this;
    }
}
