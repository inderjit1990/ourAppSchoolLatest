<?php

namespace App\Providers;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::before(function ($user, string $ability) {
            if ($user && method_exists($user, 'hasPermission')) {
                if ($user->isSuperAdmin()) {
                    return true;
                }
                if ($user->hasPermission($ability)) {
                    return true;
                }
                if (str_contains($ability, '.')) {
                    return false;
                }
            }
            return null;
        });
    }
}
