<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantDomain
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!app()->bound('currentTenant') || !app('currentTenant')) {
            abort(404, 'School portal not found.');
        }

        return $next($request);
    }
}
