<?php

namespace App\Providers;

use App\Services\AI\Contracts\EmbeddingGatewayInterface;
use App\Services\AI\Contracts\LlmChatGatewayInterface;
use App\Services\AI\Gateways\FakeAiGateway;
use App\Services\AI\Gateways\OllamaGateway;
use App\Services\AI\Gateways\OpenAiGateway;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $gatewayResolver = function () {
            return match (env('AI_DRIVER', 'fake')) {
                'openai' => new OpenAiGateway(),
                'ollama' => new OllamaGateway(),
                default => new FakeAiGateway(),
            };
        };

        $this->app->bind(EmbeddingGatewayInterface::class, $gatewayResolver);
        $this->app->bind(LlmChatGatewayInterface::class, $gatewayResolver);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('login', function (Request $request) {
            $email = strtolower((string) $request->input('email', ''));
            return Limit::perMinute(10)->by($email . '|' . $request->ip());
        });

        RateLimiter::for('register', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip());
        });

        RateLimiter::for('subdomain-check', function (Request $request) {
            return Limit::perMinute(30)->by($request->ip());
        });

        RateLimiter::for('verification-resend', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip());
        });

        RateLimiter::for('bulk-upload', function (Request $request) {
            return Limit::perMinute(10)->by($request->user()?->id ?: $request->ip());
        });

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
