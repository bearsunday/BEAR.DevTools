<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Resource\App;

use BEAR\Resource\ResourceObject;

class Cart extends ResourceObject
{
    public function onGet(): static
    {
        $this->body = [
            'items' => [
                ['name' => 'Kenya Nyeri AA', 'qty' => 1, 'subtotal' => 2100],
                ['name' => 'Colombia Huila', 'qty' => 2, 'subtotal' => 3200],
            ],
            'total' => 5300,
        ];

        return $this;
    }
}
