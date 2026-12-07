<?php

declare(strict_types=1);

namespace MyVendor\MyProject\Resource\App;

use BEAR\Resource\ResourceObject;

class Products extends ResourceObject
{
    public function onGet(): static
    {
        $this->body = ['products' => [
            ['id' => 1, 'name' => 'Ethiopia Yirgacheffe', 'note' => 'Jasmine, bergamot, honey', 'price' => 1800, 'color' => '#c8553d'],
            ['id' => 2, 'name' => 'Colombia Huila', 'note' => 'Caramel, red apple, cocoa', 'price' => 1600, 'color' => '#8a5a44'],
            ['id' => 3, 'name' => 'Kenya Nyeri AA', 'note' => 'Blackcurrant, grapefruit', 'price' => 2100, 'color' => '#588157'],
            ['id' => 4, 'name' => 'Guatemala Antigua', 'note' => 'Milk chocolate, almond', 'price' => 1700, 'color' => '#3d5a80'],
        ]];

        return $this;
    }
}
