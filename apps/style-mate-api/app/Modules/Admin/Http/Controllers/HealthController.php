<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\RouteGroup;

#[RouteGroup('admin')]
class HealthController extends Controller
{
    #[Get('health', name: 'admin.health')]
    public function show(): array
    {
        return [200, ['module' => 'admin']];
    }
}
