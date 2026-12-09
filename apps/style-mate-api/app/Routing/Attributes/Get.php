<?php

declare(strict_types=1);

namespace App\Routing\Attributes;

use Attribute;

#[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
class Get
{
    public function __construct(
        public string $uri,
        public ?string $name = null,
        public array $where = [],
    ) {}
}
