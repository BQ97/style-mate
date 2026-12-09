<?php

namespace App\Modules\Customer\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\RouteGroup;

#[RouteGroup('customer')]
class HealthController extends Controller
{
    #[Get('health', name: 'customer.health')]
    public function show(): array
    {
        return [200, ['module' => 'customer']];
    }
}
