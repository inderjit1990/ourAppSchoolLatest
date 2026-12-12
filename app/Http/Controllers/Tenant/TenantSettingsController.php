<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\CountryHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TenantSettingsController extends Controller
{
    public function edit(): View
    {
        if (!auth()->user()?->hasPermission('settings.manage')) {
            abort(403, 'Missing permission: settings.manage');
        }

        $tenant = app('currentTenant');
        $countries = CountryHelper::all();
        $currencies = CountryHelper::currencies();
        $timezones = [
            'UTC' => 'UTC (Coordinated Universal Time)',
            'America/New_York' => 'America/New_York (US Eastern)',
            'America/Chicago' => 'America/Chicago (US Central)',
            'America/Denver' => 'America/Denver (US Mountain)',
            'America/Los_Angeles' => 'America/Los_Angeles (US Pacific)',
            'America/Toronto' => 'America/Toronto (Canada Eastern)',
            'Europe/London' => 'Europe/London (GMT/BST)',
            'Europe/Paris' => 'Europe/Paris (CET)',
            'Europe/Berlin' => 'Europe/Berlin (CET)',
            'Europe/Dublin' => 'Europe/Dublin (IST)',
            'Asia/Dubai' => 'Asia/Dubai (Gulf Standard Time, UAE)',
            'Asia/Riyadh' => 'Asia/Riyadh (Arabia Standard Time, Saudi)',
            'Asia/Kolkata' => 'Asia/Kolkata (India Standard Time)',
            'Asia/Singapore' => 'Asia/Singapore (SGT)',
            'Asia/Kuala_Lumpur' => 'Asia/Kuala_Lumpur (MYT)',
            'Asia/Qatar' => 'Asia/Qatar (AST)',
            'Asia/Kuwait' => 'Asia/Kuwait (AST)',
            'Asia/Muscat' => 'Asia/Muscat (GST)',
            'Asia/Bahrain' => 'Asia/Bahrain (AST)',
            'Africa/Johannesburg' => 'Africa/Johannesburg (SAST)',
            'Africa/Lagos' => 'Africa/Lagos (WAT)',
            'Africa/Nairobi' => 'Africa/Nairobi (EAT)',
            'Australia/Sydney' => 'Australia/Sydney (AEST)',
            'Australia/Melbourne' => 'Australia/Melbourne (AEST)',
            'Australia/Perth' => 'Australia/Perth (AWST)',
            'Pacific/Auckland' => 'Pacific/Auckland (NZST)',
            'Asia/Manila' => 'Asia/Manila (PHT)',
            'Asia/Karachi' => 'Asia/Karachi (PKT)',
            'Asia/Dhaka' => 'Asia/Dhaka (BST)',
        ];

        return view('tenant.settings', compact('tenant', 'countries', 'currencies', 'timezones'));
    }

    public function update(Request $request): RedirectResponse
    {
        if (!auth()->user()?->hasPermission('settings.manage')) {
            abort(403, 'Missing permission: settings.manage');
        }

        $tenant = app('currentTenant');

        $validated = $request->validate([
            'school_name' => ['required', 'string', 'max:255'],
            'primary_color' => ['required', 'string', 'regex:/^#[a-fA-F0-9]{6}$/'],
            'receipt_prefix' => ['required', 'string', 'max:20'],
            'country_code' => ['nullable', 'string', 'max:5'],
            'currency' => ['nullable', 'string', 'max:10'],
            'timezone' => ['nullable', 'string', 'max:100'],
            'date_format' => ['nullable', 'string', 'in:Y-m-d,d/m/Y,m/d/Y,d-m-Y'],
            'custom_domain' => [
                'nullable',
                'string',
                'max:255',
                'regex:/^([a-z0-9]+(-[a-z0-9]+)*\.)+[a-z]{2,}$/i',
                Rule::unique('tenants', 'custom_domain')->ignore($tenant->id),
            ],
            'logo' => ['nullable', 'image', 'max:2048'],
        ]);

        $oldValues = $tenant->only(['school_name', 'primary_color', 'settings', 'custom_domain']);

        $settings = $tenant->settings ?? [];
        $settings['receipt_prefix'] = $validated['receipt_prefix'];

        if (!empty($validated['country_code'])) {
            $countryData = CountryHelper::find($validated['country_code']);
            $settings['country_code'] = strtoupper($validated['country_code']);
            $settings['country'] = $countryData['name'] ?? $validated['country_code'];
        }

        if (!empty($validated['currency'])) {
            $currency = strtoupper($validated['currency']);
            $currencies = CountryHelper::currencies();
            $settings['currency'] = $currency;
            $settings['currency_symbol'] = $currencies[$currency]['symbol'] ?? $currency;
        }

        if (!empty($validated['timezone'])) {
            $settings['timezone'] = $validated['timezone'];
        }

        if (!empty($validated['date_format'])) {
            $settings['date_format'] = $validated['date_format'];
        }

        $updateData = [
            'school_name' => $validated['school_name'],
            'primary_color' => $validated['primary_color'],
            'settings' => $settings,
        ];

        if ($request->hasFile('logo')) {
            $path = $request->file('logo')->store('logos', 'public');
            $updateData['logo_path'] = '/storage/' . $path;
        }

        if (!empty($validated['custom_domain'])) {
            $newDomain = strtolower($validated['custom_domain']);
            if ($newDomain !== $tenant->custom_domain) {
                $updateData['custom_domain'] = $newDomain;
                $updateData['custom_domain_verified'] = false; // requires DNS verification
            }
        } else {
            $updateData['custom_domain'] = null;
            $updateData['custom_domain_verified'] = false;
        }

        $tenant->update($updateData);

        // Invalidate cache
        Cache::forget("tenant:host:{$tenant->subdomain}." . config('app.central_domain'));
        if ($tenant->custom_domain) {
            Cache::forget("tenant:host:{$tenant->custom_domain}");
        }

        AuditLog::log(
            event: 'tenant.settings_updated',
            auditable: $tenant,
            oldValues: $oldValues,
            newValues: $updateData,
            tenantId: $tenant->id,
            userId: auth()->id()
        );

        return back()->with('status', 'School profile settings updated successfully.');
    }
}
