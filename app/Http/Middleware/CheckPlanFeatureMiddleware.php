<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckPlanFeatureMiddleware
{
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $tenant = app()->bound('currentTenant') ? app('currentTenant') : null;

        if (!$tenant || !$tenant->plan || !$tenant->plan->hasFeature($feature)) {
            abort(403, 'Upgrade your plan to unlock this feature.');
        }

        return $next($request);
    }
}
