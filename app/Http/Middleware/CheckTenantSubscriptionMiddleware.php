<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckTenantSubscriptionMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = app()->bound('currentTenant') ? app('currentTenant') : null;

        if ($tenant) {
            if (auth()->check() && auth()->user()->tenant_id && auth()->user()->tenant_id !== $tenant->id && !auth()->user()->isSuperAdmin()) {
                abort(403, 'Unauthorized. You do not belong to this school.');
            }

            $isExpired = false;

            if ($tenant->isTrial() && $tenant->trial_ends_at && $tenant->trial_ends_at->isPast()) {
                $isExpired = true;
            } elseif ($tenant->isActive() && $tenant->subscription_ends_at && $tenant->subscription_ends_at->isPast()) {
                $isExpired = true;
            }

            if ($isExpired && !$request->is('subscription-expired') && !$request->is('logout')) {
                return redirect()->route('tenant.subscription-expired');
            }
        }

        return $next($request);
    }
}
