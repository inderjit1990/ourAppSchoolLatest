<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class TenantAuthController extends Controller
{
    public function showLoginForm(): View|RedirectResponse
    {
        $tenant = app('currentTenant');

        if (Auth::check() && Auth::user()->tenant_id === $tenant->id) {
            return redirect()->route('tenant.dashboard');
        }

        return view('tenant.auth.login', compact('tenant'));
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $tenant = app('currentTenant');

        $user = User::where('email', strtolower(trim($credentials['email'])))
            ->where('tenant_id', $tenant->id)
            ->first();

        if (!$user || !Hash::check($credentials['password'], $user->password) || !$user->is_active) {
            return back()->withInput($request->only('email', 'remember'))
                ->withErrors(['email' => 'Invalid email or password for this school portal.']);
        }

        Auth::login($user, $request->boolean('remember'));
        $user->update(['last_login_at' => now()]);
        $request->session()->regenerate();

        return redirect()->intended(route('tenant.dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('tenant.login');
    }

    public function impersonate(Request $request, User $user): RedirectResponse
    {
        if (!$request->hasValidSignature()) {
            abort(403, 'Invalid or expired impersonation token.');
        }

        $tenant = app('currentTenant');

        if ($user->tenant_id !== $tenant->id) {
            abort(403, 'User does not belong to this school.');
        }

        Auth::login($user);
        $request->session()->regenerate();

        AuditLog::log(
            event: 'tenant.impersonation_logged_in',
            auditable: $user,
            oldValues: null,
            newValues: ['user' => $user->email],
            tenantId: $tenant->id,
            userId: $user->id
        );

        return redirect()->route('tenant.dashboard')->with('status', 'Logged in via Super-Admin impersonation.');
    }
}
