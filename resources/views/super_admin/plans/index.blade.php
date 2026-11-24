@extends('layouts.super_admin')

@section('title', 'Plan Manager — Super-Admin Console')

@section('content')
<div class="space-y-8" x-data="{ showCreateModal: false, activeEditPlan: null }">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">Subscription Plans</h1>
            <p class="text-sm text-gray-500 mt-1">Configure pricing tiers, trial days, student capacities, and feature toggles.</p>
        </div>
        <button type="button" @click="showCreateModal = true" class="px-4 py-2.5 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-xl shadow transition">
            + Create New Plan
        </button>
    </div>

    <!-- Plans Grid -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
        @foreach($plans as $p)
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between mb-2">
                    <h3 class="text-xl font-bold text-gray-900">{{ $p->name }}</h3>
                    <span class="text-xs px-2 py-0.5 rounded-full {{ $p->is_active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-400' }} font-bold">
                        {{ $p->is_active ? 'Active' : 'Disabled' }}
                    </span>
                </div>
                <div class="text-xs font-mono text-gray-400 mb-4">Slug: {{ $p->slug }}</div>

                <div class="mb-4">
                    <span class="text-2xl font-extrabold text-gray-900">₹{{ number_format($p->price_monthly / 100) }}</span>
                    <span class="text-xs text-gray-500">/ mo</span>
                    <div class="text-xs text-gray-400 mt-0.5">₹{{ number_format($p->price_yearly / 100) }} / year</div>
                </div>

                <div class="border-t border-gray-100 pt-4 space-y-2 text-xs text-gray-600 mb-6">
                    <div>Capacity: <strong class="text-gray-900">{{ $p->max_students }} Students</strong></div>
                    <div>Trial Duration: <strong class="text-gray-900">{{ $p->trial_days }} Days</strong></div>
                    <div>Active Schools on Plan: <strong class="text-blue-600">{{ $p->tenants_count }}</strong></div>

                    <div class="pt-2 font-semibold text-gray-700">Feature Gating Flags:</div>
                    <div class="grid grid-cols-2 gap-1 text-[11px]">
                        @foreach(['attendance' => 'Attendance', 'fees' => 'Fees', 'bulk_import' => 'Bulk Import', 'notices' => 'Notices', 'sms_alerts' => 'SMS', 'custom_domain' => 'Domain'] as $key => $lbl)
                            <div class="flex items-center gap-1.5">
                                <span class="{{ $p->hasFeature($key) ? 'text-green-600 font-bold' : 'text-gray-300' }}">{{ $p->hasFeature($key) ? '✓' : '✗' }}</span>
                                <span class="{{ $p->hasFeature($key) ? 'text-gray-700' : 'text-gray-400 line-through' }}">{{ $lbl }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>

            <button type="button"
                    @click="activeEditPlan = {{ json_encode($p) }}"
                    class="w-full py-2 px-3 text-xs font-bold text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-xl transition text-center">
                Edit Plan Settings
            </button>
        </div>
        @endforeach
    </div>

    <!-- Create Plan Modal -->
    <div x-show="showCreateModal" x-cloak class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-xl" @click.away="showCreateModal = false">
            <h3 class="text-lg font-bold text-gray-900 mb-4">Create New Subscription Tier</h3>
            <form action="{{ route('super-admin.plans.store') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-gray-700">Plan Name</label>
                    <input type="text" name="name" required placeholder="e.g. Enterprise Plus"
                           class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Monthly Price (₹)</label>
                        <input type="number" step="0.01" name="price_monthly" required placeholder="2999"
                               class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Yearly Price (₹)</label>
                        <input type="number" step="0.01" name="price_yearly" required placeholder="29990"
                               class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Trial Days</label>
                        <input type="number" name="trial_days" value="30" required
                               class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Max Students Limit</label>
                        <input type="number" name="max_students" value="500" required
                               class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                    </div>
                </div>

                <div class="p-3 bg-gray-50 rounded-xl border border-gray-200">
                    <div class="text-xs font-bold text-gray-800 mb-2">Enable Features:</div>
                    <div class="grid grid-cols-2 gap-2 text-xs">
                        <label class="flex items-center gap-2"><input type="checkbox" name="features[attendance]" value="1" checked> Daily Attendance</label>
                        <label class="flex items-center gap-2"><input type="checkbox" name="features[fees]" value="1" checked> Fee Management</label>
                        <label class="flex items-center gap-2"><input type="checkbox" name="features[bulk_import]" value="1" checked> Bulk Import</label>
                        <label class="flex items-center gap-2"><input type="checkbox" name="features[notices]" value="1" checked> Notices</label>
                        <label class="flex items-center gap-2"><input type="checkbox" name="features[sms_alerts]" value="1"> SMS Alerts</label>
                        <label class="flex items-center gap-2"><input type="checkbox" name="features[custom_domain]" value="1" checked> Custom Domain</label>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2 pt-2">
                    <button type="button" @click="showCreateModal = false" class="px-4 py-2 text-xs font-semibold text-gray-600 bg-gray-100 rounded-lg">Cancel</button>
                    <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-lg">Create Plan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Edit Plan Modal -->
    <div x-show="activeEditPlan" x-cloak class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-xl" @click.away="activeEditPlan = null">
            <h3 class="text-lg font-bold text-gray-900 mb-4">Edit Subscription Tier</h3>
            <template x-if="activeEditPlan">
                <form :action="'{{ url('/super-admin/plans') }}/' + activeEditPlan.id" method="POST" class="space-y-4">
                    @csrf
                    @method('PUT')
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Plan Name</label>
                        <input type="text" name="name" :value="activeEditPlan.name" required
                               class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-gray-700">Monthly Price (₹)</label>
                            <input type="number" step="0.01" name="price_monthly" :value="activeEditPlan.price_monthly / 100" required
                                   class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700">Yearly Price (₹)</label>
                            <input type="number" step="0.01" name="price_yearly" :value="activeEditPlan.price_yearly / 100" required
                                   class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-gray-700">Trial Days</label>
                            <input type="number" name="trial_days" :value="activeEditPlan.trial_days" required
                                   class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700">Max Students Limit</label>
                            <input type="number" name="max_students" :value="activeEditPlan.max_students" required
                                   class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                        </div>
                    </div>

                    <div class="p-3 bg-gray-50 rounded-xl border border-gray-200">
                        <div class="text-xs font-bold text-gray-800 mb-2">Feature Gating Flags:</div>
                        <div class="grid grid-cols-2 gap-2 text-xs">
                            <label class="flex items-center gap-2"><input type="checkbox" name="features[attendance]" value="1" :checked="activeEditPlan.features?.attendance"> Attendance</label>
                            <label class="flex items-center gap-2"><input type="checkbox" name="features[fees]" value="1" :checked="activeEditPlan.features?.fees"> Fees</label>
                            <label class="flex items-center gap-2"><input type="checkbox" name="features[bulk_import]" value="1" :checked="activeEditPlan.features?.bulk_import"> Bulk Import</label>
                            <label class="flex items-center gap-2"><input type="checkbox" name="features[notices]" value="1" :checked="activeEditPlan.features?.notices"> Notices</label>
                            <label class="flex items-center gap-2"><input type="checkbox" name="features[sms_alerts]" value="1" :checked="activeEditPlan.features?.sms_alerts"> SMS Alerts</label>
                            <label class="flex items-center gap-2"><input type="checkbox" name="features[custom_domain]" value="1" :checked="activeEditPlan.features?.custom_domain"> Custom Domain</label>
                        </div>
                    </div>

                    <div class="flex items-center justify-between pt-2">
                        <label class="flex items-center gap-2 text-xs font-semibold cursor-pointer">
                            <input type="checkbox" name="is_active" value="1" :checked="activeEditPlan.is_active" class="rounded border-gray-300 text-blue-600">
                            <span>Plan is Active</span>
                        </label>

                        <div class="flex items-center gap-2">
                            <button type="button" @click="activeEditPlan = null" class="px-4 py-2 text-xs font-semibold text-gray-600 bg-gray-100 rounded-lg">Cancel</button>
                            <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-lg">Save Changes</button>
                        </div>
                    </div>
                </form>
            </template>
        </div>
    </div>
</div>
@endsection
