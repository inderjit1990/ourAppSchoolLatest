<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!auth()->check()) {
            if ($request->expectsJson()) {
                abort(401, 'Unauthenticated.');
            }
            return redirect()->route('super-admin.login');
        }

        if (!auth()->user()->isSuperAdmin()) {
            if ($request->expectsJson()) {
                abort(403, 'Unauthorized.');
            }

            auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('super-admin.login')->withErrors([
                'email' => 'Only platform Super-Admins can access this console.',
            ]);
        }

        return $next($request);
    }
}
