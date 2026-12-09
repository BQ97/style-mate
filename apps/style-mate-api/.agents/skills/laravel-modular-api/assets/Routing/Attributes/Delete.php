<?php

declare(strict_types=1);

namespace App\Routing\Attributes;

use Attribute;

#[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
class Delete
{
    public function __construct(
        public string $uri,
        public ?string $name = null,
    ) {}
}
