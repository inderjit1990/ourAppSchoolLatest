@extends('layouts.super_admin')

@section('title', 'Super-Admin Dashboard — EduSaaS Overview')

@section('content')
<div class="space-y-8">
    <div>
        <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">Platform Overview & KPIs</h1>
        <p class="text-sm text-gray-500 mt-1">Real-time status of all tenant schools, active trials, and subscription revenue.</p>
    </div>

    <!-- 6 KPI Cards Grid -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
        <!-- Card 1 -->
        <div class="bg-white p-6 rounded-2xl border border-gray-200 shadow-sm flex items-center justify-between">
            <div>
                <p class="text-xs font-bold uppercase tracking-wider text-gray-500">Total Registered Schools</p>
                <p class="text-3xl font-extrabold text-gray-900 mt-2">{{ $kpis['total_schools'] }}</p>
            </div>
            <div class="w-12 h-12 rounded-xl bg-blue-100 text-blue-600 flex items-center justify-center text-2xl">
                🏫
            </div>
        </div>

        <!-- Card 2 -->
        <div class="bg-white p-6 rounded-2xl border border-gray-200 shadow-sm flex items-center justify-between">
            <div>
                <p class="text-xs font-bold uppercase tracking-wider text-amber-600">Active 30-Day Trials</p>
                <p class="text-3xl font-extrabold text-gray-900 mt-2">{{ $kpis['active_trials'] }}</p>
            </div>
            <div class="w-12 h-12 rounded-xl bg-amber-100 text-amber-600 flex items-center justify-center text-2xl">
                ⏳
            </div>
        </div>

        <!-- Card 3 -->
        <div class="bg-white p-6 rounded-2xl border border-gray-200 shadow-sm flex items-center justify-between">
            <div>
                <p class="text-xs font-bold uppercase tracking-wider text-green-600">Paid Subscriptions</p>
                <p class="text-3xl font-extrabold text-gray-900 mt-2">{{ $kpis['paid_subscriptions'] }}</p>
            </div>
            <div class="w-12 h-12 rounded-xl bg-green-100 text-green-600 flex items-center justify-center text-2xl">
                💰
            </div>
        </div>

        <!-- Card 4 -->
        <div class="bg-white p-6 rounded-2xl border border-gray-200 shadow-sm flex items-center justify-between">
            <div>
                <p class="text-xs font-bold uppercase tracking-wider text-red-600">Suspended Schools</p>
                <p class="text-3xl font-extrabold text-gray-900 mt-2">{{ $kpis['suspended_schools'] }}</p>
            </div>
            <div class="w-12 h-12 rounded-xl bg-red-100 text-red-600 flex items-center justify-center text-2xl">
                🚫
            </div>
        </div>

        <!-- Card 5 -->
        <div class="bg-white p-6 rounded-2xl border border-gray-200 shadow-sm flex items-center justify-between">
            <div>
                <p class="text-xs font-bold uppercase tracking-wider text-orange-600">Expiring Trials (7 Days)</p>
                <p class="text-3xl font-extrabold text-gray-900 mt-2">{{ $kpis['expiring_trials'] }}</p>
            </div>
            <div class="w-12 h-12 rounded-xl bg-orange-100 text-orange-600 flex items-center justify-center text-2xl">
                ⏰
            </div>
        </div>

        <!-- Card 6 -->
        <div class="bg-white p-6 rounded-2xl border border-gray-200 shadow-sm flex items-center justify-between">
            <div>
                <p class="text-xs font-bold uppercase tracking-wider text-indigo-600">Total Enrolled Students</p>
                <p class="text-3xl font-extrabold text-gray-900 mt-2">{{ $kpis['total_students'] }}</p>
            </div>
            <div class="w-12 h-12 rounded-xl bg-indigo-100 text-indigo-600 flex items-center justify-center text-2xl">
                👨‍🎓
            </div>
        </div>
    </div>

    <!-- Recent Schools Table -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="p-6 border-b border-gray-100 flex items-center justify-between">
            <h2 class="text-base font-bold text-gray-900">Recent School Registrations</h2>
            <a href="{{ route('super-admin.tenants.index') }}" class="text-xs font-bold text-blue-600 hover:text-blue-700">
                View All Schools &rarr;
            </a>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm text-gray-600">
                <thead class="bg-gray-50 text-xs font-semibold uppercase text-gray-500 border-b border-gray-200">
                    <tr>
                        <th class="px-6 py-3.5">School Name</th>
                        <th class="px-6 py-3.5">Domain</th>
                        <th class="px-6 py-3.5">Plan</th>
                        <th class="px-6 py-3.5">Status</th>
                        <th class="px-6 py-3.5">Registered</th>
                        <th class="px-6 py-3.5 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($recentTenants as $t)
                    <tr class="hover:bg-gray-50 transition">
                        <td class="px-6 py-4 font-bold text-gray-900">{{ $t->school_name }}</td>
                        <td class="px-6 py-4 font-mono text-xs text-blue-600">{{ $t->domain }}</td>
                        <td class="px-6 py-4">{{ $t->plan?->name }}</td>
                        <td class="px-6 py-4">
                            <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold
                                {{ $t->status === 'trial' ? 'bg-amber-100 text-amber-800' : '' }}
                                {{ $t->status === 'active' ? 'bg-green-100 text-green-800' : '' }}
                                {{ $t->status === 'suspended' ? 'bg-red-100 text-red-800' : '' }}
                                {{ $t->status === 'pending_verification' ? 'bg-gray-100 text-gray-800' : '' }}">
                                {{ ucfirst($t->status) }}
                            </span>
                        </td>
                        <td class="px-6 py-4 text-xs text-gray-400">{{ $t->created_at->format('M d, Y') }}</td>
                        <td class="px-6 py-4 text-right">
                            <a href="{{ route('super-admin.tenants.show', $t) }}" class="text-xs font-bold text-blue-600 hover:text-blue-800">
                                Manage &rarr;
                            </a>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-6 py-8 text-center text-sm text-gray-400">No schools registered yet.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
