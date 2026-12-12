@extends('layouts.tenant')

@section('title', 'SMS & WhatsApp Hub — ' . $tenant->school_name)

@section('content')
<div class="space-y-6" x-data="{
    channel: 'sms',
    audienceType: 'all_parents',
    messageBody: '',
    selectedTemplateId: '',
    templates: {{ json_encode($templates->keyBy('id')) }},
    applyTemplate() {
        if (this.selectedTemplateId && this.templates[this.selectedTemplateId]) {
            this.messageBody = this.templates[this.selectedTemplateId].body;
            this.channel = this.templates[this.selectedTemplateId].channel;
        }
    },
    get charCount() {
        return this.messageBody.length;
    },
    get isUnicode() {
        return /[^\x00-\x7F]/.test(this.messageBody);
    },
    get segmentCount() {
        if (this.channel === 'whatsapp') return 1;
        if (this.charCount === 0) return 1;
        return Math.max(1, Math.ceil(this.charCount / (this.isUnicode ? 70 : 160)));
    }
}">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">SMS &amp; WhatsApp Hub</h1>
            <p class="text-xs sm:text-sm text-gray-500 mt-1">
                Compose broadcasts, merge fee defaulter balances, and track credit balances.
            </p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('tenant.communications.sms.logs') }}" class="px-4 py-2 text-xs font-bold text-gray-700 bg-white border border-gray-300 rounded-xl hover:bg-gray-50">
                📜 Delivery Logs
            </a>
            @if(auth()->user()->hasPermission('sms.manage'))
                <a href="{{ route('tenant.communications.sms.settings') }}" class="px-4 py-2 text-xs font-bold text-white bg-gray-800 rounded-xl hover:bg-gray-900">
                    ⚙️ Templates &amp; Gateway
                </a>
            @endif
        </div>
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

    <!-- KPI Bar -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm">
            <span class="text-[11px] font-bold text-gray-400 uppercase">Remaining SMS Credits</span>
            <div class="text-2xl font-extrabold font-mono mt-1 {{ $wallet->sms_balance <= $wallet->low_balance_threshold ? 'text-red-600' : 'text-blue-700' }}">
                {{ number_format($wallet->sms_balance) }}
            </div>
        </div>
        <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm">
            <span class="text-[11px] font-bold text-gray-400 uppercase">Remaining WhatsApp Credits</span>
            <div class="text-2xl font-extrabold font-mono text-emerald-700 mt-1">{{ number_format($wallet->whatsapp_balance) }}</div>
        </div>
        <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm">
            <span class="text-[11px] font-bold text-gray-400 uppercase">Sent This Month</span>
            <div class="text-2xl font-extrabold font-mono text-gray-900 mt-1">{{ number_format($sentThisMonth) }}</div>
        </div>
        <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm">
            <span class="text-[11px] font-bold text-gray-400 uppercase">Delivery Rate</span>
            <div class="text-2xl font-extrabold font-mono text-emerald-700 mt-1">{{ $deliveryRate }}%</div>
        </div>
    </div>

    <!-- Compose & Broadcast Campaign -->
    <form method="POST" action="{{ route('tenant.communications.sms.campaigns.store') }}" class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-4">
        @csrf
        <h2 class="text-base font-bold text-gray-900">Compose &amp; Broadcast Campaign</h2>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Channel *</label>
                <select name="channel" x-model="channel" class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs bg-white">
                    <option value="sms">SMS</option>
                    <option value="whatsapp">WhatsApp</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Audience *</label>
                <select name="audience_type" x-model="audienceType" class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs bg-white">
                    <option value="all_parents">All Parents</option>
                    <option value="specific_class">Specific Class</option>
                    <option value="specific_section">Specific Section</option>
                    <option value="fee_defaulters">Fee Defaulters (Auto-merges {amount} &amp; {due_date})</option>
                    <option value="all_staff">All Staff</option>
                    <option value="custom_numbers">Custom Numbers</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Load Approved Template</label>
                <select name="sms_template_id" x-model="selectedTemplateId" @change="applyTemplate()" class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs bg-white">
                    <option value="">-- Custom Message --</option>
                    @foreach($templates as $tpl)
                        <option value="{{ $tpl->id }}">[{{ strtoupper($tpl->channel) }}] {{ $tpl->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div x-show="audienceType === 'specific_class'" class="max-w-xs">
            <label class="block text-xs font-semibold text-gray-700 mb-1">Select Class</label>
            <select name="school_class_id" class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs bg-white">
                @foreach($classes as $cls)
                    <option value="{{ $cls->id }}">{{ $cls->name }}</option>
                @endforeach
            </select>
        </div>

        <div x-show="audienceType === 'specific_section'" class="max-w-xs">
            <label class="block text-xs font-semibold text-gray-700 mb-1">Select Section</label>
            <select name="section_id" class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs bg-white">
                @foreach($sections as $sec)
                    <option value="{{ $sec->id }}">{{ $sec->schoolClass?->name }} — {{ $sec->name }}</option>
                @endforeach
            </select>
        </div>

        <div x-show="audienceType === 'custom_numbers'">
            <label class="block text-xs font-semibold text-gray-700 mb-1">Phone Numbers (comma or newline separated)</label>
            <textarea name="custom_numbers" rows="2" placeholder="+919876543210, +919876543211" class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs font-mono"></textarea>
        </div>

        <div>
            <div class="flex items-center justify-between mb-1">
                <label class="block text-xs font-semibold text-gray-700">Message Body *</label>
                <span class="text-[11px] font-mono text-gray-500">
                    <span x-text="charCount"></span> chars (<span x-text="isUnicode ? 'Unicode' : 'GSM ASCII'"></span>) &bull;
                    <strong class="text-blue-700" x-text="segmentCount + ' credit(s)/recipient'"></strong>
                </span>
            </div>
            <textarea name="message_body" x-model="messageBody" rows="3" required
                      placeholder="Dear {guardian_name}, fee due for {student_name} is {amount} by {due_date}. - {school_name}"
                      class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs"></textarea>
            <p class="text-[11px] text-gray-400 mt-1">
                Merge tags: <code>{guardian_name}</code>, <code>{student_name}</code>, <code>{class_section}</code>, <code>{amount}</code>, <code>{due_date}</code>, <code>{date}</code>, <code>{school_name}</code>
            </p>
        </div>

        <div class="flex justify-end">
            <button type="submit" class="px-6 py-2.5 text-xs font-bold text-white bg-tenant-primary rounded-xl shadow hover:opacity-95 transition">
                🚀 Send Now
            </button>
        </div>
    </form>

    <!-- Recent Campaigns -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-4">
        <h2 class="text-base font-bold text-gray-900">Recent Campaigns</h2>
        <div class="overflow-x-auto">
            <table class="min-w-full text-xs text-left">
                <thead class="bg-gray-50 text-gray-500 uppercase text-[11px]">
                    <tr>
                        <th class="px-4 py-2.5">Date</th>
                        <th class="px-4 py-2.5">Channel / Audience</th>
                        <th class="px-4 py-2.5">Recipients</th>
                        <th class="px-4 py-2.5">Sent / Failed</th>
                        <th class="px-4 py-2.5">Credits Used</th>
                        <th class="px-4 py-2.5">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($campaigns as $c)
                        <tr>
                            <td class="px-4 py-2.5 font-mono">{{ $c->created_at->format('M d, H:i') }}</td>
                            <td class="px-4 py-2.5 uppercase font-semibold">{{ $c->channel }} &bull; {{ str_replace('_', ' ', $c->audience_type) }}</td>
                            <td class="px-4 py-2.5 font-mono">{{ $c->total_recipients }}</td>
                            <td class="px-4 py-2.5 font-mono"><span class="text-emerald-700">{{ $c->sent_count }}</span> / <span class="text-red-600">{{ $c->failed_count }}</span></td>
                            <td class="px-4 py-2.5 font-mono font-bold">{{ $c->credits_deducted }}</td>
                            <td class="px-4 py-2.5 uppercase text-[10px] font-bold">{{ $c->status }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-8 text-center text-gray-400">No campaigns sent yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
