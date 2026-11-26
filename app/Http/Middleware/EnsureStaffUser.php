<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureStaffUser
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (auth()->check()) {
            $tenant = app()->bound('currentTenant') ? app('currentTenant') : null;
            if ($tenant && auth()->user()->tenant_id && auth()->user()->tenant_id !== $tenant->id && !auth()->user()->isSuperAdmin()) {
                abort(403, 'Unauthorized. You do not belong to this school.');
            }

            if (auth()->user()->isParent()) {
                abort(403, 'Parent accounts do not have access to administrative management.');
            }
        }

        return $next($request);
    }
}
