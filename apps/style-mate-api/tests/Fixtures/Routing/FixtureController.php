<?php

namespace App\Routing;

use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Post;
use App\Routing\Attributes\Prefix;
use App\Routing\Attributes\RouteGroup;
use Illuminate\Routing\Middleware\SubstituteBindings;

#[RouteGroup('fixture')]
#[Prefix('items')]
#[Middleware('throttle:60,1')]
class FixtureController
{
    #[Get('{id}', name: 'fixture.show', where: ['id' => '[0-9]+'])]
    #[Middleware(SubstituteBindings::class)]
    public function show(string $id): array
    {
        return ['id' => $id];
    }

    #[Post('', name: 'fixture.store')]
    public function store(): array
    {
        return ['created' => true];
    }
}
