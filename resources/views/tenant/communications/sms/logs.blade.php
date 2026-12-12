@extends('layouts.tenant')

@section('title', 'SMS Delivery Logs — ' . $tenant->school_name)

@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-extrabold text-gray-900">SMS &amp; WhatsApp Delivery Logs</h1>
            <p class="text-xs text-gray-500 mt-1">Filterable per-recipient delivery audit trail.</p>
        </div>
        <a href="{{ route('tenant.communications.sms.index') }}" class="px-4 py-2 text-xs font-bold text-gray-700 bg-white border border-gray-300 rounded-xl">&larr; Back to Hub</a>
    </div>

    <form method="GET" action="{{ route('tenant.communications.sms.logs') }}" class="bg-white rounded-2xl border border-gray-200 p-4 flex flex-wrap items-end gap-3 shadow-sm">
        <div>
            <label class="block text-xs font-semibold text-gray-700 mb-1">Phone</label>
            <input type="text" name="phone" value="{{ request('phone') }}" placeholder="Search phone..." class="rounded-xl border border-gray-300 px-3 py-2 text-xs font-mono">
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-700 mb-1">Status</label>
            <select name="status" class="rounded-xl border border-gray-300 px-3 py-2 text-xs bg-white">
                <option value="">All Statuses</option>
                @foreach(['queued', 'sent', 'delivered', 'failed'] as $st)
                    <option value="{{ $st }}" @selected(request('status') === $st)>{{ ucfirst($st) }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-gray-800 rounded-xl">Filter</button>
    </form>

    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-x-auto">
        <table class="min-w-full text-xs text-left">
            <thead class="bg-gray-50 text-gray-500 uppercase text-[11px]">
                <tr>
                    <th class="px-4 py-2.5">Sent At</th>
                    <th class="px-4 py-2.5">Recipient</th>
                    <th class="px-4 py-2.5">Channel</th>
                    <th class="px-4 py-2.5">Message</th>
                    <th class="px-4 py-2.5">Credits</th>
                    <th class="px-4 py-2.5">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($logs as $log)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2.5 font-mono whitespace-nowrap">{{ $log->sent_at?->format('M d, H:i') ?? $log->created_at->format('M d, H:i') }}</td>
                        <td class="px-4 py-2.5">
                            <div class="font-semibold text-gray-900">{{ $log->recipient_name ?? '-' }}</div>
                            <div class="font-mono text-[11px] text-gray-500">{{ $log->recipient_phone }}</div>
                        </td>
                        <td class="px-4 py-2.5 uppercase font-bold">{{ $log->channel }}</td>
                        <td class="px-4 py-2.5 max-w-md truncate">{{ $log->message_body }}</td>
                        <td class="px-4 py-2.5 font-mono">{{ $log->credits_used }}</td>
                        <td class="px-4 py-2.5 uppercase text-[10px] font-bold">{{ $log->status }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-8 text-center text-gray-400">No logs found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $logs->links() }}
</div>
@endsection
