@extends('layouts.super_admin')

@section('title', 'School Directory — Super-Admin Console')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">School Directory</h1>
            <p class="text-sm text-gray-500 mt-1">Manage all provisioned tenant portals, domains, and subscriptions.</p>
        </div>
    </div>

    <!-- Search & Filter Bar -->
    <div class="bg-white p-4 sm:p-6 rounded-2xl border border-gray-200 shadow-sm">
        <form action="{{ route('super-admin.tenants.index') }}" method="GET" class="grid grid-cols-1 sm:grid-cols-4 gap-4">
            <div class="sm:col-span-2">
                <label for="search" class="block text-xs font-semibold text-gray-700">Search Schools</label>
                <input type="text" name="search" id="search" value="{{ request('search') }}"
                       placeholder="School Name, Subdomain or Custom Domain..."
                       class="mt-1 block w-full rounded-xl border border-gray-300 px-3.5 py-2 text-sm focus:border-blue-600 focus:ring-1 focus:ring-blue-600 outline-none">
            </div>

            <div>
                <label for="status" class="block text-xs font-semibold text-gray-700">Status Filter</label>
                <select name="status" id="status" class="mt-1 block w-full rounded-xl border border-gray-300 px-3.5 py-2 text-sm focus:border-blue-600 focus:ring-1 focus:ring-blue-600 outline-none">
                    <option value="all">All Statuses</option>
                    <option value="trial" {{ request('status') === 'trial' ? 'selected' : '' }}>Trial</option>
                    <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>Active</option>
                    <option value="suspended" {{ request('status') === 'suspended' ? 'selected' : '' }}>Suspended</option>
                    <option value="pending_verification" {{ request('status') === 'pending_verification' ? 'selected' : '' }}>Pending Verification</option>
                </select>
            </div>

            <div class="flex items-end gap-2">
                <button type="submit" class="w-full py-2 px-4 text-sm font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-xl transition">
                    Filter
                </button>
                <a href="{{ route('super-admin.tenants.index') }}" class="py-2 px-3 text-sm font-semibold text-gray-600 bg-gray-100 hover:bg-gray-200 rounded-xl transition">
                    Reset
                </a>
            </div>
        </form>
    </div>

    <!-- Tenants Table -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm text-gray-600">
                <thead class="bg-gray-50 text-xs font-semibold uppercase text-gray-500 border-b border-gray-200">
                    <tr>
                        <th class="px-6 py-3.5">School & Domain</th>
                        <th class="px-6 py-3.5">Admin Contact</th>
                        <th class="px-6 py-3.5">Plan & Limit</th>
                        <th class="px-6 py-3.5">Expiry Date</th>
                        <th class="px-6 py-3.5">Status</th>
                        <th class="px-6 py-3.5 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($tenants as $t)
                    <tr class="hover:bg-gray-50 transition">
                        <td class="px-6 py-4">
                            <div class="font-bold text-gray-900">{{ $t->school_name }}</div>
                            <div class="font-mono text-xs text-blue-600 mt-0.5">{{ $t->domain }}</div>
                            @if($t->custom_domain)
                                <div class="text-[10px] text-gray-400">Custom: {{ $t->custom_domain }} ({{ $t->custom_domain_verified ? 'Verified' : 'Unverified' }})</div>
                            @endif
                        </td>
                        <td class="px-6 py-4">
                            @php $admin = $t->users->first(); @endphp
                            <div class="text-xs font-semibold text-gray-900">{{ $admin?->name ?? 'N/A' }}</div>
                            <div class="text-xs text-gray-500">{{ $admin?->email ?? 'N/A' }}</div>
                            <div class="text-[10px] text-gray-400">{{ $admin?->phone }}</div>
                        </td>
                        <td class="px-6 py-4">
                            <div class="font-semibold text-gray-800">{{ $t->plan?->name }}</div>
                            <div class="text-xs text-gray-400">Max {{ $t->plan?->max_students }} students</div>
                        </td>
                        <td class="px-6 py-4 text-xs">
                            @if($t->isTrial())
                                <div class="font-semibold text-amber-700">Trial ends {{ $t->trial_ends_at?->format('M d, Y') ?? 'N/A' }}</div>
                                <div class="text-gray-400">{{ $t->daysRemaining() }} days left</div>
                            @elseif($t->isActive())
                                <div class="font-semibold text-green-700">{{ $t->subscription_ends_at?->format('M d, Y') ?? 'Ongoing' }}</div>
                            @else
                                <span class="text-gray-400">—</span>
                            @endif
                        </td>
                        <td class="px-6 py-4">
                            <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold
                                {{ $t->status === 'trial' ? 'bg-amber-100 text-amber-800' : '' }}
                                {{ $t->status === 'active' ? 'bg-green-100 text-green-800' : '' }}
                                {{ $t->status === 'suspended' ? 'bg-red-100 text-red-800' : '' }}
                                {{ $t->status === 'pending_verification' ? 'bg-gray-100 text-gray-800' : '' }}">
                                {{ ucfirst($t->status) }}
                            </span>
                        </td>
                        <td class="px-6 py-4 text-right">
                            <a href="{{ route('super-admin.tenants.show', $t) }}"
                               class="inline-flex items-center px-3 py-1.5 rounded-lg text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 transition">
                                Manage
                            </a>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-6 py-8 text-center text-sm text-gray-400">No schools matching your filters.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($tenants->hasPages())
        <div class="p-4 border-t border-gray-200">
            {{ $tenants->links() }}
        </div>
        @endif
    </div>
</div>
@endsection
