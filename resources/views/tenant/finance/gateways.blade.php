@extends('layouts.tenant')

@section('title', 'Online Payment Gateways')

@section('content')
<div class="max-w-5xl mx-auto space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-gray-900">Online Payment Gateway Settings</h1>
        <p class="text-sm text-gray-500">Configure Razorpay, Stripe, or Mock Test Gateway credentials so parent fee payments settle directly to your school.</p>
    </div>

    @if(session('success'))
        <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-medium">{{ session('success') }}</div>
    @endif

    @foreach($providers as $provider)
        @php
            $gw = $gateways->get($provider);
            $webhookUrl = route('webhooks.payments.handle', ['provider' => $provider, 'tenant' => $tenant->id]);
        @endphp
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-4">
            <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                <div>
                    <h2 class="text-lg font-bold text-gray-900 uppercase">{{ $provider }}</h2>
                    <p class="text-xs text-gray-500">Webhook URL: <code class="bg-gray-100 px-2 py-0.5 rounded select-all">{{ $webhookUrl }}</code></p>
                </div>
                <span class="px-3 py-1 rounded-full text-xs font-semibold {{ $gw?->is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-100 text-gray-600' }}">
                    {{ $gw?->is_active ? 'Active' : 'Inactive' }}
                </span>
            </div>

            <form method="POST" action="{{ route('tenant.finance.settings.gateways.update') }}" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                @csrf
                <input type="hidden" name="provider" value="{{ $provider }}">
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Public Key / Publishable Key</label>
                    <input type="text" name="public_key" value="{{ $gw?->public_key }}" class="w-full rounded-xl border-gray-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Secret Key {{ $gw?->secret_key ? '(Saved — leave blank to keep)' : '' }}</label>
                    <input type="password" name="secret_key" class="w-full rounded-xl border-gray-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Webhook Signing Secret {{ $gw?->webhook_secret ? '(Saved — leave blank to keep)' : '' }}</label>
                    <input type="password" name="webhook_secret" class="w-full rounded-xl border-gray-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Convenience Fee (bps)</label>
                    <input type="number" name="convenience_fee_bps" value="{{ $gw?->convenience_fee_bps ?? 0 }}" min="0" class="w-full rounded-xl border-gray-300 text-sm">
                </div>
                <div class="md:col-span-2 flex flex-wrap items-center justify-between gap-4 pt-2">
                    <div class="flex gap-6 text-sm text-gray-700">
                        <label class="inline-flex items-center gap-2"><input type="checkbox" name="is_active" value="1" @checked($gw?->is_active) class="rounded"> Enable Gateway</label>
                        <label class="inline-flex items-center gap-2"><input type="checkbox" name="is_test_mode" value="1" @checked($gw?->is_test_mode ?? true) class="rounded"> Test Mode</label>
                    </div>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700">Save {{ ucfirst($provider) }}</button>
                </div>
            </form>
        </div>
    @endforeach
</div>
@endsection
