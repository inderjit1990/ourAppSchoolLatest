@extends('layouts.tenant')

@section('title', 'SMS Templates & Gateway Config — ' . $tenant->school_name)

@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-extrabold text-gray-900">SMS Templates &amp; Gateway Settings</h1>
            <p class="text-xs text-gray-500 mt-1">Configure DLT templates and SMS/WhatsApp provider credentials.</p>
        </div>
        <a href="{{ route('tenant.communications.sms.index') }}" class="px-4 py-2 text-xs font-bold text-gray-700 bg-white border border-gray-300 rounded-xl">&larr; Back to Hub</a>
    </div>

    <!-- Gateway Config -->
    <form method="POST" action="{{ route('tenant.communications.sms.settings.update') }}" class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-4">
        @csrf
        <h2 class="text-base font-bold text-gray-900">Provider &amp; Sender Configuration</h2>
        <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Active Provider *</label>
                <select name="active_provider" class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs bg-white">
                    @foreach(['log' => 'Log Driver (Local/Test)', 'twilio' => 'Twilio', 'msg91' => 'MSG91 (India DLT)', 'custom_webhook' => 'Custom Webhook'] as $pKey => $pLbl)
                        <option value="{{ $pKey }}" @selected($wallet->active_provider === $pKey)>{{ $pLbl }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Sender ID (max 11 chars)</label>
                <input type="text" name="sender_id" value="{{ $wallet->sender_id }}" maxlength="11" placeholder="SCHOOL" class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs font-mono uppercase">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">DLT Entity ID (India)</label>
                <input type="text" name="dlt_entity_id" value="{{ $wallet->dlt_entity_id }}" class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs font-mono">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Low Balance Alert Threshold</label>
                <input type="number" name="low_balance_threshold" value="{{ $wallet->low_balance_threshold }}" min="0" class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs font-mono">
            </div>
        </div>
        <div class="flex justify-end">
            <button type="submit" class="px-5 py-2 text-xs font-bold text-white bg-tenant-primary rounded-xl shadow">Save Gateway Config</button>
        </div>
    </form>

    <!-- Create Template -->
    <form method="POST" action="{{ route('tenant.communications.sms.templates.store') }}" class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-4">
        @csrf
        <h2 class="text-base font-bold text-gray-900">Register Approved Template</h2>
        <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Template Name *</label>
                <input type="text" name="name" required placeholder="Fee Due Reminder" class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Channel *</label>
                <select name="channel" class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs bg-white">
                    <option value="sms">SMS</option>
                    <option value="whatsapp">WhatsApp</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Category *</label>
                <select name="category" class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs bg-white">
                    @foreach(['fee_reminder', 'attendance', 'fee_receipt', 'exam_result', 'emergency', 'general'] as $cat)
                        <option value="{{ $cat }}">{{ ucfirst(str_replace('_', ' ', $cat)) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">DLT Template ID</label>
                <input type="text" name="dlt_template_id" class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs font-mono">
            </div>
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-700 mb-1">Template Body *</label>
            <textarea name="body" rows="3" required class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs"></textarea>
        </div>
        <div class="flex justify-end">
            <button type="submit" class="px-5 py-2 text-xs font-bold text-white bg-emerald-600 rounded-xl shadow">+ Add Template</button>
        </div>
    </form>

    <!-- Templates List -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-3">
        <h2 class="text-base font-bold text-gray-900">Saved Templates</h2>
        @forelse($templates as $t)
            <div class="p-4 rounded-xl border border-gray-200 flex items-start justify-between gap-4">
                <div>
                    <div class="text-xs font-bold text-gray-900">{{ $t->name }} <span class="uppercase text-blue-700">[{{ $t->channel }}]</span></div>
                    <p class="text-xs text-gray-600 mt-1">{{ $t->body }}</p>
                </div>
                <form method="POST" action="{{ route('tenant.communications.sms.templates.destroy', $t) }}" onsubmit="return confirm('Delete template {{ addslashes($t->name) }}?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="text-xs font-bold text-red-600 hover:underline">Delete</button>
                </form>
            </div>
        @empty
            <p class="text-xs text-gray-400">No templates registered yet.</p>
        @endforelse
    </div>
</div>
@endsection
