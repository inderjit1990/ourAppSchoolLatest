<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\TenantNotificationSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationSettingsController extends Controller
{
    public function edit(): View
    {
        if (!auth()->user()->hasPermission('settings.manage')) {
            abort(403, 'Missing permission: settings.manage');
        }

        $tenant = app('currentTenant');
        $settings = TenantNotificationSetting::forTenant($tenant);

        return view('tenant.settings.notifications', compact('tenant', 'settings'));
    }

    public function update(Request $request): RedirectResponse
    {
        if (!auth()->user()->hasPermission('settings.manage')) {
            abort(403, 'Missing permission: settings.manage');
        }

        $tenant = app('currentTenant');
        $settings = TenantNotificationSetting::forTenant($tenant);

        $validated = $request->validate([
            'enable_absence_email' => ['nullable', 'boolean'],
            'enable_absence_sms_webhook' => ['nullable', 'boolean'],
            'sms_webhook_url' => ['nullable', 'url', 'max:500'],
            'sms_webhook_secret' => ['nullable', 'string', 'max:255'],
            'absence_template' => ['required', 'string', 'max:1000'],
        ]);

        $oldValues = $settings->only([
            'enable_absence_email',
            'enable_absence_sms_webhook',
            'sms_webhook_url',
            'absence_template',
        ]);

        $settings->update([
            'enable_absence_email' => $request->boolean('enable_absence_email'),
            'enable_absence_sms_webhook' => $request->boolean('enable_absence_sms_webhook'),
            'sms_webhook_url' => $validated['sms_webhook_url'] ?? null,
            'sms_webhook_secret' => $validated['sms_webhook_secret'] ?? $settings->sms_webhook_secret,
            'absence_template' => $validated['absence_template'],
        ]);

        AuditLog::log(
            event: 'settings.notifications_updated',
            auditable: $settings,
            oldValues: $oldValues,
            newValues: $settings->only(['enable_absence_email', 'enable_absence_sms_webhook', 'sms_webhook_url', 'absence_template']),
            tenantId: $tenant->id,
            userId: auth()->id()
        );

        return back()->with('status', 'Attendance notification settings updated successfully.');
    }
}
