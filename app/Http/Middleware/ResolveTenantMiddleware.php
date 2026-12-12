<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenantMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $host = $request->getHost();
        $centralDomain = config('app.central_domain', 'schoolsaas.test');

        // Central domain handling
        if ($host === $centralDomain || $host === 'localhost' || $host === '127.0.0.1') {
            app()->instance('currentTenant', null);
            return $next($request);
        }

        $tenant = null;

        // Subdomain of central domain (e.g. dps.schoolsaas.test or dps.localhost)
        $normalizedHost = strtolower(trim($host));
        if (str_ends_with($normalizedHost, '.' . $centralDomain)) {
            $subdomain = strtolower(trim(substr($normalizedHost, 0, -strlen('.' . $centralDomain))));
            $tenantId = Cache::remember("tenant:host:{$normalizedHost}", 600, function () use ($subdomain) {
                return Tenant::where('subdomain', $subdomain)->value('id');
            });
            $tenant = $tenantId ? Tenant::with('plan')->find($tenantId) : null;
        } else {
            // Custom domain lookup (must be verified)
            $tenantId = Cache::remember("tenant:host:{$normalizedHost}", 600, function () use ($normalizedHost) {
                return Tenant::where('custom_domain', $normalizedHost)
                    ->where('custom_domain_verified', true)
                    ->value('id');
            });
            $tenant = $tenantId ? Tenant::with('plan')->find($tenantId) : null;
        }

        if (!$tenant) {
            abort(404, 'School portal not found.');
        }

        // Status checks
        if ($tenant->isPendingVerification()) {
            if ($request->is('resend-verification') || $request->is('logout')) {
                // allow resend verification or logout
            } else {
                return response()->view('errors.pending_verification', [
                    'tenant' => $tenant,
                ], 403);
            }
        }

        if ($tenant->isSuspended()) {
            return response()->view('errors.suspended', [
                'tenant' => $tenant,
            ], 403);
        }

        app()->instance('currentTenant', $tenant);
        view()->share('currentTenant', $tenant);

        return $next($request);
    }
}
