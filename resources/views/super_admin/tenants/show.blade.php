@extends('layouts.super_admin')

@section('title', 'Manage ' . $tenant->school_name . ' — Super-Admin Console')

@section('content')
<div class="space-y-8" x-data="{ showSuspendModal: false, showDeleteModal: false, showSubscriptionModal: false }">
    <!-- Breadcrumb & Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <a href="{{ route('super-admin.tenants.index') }}" class="text-xs font-semibold text-blue-600 hover:underline mb-1 inline-block">&larr; Back to Directory</a>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">{{ $tenant->school_name }}</h1>
            <p class="text-xs font-mono text-gray-500 mt-0.5">UUID: {{ $tenant->id }}</p>
        </div>

        <!-- Quick Top Actions -->
        <div class="flex items-center gap-3">
            <!-- Impersonation Button -->
            <form action="{{ route('super-admin.tenants.impersonate', $tenant) }}" method="POST" target="_blank">
                @csrf
                <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 rounded-xl shadow-sm transition">
                    👤 Login as School Admin
                </button>
            </form>

            @if($tenant->isSuspended())
                <form action="{{ route('super-admin.tenants.restore', $tenant) }}" method="POST">
                    @csrf
                    <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-green-600 hover:bg-green-700 rounded-xl shadow-sm transition">
                        ✓ Restore Access
                    </button>
                </form>
            @else
                <button type="button" @click="showSuspendModal = true" class="px-4 py-2 text-xs font-bold text-white bg-red-600 hover:bg-red-700 rounded-xl shadow-sm transition">
                    🚫 Suspend School
                </button>
            @endif
        </div>
    </div>

    <!-- School Overview Cards -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
        <!-- Card 1: School Identity -->
        <div class="bg-white p-6 rounded-2xl border border-gray-200 shadow-sm space-y-3">
            <h2 class="text-xs font-bold uppercase tracking-wider text-gray-400">School Identity & Branding</h2>
            <div class="flex items-center gap-3">
                @if($tenant->logo_path)
                    <img src="{{ $tenant->logo_path }}" class="w-12 h-12 object-contain rounded-xl border border-gray-200 p-1">
                @else
                    <div class="w-12 h-12 rounded-xl bg-blue-600 text-white flex items-center justify-center font-bold text-xl">
                        {{ substr($tenant->school_name, 0, 1) }}
                    </div>
                @endif
                <div>
                    <p class="font-bold text-gray-900 text-sm">{{ $tenant->school_name }}</p>
                    <p class="text-xs font-mono text-blue-600">{{ $tenant->subdomain }}.{{ config('app.central_domain') }}</p>
                </div>
            </div>
            <div class="text-xs text-gray-600 pt-2 border-t border-gray-100 space-y-1">
                <div>Primary Color: <span class="font-mono font-bold" style="color: {{ $tenant->primary_color }}">{{ $tenant->primary_color }}</span></div>
                <div>Receipt Prefix: <span class="font-mono font-bold">{{ $tenant->settings['receipt_prefix'] ?? 'REC-' }}</span></div>
                <div>Custom Domain: <span class="font-mono font-semibold">{{ $tenant->custom_domain ?? 'None' }}</span> ({{ $tenant->custom_domain_verified ? 'Verified' : 'Unverified' }})</div>
            </div>
        </div>

        <!-- Card 2: Subscription & Status -->
        <div class="bg-white p-6 rounded-2xl border border-gray-200 shadow-sm space-y-3">
            <div class="flex items-center justify-between">
                <h2 class="text-xs font-bold uppercase tracking-wider text-gray-400">Subscription & Plan</h2>
                <button type="button" @click="showSubscriptionModal = true" class="text-xs font-bold text-blue-600 hover:underline">
                    Edit &rarr;
                </button>
            </div>
            <div>
                <p class="text-lg font-bold text-gray-900">{{ $tenant->plan?->name }}</p>
                <p class="text-xs text-gray-500">Capacity: Max {{ $tenant->plan?->max_students }} students</p>
            </div>
            <div class="text-xs text-gray-600 pt-2 border-t border-gray-100 space-y-1">
                <div>Status: <strong class="capitalize">{{ $tenant->status }}</strong></div>
                @if($tenant->isTrial())
                    <div>Trial Ends: <strong class="text-amber-700">{{ $tenant->trial_ends_at?->format('M d, Y') }}</strong> ({{ $tenant->daysRemaining() }} days)</div>
                @endif
                @if($tenant->isActive())
                    <div>Subscription Ends: <strong class="text-green-700">{{ $tenant->subscription_ends_at?->format('M d, Y') ?? 'Ongoing' }}</strong></div>
                @endif
            </div>
        </div>

        <!-- Card 3: School Admin Contact -->
        <div class="bg-white p-6 rounded-2xl border border-gray-200 shadow-sm space-y-3">
            <h2 class="text-xs font-bold uppercase tracking-wider text-gray-400">Administrator Contact</h2>
            @php $admin = $tenant->users->first(); @endphp
            <div>
                <p class="font-bold text-gray-900 text-sm">{{ $admin?->name ?? 'No admin linked' }}</p>
                <p class="text-xs text-gray-500">{{ $admin?->email }}</p>
                <p class="text-xs text-gray-500">{{ $admin?->phone ?? 'No phone' }}</p>
            </div>
            <div class="text-xs text-gray-600 pt-2 border-t border-gray-100 space-y-1">
                <div>Email Verified: <strong class="{{ $admin?->email_verified_at ? 'text-green-600' : 'text-amber-600' }}">{{ $admin?->email_verified_at ? 'Yes' : 'Pending' }}</strong></div>
                <div>Last Login: {{ $admin?->last_login_at?->diffForHumans() ?? 'Never' }}</div>
            </div>
        </div>
    </div>

    <!-- Audit Logs Table for Tenant -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="p-6 border-b border-gray-100">
            <h2 class="text-base font-bold text-gray-900">Tenant Audit Trail & Security Log</h2>
            <p class="text-xs text-gray-500 mt-0.5">Immutable record of tenant events, domain changes, and plan upgrades.</p>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm text-gray-600">
                <thead class="bg-gray-50 text-xs font-semibold uppercase text-gray-500 border-b border-gray-200">
                    <tr>
                        <th class="px-6 py-3.5">Event</th>
                        <th class="px-6 py-3.5">Auditable</th>
                        <th class="px-6 py-3.5">Changes (Old &rarr; New)</th>
                        <th class="px-6 py-3.5">IP Address</th>
                        <th class="px-6 py-3.5 text-right">Timestamp</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($auditLogs as $log)
                    <tr class="hover:bg-gray-50 transition text-xs">
                        <td class="px-6 py-3.5 font-bold text-gray-900">{{ $log->event }}</td>
                        <td class="px-6 py-3.5 font-mono text-gray-500">{{ class_basename($log->auditable_type) }}</td>
                        <td class="px-6 py-3.5 font-mono text-[11px]">
                            @if($log->new_values)
                                <span class="text-gray-700">{{ json_encode($log->new_values) }}</span>
                            @else
                                <span class="text-gray-400">—</span>
                            @endif
                        </td>
                        <td class="px-6 py-3.5 text-gray-500">{{ $log->ip_address ?? '—' }}</td>
                        <td class="px-6 py-3.5 text-right text-gray-400">{{ $log->created_at->format('M d, Y H:i:s') }}</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="px-6 py-6 text-center text-xs text-gray-400">No audit log records for this tenant.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Danger Zone -->
    <div class="bg-red-50 border border-red-200 rounded-2xl p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h3 class="text-sm font-bold text-red-900">Danger Zone: Permanent Tenant Deletion</h3>
            <p class="text-xs text-red-700 mt-1">Permanently remove this school tenant and purge all associated records.</p>
        </div>
        <button type="button" @click="showDeleteModal = true" class="px-4 py-2 text-xs font-bold text-white bg-red-600 hover:bg-red-700 rounded-xl transition">
            Purge Tenant
        </button>
    </div>

    <!-- Top Up SMS / WhatsApp Credits -->
    @php $smsWallet = \App\Models\TenantSmsWallet::withoutGlobalScopes()->where('tenant_id', $tenant->id)->first(); @endphp
    <div class="bg-white rounded-2xl border border-gray-200 p-6 shadow-sm space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h3 class="text-base font-bold text-gray-900">💬 Top Up SMS / WhatsApp Credits</h3>
                <p class="text-xs text-gray-500">Current Balance — SMS: <strong class="font-mono text-gray-900">{{ $smsWallet?->sms_balance ?? 0 }}</strong> | WhatsApp: <strong class="font-mono text-gray-900">{{ $smsWallet?->whatsapp_balance ?? 0 }}</strong></p>
            </div>
        </div>
        <form action="{{ route('super-admin.tenants.sms-topup', $tenant) }}" method="POST" class="grid grid-cols-1 sm:grid-cols-4 gap-3 items-end">
            @csrf
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Add SMS Credits</label>
                <input type="number" name="sms_credits" value="1000" min="0" required class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs font-mono">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Add WhatsApp Credits</label>
                <input type="number" name="whatsapp_credits" value="0" min="0" required class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs font-mono">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Reason / Invoice Ref</label>
                <input type="text" name="reason" placeholder="Top-up pack" class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs">
            </div>
            <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 rounded-xl shadow">
                + Top Up Credits
            </button>
        </form>
    </div>

    <!-- Suspend Modal -->
    <div x-show="showSuspendModal" x-cloak class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl" @click.away="showSuspendModal = false">
            <h3 class="text-lg font-bold text-gray-900 mb-2">Suspend School Account</h3>
            <p class="text-xs text-gray-500 mb-4">Immediate suspension will block school portal access, clear cache, and display a suspension notice to staff.</p>

            <form action="{{ route('super-admin.tenants.suspend', $tenant) }}" method="POST">
                @csrf
                <div class="mb-4">
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Reason for Suspension</label>
                    <textarea name="reason" rows="3" required placeholder="e.g. Non-payment, violation of terms..."
                              class="w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none focus:border-red-600 focus:ring-1 focus:ring-red-600"></textarea>
                </div>
                <div class="flex items-center justify-end gap-2">
                    <button type="button" @click="showSuspendModal = false" class="px-4 py-2 text-xs font-semibold text-gray-600 bg-gray-100 rounded-lg">Cancel</button>
                    <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-red-600 hover:bg-red-700 rounded-lg">Confirm Suspension</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Subscription & Controls Modal -->
    <div x-show="showSubscriptionModal" x-cloak class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-xl" @click.away="showSubscriptionModal = false">
            <h3 class="text-lg font-bold text-gray-900 mb-2">Subscription, Plan & Domain Controls</h3>

            <form action="{{ route('super-admin.tenants.update-subscription', $tenant) }}" method="POST" class="space-y-4">
                @csrf

                <div>
                    <label class="block text-xs font-semibold text-gray-700">Assign Subscription Plan</label>
                    <select name="plan_id" class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                        @foreach($plans as $p)
                            <option value="{{ $p->id }}" {{ $tenant->plan_id === $p->id ? 'selected' : '' }}>
                                {{ $p->name }} (Max {{ $p->max_students }} students)
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Extend Trial (Days)</label>
                        <input type="number" name="extend_trial_days" min="1" max="365" placeholder="e.g. 15"
                               class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Set Paid Expiry Date</label>
                        <input type="date" name="subscription_ends_at"
                               value="{{ $tenant->subscription_ends_at?->format('Y-m-d') }}"
                               class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none">
                    </div>
                </div>

                <div class="p-3 bg-gray-50 rounded-xl border border-gray-200">
                    <label class="flex items-center gap-2 cursor-pointer text-xs font-semibold text-gray-800">
                        <input type="checkbox" name="custom_domain_verified" value="1" {{ $tenant->custom_domain_verified ? 'checked' : '' }}
                               class="rounded border-gray-300 text-blue-600">
                        <span>Mark Custom Domain as Verified ({{ $tenant->custom_domain ?? 'No custom domain set' }})</span>
                    </label>
                </div>

                <div class="flex items-center justify-end gap-2 pt-2">
                    <button type="button" @click="showSubscriptionModal = false" class="px-4 py-2 text-xs font-semibold text-gray-600 bg-gray-100 rounded-lg">Cancel</button>
                    <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-lg">Save Controls</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div x-show="showDeleteModal" x-cloak class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl" @click.away="showDeleteModal = false">
            <h3 class="text-lg font-bold text-red-600 mb-2">Delete Tenant Permanently</h3>
            <p class="text-xs text-gray-600 mb-4">
                To confirm permanent deletion, type this tenant's subdomain:
                <strong class="font-mono text-gray-900 block mt-1">{{ $tenant->subdomain }}</strong>
            </p>

            <form action="{{ route('super-admin.tenants.destroy', $tenant) }}" method="POST">
                @csrf
                @method('DELETE')
                <div class="mb-4">
                    <input type="text" name="confirm_subdomain" required placeholder="Type subdomain here..."
                           class="w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none focus:border-red-600 focus:ring-1 focus:ring-red-600">
                </div>
                <div class="flex items-center justify-end gap-2">
                    <button type="button" @click="showDeleteModal = false" class="px-4 py-2 text-xs font-semibold text-gray-600 bg-gray-100 rounded-lg">Cancel</button>
                    <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-red-600 hover:bg-red-700 rounded-lg">Delete Permanently</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
