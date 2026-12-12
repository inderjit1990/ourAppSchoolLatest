@extends('layouts.tenant')

@section('title', 'SMS & Absence Alerts — ' . $tenant->school_name)

@section('content')
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">SMS &amp; Automated Alerts</h1>
            <p class="text-xs sm:text-sm text-gray-500 mt-1">
                Live webhook gateway status and parent absence notification delivery log.
            </p>
        </div>
        @if(auth()->user()->hasPermission('settings.manage'))
            <a href="{{ route('tenant.settings.notifications') }}" class="px-4 py-2 text-xs font-bold text-white bg-tenant-primary rounded-xl shadow hover:opacity-95 transition">
                ⚙️ Configure Alert Channels
            </a>
        @endif
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-sm">
            <span class="text-xs font-bold text-gray-400 uppercase">Email Absence Alerts</span>
            <div class="mt-2 flex items-center gap-2">
                <span class="px-2.5 py-1 rounded-full text-xs font-bold {{ $settings->enable_absence_email ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-100 text-gray-600' }}">
                    {{ $settings->enable_absence_email ? '✓ Enabled' : 'Disabled' }}
                </span>
            </div>
        </div>
        <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-sm">
            <span class="text-xs font-bold text-gray-400 uppercase">SMS / WhatsApp Webhook</span>
            <div class="mt-2 flex items-center gap-2">
                <span class="px-2.5 py-1 rounded-full text-xs font-bold {{ $settings->enable_absence_sms_webhook ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-100 text-gray-600' }}">
                    {{ $settings->enable_absence_sms_webhook ? '✓ Enabled' : 'Disabled' }}
                </span>
                @if($settings->sms_webhook_url)
                    <span class="text-xs font-mono text-gray-500 truncate">{{ $settings->sms_webhook_url }}</span>
                @endif
            </div>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-4">
        <h2 class="text-base font-bold text-gray-900">Recent Absence Alert Deliveries</h2>
        <div class="overflow-x-auto">
            <table class="min-w-full text-xs text-left">
                <thead class="bg-gray-50 text-gray-500 uppercase text-[11px]">
                    <tr>
                        <th class="px-4 py-2.5">Date</th>
                        <th class="px-4 py-2.5">Student</th>
                        <th class="px-4 py-2.5">Class / Section</th>
                        <th class="px-4 py-2.5">Status</th>
                        <th class="px-4 py-2.5">Dispatched At</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($recentAlerts as $alert)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-2.5 font-mono">{{ $alert->session?->attendance_date?->format('Y-m-d') ?? '-' }}</td>
                            <td class="px-4 py-2.5 font-semibold text-gray-900">{{ $alert->student?->full_name ?? '-' }}</td>
                            <td class="px-4 py-2.5">{{ $alert->session?->schoolClass?->name }} - {{ $alert->session?->section?->name }}</td>
                            <td class="px-4 py-2.5">
                                @php
                                    $cls = match($alert->notification_status) {
                                        'sent' => 'bg-emerald-100 text-emerald-800',
                                        'failed' => 'bg-red-100 text-red-800',
                                        'pending' => 'bg-amber-100 text-amber-800',
                                        default => 'bg-gray-100 text-gray-600',
                                    };
                                @endphp
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $cls }}">{{ $alert->notification_status }}</span>
                            </td>
                            <td class="px-4 py-2.5 font-mono text-gray-500">{{ $alert->notified_at?->format('Y-m-d H:i') ?? 'Not sent' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-8 text-center text-gray-400">No absence alerts recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
