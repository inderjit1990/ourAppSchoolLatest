<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCentralDomain
{
    public function handle(Request $request, Closure $next): Response
    {
        $host = $request->getHost();
        $central = config('app.central_domain', 'schoolsaas.test');

        if ($host !== $central && $host !== 'localhost' && $host !== '127.0.0.1') {
            abort(404);
        }

        return $next($request);
    }
}
