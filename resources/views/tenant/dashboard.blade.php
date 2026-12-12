@extends('layouts.tenant')

@section('title', 'Dashboard — ' . $tenant->school_name)

@section('content')
<div class="space-y-8">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">Welcome, {{ auth()->user()->name }}</h1>
            <p class="text-sm text-gray-500 mt-1">Here is an overview of your school administration portal.</p>
        </div>
        <div class="flex items-center gap-3">
            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-semibold bg-blue-100 text-blue-800">
                Plan: {{ $tenant->plan?->name }}
            </span>
            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-semibold {{ $tenant->status === 'trial' ? 'bg-amber-100 text-amber-800' : 'bg-green-100 text-green-800' }}">
                Status: {{ ucfirst($tenant->status) }}
            </span>
        </div>
    </div>

    <!-- Quick Onboarding Checklist -->
    @include('tenant.partials.today_schedule')

    <div class="bg-white rounded-2xl p-6 sm:p-8 border border-gray-200 shadow-sm">
        <h2 class="text-lg font-bold text-gray-900 mb-1">Quick Onboarding Checklist</h2>
        <p class="text-xs text-gray-500 mb-6">Complete these four steps to get your school fully operational.</p>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <!-- Step 1 -->
            <a href="{{ route('tenant.settings.edit') }}" class="p-4 rounded-xl border border-blue-200 bg-blue-50/50 hover:bg-blue-50 transition group block">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-xs font-bold px-2 py-0.5 rounded bg-blue-600 text-white">Step 1</span>
                    <span class="text-sm">⚙️</span>
                </div>
                <h3 class="text-sm font-bold text-gray-900 group-hover:text-blue-600 transition">Configure Profile &amp; Logo</h3>
                <p class="text-xs text-gray-500 mt-1">Customize school branding, colors, receipt prefix, and custom domain.</p>
            </a>

            <!-- Step 2 -->
            <div class="p-4 rounded-xl border border-gray-200 bg-gray-50/50 opacity-90 block">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-xs font-bold px-2 py-0.5 rounded bg-gray-400 text-white">Step 2</span>
                    <span class="text-sm">📅</span>
                </div>
                <h3 class="text-sm font-bold text-gray-900">Set Academic Year</h3>
                <p class="text-xs text-gray-500 mt-1">Define current academic session (e.g. 2024–2025) in Step 2.</p>
            </div>

            <!-- Step 3 -->
            <div class="p-4 rounded-xl border border-gray-200 bg-gray-50/50 opacity-90 block">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-xs font-bold px-2 py-0.5 rounded bg-gray-400 text-white">Step 3</span>
                    <span class="text-sm">🏫</span>
                </div>
                <h3 class="text-sm font-bold text-gray-900">Create Classes &amp; Sections</h3>
                <p class="text-xs text-gray-500 mt-1">Build academic structure and assign class teachers in Step 2.</p>
            </div>

            <!-- Step 4 -->
            <div class="p-4 rounded-xl border border-gray-200 bg-gray-50/50 opacity-90 block">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-xs font-bold px-2 py-0.5 rounded bg-gray-400 text-white">Step 4</span>
                    <span class="text-sm">📥</span>
                </div>
                <h3 class="text-sm font-bold text-gray-900">Import Students</h3>
                <p class="text-xs text-gray-500 mt-1">Bulk upload student records and link guardians in Step 3.</p>
            </div>
        </div>
    </div>

    <!-- Active Modules & Gating Quick View -->
    <div class="bg-white rounded-2xl p-6 sm:p-8 border border-gray-200 shadow-sm">
        <h2 class="text-lg font-bold text-gray-900 mb-4">Subscription Features Active on {{ $tenant->plan?->name }}</h2>
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
            @foreach(['attendance' => 'Attendance', 'fees' => 'Fees & Receipts', 'bulk_import' => 'Bulk Import', 'notices' => 'Notices', 'sms_alerts' => 'SMS Alerts', 'custom_domain' => 'Custom Domain'] as $key => $label)
                <div class="p-3 rounded-xl border {{ $tenant->plan?->hasFeature($key) ? 'border-green-200 bg-green-50/60 text-green-900' : 'border-gray-200 bg-gray-50 text-gray-400' }} text-center">
                    <div class="text-base font-bold mb-1">{{ $tenant->plan?->hasFeature($key) ? '✓' : '✗' }}</div>
                    <div class="text-xs font-semibold">{{ $label }}</div>
                </div>
            @endforeach
        </div>
    </div>
</div>
@endsection
