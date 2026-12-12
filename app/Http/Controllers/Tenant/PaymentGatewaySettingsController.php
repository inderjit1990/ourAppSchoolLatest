<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\TenantPaymentGateway;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PaymentGatewaySettingsController extends Controller
{
    public function index(): View
    {
        abort_unless(auth()->user()->hasPermission('settings.manage'), 403);
        $tenant = app('currentTenant');

        $gateways = TenantPaymentGateway::where('tenant_id', $tenant->id)
            ->get()
            ->keyBy('provider');

        return view('tenant.finance.gateways', [
            'tenant' => $tenant,
            'gateways' => $gateways,
            'providers' => ['razorpay', 'stripe', 'mock'],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()->hasPermission('settings.manage'), 403);
        $tenant = app('currentTenant');

        $validated = $request->validate([
            'provider' => ['required', Rule::in(['razorpay', 'stripe', 'mock'])],
            'is_active' => ['nullable', 'boolean'],
            'is_test_mode' => ['nullable', 'boolean'],
            'public_key' => ['nullable', 'string', 'max:255'],
            'secret_key' => ['nullable', 'string', 'max:500'],
            'webhook_secret' => ['nullable', 'string', 'max:500'],
            'convenience_fee_bps' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ]);

        $existing = TenantPaymentGateway::where('tenant_id', $tenant->id)
            ->where('provider', $validated['provider'])
            ->first();

        TenantPaymentGateway::updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'provider' => $validated['provider'],
            ],
            [
                'is_active' => $request->boolean('is_active'),
                'is_test_mode' => $request->boolean('is_test_mode', true),
                'public_key' => $validated['public_key'] ?? $existing?->public_key,
                'secret_key' => ! empty($validated['secret_key']) ? $validated['secret_key'] : $existing?->secret_key,
                'webhook_secret' => ! empty($validated['webhook_secret']) ? $validated['webhook_secret'] : $existing?->webhook_secret,
                'convenience_fee_bps' => (int) ($validated['convenience_fee_bps'] ?? 0),
            ]
        );

        return back()->with('success', ucfirst($validated['provider']) . ' gateway settings saved.');
    }
}
