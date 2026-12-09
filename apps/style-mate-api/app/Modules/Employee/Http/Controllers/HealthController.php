<?php

namespace App\Modules\Employee\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\RouteGroup;

#[RouteGroup('employee')]
class HealthController extends Controller
{
    #[Get('health', name: 'employee.health')]
    public function show(): array
    {
        return [200, ['module' => 'employee']];
    }
}
