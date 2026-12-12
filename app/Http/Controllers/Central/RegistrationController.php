<?php

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Support\CountryHelper;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RegistrationController extends Controller
{
    protected array $reservedSubdomains = [
        'www', 'admin', 'super-admin', 'api', 'mail', 'app', 'staging', 'demo',
        'portal', 'billing', 'root', 'support', 'test', 'central', 'dashboard'
    ];

    public function checkSubdomain(Request $request): JsonResponse
    {
        $subdomain = strtolower(trim((string) $request->query('subdomain')));

        if (empty($subdomain)) {
            return response()->json(['available' => false, 'message' => 'Subdomain is required.'], 422);
        }

        if (strlen($subdomain) < 3 || strlen($subdomain) > 30) {
            return response()->json(['available' => false, 'message' => 'Subdomain must be between 3 and 30 characters.'], 422);
        }

        if (!preg_match('/^[a-z0-9][a-z0-9\-]*[a-z0-9]$/', $subdomain)) {
            return response()->json(['available' => false, 'message' => 'Only lowercase letters, numbers, and hyphens are allowed.'], 422);
        }

        if (in_array($subdomain, $this->reservedSubdomains, true)) {
            return response()->json(['available' => false, 'message' => 'This subdomain is reserved.'], 422);
        }

        $subdomain = strtolower(trim((string) $subdomain));
        $exists = Tenant::where('subdomain', $subdomain)->exists();

        if ($exists) {
            return response()->json(['available' => false, 'message' => 'This subdomain is already taken.'], 409);
        }

        return response()->json(['available' => true, 'message' => 'Subdomain is available!']);
    }

    public function create(): View
    {
        $defaultPlan = Plan::where('slug', 'starter-trial')->first() ?? Plan::first();
        $countries = CountryHelper::all();
        $dialCodes = CountryHelper::dialCodes();

        return view('central.register', compact('defaultPlan', 'countries', 'dialCodes'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'school_name' => ['required', 'string', 'max:255'],
            'country_code' => ['nullable', 'string', 'max:5'],
            'admin_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->whereNull('tenant_id')],
            'phone_dial_code' => ['nullable', 'string', 'max:10'],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'domain_type' => ['required', 'in:subdomain,custom'],
            'subdomain' => [
                'required',
                'string',
                'min:3',
                'max:30',
                'regex:/^[a-z0-9][a-z0-9\-]*[a-z0-9]$/',
                Rule::notIn($this->reservedSubdomains),
                'unique:tenants,subdomain',
            ],
            'custom_domain' => [
                'nullable',
                Rule::requiredIf($request->input('domain_type') === 'custom'),
                'string',
                'max:255',
                'regex:/^([a-z0-9]+(-[a-z0-9]+)*\.)+[a-z]{2,}$/i',
                'unique:tenants,custom_domain',
            ],
        ]);

        $subdomain = strtolower($validated['subdomain']);
        $customDomain = !empty($validated['custom_domain']) ? strtolower($validated['custom_domain']) : null;

        $plan = Plan::where('slug', 'starter-trial')->first() ?? Plan::where('trial_days', '>', 0)->first() ?? Plan::first();

        if (!$plan) {
            throw ValidationException::withMessages(['plan' => 'No active subscription plan found.']);
        }

        // Resolve country & international defaults
        $countryCode = strtoupper($validated['country_code'] ?? 'US');
        $countryData = CountryHelper::find($countryCode) ?? CountryHelper::find('US');
        $normalizedPhone = CountryHelper::normalizePhone(
            $validated['phone_dial_code'] ?? null,
            $validated['phone'] ?? null
        );

        $tenant = null;
        $user = null;

        DB::transaction(function () use ($validated, $subdomain, $customDomain, $plan, $countryData, $countryCode, $normalizedPhone, &$tenant, &$user) {
            $tenant = Tenant::create([
                'plan_id' => $plan->id,
                'school_name' => $validated['school_name'],
                'subdomain' => $subdomain,
                'custom_domain' => $customDomain,
                'custom_domain_verified' => false,
                'status' => 'pending_verification',
                'primary_color' => '#1E40AF',
                'settings' => [
                    'country' => $countryData['name'] ?? 'United States',
                    'country_code' => $countryCode,
                    'currency' => $countryData['currency'] ?? 'USD',
                    'currency_symbol' => $countryData['currency_symbol'] ?? '$',
                    'timezone' => $countryData['timezone'] ?? 'America/New_York',
                    'date_format' => 'Y-m-d',
                    'receipt_prefix' => 'REC-',
                ],
            ]);

            $user = User::create([
                'tenant_id' => $tenant->id,
                'name' => $validated['admin_name'],
                'email' => strtolower($validated['email']),
                'phone' => $normalizedPhone,
                'password' => Hash::make($validated['password']),
                'role' => 'school_admin',
                'is_active' => true,
            ]);

            $roles = app(\App\Services\Rbac\TenantRoleProvisioner::class)->provisionDefaultRoles($tenant);
            if (isset($roles['school_admin'])) {
                $user->roles()->attach($roles['school_admin']->id);
            }

            AuditLog::log(
                event: 'tenant.registered',
                auditable: $tenant,
                oldValues: null,
                newValues: [
                    'school_name' => $tenant->school_name,
                    'subdomain' => $tenant->subdomain,
                    'custom_domain' => $tenant->custom_domain,
                    'admin_email' => $user->email,
                ],
                tenantId: $tenant->id,
                userId: $user->id
            );

            event(new Registered($user));
        });

        return redirect()->route('register.success')->with([
            'email' => $validated['email'],
            'school_name' => $validated['school_name'],
            'subdomain' => $subdomain,
        ]);
    }

    public function success(): View
    {
        return view('central.register_success');
    }

    public function verifyEmail(Request $request, string $id, string $hash)
    {
        if (!$request->hasValidSignature()) {
            abort(403, 'Invalid or expired verification link.');
        }

        $user = User::findOrFail($id);

        if (!hash_equals((string) $hash, sha1($user->getEmailForVerification()))) {
            abort(403, 'Invalid verification link hash.');
        }

        $tenant = $user->tenant;

        if (!$user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();

            if ($tenant) {
                $trialDays = $tenant->plan?->trial_days ?? 30;
                $tenant->update([
                    'status' => 'trial',
                    'trial_ends_at' => now()->addDays($trialDays),
                ]);

                // Invalidate host cache
                Cache::forget("tenant:host:{$tenant->subdomain}." . config('app.central_domain'));
                if ($tenant->custom_domain) {
                    Cache::forget("tenant:host:{$tenant->custom_domain}");
                }

                $roles = app(\App\Services\Rbac\TenantRoleProvisioner::class)->provisionDefaultRoles($tenant);
                if (isset($roles['school_admin'])) {
                    $user->roles()->syncWithoutDetaching([$roles['school_admin']->id]);
                }

            AuditLog::log(
                    event: 'tenant.trial_activated',
                    auditable: $tenant,
                    oldValues: ['status' => 'pending_verification'],
                    newValues: [
                        'status' => 'trial',
                        'trial_ends_at' => $tenant->trial_ends_at?->toIso8601String(),
                    ],
                    tenantId: $tenant->id,
                    userId: $user->id
                );
            }
        }

        $targetDomain = $tenant ? $tenant->domain : config('app.central_domain');
        $scheme = $request->getScheme();
        $port = $request->getPort();
        $portString = ($port && !in_array($port, [80, 443])) ? ":{$port}" : '';

        return redirect("{$scheme}://{$targetDomain}{$portString}/login?verified=1");
    }

    public function resendVerification(Request $request): RedirectResponse
    {
        $email = strtolower(trim((string) $request->input('email')));
        $user = User::where('email', $email)->first();

        if ($user && !$user->hasVerifiedEmail()) {
            $user->sendEmailVerificationNotification();
            return back()->with('status', 'Verification email sent successfully.');
        }

        return back()->with('error', 'Unable to send verification email.');
    }
}
