@extends('layouts.tenant')

@section('title', 'Absence Notification Settings — ' . $tenant->school_name)

@section('content')
<div class="max-w-3xl space-y-6">
    <div>
        <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">Absence Notification Settings</h1>
        <p class="text-xs sm:text-sm text-gray-500 mt-1">
            Configure automated parent email and SMS/WhatsApp webhook alerts when students are marked absent.
        </p>
    </div>

    @if ($errors->any())
        <div class="p-4 bg-red-50 border border-red-200 rounded-xl text-sm text-red-700">
            <ul class="list-disc list-inside">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('tenant.settings.notifications.update') }}" class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-5">
        @csrf

        <div class="space-y-3">
            <label class="flex items-start gap-3 p-4 rounded-xl border border-gray-200 bg-gray-50/70 cursor-pointer">
                <input type="checkbox" name="enable_absence_email" value="1" @checked($settings->enable_absence_email) class="mt-0.5 rounded border-gray-300 text-blue-600">
                <div>
                    <span class="text-sm font-bold text-gray-900 block">Enable Email Absence Alerts</span>
                    <span class="text-xs text-gray-500">Automatically send a queued email to linked guardians whenever a student is marked absent.</span>
                </div>
            </label>

            <label class="flex items-start gap-3 p-4 rounded-xl border border-gray-200 bg-gray-50/70 cursor-pointer">
                <input type="checkbox" name="enable_absence_sms_webhook" value="1" @checked($settings->enable_absence_sms_webhook) class="mt-0.5 rounded border-gray-300 text-blue-600">
                <div>
                    <span class="text-sm font-bold text-gray-900 block">Enable SMS / WhatsApp Webhook Alerts</span>
                    <span class="text-xs text-gray-500">POST signed JSON payloads (with <code>X-Webhook-Signature</code> HMAC) to your SMS/WhatsApp gateway.</span>
                </div>
            </label>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Webhook Endpoint URL</label>
                <input type="url" name="sms_webhook_url" value="{{ old('sms_webhook_url', $settings->sms_webhook_url) }}"
                       placeholder="https://gateway.example.com/sms/send"
                       class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs outline-none">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Webhook Signing Secret</label>
                <input type="text" name="sms_webhook_secret" value="{{ old('sms_webhook_secret', $settings->sms_webhook_secret) }}"
                       placeholder="Optional HMAC secret"
                       class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs outline-none font-mono">
            </div>
        </div>

        <div>
            <label class="block text-xs font-semibold text-gray-700 mb-1">Absence Alert Message Template *</label>
            <textarea name="absence_template" rows="3" required
                      class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs outline-none">{{ old('absence_template', $settings->absence_template) }}</textarea>
            <p class="text-[11px] text-gray-500 mt-1">
                Available placeholders:
                <code>{guardian_name}</code>, <code>{student_name}</code>, <code>{class_section}</code>, <code>{date}</code>, <code>{school_name}</code>.
            </p>
        </div>

        <div class="flex justify-end pt-3 border-t border-gray-100">
            <button type="submit" class="px-5 py-2.5 text-xs font-bold text-white bg-tenant-primary rounded-xl shadow hover:opacity-95 transition">
                💾 Save Notification Settings
            </button>
        </div>
    </form>
</div>
@endsection
