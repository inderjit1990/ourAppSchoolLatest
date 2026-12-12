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
    showApplyQuarterModal: false,
    applyQuarterId: '',
    applyQuarterName: '',
    applyQuarterClassId: 'all',
    applyQuarterClassName: '',
    openApplyQuarter(quarterId, classId, quarterName, className) {
        this.applyQuarterId = quarterId;
        this.applyQuarterClassId = classId;
        this.applyQuarterName = quarterName;
        this.applyQuarterClassName = className;
        this.showApplyQuarterModal = true;
    },
    bulkStructureId: '{{ $structures->first()?->id ?? '' }}',
    bulkClassId: 'all',
    assignStructureId: '{{ $structures->first()?->id ?? '' }}',
    assignStudentId: '{{ $students->first()?->id ?? '' }}',
    assignedMap: {{ json_encode($assignedMap ?? []) }},
    isAssigned(studentId, structureId) {
        if (!studentId || !structureId) return false;
        return (this.assignedMap[studentId] || []).includes(structureId);
    },
    openAssignToStudent(structureId) {
        if (structureId) {
            this.assignStructureId = structureId;
        }
        this.showStudentAssignModal = true;
    },
    newStructure: {
        name: '',
        academic_quarter_id: '',
        fee_head_id: '{{ $feeHeads->first()?->id ?? '' }}',
        school_class_id: '',
        is_admission_fee: false,
        is_one_time: false,
        userHasTypedCustomName: false,
        onFeeHeadChange(e) {
            let selectedText = e.target.options[e.target.selectedIndex]?.text || '';
            let cleanHeadName = selectedText.replace(/\s*\([^)]*\)\s*$/, '').trim();
            if (!this.userHasTypedCustomName && cleanHeadName) {
                this.name = cleanHeadName;
            }
        }
    },
    editHead: {
        id: '',
        name: '',
        type: 'fee',
        code: '',
        category: '',
        tax_rate_id: '',
        is_refundable: false,
        action: ''
    },
    openEditHead(head) {
        this.editHead.id = head.id;
        this.editHead.name = head.name;
        this.editHead.type = head.type || 'fee';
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
        is_admission_fee: false,
        is_one_time: false,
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
        this.editStructure.is_admission_fee = !!st.is_admission_fee;
        this.editStructure.is_one_time = !!(st.is_one_time || st.is_admission_fee);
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
        fine_rule_id: '',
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
        this.editQuarter.fine_rule_id = q.fine_rule_id || '';
        this.editQuarter.is_active = !!q.is_active;
        this.editQuarter.action = '{{ url('/finance/quarters') }}/' + q.id;
        this.showEditQuarterModal = true;
    }
}">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">Fee Structures</h1>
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

    @if (session('error'))
        <div class="p-4 bg-red-50 border border-red-200 rounded-xl text-sm text-red-700 font-semibold">
            ⚠️ {{ session('error') }}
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
    <div style="display: none;" class="bg-gradient-to-r from-blue-900 to-indigo-900 text-white rounded-2xl p-6 sm:p-8 shadow-sm flex flex-col md:flex-row justify-between items-start md:items-center gap-6">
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

    <!-- Active Fee Structures Section (Grouped by Class & Quarter) -->
    <div class="space-y-6">
        <div class="flex items-center justify-between">
            <div>
                <h3 class="font-bold text-gray-900 text-lg">Active Fee Schedules</h3>
                <p class="text-xs text-gray-500">Grouped by Class and Quarter with one-click actions to apply all quarter fees to students.</p>
            </div>
            <span class="text-xs font-bold text-gray-500 bg-gray-100 px-3 py-1 rounded-full border border-gray-200">
                {{ $structures->count() }} Total Schedules
            </span>
        </div>

        @php
            $hasAnyStructures = false;
            foreach ($groupedStructures as $classData) {
                if (!empty($classData['quarters'])) {
                    $hasAnyStructures = true;
                    break;
                }
            }
        @endphp

        @if(!$hasAnyStructures)
            <div class="bg-white rounded-2xl border border-gray-200 p-8 text-center text-gray-400">
                <span class="text-2xl block mb-2">📋</span>
                <p class="text-sm font-semibold text-gray-600">No fee structures created yet.</p>
                <p class="text-xs text-gray-400 mt-1">Click '+ Create Fee Structure' above to schedule quarterly tuition or admission fees.</p>
            </div>
        @else
            @foreach($groupedStructures as $classKey => $classData)
                @if(!empty($classData['quarters']))
                    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden space-y-4">
                        <!-- Class Header Bar -->
                        <div class="bg-gradient-to-r from-gray-50 to-blue-50/50 px-6 py-4 border-b border-gray-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div class="flex items-center gap-2.5">
                                <span class="w-8 h-8 rounded-xl bg-blue-600 text-white font-extrabold text-xs flex items-center justify-center shadow-xs">
                                    {{ $classData['class_id'] === 'all' ? '🌐' : '🏫' }}
                                </span>
                                <div>
                                    <h4 class="font-extrabold text-gray-900 text-base flex items-center gap-2">
                                        <span>{{ $classData['class_name'] }}</span>
                                    </h4>
                                    <p class="text-[11px] text-gray-500">
                                        {{ count($classData['quarters']) }} Quarter/Billing Section(s) configured
                                    </p>
                                </div>
                            </div>
                            <div class="flex items-center gap-2">
                                <button type="button"
                                        @click="bulkClassId = '{{ $classData['class_id'] }}'; showBulkModal = true"
                                        class="px-3 py-1.5 text-xs font-bold text-blue-700 bg-white hover:bg-blue-50 border border-blue-200 rounded-xl shadow-xs transition">
                                    ⚡ Class Bulk Invoices
                                </button>
                            </div>
                        </div>

                        <!-- Quarter Sub-Sections inside this Class -->
                        <div class="p-5 space-y-5">
                            @foreach($classData['quarters'] as $qKey => $qData)
                                <div class="rounded-xl border border-gray-200 bg-white overflow-hidden shadow-xs">
                                    <!-- Quarter Sub-Header with 1-Button Action -->
                                    <div class="bg-gray-50/90 px-4 py-3 border-b border-gray-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="font-extrabold text-gray-800 text-xs sm:text-sm">
                                                {{ $qData['quarter_name'] }}
                                            </span>
                                            @if($qData['quarter_code'])
                                                <span class="px-1.5 py-0.5 rounded text-[10px] font-mono font-bold bg-indigo-50 text-indigo-700 border border-indigo-200 uppercase">
                                                    {{ $qData['quarter_code'] }}
                                                </span>
                                            @endif
                                            @if($qData['due_date'])
                                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-gray-100 text-gray-700 border border-gray-200">
                                                    Due: {{ $qData['due_date']->format('M d, Y') }}
                                                </span>
                                            @endif
                                            @if($qData['fine_rule'])
                                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-50 text-amber-800 border border-amber-200">
                                                    Late Fine: {{ $qData['fine_rule']->name }}
                                                </span>
                                            @endif
                                            <span class="text-[11px] text-gray-400 font-medium">
                                                • {{ $qData['structures']->count() }} Schedule(s)
                                                • Total: <strong class="font-mono text-gray-900">{{ \App\Support\MoneyFormatter::format($qData['total_amount'], $tenant) }}</strong>
                                            </span>
                                        </div>

                                        <div class="flex items-center gap-2">
                                            @if($qData['quarter_id'])
                                                <button type="button"
                                                        @click="openApplyQuarter('{{ $qData['quarter_id'] }}', '{{ $classData['class_id'] }}', '{{ addslashes($qData['quarter_name']) }}', '{{ addslashes($classData['class_name']) }}')"
                                                        class="px-3.5 py-1.5 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 rounded-xl shadow-xs transition inline-flex items-center gap-1.5 whitespace-nowrap">
                                                    <span>⚡</span>
                                                    <span>Apply {{ $qData['quarter_name'] }} Fees to {{ $classData['class_id'] === 'all' ? 'All Classes' : $classData['class_name'] }}</span>
                                                </button>
                                            @endif
                                        </div>
                                    </div>

                                    <!-- Table of Fee Schedules in this Quarter -->
                                    <div class="overflow-x-auto">
                                        <table class="w-full text-left text-xs text-gray-600">
                                            <thead class="bg-gray-50/50 uppercase font-bold text-gray-500 border-b border-gray-200 text-[11px]">
                                                <tr>
                                                    <th class="px-4 py-2.5">Fee Component</th>
                                                    <th class="px-4 py-2.5">Category</th>
                                                    <th class="px-4 py-2.5">Cycle</th>
                                                    <th class="px-4 py-2.5 font-mono text-right">Base Amount</th>
                                                    <th class="px-4 py-2.5">Effective Due Date</th>
                                                    <th class="px-4 py-2.5">Late Fine Rule</th>
                                                    <th class="px-4 py-2.5 text-right">Actions</th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-gray-100">
                                                @foreach($qData['structures'] as $st)
                                                <tr class="hover:bg-gray-50/70 transition">
                                                    <td class="px-4 py-2.5 font-bold text-gray-900">
                                                        <div class="flex items-center gap-1.5 flex-wrap">
                                                            <span>{{ $st->feeHead?->name ?? $st->name }}</span>
                                                            @if($st->name && $st->feeHead && $st->name !== $st->feeHead->name)
                                                                <span class="text-[11px] font-normal text-gray-500">({{ $st->name }})</span>
                                                            @endif
                                                            @if($st->is_one_time || $st->is_admission_fee)
                                                                <span class="px-1.5 py-0.2 rounded text-[10px] font-bold uppercase bg-amber-100 text-amber-800 border border-amber-300">
                                                                    📌 One-Time
                                                                </span>
                                                            @endif
                                                            @if($st->is_optional)
                                                                <span class="px-1.5 py-0.2 rounded text-[10px] font-semibold bg-gray-100 text-gray-600">
                                                                    Optional
                                                                </span>
                                                            @endif
                                                        </div>
                                                        <div class="text-[10px] font-mono text-gray-400 mt-0.5">
                                                            Code: {{ $st->feeHead?->code ?? '—' }}
                                                            @if($st->schoolClass)
                                                                &bull; Target: {{ $st->schoolClass->name }}
                                                            @else
                                                                &bull; Target: All Classes
                                                            @endif
                                                        </div>
                                                    </td>
                                                    <td class="px-4 py-2.5">
                                                        <span class="capitalize px-2 py-0.5 rounded text-[10px] font-bold bg-gray-100 text-gray-700">
                                                            {{ $st->feeHead?->category ?? 'General' }}
                                                        </span>
                                                    </td>
                                                    <td class="px-4 py-2.5 capitalize">{{ str_replace('_', ' ', $st->billing_cycle) }}</td>
                                                    <td class="px-4 py-2.5 font-bold font-mono text-gray-900 text-right">
                                                        {{ \App\Support\MoneyFormatter::format($st->amount, $tenant) }}
                                                    </td>
                                                    <td class="px-4 py-2.5 font-mono text-gray-700 whitespace-nowrap">
                                                        @if($st->effective_due_date)
                                                            {{ $st->effective_due_date->format('M d, Y') }}
                                                            @if($st->academicQuarter && !$st->due_date)
                                                                <span class="text-[10px] text-indigo-600 block">(From Quarter)</span>
                                                            @endif
                                                        @else
                                                            —
                                                        @endif
                                                    </td>
                                                    <td class="px-4 py-2.5 text-gray-600">
                                                        @if($st->effective_fine_rule)
                                                            <span class="font-medium">{{ $st->effective_fine_rule->name }}</span>
                                                            @if($st->academicQuarter?->fineRule && !$st->fine_rule_id)
                                                                <span class="text-[10px] text-indigo-600 block">(From Quarter)</span>
                                                            @endif
                                                        @else
                                                            <span class="text-gray-400">None</span>
                                                        @endif
                                                    </td>
                                                    <td class="px-4 py-2.5 text-right whitespace-nowrap space-x-1">
                                                        <button type="button"
                                                                @click="openEditStructure({{ $st->toJson() }}, '{{ number_format($st->amount / (10 ** $tenant->currencyMinorUnits()), 2, '.', '') }}', '{{ $st->due_date?->format('Y-m-d') ?? '' }}')"
                                                                class="px-2 py-1 text-xs font-bold text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-lg border border-gray-200 transition inline-flex items-center gap-1"
                                                                title="Edit Fee Schedule">
                                                            ✏️ Edit
                                                        </button>
                                                        <button type="button"
                                                                @click="openAssignToStudent('{{ $st->id }}')"
                                                                class="px-2 py-1 text-xs font-bold text-purple-700 bg-purple-50 hover:bg-purple-100 rounded-lg border border-purple-200 transition inline-flex items-center gap-1"
                                                                title="Assign this fee schedule to a single student">
                                                            👤 To Student
                                                        </button>
                                                        <button type="button"
                                                                @click="bulkStructureId = '{{ $st->id }}'; bulkClassId = '{{ $st->school_class_id ?? 'all' }}'; showBulkModal = true"
                                                                class="px-2 py-1 text-xs font-bold text-blue-700 bg-blue-50 hover:bg-blue-100 rounded-lg border border-blue-200 transition inline-flex items-center gap-1"
                                                                title="Assign to all students in class">
                                                            ⚡ Class Bulk
                                                        </button>
                                                    </td>
                                                </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            @endforeach
        @endif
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
                    Define billing quarters with calendar start dates, end dates, payment deadlines, and quarter-wide late fine rules.
                </p>
            </div>
            <div class="flex items-center gap-2" x-data="{ showPresetDropdown: false }">
                <div class="relative">
                    <button type="button" @click="showPresetDropdown = !showPresetDropdown"
                            class="px-3.5 py-1.5 text-xs font-bold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 rounded-xl shadow-xs transition inline-flex items-center gap-1.5">
                        <span>⚡ Auto-Generate Billing Periods</span>
                        <span class="text-[10px]">▼</span>
                    </button>
                    <div x-show="showPresetDropdown" @click.away="showPresetDropdown = false" x-cloak
                         class="absolute right-0 mt-2 w-72 bg-white rounded-2xl shadow-xl border border-gray-200 py-2 z-30 text-left">
                        <div class="px-3 py-1 text-[10px] font-bold uppercase text-gray-400">Select Academic Board System:</div>
                        <form action="{{ route('tenant.finance.quarters.generate-defaults') }}" method="POST">
                            @csrf
                            <input type="hidden" name="period_type" value="quarters">
                            <button type="submit" class="w-full text-left px-3.5 py-2 text-xs hover:bg-indigo-50/70 flex items-center justify-between transition">
                                <div>
                                    <div class="font-bold text-gray-800">4 Quarters (Q1 – Q4)</div>
                                    <div class="text-[10px] text-gray-500">CBSE, ICSE, Indian State Boards</div>
                                </div>
                                <span class="text-xs">🇮🇳</span>
                            </button>
                        </form>
                        <form action="{{ route('tenant.finance.quarters.generate-defaults') }}" method="POST">
                            @csrf
                            <input type="hidden" name="period_type" value="terms">
                            <button type="submit" class="w-full text-left px-3.5 py-2 text-xs hover:bg-indigo-50/70 flex items-center justify-between border-t border-gray-100 transition">
                                <div>
                                    <div class="font-bold text-gray-800">3 Terms (Term 1 – 3)</div>
                                    <div class="text-[10px] text-gray-500">Cambridge, IB, British, Gulf / UAE</div>
                                </div>
                                <span class="text-xs">🌍</span>
                            </button>
                        </form>
                        <form action="{{ route('tenant.finance.quarters.generate-defaults') }}" method="POST">
                            @csrf
                            <input type="hidden" name="period_type" value="semesters">
                            <button type="submit" class="w-full text-left px-3.5 py-2 text-xs hover:bg-indigo-50/70 flex items-center justify-between border-t border-gray-100 transition">
                                <div>
                                    <div class="font-bold text-gray-800">2 Semesters (Sem 1 &amp; 2)</div>
                                    <div class="text-[10px] text-gray-500">American &amp; Collegiate System</div>
                                </div>
                                <span class="text-xs">🎓</span>
                            </button>
                        </form>
                        <form action="{{ route('tenant.finance.quarters.generate-defaults') }}" method="POST">
                            @csrf
                            <input type="hidden" name="period_type" value="annual">
                            <button type="submit" class="w-full text-left px-3.5 py-2 text-xs hover:bg-indigo-50/70 flex items-center justify-between border-t border-gray-100 transition">
                                <div>
                                    <div class="font-bold text-gray-800">Annual Session (1 Period)</div>
                                    <div class="text-[10px] text-gray-500">Single annual fee cycle</div>
                                </div>
                                <span class="text-xs">📅</span>
                            </button>
                        </form>
                    </div>
                </div>
                <button type="button" @click="showQuarterModal = true" class="px-3.5 py-1.5 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 rounded-xl shadow-xs transition">
                    + Add Custom Period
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
                        <th class="px-6 py-3.5">Quarter Fine Rule</th>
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
                        <td class="px-6 py-3.5 text-gray-600">
                            {{ $q->fineRule?->name ?? 'None' }}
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
                                ✏️ Edit Dates &amp; Fine
                            </button>
                            <form action="{{ route('tenant.finance.quarters.destroy', $q->id) }}" method="POST" class="inline-block" onsubmit="return confirm('⚠️ Important: Deleting quarter \'{{ addslashes($q->name) }}\' may affect linked fee schedules and due dates. Are you sure you want to continue?');">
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
                        <td colspan="9" class="px-6 py-8 text-center text-gray-400">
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
                <h3 class="font-bold text-gray-900 text-base">Fee Heads &amp; Fine Types</h3>
                <p class="text-xs text-gray-500">Institutional fee accounting buckets and late penalty fine heads.</p>
            </div>
            <button type="button" @click="showHeadModal = true" class="text-xs font-bold text-blue-600 hover:underline">
                + Add Fee Head
            </button>
        </div>

        <div class="p-6 space-y-6">
            <!-- 1. Standard Fee Heads -->
            <div>
                <div class="flex items-center gap-2 mb-3">
                    <span class="text-xs font-extrabold uppercase tracking-wider text-gray-700">📚 Standard Fee Heads</span>
                    <span class="text-[11px] text-gray-400">({{ $feeHeads->where('type', '!=', 'fine')->count() }})</span>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
                    @forelse($feeHeads->where('type', '!=', 'fine') as $head)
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
                    <div class="col-span-4 text-center py-4 text-gray-400 text-xs">
                        No standard fee heads registered.
                    </div>
                    @endforelse
                </div>
            </div>

            <!-- 2. Late Fee & Fines Catalog -->
            <div class="border-t border-gray-100 pt-5">
                <div class="flex items-center justify-between mb-3">
                    <div class="flex items-center gap-2">
                        <span class="text-xs font-extrabold uppercase tracking-wider text-amber-800">⚠️ Late Fees &amp; Fines Catalog</span>
                        <span class="text-[11px] text-gray-400">({{ $feeHeads->where('type', 'fine')->count() }})</span>
                    </div>
                    <span class="text-[10px] text-amber-700 bg-amber-50 border border-amber-200 px-2 py-0.5 rounded-full font-bold">
                        Collected as separate fee items upon payment
                    </span>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
                    @forelse($feeHeads->where('type', 'fine') as $head)
                    <div class="p-4 rounded-xl border border-amber-200 bg-amber-50/40 hover:bg-white transition shadow-sm space-y-2">
                        <div class="flex items-center justify-between">
                            <span class="text-[10px] font-mono px-2 py-0.5 rounded bg-amber-200 text-amber-900 font-bold uppercase">{{ $head->code }}</span>
                            <span class="text-[10px] uppercase font-bold text-rose-600">FINE</span>
                        </div>
                        <h4 class="text-sm font-bold text-gray-900">{{ $head->name }}</h4>
                        <div class="text-[11px] text-gray-500 flex items-center justify-between pt-1 border-t border-amber-100">
                            <span>Tax: {{ $head->taxRate ? $head->taxRate->name : 'Exempt (0%)' }}</span>
                            <button type="button"
                                    @click="openEditHead({{ $head->toJson() }})"
                                    class="text-[11px] font-bold text-amber-700 hover:text-amber-900 hover:underline inline-flex items-center gap-0.5">
                                ✏️ Edit
                            </button>
                        </div>
                    </div>
                    @empty
                    <div class="col-span-4 text-center py-4 text-gray-400 text-xs">
                        No fine heads registered. Click '+ Add Fee Head' and select type 'Fine / Penalty' to configure Late Fee Fines or Library Fines.
                    </div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <!-- Modal 1: Create Fee Head -->
    <div x-show="showHeadModal" x-cloak class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl" @click.away="showHeadModal = false">
            <h3 class="text-base font-bold text-gray-900 mb-4">Register New Fee Head</h3>
            <form action="{{ route('tenant.finance.fee-heads.store') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-gray-700">Fee Head / Fine Name *</label>
                    <input type="text" name="name" required placeholder="e.g. Tuition Fee, Late Fee Fine, Library Fine"
                           class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Fee Head Type *</label>
                        <select name="type" required class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none bg-white font-medium">
                            <option value="fee">🏷️ Standard Fee</option>
                            <option value="fine">⚠️ Fine / Penalty</option>
                            <option value="other">📦 Other Charge</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Category *</label>
                        <select name="category" required class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none bg-white">
                            <option value="tuition">Tuition</option>
                            <option value="transport">Transport</option>
                            <option value="boarding">Boarding</option>
                            <option value="activity">Activity</option>
                            <option value="deposit">Deposit</option>
                            <option value="other">Other / Fine</option>
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Code *</label>
                        <input type="text" name="code" required placeholder="TUIT, TRAN, LAB, LATE-FINE"
                               class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs uppercase font-mono outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Tax Profile</label>
                        <select name="tax_rate_id" class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none bg-white">
                            <option value="">Tax Exempt (0%)</option>
                            @foreach($taxRates as $tax)
                                <option value="{{ $tax->id }}">{{ $tax->name }} ({{ number_format($tax->rate_bps / 100, 2) }}%)</option>
                            @endforeach
                        </select>
                    </div>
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
        <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-xl max-h-[90vh] overflow-y-auto" @click.away="showStructureModal = false">
            <h3 class="text-base font-bold text-gray-900 mb-4">Create Fee Structure Schedule</h3>
            <form action="{{ route('tenant.finance.fee-structures.store') }}" method="POST" class="space-y-4">
                @csrf

                <!-- Target Class & Fee Head -->
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Target Grade / Class</label>
                        <select name="school_class_id" x-model="newStructure.school_class_id" class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none bg-white">
                            <option value="">All Classes (School-wide)</option>
                            @foreach($classes as $c)
                                <option value="{{ $c->id }}">{{ $c->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Fee Head *</label>
                        <select name="fee_head_id" x-model="newStructure.fee_head_id" @change="newStructure.onFeeHeadChange($event)" required class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none bg-white">
                            <option value="">Select Fee Head</option>
                            @foreach($feeHeads as $head)
                                <option value="{{ $head->id }}">{{ $head->name }} ({{ $head->code }})</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <!-- Academic Session & Quarter/Term -->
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
                        <label class="block text-xs font-semibold text-gray-700">Academic Quarter / Term</label>
                        <select name="academic_quarter_id" x-model="newStructure.academic_quarter_id" class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none bg-white font-medium">
                            <option value="">None / Custom Billing Period</option>
                            @foreach($quarters as $q)
                                <option value="{{ $q->id }}">
                                    📅 {{ $q->name }} (Due: {{ $q->due_date ? $q->due_date->format('M d, Y') : 'Period End' }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <!-- Info banner when Quarter/Term is selected -->
                <div x-show="newStructure.academic_quarter_id" class="p-3 bg-indigo-50 border border-indigo-200 rounded-xl text-xs text-indigo-900 space-y-1">
                    <div class="font-bold flex items-center gap-1.5">
                        <span>⚡ Period-Linked Schedule</span>
                    </div>
                    <p class="text-[11px] text-indigo-700">
                        Billing cycle is set to <strong>Quarterly / Termly</strong>. The payment due date and late fine rule are inherited directly from the selected quarter's settings.
                    </p>
                </div>

                <!-- Checkbox for One-Time Fee (Charge once per student for this fee head) -->
                <div x-show="!newStructure.academic_quarter_id" class="p-3 bg-amber-50/70 border border-amber-200 rounded-xl space-y-1">
                    <label class="flex items-center gap-2 cursor-pointer text-xs text-amber-900 font-bold">
                        <input type="checkbox" name="is_one_time" value="1" x-model="newStructure.is_one_time" class="rounded border-amber-300 text-amber-600 focus:ring-amber-500">
                        <span>📌 One-Time Fee (Charge once per student for this fee head)</span>
                    </label>
                    <p class="text-[11px] text-amber-700 pl-6">
                        When checked, this fee is billed only once for the selected fee head (e.g. Admission, Security Deposit, Uniform). Existing students who already have this fee will be skipped.
                    </p>
                </div>

                <!-- Amount & Billing Cycle (Billing cycle only needed if no quarter selected) -->
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Amount ({{ $tenant->currencySymbol() }}) *</label>
                        <input type="number" step="0.01" min="0" name="amount_decimal" required placeholder="e.g. 12500.00"
                               class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none font-mono">
                    </div>
                    <div x-show="!newStructure.academic_quarter_id && !newStructure.is_one_time">
                        <label class="block text-xs font-semibold text-gray-700">Billing Cycle *</label>
                        <select name="billing_cycle" class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none bg-white">
                            <option value="one_time">One-Time</option>
                            <option value="monthly">Monthly</option>
                            <option value="quarterly">Quarterly</option>
                            <option value="termly">Termly</option>
                            <option value="annual">Annual</option>
                        </select>
                    </div>
                    <div x-show="!newStructure.academic_quarter_id && newStructure.is_one_time" class="flex flex-col justify-center">
                        <span class="block text-xs font-semibold text-gray-500">Billing Cycle</span>
                        <span class="text-xs font-bold text-amber-800 bg-amber-50 px-2.5 py-1.5 rounded-xl border border-amber-200 mt-1">One-Time Fee</span>
                    </div>
                </div>

                <!-- Schedule Name (Optional — Auto-filled from Fee Head) -->
                <div>
                    <div class="flex items-center justify-between">
                        <label class="block text-xs font-semibold text-gray-700">Schedule Name <span class="text-gray-400 font-normal">(Optional)</span></label>
                        <span class="text-[10px] text-gray-400">Defaults to Fee Head name</span>
                    </div>
                    <input type="text" name="name" x-model="newStructure.name" @input="newStructure.userHasTypedCustomName = true"
                           placeholder="Leave empty to use Fee Head name (no extra details needed)"
                           class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                </div>

                <!-- Due Date & Late Fine Rule (Only needed if no quarter selected) -->
                <div class="grid grid-cols-2 gap-3" x-show="!newStructure.academic_quarter_id">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Due Date *</label>
                        <input type="date" name="due_date" value="{{ date('Y-m-d', strtotime('+30 days')) }}"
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
            <p class="text-xs text-gray-500 mb-4">Bills active enrolled students for the selected fee schedule. Duplicate assignments are automatically prevented.</p>
            <form action="{{ route('tenant.finance.bulk-invoices') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-gray-700">Select Fee Schedule *</label>
                    <select name="fee_structure_id" x-model="bulkStructureId" required class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none bg-white">
                        @foreach($structures as $st)
                            <option value="{{ $st->id }}">
                                {{ $st->name }} ({{ \App\Support\MoneyFormatter::format($st->amount, $tenant) }})
                                @if($st->is_one_time || $st->is_admission_fee) — [One-Time Fee] @endif
                            </option>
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
                <div class="p-3 bg-amber-50/70 border border-amber-200 rounded-xl space-y-1">
                    <label class="flex items-center gap-2 cursor-pointer text-xs text-amber-900 font-bold">
                        <input type="checkbox" name="force_reapply" value="1" class="rounded border-amber-300 text-amber-600 focus:ring-amber-500">
                        <span>🔄 Re-apply to all students even if already assigned</span>
                    </label>
                    <p class="text-[11px] text-amber-700 pl-6">
                        If selected, students who already have this fee schedule will have their unpaid invoices refreshed/updated to the latest amounts.
                    </p>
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
                    <label class="block text-xs font-semibold text-gray-700">Fee Head / Fine Name *</label>
                    <input type="text" name="name" x-model="editHead.name" required
                           class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Fee Head Type *</label>
                        <select name="type" x-model="editHead.type" required class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none bg-white font-medium">
                            <option value="fee">🏷️ Standard Fee</option>
                            <option value="fine">⚠️ Fine / Penalty</option>
                            <option value="other">📦 Other Charge</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Category *</label>
                        <select name="category" x-model="editHead.category" required class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none bg-white">
                            <option value="tuition">Tuition</option>
                            <option value="transport">Transport</option>
                            <option value="boarding">Boarding</option>
                            <option value="activity">Activity</option>
                            <option value="deposit">Deposit</option>
                            <option value="other">Other / Fine</option>
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Code *</label>
                        <input type="text" name="code" x-model="editHead.code" required
                               class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs uppercase font-mono outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Tax Profile</label>
                        <select name="tax_rate_id" x-model="editHead.tax_rate_id" class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none bg-white">
                            <option value="">Tax Exempt (0%)</option>
                            @foreach($taxRates as $tax)
                                <option value="{{ $tax->id }}">{{ $tax->name }} ({{ number_format($tax->rate_bps / 100, 2) }}%)</option>
                            @endforeach
                        </select>
                    </div>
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
        <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-xl max-h-[90vh] overflow-y-auto" @click.away="showEditStructureModal = false">
            <h3 class="text-base font-bold text-gray-900 mb-4">Edit Fee Structure Schedule</h3>
            <form :action="editStructure.action" method="POST" class="space-y-4">
                @csrf
                @method('PUT')

                <!-- Target Class & Fee Head -->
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

                <!-- Academic Session & Quarter/Term -->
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
                        <label class="block text-xs font-semibold text-gray-700">Academic Quarter / Term</label>
                        <select name="academic_quarter_id" x-model="editStructure.academic_quarter_id" class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none bg-white font-medium">
                            <option value="">None / Custom Billing Period</option>
                            @foreach($quarters as $q)
                                <option value="{{ $q->id }}">{{ $q->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <!-- Info banner when Quarter is selected in Edit Modal -->
                <div x-show="editStructure.academic_quarter_id" class="p-3 bg-indigo-50 border border-indigo-200 rounded-xl text-xs text-indigo-900 space-y-1">
                    <div class="font-bold flex items-center gap-1.5">
                        <span>⚡ Period-Linked Schedule</span>
                    </div>
                    <p class="text-[11px] text-indigo-700">
                        Billing cycle is set to <strong>Quarterly / Termly</strong>. The payment due date and late fine rule are inherited directly from the selected quarter.
                    </p>
                </div>

                <!-- Checkbox for One-Time Fee in Edit Modal -->
                <div x-show="!editStructure.academic_quarter_id" class="p-3 bg-amber-50/70 border border-amber-200 rounded-xl space-y-1">
                    <label class="flex items-center gap-2 cursor-pointer text-xs text-amber-900 font-bold">
                        <input type="checkbox" name="is_one_time" value="1" x-model="editStructure.is_one_time" class="rounded border-amber-300 text-amber-600 focus:ring-amber-500">
                        <span>📌 One-Time Fee (Charge once per student for this fee head)</span>
                    </label>
                    <p class="text-[11px] text-amber-700 pl-6">
                        When checked, this fee is billed only once for the selected fee head.
                    </p>
                </div>

                <!-- Amount & Billing Cycle (only if no quarter selected) -->
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Amount ({{ $tenant->currencySymbol() }}) *</label>
                        <input type="number" step="0.01" min="0" name="amount_decimal" x-model="editStructure.amount_decimal" required
                               class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none font-mono">
                    </div>
                    <div x-show="!editStructure.academic_quarter_id && !editStructure.is_one_time">
                        <label class="block text-xs font-semibold text-gray-700">Billing Cycle *</label>
                        <select name="billing_cycle" x-model="editStructure.billing_cycle" class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none bg-white">
                            <option value="one_time">One-Time</option>
                            <option value="monthly">Monthly</option>
                            <option value="quarterly">Quarterly</option>
                            <option value="termly">Termly</option>
                            <option value="annual">Annual</option>
                        </select>
                    </div>
                    <div x-show="!editStructure.academic_quarter_id && editStructure.is_one_time" class="flex flex-col justify-center">
                        <span class="block text-xs font-semibold text-gray-500">Billing Cycle</span>
                        <span class="text-xs font-bold text-amber-800 bg-amber-50 px-2.5 py-1.5 rounded-xl border border-amber-200 mt-1">One-Time Fee</span>
                    </div>
                </div>

                <!-- Schedule Name (Optional) -->
                <div>
                    <div class="flex items-center justify-between">
                        <label class="block text-xs font-semibold text-gray-700">Schedule Name <span class="text-gray-400 font-normal">(Optional)</span></label>
                        <span class="text-[10px] text-gray-400">Defaults to Fee Head name if empty</span>
                    </div>
                    <input type="text" name="name" x-model="editStructure.name"
                           placeholder="Leave empty or simple (e.g. Tuition Fee)"
                           class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                </div>

                <!-- Due Date & Late Fine Rule (only if no quarter selected) -->
                <div class="grid grid-cols-2 gap-3" x-show="!editStructure.academic_quarter_id">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Due Date *</label>
                        <input type="date" name="due_date" x-model="editStructure.due_date"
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
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Default Due Date</label>
                        <input type="date" name="due_date" class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Quarter Fine Rule (Optional)</label>
                        <select name="fine_rule_id" class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none bg-white">
                            <option value="">None (No Late Fine)</option>
                            @foreach($fineRules as $fine)
                                <option value="{{ $fine->id }}">{{ $fine->name }}</option>
                            @endforeach
                        </select>
                    </div>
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
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Default Due Date</label>
                        <input type="date" name="due_date" x-model="editQuarter.due_date" class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Quarter Fine Rule (Optional)</label>
                        <select name="fine_rule_id" x-model="editQuarter.fine_rule_id" class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none bg-white">
                            <option value="">None (No Late Fine)</option>
                            @foreach($fineRules as $fine)
                                <option value="{{ $fine->id }}">{{ $fine->name }}</option>
                            @endforeach
                        </select>
                    </div>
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

            <!-- Real-time Duplicate Warning Alert -->
            <div x-show="isAssigned(assignStudentId, assignStructureId)" class="p-3 bg-red-50 border border-red-200 rounded-xl mb-4 text-xs text-red-800 space-y-1">
                <div class="font-bold flex items-center gap-1.5">
                    <span>⚠️ Already Assigned</span>
                </div>
                <p class="text-[11px] text-red-700">
                    This fee schedule is already assigned to the selected student. Re-assigning duplicate fee schedules is prevented.
                </p>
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
                            <option value="{{ $st->id }}" :class="isAssigned(assignStudentId, '{{ $st->id }}') ? 'text-gray-400 bg-gray-50' : 'text-gray-900'">
                                {{ $st->name }} ({{ \App\Support\MoneyFormatter::format($st->amount, $tenant) }})
                                @if($st->is_one_time || $st->is_admission_fee) — [One-Time Fee] @endif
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
                    <button type="submit"
                            :disabled="isAssigned(assignStudentId, assignStructureId)"
                            :class="isAssigned(assignStudentId, assignStructureId) ? 'opacity-50 cursor-not-allowed bg-gray-400' : 'bg-purple-600 hover:bg-purple-700'"
                            class="px-4 py-2 text-xs font-bold text-white rounded-lg shadow transition">
                        Assign Fee
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 9: Apply Quarter Fees to Class Modal -->
    <div x-show="showApplyQuarterModal" x-cloak class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl" @click.away="showApplyQuarterModal = false">
            <div class="flex items-center justify-between mb-3 border-b border-gray-100 pb-3">
                <div>
                    <h3 class="text-base font-bold text-gray-900">⚡ Apply Quarter Fees to Class</h3>
                    <p class="text-xs text-gray-500 mt-0.5">
                        Apply all fee schedules for this quarter to active students of the selected class.
                    </p>
                </div>
                <button type="button" @click="showApplyQuarterModal = false" class="text-gray-400 hover:text-gray-600 text-lg font-bold">&times;</button>
            </div>

            <div class="bg-indigo-50/70 border border-indigo-200 p-3.5 rounded-xl mb-4 text-xs space-y-1">
                <div class="flex justify-between">
                    <span class="text-indigo-600 font-semibold">Quarter / Term:</span>
                    <strong class="text-indigo-900" x-text="applyQuarterName"></strong>
                </div>
                <div class="flex justify-between">
                    <span class="text-indigo-600 font-semibold">Target Class:</span>
                    <strong class="text-indigo-900" x-text="applyQuarterClassName"></strong>
                </div>
            </div>

            <form action="{{ route('tenant.finance.apply-quarter-fees') }}" method="POST" class="space-y-4">
                @csrf
                <input type="hidden" name="academic_quarter_id" :value="applyQuarterId">
                <input type="hidden" name="school_class_id" :value="applyQuarterClassId">

                <div>
                    <label class="block text-xs font-semibold text-gray-700">Apply Standard Scholarship / Discount (Optional)</label>
                    <select name="discount_policy_id" class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none bg-white">
                        <option value="">None (Standard Base Tuition)</option>
                        @foreach($discountPolicies as $p)
                            <option value="{{ $p->id }}">{{ $p->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="p-3 bg-amber-50/70 border border-amber-200 rounded-xl space-y-1">
                    <label class="flex items-center gap-2 cursor-pointer text-xs text-amber-900 font-bold">
                        <input type="checkbox" name="force_reapply" value="1" class="rounded border-amber-300 text-amber-600 focus:ring-amber-500">
                        <span>🔄 Re-apply to all students even if already assigned</span>
                    </label>
                    <p class="text-[11px] text-amber-700 pl-6">
                        If checked, students with existing unpaid invoices for this quarter will have their amounts refreshed to match the schedule.
                    </p>
                </div>

                <div class="flex justify-end gap-2 pt-2 border-t border-gray-100">
                    <button type="button" @click="showApplyQuarterModal = false" class="px-4 py-2 text-xs font-semibold text-gray-600 bg-gray-100 rounded-lg hover:bg-gray-200">
                        Cancel
                    </button>
                    <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 rounded-lg shadow">
                        ⚡ Apply Quarter Fees Now
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
