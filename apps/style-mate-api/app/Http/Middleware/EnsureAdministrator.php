<?php

namespace App\Http\Middleware;

use App\Models\Manager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdministrator
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! ($request->user() instanceof Manager) || $request->user()->status !== 'active') {
            abort(403, '管理员权限不足。');
        }

        return $next($request);
    }
}
