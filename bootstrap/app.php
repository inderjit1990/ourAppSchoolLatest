<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(prepend: [
            \App\Http\Middleware\ResolveTenantMiddleware::class,
        ]);

        $middleware->web(append: [
            \App\Http\Middleware\SecurityHeadersMiddleware::class,
        ]);

        $middleware->validateCsrfTokens(except: [
            'webhooks/*',
        ]);

        $middleware->redirectGuestsTo(function (Request $request) {
            $host = $request->getHost();
            $central = config('app.central_domain', 'schoolsaas.test');

            if ($host !== $central && $host !== 'localhost' && $host !== '127.0.0.1') {
                return route('tenant.login');
            }

            return route('super-admin.login');
        });

        $middleware->redirectUsersTo(function (Request $request) {
            $host = $request->getHost();
            $central = config('app.central_domain', 'schoolsaas.test');

            if ($host !== $central && $host !== 'localhost' && $host !== '127.0.0.1') {
                return route('tenant.dashboard');
            }

            if (auth()->check() && auth()->user()->isSuperAdmin()) {
                return route('super-admin.dashboard');
            }

            return '/';
        });

        $middleware->alias([
            'resolve.tenant' => \App\Http\Middleware\ResolveTenantMiddleware::class,
            'ensure.central' => \App\Http\Middleware\EnsureCentralDomain::class,
            'ensure.tenant' => \App\Http\Middleware\EnsureTenantDomain::class,
            'tenant.subscription' => \App\Http\Middleware\CheckTenantSubscriptionMiddleware::class,
            'feature' => \App\Http\Middleware\CheckPlanFeatureMiddleware::class,
            'super_admin' => \App\Http\Middleware\EnsureSuperAdmin::class,
            'staff' => \App\Http\Middleware\EnsureStaffUser::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
