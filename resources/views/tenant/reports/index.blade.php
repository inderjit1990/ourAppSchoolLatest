@extends('layouts.tenant')

@section('title', 'Reports & Exports Hub — ' . $tenant->school_name)

@section('content')
<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">Reports &amp; Operational Exports</h1>
            <p class="text-xs sm:text-sm text-gray-500 mt-1">
                Filterable live registers with one-click Excel (.xlsx) and CSV (.csv) exports in {{ $tenant->currency() }} ({{ $tenant->currencySymbol() }}).
            </p>
        </div>
        @if(auth()->user()->hasPermission('settings.manage'))
            <div class="flex gap-2">
                <a href="{{ route('tenant.exports.staff', ['format' => 'xlsx']) }}" class="px-3.5 py-2 text-xs font-bold text-gray-700 bg-white border border-gray-300 rounded-xl hover:bg-gray-50 shadow-sm">
                    👥 Export Staff (.xlsx)
                </a>
                <a href="{{ route('tenant.exports.staff', ['format' => 'csv']) }}" class="px-3.5 py-2 text-xs font-bold text-gray-700 bg-white border border-gray-300 rounded-xl hover:bg-gray-50 shadow-sm">
                    CSV
                </a>
            </div>
        @endif
    </div>

    <!-- Report Tabs -->
    @php
        $tabs = [];
        if (auth()->user()->hasPermission('students.view')) {
            $tabs['students'] = '👨‍🎓 Student & Parent Directory';
        }
        if (auth()->user()->hasPermission('fees.view_reports')) {
            $tabs['defaulters'] = '⚠️ Fee Defaulters';
            $tabs['collections'] = '💵 Fee Collection Register';
            $tabs['adjustments'] = '🧾 Adjustments & Credit Notes';
            $tabs['summary'] = '📊 Class-wise Fee Summary';
        }
    @endphp

    <div class="flex flex-wrap gap-2 border-b border-gray-200 pb-3">
        @foreach($tabs as $tKey => $tLabel)
            <a href="{{ route('tenant.reports.index', array_merge($filters, ['tab' => $tKey])) }}"
               class="px-4 py-2 rounded-xl text-xs font-bold transition {{ $activeTab === $tKey ? 'bg-tenant-primary text-white shadow-sm' : 'bg-white text-gray-600 border border-gray-200 hover:bg-gray-50' }}">
                {{ $tLabel }}
            </a>
        @endforeach
    </div>

    <!-- 1. Student & Parent Directory -->
    @if($activeTab === 'students' && auth()->user()->hasPermission('students.view'))
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <form method="GET" action="{{ route('tenant.reports.index') }}" class="flex flex-wrap items-center gap-2">
                    <input type="hidden" name="tab" value="students">
                    <select name="academic_year_id" class="rounded-xl border border-gray-300 px-3 py-2 text-xs bg-white">
                        <option value="">All Academic Years</option>
                        @foreach($academicYears as $ay)
                            <option value="{{ $ay->id }}" @selected(($filters['academic_year_id'] ?? '') == $ay->id)>{{ $ay->name }}</option>
                        @endforeach
                    </select>
                    <select name="school_class_id" class="rounded-xl border border-gray-300 px-3 py-2 text-xs bg-white">
                        <option value="">All Classes</option>
                        @foreach($classes as $cls)
                            <option value="{{ $cls->id }}" @selected(($filters['school_class_id'] ?? '') == $cls->id)>{{ $cls->name }}</option>
                        @endforeach
                    </select>
                    <select name="status" class="rounded-xl border border-gray-300 px-3 py-2 text-xs bg-white">
                        <option value="">All Statuses</option>
                        <option value="active" @selected(($filters['status'] ?? '') === 'active')>Active</option>
                        <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Inactive</option>
                    </select>
                    <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-gray-800 rounded-xl">Filter</button>
                </form>
                <div class="flex gap-2">
                    <a href="{{ route('tenant.exports.students', array_merge($filters, ['format' => 'xlsx'])) }}" class="px-4 py-2 text-xs font-bold text-white bg-emerald-600 rounded-xl hover:bg-emerald-700">⬇ Export Excel (.xlsx)</a>
                    <a href="{{ route('tenant.exports.students', array_merge($filters, ['format' => 'csv'])) }}" class="px-4 py-2 text-xs font-bold text-blue-700 bg-blue-50 border border-blue-200 rounded-xl hover:bg-blue-100">⬇ Export CSV (.csv)</a>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full text-xs text-left">
                    <thead class="bg-gray-50 text-gray-500 uppercase text-[11px]">
                        <tr>
                            <th class="px-3 py-2.5">Adm No</th>
                            <th class="px-3 py-2.5">Student Name</th>
                            <th class="px-3 py-2.5">Class / Sec</th>
                            <th class="px-3 py-2.5">Guardian</th>
                            <th class="px-3 py-2.5">Phone</th>
                            <th class="px-3 py-2.5">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($studentsData as $row)
                            <tr class="hover:bg-gray-50">
                                <td class="px-3 py-2.5 font-mono font-bold">{{ $row['admission_number'] }}</td>
                                <td class="px-3 py-2.5 font-semibold text-gray-900">{{ $row['student_name'] }}</td>
                                <td class="px-3 py-2.5">{{ $row['class_name'] }} - {{ $row['section_name'] }}</td>
                                <td class="px-3 py-2.5">{{ $row['guardian_name'] }} ({{ $row['relationship'] }})</td>
                                <td class="px-3 py-2.5 font-mono">{{ $row['guardian_phone'] }}</td>
                                <td class="px-3 py-2.5"><span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800">{{ $row['status'] }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-8 text-center text-gray-400">No students match the selected filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <!-- 2. Fee Defaulters Report -->
    @if($activeTab === 'defaulters' && auth()->user()->hasPermission('fees.view_reports'))
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <form method="GET" action="{{ route('tenant.reports.index') }}" class="flex flex-wrap items-center gap-2">
                    <input type="hidden" name="tab" value="defaulters">
                    <select name="school_class_id" class="rounded-xl border border-gray-300 px-3 py-2 text-xs bg-white">
                        <option value="">All Classes</option>
                        @foreach($classes as $cls)
                            <option value="{{ $cls->id }}" @selected(($filters['school_class_id'] ?? '') == $cls->id)>{{ $cls->name }}</option>
                        @endforeach
                    </select>
                    <select name="fee_head_id" class="rounded-xl border border-gray-300 px-3 py-2 text-xs bg-white">
                        <option value="">All Fee Heads</option>
                        @foreach($feeHeads as $fh)
                            <option value="{{ $fh->id }}" @selected(($filters['fee_head_id'] ?? '') == $fh->id)>{{ $fh->name }}</option>
                        @endforeach
                    </select>
                    <label class="inline-flex items-center gap-1.5 text-xs font-semibold text-gray-700 px-2">
                        <input type="checkbox" name="overdue_only" value="1" @checked(!empty($filters['overdue_only']))>
                        <span>Overdue Only</span>
                    </label>
                    <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-gray-800 rounded-xl">Filter</button>
                </form>
                <div class="flex gap-2">
                    <a href="{{ route('tenant.exports.fee-defaulters', array_merge($filters, ['format' => 'xlsx'])) }}" class="px-4 py-2 text-xs font-bold text-white bg-emerald-600 rounded-xl hover:bg-emerald-700">⬇ Export Excel (.xlsx)</a>
                    <a href="{{ route('tenant.exports.fee-defaulters', array_merge($filters, ['format' => 'csv'])) }}" class="px-4 py-2 text-xs font-bold text-blue-700 bg-blue-50 border border-blue-200 rounded-xl hover:bg-blue-100">⬇ Export CSV (.csv)</a>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full text-xs text-left">
                    <thead class="bg-gray-50 text-gray-500 uppercase text-[11px]">
                        <tr>
                            <th class="px-3 py-2.5">Student</th>
                            <th class="px-3 py-2.5">Class</th>
                            <th class="px-3 py-2.5">Guardian Phone</th>
                            <th class="px-3 py-2.5">Invoice / Head</th>
                            <th class="px-3 py-2.5">Due Date</th>
                            <th class="px-3 py-2.5 text-right">Net Payable</th>
                            <th class="px-3 py-2.5 text-right">Paid</th>
                            <th class="px-3 py-2.5 text-right">Balance Due</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($defaultersData as $row)
                            <tr class="hover:bg-gray-50">
                                <td class="px-3 py-2.5">
                                    <div class="font-bold text-gray-900">{{ $row['student_name'] }}</div>
                                    <div class="font-mono text-[10px] text-gray-500">{{ $row['admission_number'] }}</div>
                                </td>
                                <td class="px-3 py-2.5">{{ $row['class_section'] }}</td>
                                <td class="px-3 py-2.5 font-mono">{{ $row['guardian_phone'] }}</td>
                                <td class="px-3 py-2.5">
                                    <div class="font-mono font-semibold">{{ $row['invoice_number'] }}</div>
                                    <div class="text-[11px] text-gray-500">{{ $row['fee_head'] }}</div>
                                </td>
                                <td class="px-3 py-2.5 whitespace-nowrap">
                                    <span>{{ $row['due_date'] }}</span>
                                    @if($row['days_overdue'] > 0)
                                        <span class="ml-1 px-1.5 py-0.5 rounded bg-red-100 text-red-700 text-[10px] font-bold">{{ $row['days_overdue'] }}d overdue</span>
                                    @endif
                                </td>
                                <td class="px-3 py-2.5 text-right font-mono">{{ $row['net_payable'] }}</td>
                                <td class="px-3 py-2.5 text-right font-mono text-emerald-700">{{ $row['paid_amount'] }}</td>
                                <td class="px-3 py-2.5 text-right font-mono font-bold text-red-600">{{ $row['balance_due'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="px-4 py-8 text-center text-gray-400">No outstanding dues found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <!-- 3. Fee Collection Register -->
    @if($activeTab === 'collections' && auth()->user()->hasPermission('fees.view_reports'))
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <form method="GET" action="{{ route('tenant.reports.index') }}" class="flex flex-wrap items-center gap-2">
                    <input type="hidden" name="tab" value="collections">
                    <input type="date" name="from_date" value="{{ $filters['from_date'] ?? '' }}" class="rounded-xl border border-gray-300 px-3 py-2 text-xs">
                    <input type="date" name="to_date" value="{{ $filters['to_date'] ?? '' }}" class="rounded-xl border border-gray-300 px-3 py-2 text-xs">
                    <select name="payment_mode" class="rounded-xl border border-gray-300 px-3 py-2 text-xs bg-white">
                        <option value="">All Modes</option>
                        @foreach(['cash', 'card', 'bank_transfer', 'upi', 'cheque', 'online_gateway', 'advance_wallet'] as $mode)
                            <option value="{{ $mode }}" @selected(($filters['payment_mode'] ?? '') === $mode)>{{ ucfirst(str_replace('_', ' ', $mode)) }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-gray-800 rounded-xl">Filter</button>
                </form>
                <div class="flex gap-2">
                    <a href="{{ route('tenant.exports.fee-collections', array_merge($filters, ['format' => 'xlsx'])) }}" class="px-4 py-2 text-xs font-bold text-white bg-emerald-600 rounded-xl hover:bg-emerald-700">⬇ Export Excel (.xlsx)</a>
                    <a href="{{ route('tenant.exports.fee-collections', array_merge($filters, ['format' => 'csv'])) }}" class="px-4 py-2 text-xs font-bold text-blue-700 bg-blue-50 border border-blue-200 rounded-xl hover:bg-blue-100">⬇ Export CSV (.csv)</a>
                </div>
            </div>

            <!-- Payment Mode Totals Summary Bar -->
            <div class="flex flex-wrap items-center gap-3 p-3.5 bg-emerald-50/70 border border-emerald-200 rounded-xl text-xs">
                <span class="font-extrabold text-emerald-900">Grand Total Collected: {{ $collectionGrandTotal }}</span>
                @foreach($formattedModeTotals as $mLabel => $mTotal)
                    <span class="px-2.5 py-1 bg-white border border-emerald-200 rounded-lg font-mono font-semibold text-emerald-800">
                        {{ $mLabel }}: {{ $mTotal }}
                    </span>
                @endforeach
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full text-xs text-left">
                    <thead class="bg-gray-50 text-gray-500 uppercase text-[11px]">
                        <tr>
                            <th class="px-3 py-2.5">Receipt No</th>
                            <th class="px-3 py-2.5">Paid Date</th>
                            <th class="px-3 py-2.5">Student</th>
                            <th class="px-3 py-2.5">Mode / Ref</th>
                            <th class="px-3 py-2.5">Collected By</th>
                            <th class="px-3 py-2.5 text-right">Amount</th>
                            <th class="px-3 py-2.5">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($collectionsData as $row)
                            <tr class="hover:bg-gray-50">
                                <td class="px-3 py-2.5 font-mono font-bold">{{ $row['receipt_number'] }}</td>
                                <td class="px-3 py-2.5 whitespace-nowrap">{{ $row['paid_date'] }}</td>
                                <td class="px-3 py-2.5">
                                    <span class="font-semibold text-gray-900">{{ $row['student_name'] }}</span>
                                    <span class="text-[11px] text-gray-500 block">{{ $row['admission_number'] }} &bull; {{ $row['class_section'] }}</span>
                                </td>
                                <td class="px-3 py-2.5">{{ $row['payment_mode'] }} <span class="text-gray-400 font-mono">({{ $row['reference_no'] }})</span></td>
                                <td class="px-3 py-2.5">{{ $row['collected_by'] }}</td>
                                <td class="px-3 py-2.5 text-right font-mono font-bold text-emerald-700">{{ $row['total_amount'] }}</td>
                                <td class="px-3 py-2.5">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $row['status_raw'] === 'completed' ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800' }}">{{ $row['status'] }}</span>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-4 py-8 text-center text-gray-400">No payments recorded for the selected filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <!-- 4. Adjustments & Credit Notes -->
    @if($activeTab === 'adjustments' && auth()->user()->hasPermission('fees.view_reports'))
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <form method="GET" action="{{ route('tenant.reports.index') }}" class="flex flex-wrap items-center gap-2">
                    <input type="hidden" name="tab" value="adjustments">
                    <input type="date" name="from_date" value="{{ $filters['from_date'] ?? '' }}" class="rounded-xl border border-gray-300 px-3 py-2 text-xs">
                    <input type="date" name="to_date" value="{{ $filters['to_date'] ?? '' }}" class="rounded-xl border border-gray-300 px-3 py-2 text-xs">
                    <select name="adjustment_type" class="rounded-xl border border-gray-300 px-3 py-2 text-xs bg-white">
                        <option value="">All Types</option>
                        @foreach(['discount', 'credit_note', 'debit_note', 'fine_added', 'fine_waived', 'proration_refund'] as $aType)
                            <option value="{{ $aType }}" @selected(($filters['adjustment_type'] ?? '') === $aType)>{{ ucfirst(str_replace('_', ' ', $aType)) }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-gray-800 rounded-xl">Filter</button>
                </form>
                <div class="flex gap-2">
                    <a href="{{ route('tenant.exports.fee-adjustments', array_merge($filters, ['format' => 'xlsx'])) }}" class="px-4 py-2 text-xs font-bold text-white bg-emerald-600 rounded-xl hover:bg-emerald-700">⬇ Export Excel (.xlsx)</a>
                    <a href="{{ route('tenant.exports.fee-adjustments', array_merge($filters, ['format' => 'csv'])) }}" class="px-4 py-2 text-xs font-bold text-blue-700 bg-blue-50 border border-blue-200 rounded-xl hover:bg-blue-100">⬇ Export CSV (.csv)</a>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full text-xs text-left">
                    <thead class="bg-gray-50 text-gray-500 uppercase text-[11px]">
                        <tr>
                            <th class="px-3 py-2.5">Ref No</th>
                            <th class="px-3 py-2.5">Date</th>
                            <th class="px-3 py-2.5">Invoice / Student</th>
                            <th class="px-3 py-2.5">Type / Direction</th>
                            <th class="px-3 py-2.5 text-right">Amount</th>
                            <th class="px-3 py-2.5">Reason</th>
                            <th class="px-3 py-2.5">Created By</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($adjustmentsData as $row)
                            <tr class="hover:bg-gray-50">
                                <td class="px-3 py-2.5 font-mono font-bold">{{ $row['reference_number'] }}</td>
                                <td class="px-3 py-2.5 whitespace-nowrap">{{ $row['date'] }}</td>
                                <td class="px-3 py-2.5">
                                    <span class="font-semibold">{{ $row['student_name'] }}</span>
                                    <span class="text-[11px] text-gray-500 block font-mono">{{ $row['invoice_number'] }}</span>
                                </td>
                                <td class="px-3 py-2.5">{{ $row['adjustment_type'] }} ({{ $row['direction'] }})</td>
                                <td class="px-3 py-2.5 text-right font-mono font-bold">{{ $row['amount'] }}</td>
                                <td class="px-3 py-2.5">{{ $row['reason'] }}</td>
                                <td class="px-3 py-2.5">{{ $row['created_by'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-4 py-8 text-center text-gray-400">No adjustments found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <!-- 5. Class-wise Fee Summary Statement -->
    @if($activeTab === 'summary' && auth()->user()->hasPermission('fees.view_reports'))
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <form method="GET" action="{{ route('tenant.reports.index') }}" class="flex flex-wrap items-center gap-2">
                    <input type="hidden" name="tab" value="summary">
                    <select name="school_class_id" class="rounded-xl border border-gray-300 px-3 py-2 text-xs bg-white">
                        <option value="">All Classes</option>
                        @foreach($classes as $cls)
                            <option value="{{ $cls->id }}" @selected(($filters['school_class_id'] ?? '') == $cls->id)>{{ $cls->name }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-gray-800 rounded-xl">Filter</button>
                </form>
                <div class="flex gap-2">
                    <a href="{{ route('tenant.exports.student-fee-summary', array_merge($filters, ['format' => 'xlsx'])) }}" class="px-4 py-2 text-xs font-bold text-white bg-emerald-600 rounded-xl hover:bg-emerald-700">⬇ Export Excel (.xlsx)</a>
                    <a href="{{ route('tenant.exports.student-fee-summary', array_merge($filters, ['format' => 'csv'])) }}" class="px-4 py-2 text-xs font-bold text-blue-700 bg-blue-50 border border-blue-200 rounded-xl hover:bg-blue-100">⬇ Export CSV (.csv)</a>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full text-xs text-left">
                    <thead class="bg-gray-50 text-gray-500 uppercase text-[11px]">
                        <tr>
                            <th class="px-3 py-2.5">Adm No</th>
                            <th class="px-3 py-2.5">Student</th>
                            <th class="px-3 py-2.5">Class</th>
                            <th class="px-3 py-2.5 text-right">Billed</th>
                            <th class="px-3 py-2.5 text-right">Discounts</th>
                            <th class="px-3 py-2.5 text-right">Fines</th>
                            <th class="px-3 py-2.5 text-right">Net Payable</th>
                            <th class="px-3 py-2.5 text-right">Paid</th>
                            <th class="px-3 py-2.5 text-right">Wallet</th>
                            <th class="px-3 py-2.5 text-right">Balance Due</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($summaryData as $row)
                            <tr class="hover:bg-gray-50">
                                <td class="px-3 py-2.5 font-mono font-bold">{{ $row['admission_number'] }}</td>
                                <td class="px-3 py-2.5 font-semibold text-gray-900">{{ $row['student_name'] }}</td>
                                <td class="px-3 py-2.5">{{ $row['class_section'] }}</td>
                                <td class="px-3 py-2.5 text-right font-mono">{{ $row['total_billed'] }}</td>
                                <td class="px-3 py-2.5 text-right font-mono text-blue-600">{{ $row['total_discounts'] }}</td>
                                <td class="px-3 py-2.5 text-right font-mono text-amber-600">{{ $row['total_fines'] }}</td>
                                <td class="px-3 py-2.5 text-right font-mono font-semibold">{{ $row['net_payable'] }}</td>
                                <td class="px-3 py-2.5 text-right font-mono text-emerald-700">{{ $row['total_paid'] }}</td>
                                <td class="px-3 py-2.5 text-right font-mono text-purple-700">{{ $row['advance_wallet'] }}</td>
                                <td class="px-3 py-2.5 text-right font-mono font-bold text-red-600">{{ $row['net_balance_due'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="10" class="px-4 py-8 text-center text-gray-400">No active students found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
@endsection
