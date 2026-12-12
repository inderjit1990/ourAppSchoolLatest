<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SuperAdminTenantController extends Controller
{
    public function index(Request $request): View
    {
        $query = Tenant::with(['plan', 'users' => fn ($q) => $q->where('role', 'school_admin')]);

        if ($request->filled('search')) {
            $search = '%' . strtolower($request->search) . '%';
            $query->where(function ($q) use ($search) {
                $q->whereRaw('LOWER(school_name) LIKE ?', [$search])
                  ->orWhereRaw('LOWER(subdomain) LIKE ?', [$search])
                  ->orWhereRaw('LOWER(custom_domain) LIKE ?', [$search]);
            });
        }

        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        if ($request->filled('plan_id') && $request->plan_id !== 'all') {
            $query->where('plan_id', $request->plan_id);
        }

        $tenants = $query->latest()->paginate(15)->withQueryString();
        $plans = Plan::where('is_active', true)->get();

        return view('super_admin.tenants.index', compact('tenants', 'plans'));
    }

    public function show(Tenant $tenant): View
    {
        $tenant->load(['plan', 'users']);
        $plans = Plan::where('is_active', true)->get();
        $auditLogs = AuditLog::where('tenant_id', $tenant->id)->latest('created_at')->take(50)->get();

        return view('super_admin.tenants.show', compact('tenant', 'plans', 'auditLogs'));
    }

    public function suspend(Request $request, Tenant $tenant): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $oldStatus = $tenant->status;
        $tenant->update(['status' => 'suspended']);

        // Invalidate Redis/Cache
        Cache::forget("tenant:host:{$tenant->subdomain}." . config('app.central_domain'));
        if ($tenant->custom_domain) {
            Cache::forget("tenant:host:{$tenant->custom_domain}");
        }

        AuditLog::log(
            event: 'tenant.suspended',
            auditable: $tenant,
            oldValues: ['status' => $oldStatus],
            newValues: ['status' => 'suspended', 'reason' => $validated['reason']],
            tenantId: $tenant->id,
            userId: auth()->id()
        );

        return back()->with('status', 'School account has been suspended.');
    }

    public function restore(Tenant $tenant): RedirectResponse
    {
        $oldStatus = $tenant->status;
        $targetStatus = ($tenant->trial_ends_at && $tenant->trial_ends_at->isFuture()) ? 'trial' : 'active';

        $tenant->update(['status' => $targetStatus]);

        // Invalidate Redis/Cache
        Cache::forget("tenant:host:{$tenant->subdomain}." . config('app.central_domain'));
        if ($tenant->custom_domain) {
            Cache::forget("tenant:host:{$tenant->custom_domain}");
        }

        AuditLog::log(
            event: 'tenant.restored',
            auditable: $tenant,
            oldValues: ['status' => $oldStatus],
            newValues: ['status' => $targetStatus],
            tenantId: $tenant->id,
            userId: auth()->id()
        );

        return back()->with('status', 'School account access has been restored.');
    }

    public function destroy(Request $request, Tenant $tenant): RedirectResponse
    {
        $request->validate([
            'confirm_subdomain' => ['required', 'string'],
        ]);

        if (strtolower($request->confirm_subdomain) !== strtolower($tenant->subdomain)) {
            throw ValidationException::withMessages([
                'confirm_subdomain' => 'Subdomain does not match. Deletion cancelled.',
            ]);
        }

        $subdomain = $tenant->subdomain;
        $tenantId = $tenant->id;

        AuditLog::log(
            event: 'tenant.deleted',
            auditable: 'Tenant',
            oldValues: ['subdomain' => $subdomain, 'school_name' => $tenant->school_name],
            newValues: null,
            tenantId: $tenantId,
            userId: auth()->id()
        );

        Cache::forget("tenant:host:{$tenant->subdomain}." . config('app.central_domain'));
        if ($tenant->custom_domain) {
            Cache::forget("tenant:host:{$tenant->custom_domain}");
        }

        $tenant->delete();

        return redirect()->route('super-admin.tenants.index')->with('status', "School {$subdomain} was permanently deleted.");
    }

    public function updateSubscription(Request $request, Tenant $tenant): RedirectResponse
    {
        $validated = $request->validate([
            'plan_id' => ['nullable', 'exists:plans,id'],
            'extend_trial_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'subscription_ends_at' => ['nullable', 'date'],
            'custom_domain_verified' => ['nullable', 'boolean'],
        ]);

        $oldValues = [
            'plan_id' => $tenant->plan_id,
            'trial_ends_at' => $tenant->trial_ends_at?->toIso8601String(),
            'subscription_ends_at' => $tenant->subscription_ends_at?->toIso8601String(),
            'custom_domain_verified' => $tenant->custom_domain_verified,
        ];

        $updateData = [];

        if (!empty($validated['plan_id'])) {
            $updateData['plan_id'] = $validated['plan_id'];
        }

        if (!empty($validated['extend_trial_days'])) {
            $currentTrial = ($tenant->trial_ends_at && $tenant->trial_ends_at->isFuture()) ? $tenant->trial_ends_at : now();
            $updateData['trial_ends_at'] = Carbon::parse($currentTrial)->addDays((int) $validated['extend_trial_days']);
            $updateData['status'] = 'trial';
        }

        if (!empty($validated['subscription_ends_at'])) {
            $updateData['subscription_ends_at'] = Carbon::parse($validated['subscription_ends_at']);
            $updateData['status'] = 'active';
        }

        if ($request->has('custom_domain_verified')) {
            $updateData['custom_domain_verified'] = (bool) $request->custom_domain_verified;
        }

        $tenant->update($updateData);

        Cache::forget("tenant:host:{$tenant->subdomain}." . config('app.central_domain'));
        if ($tenant->custom_domain) {
            Cache::forget("tenant:host:{$tenant->custom_domain}");
        }

        AuditLog::log(
            event: 'tenant.subscription_updated',
            auditable: $tenant,
            oldValues: $oldValues,
            newValues: $updateData,
            tenantId: $tenant->id,
            userId: auth()->id()
        );

        return back()->with('status', 'School subscription and controls updated successfully.');
    }

    public function topUpSmsCredits(Request $request, Tenant $tenant): RedirectResponse
    {
        $validated = $request->validate([
            'sms_credits' => ['required', 'integer', 'min:0', 'max:1000000'],
            'whatsapp_credits' => ['required', 'integer', 'min:0', 'max:1000000'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        if ((int) $validated['sms_credits'] === 0 && (int) $validated['whatsapp_credits'] === 0) {
            return back()->withErrors(['sms_credits' => 'Please enter at least 1 SMS or WhatsApp credit to add.']);
        }

        $wallet = app(\App\Services\Sms\MessagingService::class)->topUpCredits(
            tenant: $tenant,
            smsCredits: (int) $validated['sms_credits'],
            whatsappCredits: (int) $validated['whatsapp_credits'],
            actor: auth()->user(),
            reason: $validated['reason'] ?: 'Super-Admin Credit Top-Up'
        );

        return back()->with('status', "Wallet topped up! New balances — SMS: {$wallet->sms_balance}, WhatsApp: {$wallet->whatsapp_balance}.");
    }

    public function impersonate(Tenant $tenant): RedirectResponse
    {
        $admin = User::where('tenant_id', $tenant->id)->where('role', 'school_admin')->first();

        if (!$admin) {
            return back()->with('error', 'No School Admin account found for this tenant.');
        }

        $scheme = request()->getScheme();
        $port = request()->getPort();
        $portString = ($port && !in_array($port, [80, 443])) ? ":{$port}" : '';
        $targetHost = $tenant->domain . $portString;

        URL::forceRootUrl("{$scheme}://{$targetHost}");
        $signedUrl = URL::temporarySignedRoute(
            'tenant.impersonate',
            now()->addMinutes(15),
            ['user' => $admin->id]
        );
        URL::forceRootUrl(null);

        AuditLog::log(
            event: 'super_admin.impersonated',
            auditable: $admin,
            oldValues: null,
            newValues: ['target_school' => $tenant->school_name, 'target_admin' => $admin->email],
            tenantId: $tenant->id,
            userId: auth()->id()
        );

        return redirect()->away($signedUrl);
    }
}
