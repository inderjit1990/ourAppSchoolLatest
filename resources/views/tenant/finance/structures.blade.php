@extends('layouts.tenant')

@section('title', 'Fee Structures & Schedules — ' . $tenant->school_name)

@section('content')
<div class="space-y-8" x-data="{
    showHeadModal: false,
    showStructureModal: false,
    showBulkModal: false,
    showEditHeadModal: false,
    showEditStructureModal: false,
    showQuarterModal: false,
    showEditQuarterModal: false,
    showStudentAssignModal: false,
    bulkStructureId: '{{ $structures->first()?->id ?? '' }}',
    bulkClassId: 'all',
    assignStructureId: '{{ $structures->first()?->id ?? '' }}',
    assignStudentId: '{{ $students->first()?->id ?? '' }}',
    openAssignToStudent(structureId) {
        if (structureId) {
            this.assignStructureId = structureId;
        }
        this.showStudentAssignModal = true;
    },
    editHead: {
        id: '',
        name: '',
        code: '',
        category: '',
        tax_rate_id: '',
        is_refundable: false,
        action: ''
    },
    openEditHead(head) {
        this.editHead.id = head.id;
        this.editHead.name = head.name;
        this.editHead.code = head.code;
        this.editHead.category = head.category;
        this.editHead.tax_rate_id = head.tax_rate_id || '';
        this.editHead.is_refundable = !!head.is_refundable;
        this.editHead.action = '{{ url('/finance/fee-heads') }}/' + head.id;
        this.showEditHeadModal = true;
    },
    editStructure: {
        id: '',
        name: '',
        academic_year_id: '',
        academic_quarter_id: '',
        school_class_id: '',
        fee_head_id: '',
        billing_cycle: '',
        amount_decimal: '',
        due_date: '',
        fine_rule_id: '',
        is_optional: false,
        action: ''
    },
    openEditStructure(st, amountDec, dueDateFormatted) {
        this.editStructure.id = st.id;
        this.editStructure.name = st.name;
        this.editStructure.academic_year_id = st.academic_year_id;
        this.editStructure.academic_quarter_id = st.academic_quarter_id || '';
        this.editStructure.school_class_id = st.school_class_id || '';
        this.editStructure.fee_head_id = st.fee_head_id;
        this.editStructure.billing_cycle = st.billing_cycle;
        this.editStructure.amount_decimal = amountDec;
        this.editStructure.due_date = dueDateFormatted;
        this.editStructure.fine_rule_id = st.fine_rule_id || '';
        this.editStructure.is_optional = !!st.is_optional;
        this.editStructure.action = '{{ url('/finance/fee-structures') }}/' + st.id;
        this.showEditStructureModal = true;
    },
    editQuarter: {
        id: '',
        academic_year_id: '',
        name: '',
        code: '',
        start_date: '',
        end_date: '',
        due_date: '',
        is_active: true,
        action: ''
    },
    openEditQuarter(q, startDate, endDate, dueDate) {
        this.editQuarter.id = q.id;
        this.editQuarter.academic_year_id = q.academic_year_id;
        this.editQuarter.name = q.name;
        this.editQuarter.code = q.code || '';
        this.editQuarter.start_date = startDate || '';
        this.editQuarter.end_date = endDate || '';
        this.editQuarter.due_date = dueDate || '';
        this.editQuarter.is_active = !!q.is_active;
        this.editQuarter.action = '{{ url('/finance/quarters') }}/' + q.id;
        this.showEditQuarterModal = true;
    }
}">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">Fee Structures &amp; Billing Schedules</h1>
            <p class="text-sm text-gray-500 mt-1">Configure itemized fee heads, academic quarters with calendar dates, and tuition schedules.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('tenant.finance.class-fees') }}" class="px-3.5 py-2 text-xs font-bold text-gray-700 bg-white border border-gray-300 rounded-xl hover:bg-gray-50 shadow-sm transition">
                👥 Class Student Fees
            </a>
            <a href="{{ route('tenant.finance.settings') }}" class="px-3.5 py-2 text-xs font-bold text-gray-700 bg-white border border-gray-300 rounded-xl hover:bg-gray-50 shadow-sm transition">
                ⚙️ Finance Settings
            </a>
            <button type="button" @click="showQuarterModal = true" class="px-3.5 py-2 text-xs font-bold text-indigo-700 bg-indigo-50 border border-indigo-200 rounded-xl hover:bg-indigo-100 shadow-sm transition">
                📅 + New Quarter
            </button>
            <button type="button" @click="openAssignToStudent('')" class="px-3.5 py-2 text-xs font-bold text-purple-700 bg-purple-50 border border-purple-200 rounded-xl hover:bg-purple-100 shadow-sm transition">
                👤 + Assign to Student
            </button>
            <button type="button" @click="showHeadModal = true" class="px-3.5 py-2 text-xs font-bold text-gray-700 bg-white border border-gray-300 rounded-xl hover:bg-gray-50 shadow-sm transition">
                + New Fee Head
            </button>
            <button type="button" @click="showStructureModal = true" class="px-4 py-2 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-xl shadow transition">
                + Create Fee Structure
            </button>
        </div>
    </div>

    @if (session('status'))
        <div class="p-4 bg-green-50 border border-green-200 rounded-xl text-sm text-green-700 font-semibold">
            ✓ {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="p-4 bg-red-50 border border-red-200 rounded-xl text-sm text-red-700">
            <ul class="list-disc list-inside">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- Quick Stats & Bulk Invoicing Card -->
    <div class="bg-gradient-to-r from-blue-900 to-indigo-900 text-white rounded-2xl p-6 sm:p-8 shadow-sm flex flex-col md:flex-row justify-between items-start md:items-center gap-6">
        <div>
            <span class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider bg-white/20 text-blue-100">
                Bulk Invoice Generator
            </span>
            <h2 class="text-xl font-bold mt-2">Generate Class Invoices in One Click</h2>
            <p class="text-xs text-blue-200 mt-1 max-w-xl">
                Select an approved fee structure schedule to automatically calculate taxes, verify scholarship policies, and generate individual student ledger invoices for an entire class.
            </p>
        </div>
        <button type="button" @click="showBulkModal = true" class="px-5 py-2.5 bg-white text-blue-900 text-xs font-extrabold rounded-xl hover:bg-blue-50 shadow-lg transition whitespace-nowrap">
            ⚡ Generate Bulk Invoices
        </button>
    </div>

    <!-- Active Fee Structures Table -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="p-6 border-b border-gray-100 flex justify-between items-center">
            <div>
                <h3 class="font-bold text-gray-900 text-base">Active Fee Schedules</h3>
                <p class="text-xs text-gray-500">Amounts displayed directly in campus currency ({{ $tenant->currency() }} {{ $tenant->currencySymbol() }}).</p>
            </div>
            <span class="text-xs text-gray-400 font-semibold">{{ $structures->count() }} Schedules</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs text-gray-600">
                <thead class="bg-gray-50 uppercase font-bold text-gray-500 border-b border-gray-200">
                    <tr>
                        <th class="px-6 py-3.5">Schedule / Term</th>
                        <th class="px-6 py-3.5">Quarter / Period</th>
                        <th class="px-6 py-3.5">Academic Session</th>
                        <th class="px-6 py-3.5">Applicable Grade</th>
                        <th class="px-6 py-3.5">Fee Head</th>
                        <th class="px-6 py-3.5">Cycle</th>
                        <th class="px-6 py-3.5">Base Amount</th>
                        <th class="px-6 py-3.5">Due Date</th>
                        <th class="px-6 py-3.5">Late Fine Rule</th>
                        <th class="px-6 py-3.5 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($structures as $st)
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-3.5 font-bold text-gray-900">{{ $st->name }}</td>
                        <td class="px-6 py-3.5">
                            @if($st->academicQuarter)
                                <span class="px-2 py-0.5 rounded font-semibold text-[11px] bg-indigo-50 text-indigo-700 border border-indigo-200 whitespace-nowrap">
                                    📅 {{ $st->academicQuarter->name }}
                                </span>
                            @else
                                <span class="text-gray-400 text-[11px]">—</span>
                            @endif
                        </td>
                        <td class="px-6 py-3.5">{{ $st->academicYear?->name }}</td>
                        <td class="px-6 py-3.5">
                            <span class="px-2 py-0.5 rounded font-semibold text-[11px] {{ $st->schoolClass ? 'bg-blue-50 text-blue-700' : 'bg-gray-100 text-gray-700' }}">
                                {{ $st->schoolClass?->name ?? 'All Classes' }}
                            </span>
                        </td>
                        <td class="px-6 py-3.5 font-semibold text-gray-800">{{ $st->feeHead?->name }}</td>
                        <td class="px-6 py-3.5 capitalize">{{ str_replace('_', ' ', $st->billing_cycle) }}</td>
                        <td class="px-6 py-3.5 font-bold font-mono text-gray-900">
                            {{ \App\Support\MoneyFormatter::format($st->amount, $tenant) }}
                        </td>
                        <td class="px-6 py-3.5 font-mono text-gray-700">{{ $st->due_date->format('M d, Y') }}</td>
                        <td class="px-6 py-3.5 text-gray-500">
                            {{ $st->fineRule?->name ?? 'None' }}
                        </td>
                        <td class="px-6 py-3.5 text-right whitespace-nowrap space-x-1">
                            <button type="button"
                                    @click="openEditStructure({{ $st->toJson() }}, '{{ number_format($st->amount / (10 ** $tenant->currencyMinorUnits()), 2, '.', '') }}', '{{ $st->due_date->format('Y-m-d') }}')"
                                    class="px-2.5 py-1 text-xs font-bold text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-lg border border-gray-200 transition inline-flex items-center gap-1"
                                    title="Edit Fee Schedule">
                                ✏️ Edit
                            </button>
                            <button type="button"
                                    @click="openAssignToStudent('{{ $st->id }}')"
                                    class="px-2.5 py-1 text-xs font-bold text-purple-700 bg-purple-50 hover:bg-purple-100 rounded-lg border border-purple-200 transition inline-flex items-center gap-1"
                                    title="Assign this fee schedule to a single student">
                                👤 To Student
                            </button>
                            <button type="button"
                                    @click="bulkStructureId = '{{ $st->id }}'; bulkClassId = '{{ $st->school_class_id ?? 'all' }}'; showBulkModal = true"
                                    class="px-2.5 py-1 text-xs font-bold text-blue-700 bg-blue-50 hover:bg-blue-100 rounded-lg border border-blue-200 transition inline-flex items-center gap-1"
                                    title="Assign to all students in class">
                                ⚡ Class Bulk
                            </button>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="10" class="px-6 py-8 text-center text-gray-400">
                            No fee structures created yet. Click '+ Create Fee Structure' to schedule tuition schedules.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Academic Quarters & Term Dates Management Table -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden" id="quarters-section">
        <div class="p-6 border-b border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <div class="flex items-center gap-2">
                    <h3 class="font-bold text-gray-900 text-base">Academic Quarters &amp; Term Dates</h3>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
                        {{ $quarters->count() }} Quarters
                    </span>
                </div>
                <p class="text-xs text-gray-500 mt-0.5">
                    Define and manage billing quarters with calendar start dates, end dates, and payment deadlines.
                </p>
            </div>
            <div class="flex items-center gap-2">
                <form action="{{ route('tenant.finance.quarters.generate-defaults') }}" method="POST" onsubmit="return confirm('Auto-generate standard 4 quarterly periods (Q1 to Q4) for current academic session?');">
                    @csrf
                    <button type="submit" class="px-3.5 py-1.5 text-xs font-bold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 rounded-xl shadow-xs transition">
                        ⚡ Auto-Generate 4 Quarters
                    </button>
                </form>
                <button type="button" @click="showQuarterModal = true" class="px-3.5 py-1.5 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 rounded-xl shadow-xs transition">
                    + Add Quarter
                </button>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs text-gray-600">
                <thead class="bg-gray-50 uppercase font-bold text-gray-500 border-b border-gray-200 text-[11px]">
                    <tr>
                        <th class="px-6 py-3.5">Quarter / Term</th>
                        <th class="px-6 py-3.5">Academic Session</th>
                        <th class="px-6 py-3.5">Start Date</th>
                        <th class="px-6 py-3.5">End Date</th>
                        <th class="px-6 py-3.5">Default Due Date</th>
                        <th class="px-6 py-3.5">Linked Schedules</th>
                        <th class="px-6 py-3.5 text-center">Status</th>
                        <th class="px-6 py-3.5 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($quarters as $q)
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-3.5">
                            <div class="font-bold text-gray-900 flex items-center gap-2">
                                <span>📅 {{ $q->name }}</span>
                                @if($q->code)
                                    <span class="px-1.5 py-0.5 rounded text-[10px] font-mono font-bold bg-gray-100 text-gray-700 uppercase">
                                        {{ $q->code }}
                                    </span>
                                @endif
                            </div>
                        </td>
                        <td class="px-6 py-3.5 font-medium text-gray-700">
                            {{ $q->academicYear?->name }}
                            @if($q->academicYear?->is_current)
                                <span class="text-[10px] text-green-700 font-bold bg-green-50 px-1.5 py-0.5 rounded ml-1">Current</span>
                            @endif
                        </td>
                        <td class="px-6 py-3.5 font-mono text-gray-800">
                            {{ $q->start_date ? $q->start_date->format('M d, Y') : '—' }}
                        </td>
                        <td class="px-6 py-3.5 font-mono text-gray-800">
                            {{ $q->end_date ? $q->end_date->format('M d, Y') : '—' }}
                        </td>
                        <td class="px-6 py-3.5 font-mono font-semibold text-blue-700">
                            {{ $q->due_date ? $q->due_date->format('M d, Y') : '—' }}
                        </td>
                        <td class="px-6 py-3.5 font-mono font-bold text-gray-700">
                            {{ $q->feeStructures()->count() }} Schedules
                        </td>
                        <td class="px-6 py-3.5 text-center">
                            @if($q->is_active)
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-green-100 text-green-800 uppercase">Active</span>
                            @else
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-gray-100 text-gray-500 uppercase">Inactive</span>
                            @endif
                        </td>
                        <td class="px-6 py-3.5 text-right whitespace-nowrap space-x-1">
                            <button type="button"
                                    @click="openEditQuarter({{ $q->toJson() }}, '{{ $q->start_date?->format('Y-m-d') }}', '{{ $q->end_date?->format('Y-m-d') }}', '{{ $q->due_date?->format('Y-m-d') }}')"
                                    class="px-2.5 py-1 text-xs font-bold text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-lg border border-gray-200 transition inline-flex items-center gap-1">
                                ✏️ Edit Dates
                            </button>
                            <form action="{{ route('tenant.finance.quarters.destroy', $q->id) }}" method="POST" class="inline-block" onsubmit="return confirm('Remove quarter {{ $q->name }}?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="px-2 py-1 text-xs font-bold text-red-600 hover:text-red-800 hover:bg-red-50 rounded-lg transition" title="Delete Quarter">
                                    🗑️
                                </button>
                            </form>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="8" class="px-6 py-8 text-center text-gray-400">
                            No quarters registered yet. Click <strong>'+ Add Quarter'</strong> or <strong>'⚡ Auto-Generate 4 Quarters'</strong> to set up Q1–Q4 with calendar dates.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Fee Heads Catalog -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="p-6 border-b border-gray-100 flex justify-between items-center">
            <div>
                <h3 class="font-bold text-gray-900 text-base">Fee Heads &amp; Categorization</h3>
                <p class="text-xs text-gray-500">Ledger accounting buckets for tuition, transport, lab fees, deposits.</p>
            </div>
            <button type="button" @click="showHeadModal = true" class="text-xs font-bold text-blue-600 hover:underline">
                + Add Fee Head
            </button>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4 p-6">
            @forelse($feeHeads as $head)
            <div class="p-4 rounded-xl border border-gray-200 bg-gray-50/50 hover:bg-white transition shadow-sm space-y-2">
                <div class="flex items-center justify-between">
                    <span class="text-[10px] font-mono px-2 py-0.5 rounded bg-gray-200 text-gray-800 font-bold uppercase">{{ $head->code }}</span>
                    <span class="text-[10px] uppercase font-bold text-indigo-600">{{ $head->category }}</span>
                </div>
                <h4 class="text-sm font-bold text-gray-900">{{ $head->name }}</h4>
                <div class="text-[11px] text-gray-500 flex items-center justify-between pt-1 border-t border-gray-200">
                    <span>Tax: {{ $head->taxRate ? $head->taxRate->name : 'Exempt (0%)' }}</span>
                    <button type="button"
                            @click="openEditHead({{ $head->toJson() }})"
                            class="text-[11px] font-bold text-indigo-600 hover:text-indigo-800 hover:underline inline-flex items-center gap-0.5">
                        ✏️ Edit
                    </button>
                </div>
            </div>
            @empty
            <div class="col-span-4 text-center py-6 text-gray-400 text-xs">
                No fee heads registered. Click '+ New Fee Head' to create Tuition, Transport, or Lab fee heads.
            </div>
            @endforelse
        </div>
    </div>

    <!-- Modal 1: Create Fee Head -->
    <div x-show="showHeadModal" x-cloak class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl" @click.away="showHeadModal = false">
            <h3 class="text-base font-bold text-gray-900 mb-4">Register New Fee Head</h3>
            <form action="{{ route('tenant.finance.fee-heads.store') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-gray-700">Fee Head Name *</label>
                    <input type="text" name="name" required placeholder="e.g. Tuition Fee, School Transport, Lab Fee"
                           class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Code *</label>
                        <input type="text" name="code" required placeholder="TUIT, TRAN, LAB"
                               class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs uppercase font-mono outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Category *</label>
                        <select name="category" required class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none bg-white">
                            <option value="tuition">Tuition</option>
                            <option value="transport">Transport</option>
                            <option value="boarding">Boarding</option>
                            <option value="activity">Activity</option>
                            <option value="deposit">Deposit</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700">Applicable Tax Profile</label>
                    <select name="tax_rate_id" class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none bg-white">
                        <option value="">Tax Exempt / None (0%)</option>
                        @foreach($taxRates as $tax)
                            <option value="{{ $tax->id }}">{{ $tax->name }} ({{ number_format($tax->rate_bps / 100, 2) }}%)</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex items-center gap-2">
                    <label class="flex items-center gap-2 cursor-pointer text-xs text-gray-700">
                        <input type="checkbox" name="is_refundable" value="1" class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                        <span>Is Refundable Security Deposit</span>
                    </label>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="showHeadModal = false" class="px-4 py-2 text-xs font-semibold text-gray-600 bg-gray-100 rounded-lg">Cancel</button>
                    <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-lg shadow">Save Fee Head</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 2: Create Fee Structure Schedule -->
    <div x-show="showStructureModal" x-cloak class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-xl" @click.away="showStructureModal = false">
            <h3 class="text-base font-bold text-gray-900 mb-4">Create Fee Structure Schedule</h3>
            <form action="{{ route('tenant.finance.fee-structures.store') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-gray-700">Schedule Name *</label>
                    <input type="text" name="name" required placeholder="e.g. Q1 Tuition (Grade 10) or Annual Lab Fee"
                           class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Academic Session *</label>
                        <select name="academic_year_id" required class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none bg-white">
                            @foreach($academicYears as $year)
                                <option value="{{ $year->id }}" {{ $year->is_current ? 'selected' : '' }}>{{ $year->name }} {{ $year->is_current ? '(Current)' : '' }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Academic Quarter / Term (Optional)</label>
                        <select name="academic_quarter_id" class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none bg-white">
                            <option value="">None / Custom Billing Period</option>
                            @foreach($quarters as $q)
                                <option value="{{ $q->id }}">{{ $q->name }} ({{ $q->academicYear?->name }})</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Target Grade / Class</label>
                        <select name="school_class_id" class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none bg-white">
                            <option value="">All Classes (School-wide)</option>
                            @foreach($classes as $c)
                                <option value="{{ $c->id }}">{{ $c->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Fee Head *</label>
                        <select name="fee_head_id" required class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none bg-white">
                            @foreach($feeHeads as $head)
                                <option value="{{ $head->id }}">{{ $head->name }} ({{ $head->code }})</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Billing Cycle *</label>
                        <select name="billing_cycle" required class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none bg-white">
                            <option value="quarterly">Quarterly</option>
                            <option value="termly">Termly</option>
                            <option value="monthly">Monthly</option>
                            <option value="annual">Annual</option>
                            <option value="one_time">One-Time</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Amount ({{ $tenant->currencySymbol() }}) *</label>
                        <input type="number" step="0.01" min="0" name="amount_decimal" required placeholder="e.g. 12500.00"
                               class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none font-mono">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Due Date *</label>
                        <input type="date" name="due_date" required value="{{ date('Y-m-d', strtotime('+30 days')) }}"
                               class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Late Fine Rule (Optional)</label>
                        <select name="fine_rule_id" class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none bg-white">
                            <option value="">None (No Automated Fine)</option>
                            @foreach($fineRules as $fine)
                                <option value="{{ $fine->id }}">{{ $fine->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <label class="flex items-center gap-2 cursor-pointer text-xs text-gray-700">
                        <input type="checkbox" name="is_optional" value="1" class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                        <span>Optional Fee (e.g. Extra activity, excursion)</span>
                    </label>
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-gray-100">
                    <button type="button" @click="showStructureModal = false" class="px-4 py-2 text-xs font-semibold text-gray-600 bg-gray-100 rounded-lg">Cancel</button>
                    <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-lg shadow">Create Schedule</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 3: Bulk Invoices Generator -->
    <div x-show="showBulkModal" x-cloak class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl" @click.away="showBulkModal = false">
            <h3 class="text-base font-bold text-gray-900 mb-1">Generate Class Invoices</h3>
            <p class="text-xs text-gray-500 mb-4">Bills active enrolled students for the selected fee schedule.</p>
            <form action="{{ route('tenant.finance.bulk-invoices') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-gray-700">Select Fee Schedule *</label>
                    <select name="fee_structure_id" x-model="bulkStructureId" required class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none bg-white">
                        @foreach($structures as $st)
                            <option value="{{ $st->id }}">{{ $st->name }} ({{ \App\Support\MoneyFormatter::format($st->amount, $tenant) }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700">Target Class *</label>
                    <select name="school_class_id" x-model="bulkClassId" required class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none bg-white">
                        <option value="all">All Classes (School-wide)</option>
                        @foreach($classes as $c)
                            <option value="{{ $c->id }}">{{ $c->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700">Apply Standard Scholarship / Discount (Optional)</label>
                    <select name="discount_policy_id" class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none bg-white">
                        <option value="">None (Standard Base Tuition)</option>
                        @foreach($discountPolicies as $p)
                            <option value="{{ $p->id }}">{{ $p->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-gray-100">
                    <button type="button" @click="showBulkModal = false" class="px-4 py-2 text-xs font-semibold text-gray-600 bg-gray-100 rounded-lg">Cancel</button>
                    <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-lg shadow">Generate Invoices</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 4: Edit Fee Head -->
    <div x-show="showEditHeadModal" x-cloak class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl" @click.away="showEditHeadModal = false">
            <h3 class="text-base font-bold text-gray-900 mb-4">Edit Fee Head</h3>
            <form :action="editHead.action" method="POST" class="space-y-4">
                @csrf
                @method('PUT')
                <div>
                    <label class="block text-xs font-semibold text-gray-700">Fee Head Name *</label>
                    <input type="text" name="name" x-model="editHead.name" required
                           class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Code *</label>
                        <input type="text" name="code" x-model="editHead.code" required
                               class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs uppercase font-mono outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Category *</label>
                        <select name="category" x-model="editHead.category" required class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none bg-white">
                            <option value="tuition">Tuition</option>
                            <option value="transport">Transport</option>
                            <option value="boarding">Boarding</option>
                            <option value="activity">Activity</option>
                            <option value="deposit">Deposit</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700">Applicable Tax Profile</label>
                    <select name="tax_rate_id" x-model="editHead.tax_rate_id" class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none bg-white">
                        <option value="">Tax Exempt / None (0%)</option>
                        @foreach($taxRates as $tax)
                            <option value="{{ $tax->id }}">{{ $tax->name }} ({{ number_format($tax->rate_bps / 100, 2) }}%)</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex items-center gap-2">
                    <label class="flex items-center gap-2 cursor-pointer text-xs text-gray-700">
                        <input type="checkbox" name="is_refundable" value="1" x-model="editHead.is_refundable" class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                        <span>Is Refundable Security Deposit</span>
                    </label>
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-gray-100">
                    <button type="button" @click="showEditHeadModal = false" class="px-4 py-2 text-xs font-semibold text-gray-600 bg-gray-100 rounded-lg hover:bg-gray-200">Cancel</button>
                    <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-lg shadow">Update Fee Head</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 5: Edit Fee Structure Schedule -->
    <div x-show="showEditStructureModal" x-cloak class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-xl" @click.away="showEditStructureModal = false">
            <h3 class="text-base font-bold text-gray-900 mb-4">Edit Fee Structure Schedule</h3>
            <form :action="editStructure.action" method="POST" class="space-y-4">
                @csrf
                @method('PUT')
                <div>
                    <label class="block text-xs font-semibold text-gray-700">Schedule Name *</label>
                    <input type="text" name="name" x-model="editStructure.name" required
                           class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Academic Session *</label>
                        <select name="academic_year_id" x-model="editStructure.academic_year_id" required class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none bg-white">
                            @foreach($academicYears as $year)
                                <option value="{{ $year->id }}">{{ $year->name }} {{ $year->is_current ? '(Current)' : '' }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Academic Quarter / Term (Optional)</label>
                        <select name="academic_quarter_id" x-model="editStructure.academic_quarter_id" class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none bg-white">
                            <option value="">None / Custom Billing Period</option>
                            @foreach($quarters as $q)
                                <option value="{{ $q->id }}">{{ $q->name }} ({{ $q->academicYear?->name }})</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Target Grade / Class</label>
                        <select name="school_class_id" x-model="editStructure.school_class_id" class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none bg-white">
                            <option value="">All Classes (School-wide)</option>
                            @foreach($classes as $c)
                                <option value="{{ $c->id }}">{{ $c->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Fee Head *</label>
                        <select name="fee_head_id" x-model="editStructure.fee_head_id" required class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none bg-white">
                            @foreach($feeHeads as $head)
                                <option value="{{ $head->id }}">{{ $head->name }} ({{ $head->code }})</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Billing Cycle *</label>
                        <select name="billing_cycle" x-model="editStructure.billing_cycle" required class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none bg-white">
                            <option value="quarterly">Quarterly</option>
                            <option value="termly">Termly</option>
                            <option value="monthly">Monthly</option>
                            <option value="annual">Annual</option>
                            <option value="one_time">One-Time</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Amount ({{ $tenant->currencySymbol() }}) *</label>
                        <input type="number" step="0.01" min="0" name="amount_decimal" x-model="editStructure.amount_decimal" required
                               class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none font-mono">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Due Date *</label>
                        <input type="date" name="due_date" x-model="editStructure.due_date" required
                               class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Late Fine Rule (Optional)</label>
                        <select name="fine_rule_id" x-model="editStructure.fine_rule_id" class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none bg-white">
                            <option value="">None (No Automated Fine)</option>
                            @foreach($fineRules as $fine)
                                <option value="{{ $fine->id }}">{{ $fine->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <label class="flex items-center gap-2 cursor-pointer text-xs text-gray-700">
                        <input type="checkbox" name="is_optional" value="1" x-model="editStructure.is_optional" class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                        <span>Optional Fee (e.g. Extra activity, excursion)</span>
                    </label>
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-gray-100">
                    <button type="button" @click="showEditStructureModal = false" class="px-4 py-2 text-xs font-semibold text-gray-600 bg-gray-100 rounded-lg hover:bg-gray-200">Cancel</button>
                    <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-lg shadow">Update Schedule</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 6: Create Quarter Modal -->
    <div x-show="showQuarterModal" x-cloak class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl" @click.away="showQuarterModal = false">
            <div class="flex items-center justify-between mb-4 border-b border-gray-100 pb-3">
                <h3 class="text-base font-bold text-gray-900">Add Academic Quarter / Term</h3>
                <button type="button" @click="showQuarterModal = false" class="text-gray-400 hover:text-gray-600 font-bold text-lg">&times;</button>
            </div>
            <form action="{{ route('tenant.finance.quarters.store') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-gray-700">Quarter / Term Name *</label>
                    <input type="text" name="name" required placeholder="e.g. Quarter 1 (Apr - Jun) or Term 1"
                           class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Academic Session *</label>
                        <select name="academic_year_id" required class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none bg-white">
                            @foreach($academicYears as $year)
                                <option value="{{ $year->id }}" {{ $year->is_current ? 'selected' : '' }}>{{ $year->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Quarter Code</label>
                        <input type="text" name="code" placeholder="Q1, Q2, T1"
                               class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs font-mono uppercase outline-none">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Start Date *</label>
                        <input type="date" name="start_date" required class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">End Date *</label>
                        <input type="date" name="end_date" required class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700">Default Due Date (Optional)</label>
                    <input type="date" name="due_date" class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                    <p class="text-[11px] text-gray-400 mt-1">Fee schedules linked to this quarter will default to this payment deadline.</p>
                </div>
                <div class="flex items-center gap-2">
                    <label class="flex items-center gap-2 cursor-pointer text-xs text-gray-700">
                        <input type="checkbox" name="is_active" value="1" checked class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                        <span>Quarter is Active for Billing</span>
                    </label>
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-gray-100">
                    <button type="button" @click="showQuarterModal = false" class="px-4 py-2 text-xs font-semibold text-gray-600 bg-gray-100 rounded-lg hover:bg-gray-200">Cancel</button>
                    <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 rounded-lg shadow">Save Quarter</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 7: Edit Quarter Dates Modal -->
    <div x-show="showEditQuarterModal" x-cloak class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl" @click.away="showEditQuarterModal = false">
            <div class="flex items-center justify-between mb-4 border-b border-gray-100 pb-3">
                <h3 class="text-base font-bold text-gray-900">Edit Quarter Dates &amp; Settings</h3>
                <button type="button" @click="showEditQuarterModal = false" class="text-gray-400 hover:text-gray-600 font-bold text-lg">&times;</button>
            </div>
            <form :action="editQuarter.action" method="POST" class="space-y-4">
                @csrf
                @method('PUT')
                <div>
                    <label class="block text-xs font-semibold text-gray-700">Quarter / Term Name *</label>
                    <input type="text" name="name" x-model="editQuarter.name" required
                           class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Academic Session *</label>
                        <select name="academic_year_id" x-model="editQuarter.academic_year_id" required class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none bg-white">
                            @foreach($academicYears as $year)
                                <option value="{{ $year->id }}">{{ $year->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Quarter Code</label>
                        <input type="text" name="code" x-model="editQuarter.code" placeholder="Q1, Q2, T1"
                               class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs font-mono uppercase outline-none">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Start Date *</label>
                        <input type="date" name="start_date" x-model="editQuarter.start_date" required class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">End Date *</label>
                        <input type="date" name="end_date" x-model="editQuarter.end_date" required class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700">Default Due Date</label>
                    <input type="date" name="due_date" x-model="editQuarter.due_date" class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                </div>
                <div class="flex items-center gap-2">
                    <label class="flex items-center gap-2 cursor-pointer text-xs text-gray-700">
                        <input type="checkbox" name="is_active" value="1" x-model="editQuarter.is_active" class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                        <span>Quarter is Active</span>
                    </label>
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-gray-100">
                    <button type="button" @click="showEditQuarterModal = false" class="px-4 py-2 text-xs font-semibold text-gray-600 bg-gray-100 rounded-lg hover:bg-gray-200">Cancel</button>
                    <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 rounded-lg shadow">Update Quarter</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 8: Assign Fee Schedule to Single Student Modal -->
    <div x-show="showStudentAssignModal" x-cloak class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl" @click.away="showStudentAssignModal = false">
            <div class="flex items-center justify-between mb-4 border-b border-gray-100 pb-3">
                <div>
                    <h3 class="text-base font-bold text-gray-900">Assign Fee to Single Student</h3>
                    <p class="text-xs text-gray-500">Assign a specific fee structure schedule to an individual student.</p>
                </div>
                <button type="button" @click="showStudentAssignModal = false" class="text-gray-400 hover:text-gray-600 font-bold text-lg">&times;</button>
            </div>
            <form action="{{ route('tenant.finance.assign-student-fee') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-gray-700">Select Student *</label>
                    <select name="student_id" x-model="assignStudentId" required class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none bg-white font-medium">
                        @foreach($students as $stChild)
                            <option value="{{ $stChild->id }}">
                                {{ $stChild->full_name }} ({{ $stChild->admission_number }}) — {{ $stChild->currentEnrollment?->schoolClass?->name ?? 'Unassigned' }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-700">Select Fee Schedule *</label>
                    <select name="fee_structure_id" x-model="assignStructureId" required class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none bg-white font-medium">
                        @foreach($structures as $st)
                            <option value="{{ $st->id }}">
                                {{ $st->name }} ({{ \App\Support\MoneyFormatter::format($st->amount, $tenant) }}) — {{ $st->feeHead?->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-700">Scholarship / Discount Policy (Optional)</label>
                    <select name="discount_policy_id" class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none bg-white">
                        <option value="">None (Standard Base Tuition)</option>
                        @foreach($discountPolicies as $p)
                            <option value="{{ $p->id }}">{{ $p->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-700">Custom Due Date (Optional Override)</label>
                    <input type="date" name="due_date" class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                    <p class="text-[11px] text-gray-400 mt-1">Leave empty to use schedule's standard due date.</p>
                </div>

                <div class="flex justify-end gap-2 pt-2 border-t border-gray-100">
                    <button type="button" @click="showStudentAssignModal = false" class="px-4 py-2 text-xs font-semibold text-gray-600 bg-gray-100 rounded-lg hover:bg-gray-200">Cancel</button>
                    <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-purple-600 hover:bg-purple-700 rounded-lg shadow">Assign Fee</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
