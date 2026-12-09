<?php

declare(strict_types=1);

namespace App\Routing\Attributes;

use Attribute;

#[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
class Post
{
    public function __construct(
        public string $uri,
        public ?string $name = null,
    ) {}
}
