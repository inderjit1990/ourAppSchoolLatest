<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Plan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SuperAdminPlanController extends Controller
{
    public function index(): View
    {
        $plans = Plan::withCount('tenants')->orderBy('price_monthly')->get();
        return view('super_admin.plans.index', compact('plans'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'price_monthly' => ['required', 'numeric', 'min:0'],
            'price_yearly' => ['required', 'numeric', 'min:0'],
            'trial_days' => ['required', 'integer', 'min:0'],
            'max_students' => ['required', 'integer', 'min:1'],
            'features' => ['nullable', 'array'],
        ]);

        $slug = Str::slug($validated['name']);

        $features = [
            'attendance' => !empty($validated['features']['attendance']),
            'fees' => !empty($validated['features']['fees']),
            'bulk_import' => !empty($validated['features']['bulk_import']),
            'notices' => !empty($validated['features']['notices']),
            'sms_alerts' => !empty($validated['features']['sms_alerts']),
            'custom_domain' => !empty($validated['features']['custom_domain']),
        ];

        $plan = Plan::create([
            'name' => $validated['name'],
            'slug' => $slug,
            'price_monthly' => (int) round($validated['price_monthly'] * 100), // convert to paise
            'price_yearly' => (int) round($validated['price_yearly'] * 100),
            'trial_days' => (int) $validated['trial_days'],
            'max_students' => (int) $validated['max_students'],
            'features' => $features,
            'is_active' => true,
        ]);

        AuditLog::log('plan.created', $plan, null, $plan->toArray());

        return back()->with('status', "Plan {$plan->name} created successfully.");
    }

    public function update(Request $request, Plan $plan): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'price_monthly' => ['required', 'numeric', 'min:0'],
            'price_yearly' => ['required', 'numeric', 'min:0'],
            'trial_days' => ['required', 'integer', 'min:0'],
            'max_students' => ['required', 'integer', 'min:1'],
            'features' => ['nullable', 'array'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $features = [
            'attendance' => !empty($validated['features']['attendance']),
            'fees' => !empty($validated['features']['fees']),
            'bulk_import' => !empty($validated['features']['bulk_import']),
            'notices' => !empty($validated['features']['notices']),
            'sms_alerts' => !empty($validated['features']['sms_alerts']),
            'custom_domain' => !empty($validated['features']['custom_domain']),
        ];

        $oldValues = $plan->toArray();

        $plan->update([
            'name' => $validated['name'],
            'price_monthly' => (int) round($validated['price_monthly'] * 100),
            'price_yearly' => (int) round($validated['price_yearly'] * 100),
            'trial_days' => (int) $validated['trial_days'],
            'max_students' => (int) $validated['max_students'],
            'features' => $features,
            'is_active' => $request->has('is_active'),
        ]);

        AuditLog::log('plan.updated', $plan, $oldValues, $plan->toArray());

        return back()->with('status', "Plan {$plan->name} updated successfully.");
    }
}
