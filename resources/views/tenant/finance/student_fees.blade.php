@extends('layouts.tenant')

@section('title', 'Fee Account — ' . $student->full_name)

@section('content')
@php
    $minorUnits = $tenant->currencyMinorUnits();
    $unpaidItems = collect();

    foreach ($ledgers as $l) {
        $remDue = $l->remainingDue();
        $accrued = $l->unappliedAccruedFine();
        $details = $l->accruedFineDetails();

        // 1. Base fee line item
        if ($remDue > 0) {
            $dueDec = (float) number_format($remDue / (10 ** $minorUnits), 2, '.', '');
            $unpaidItems->push([
                'id' => $l->id,
                'is_fine' => false,
                'field_name' => 'allocations[' . $l->id . ']',
                'head_name' => $l->feeHead?->name ?? 'Fee',
                'structure_name' => $l->feeStructure?->name ?? $l->feeHead?->name,
                'invoice_number' => $l->invoice_number,
                'due_decimal' => $dueDec,
                'due_formatted' => \App\Support\MoneyFormatter::format($remDue, $tenant),
                'tier_description' => null,
                'checked' => true,
            ]);
        }

        // 2. Separate late fine fee line item
        if ($accrued > 0) {
            $fineDec = (float) number_format($accrued / (10 ** $minorUnits), 2, '.', '');
            $tierInfo = $details['tier_description'] ?: ($details['days_late'] . 'd overdue');
            $unpaidItems->push([
                'id' => 'fine_' . $l->id,
                'is_fine' => true,
                'field_name' => 'fine_allocations[' . $l->id . ']',
                'head_name' => 'Late Fee Fine',
                'structure_name' => 'Late Fee Fine (' . ($l->feeStructure?->name ?? $l->feeHead?->name) . ')',
                'invoice_number' => 'Fine for ' . $l->invoice_number,
                'due_decimal' => $fineDec,
                'due_formatted' => \App\Support\MoneyFormatter::format($accrued, $tenant),
                'tier_description' => $tierInfo,
                'checked' => true,
            ]);
        }
    }
@endphp

<div class="space-y-8" x-data="{
    showCollectModal: false,
    showAdjustModal: false,
    showVoidModal: false,
    showAssignModal: false,
    targetLedgerId: '',
    targetLedgerInvoice: '',
    targetLedgerNet: '',
    targetPaymentId: '',
    targetReceiptNumber: '',
    paymentMode: 'cash',
    advanceBalance: {{ $advanceBalance }},
    totalDue: {{ $totalNetDue }},
    items: {{ json_encode($unpaidItems) }},
    amountDecimal: '{{ \App\Support\MoneyFormatter::toDecimal($totalNetDue, $tenant->currencyMinorUnits()) }}',

    calculateTotal() {
        let total = 0;
        this.items.forEach(item => {
            if (item.checked) {
                total += parseFloat(item.due_decimal);
            }
        });
        this.amountDecimal = total.toFixed(2);
    },

    selectAll(state) {
        this.items.forEach(item => item.checked = state);
        this.calculateTotal();
    },

    openAdjust(ledgerId, invoiceNo, netPayable) {
        this.targetLedgerId = ledgerId;
        this.targetLedgerInvoice = invoiceNo;
        this.targetLedgerNet = netPayable;
        this.showAdjustModal = true;
    },

    openVoid(paymentId, receiptNo) {
        this.targetPaymentId = paymentId;
        this.targetReceiptNumber = receiptNo;
        this.showVoidModal = true;
    }
}">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2 mb-1">
                <a href="{{ route('tenant.students.show', $student) }}" class="text-xs font-semibold text-blue-600 hover:underline">&larr; Student Dossier</a>
                <span class="text-xs text-gray-300">/</span>
                <span class="text-xs font-bold text-gray-500">Fee Ledger &amp; Counter Collection</span>
            </div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">{{ $student->full_name }}</h1>
            <p class="text-xs text-gray-500 mt-0.5">
                Adm #: <strong>{{ $student->admission_number }}</strong> &bull;
                Class: <strong>{{ $student->currentEnrollment?->schoolClass?->name ?? 'Unassigned' }} - {{ $student->currentEnrollment?->section?->name }}</strong>
            </p>
        </div>
        <div class="flex items-center gap-2.5">
            <button type="button" @click="showAssignModal = true" class="px-4 py-2.5 bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 text-xs font-bold rounded-xl shadow-xs transition flex items-center gap-1.5">
                <span>⚡</span>
                <span>+ Assign Fee Structure</span>
            </button>
            <button type="button" @click="showCollectModal = true" class="px-5 py-2.5 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold rounded-xl shadow-md transition flex items-center gap-2">
                <span>💰</span>
                <span>Collect Fee</span>
            </button>
        </div>
    </div>

    @if(session('receipt_id'))
        <div class="p-4 bg-emerald-600 text-white rounded-2xl shadow-lg flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
            <div>
                <div class="text-sm font-extrabold flex items-center gap-1.5">
                    <span>🧾</span>
                    <span>Payment Receipt Generated: {{ session('receipt_number') }}</span>
                </div>
                <p class="text-xs text-emerald-100 mt-0.5">Payment collection recorded and allocated to selected fee heads successfully.</p>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('tenant.students.fees.payments.receipt', [$student, session('receipt_id')]) }}" target="_blank"
                   class="px-4 py-2 bg-white text-emerald-800 text-xs font-extrabold rounded-xl hover:bg-emerald-50 shadow transition flex items-center gap-1.5">
                    <span>📄</span>
                    <span>View / Print Receipt</span>
                </a>
                <a href="{{ route('tenant.students.fees.payments.receipt', [$student, session('receipt_id')]) }}?pdf=1"
                   class="px-3.5 py-2 bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold rounded-xl transition flex items-center gap-1">
                    <span>⬇️</span>
                    <span>Download PDF</span>
                </a>
            </div>
        </div>
    @endif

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

    <!-- Financial Account KPI Cards -->
    <div class="grid grid-cols-2 md:grid-cols-5 gap-4">
        <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm">
            <span class="text-[11px] font-bold uppercase text-gray-400">Total Billed</span>
            <div class="text-lg font-extrabold text-gray-900 font-mono mt-1">
                {{ \App\Support\MoneyFormatter::format($totalBilled, $tenant) }}
            </div>
            <span class="text-[10px] text-gray-400">Base curriculum fees</span>
        </div>

        <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm">
            <span class="text-[11px] font-bold uppercase text-gray-400">Discounts &amp; Waivers</span>
            <div class="text-lg font-extrabold text-emerald-600 font-mono mt-1">
                -{{ \App\Support\MoneyFormatter::format($totalDiscounts + abs($totalNetAdjustments < 0 ? $totalNetAdjustments : 0), $tenant) }}
            </div>
            <span class="text-[10px] text-gray-400">Scholarships &amp; Credits</span>
        </div>

        <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm">
            <span class="text-[11px] font-bold uppercase text-gray-400">Total Paid</span>
            <div class="text-lg font-extrabold text-blue-700 font-mono mt-1">
                {{ \App\Support\MoneyFormatter::format($totalPaid, $tenant) }}
            </div>
            <span class="text-[10px] text-gray-400">Cleared receipts</span>
        </div>

        <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm">
            <span class="text-[11px] font-bold uppercase text-gray-400">Advance Wallet</span>
            <div class="text-lg font-extrabold text-indigo-600 font-mono mt-1">
                {{ \App\Support\MoneyFormatter::format($advanceBalance, $tenant) }}
            </div>
            <span class="text-[10px] text-gray-400">Credit balance available</span>
        </div>

        <div class="bg-white p-5 rounded-2xl border {{ $totalNetDue > 0 ? 'border-red-200 bg-red-50/20' : 'border-green-200 bg-green-50/20' }} shadow-sm col-span-2 md:col-span-1">
            <span class="text-[11px] font-bold uppercase {{ $totalNetDue > 0 ? 'text-red-500' : 'text-green-600' }}">Net Outstanding Due</span>
            <div class="text-lg font-extrabold font-mono mt-1 {{ $totalNetDue > 0 ? 'text-red-700' : 'text-green-700' }}">
                {{ \App\Support\MoneyFormatter::format($totalNetDue, $tenant) }}
            </div>
            <span class="text-[10px] text-gray-500">{{ $totalNetDue > 0 ? 'Pending collection' : 'All clear!' }}</span>
        </div>
    </div>

    <!-- Active Invoices & Fee Ledger Table -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="p-6 border-b border-gray-100 flex justify-between items-center">
            <div>
                <h3 class="font-bold text-gray-900 text-base">Fee Invoices &amp; Obligations</h3>
                <p class="text-xs text-gray-500">Itemized breakdown per billing schedule and fee head.</p>
            </div>
            <span class="text-xs text-gray-400 font-semibold">{{ $ledgers->count() }} Invoices</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs text-gray-600">
                <thead class="bg-gray-50 font-bold uppercase text-gray-500 border-b border-gray-200">
                    <tr>
                        <th class="px-6 py-3.5">Invoice #</th>
                        <th class="px-6 py-3.5">Fee Head</th>
                        <th class="px-6 py-3.5">Base</th>
                        <th class="px-6 py-3.5">Discount</th>
                        <th class="px-6 py-3.5">Tax</th>
                        <th class="px-6 py-3.5">Fine</th>
                        <th class="px-6 py-3.5">Net Payable</th>
                        <th class="px-6 py-3.5">Paid</th>
                        <th class="px-6 py-3.5">Remaining Due</th>
                        <th class="px-6 py-3.5">Status</th>
                        <th class="px-6 py-3.5 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($ledgers as $ledger)
                    @php
                        $accrued = $ledger->unappliedAccruedFine();
                        $totalFine = $ledger->fine_amount + $accrued;
                        $remainingDueWithFine = $ledger->totalDueWithAccruedFine();
                    @endphp
                    <tr class="hover:bg-gray-50 transition">
                        <td class="px-6 py-4 font-mono font-bold text-gray-900">{{ $ledger->invoice_number }}</td>
                        <td class="px-6 py-4 font-semibold text-gray-800">
                            <div class="flex items-center gap-1.5">
                                <span>{{ $ledger->feeHead?->name }}</span>
                                @if($ledger->feeHead?->type === 'fine' || $ledger->parent_ledger_id)
                                    <span class="px-1.5 py-0.2 rounded text-[9px] font-extrabold bg-amber-100 text-amber-800 border border-amber-300">FINE</span>
                                @endif
                            </div>
                            @if($ledger->parentLedger)
                                <div class="text-[10px] text-gray-400 font-normal">Late penalty for {{ $ledger->parentLedger->invoice_number }}</div>
                            @elseif($ledger->feeStructure)
                                <div class="text-[11px] text-gray-400 font-normal">{{ $ledger->feeStructure?->name }}</div>
                            @endif
                        </td>
                        <td class="px-6 py-4 font-mono">{{ \App\Support\MoneyFormatter::format($ledger->base_amount, $tenant) }}</td>
                        <td class="px-6 py-4 font-mono text-emerald-600">
                            {{ $ledger->discount_amount > 0 ? '-' . \App\Support\MoneyFormatter::format($ledger->discount_amount, $tenant) : '—' }}
                        </td>
                        <td class="px-6 py-4 font-mono text-gray-500">
                            {{ $ledger->tax_amount > 0 ? '+' . \App\Support\MoneyFormatter::format($ledger->tax_amount, $tenant) : '—' }}
                        </td>
                        <td class="px-6 py-4 font-mono text-amber-600">
                            @if($totalFine > 0)
                                <span>+{{ \App\Support\MoneyFormatter::format($totalFine, $tenant) }}</span>
                                @if($accrued > 0)
                                    @php $fineDetails = $ledger->accruedFineDetails(); @endphp
                                    <span class="text-[10px] text-amber-600 block font-sans font-semibold">
                                        {{ $fineDetails['tier_description'] ?? ($fineDetails['days_late'] . 'd late') }}
                                    </span>
                                @endif
                            @else
                                <span class="text-gray-400">—</span>
                            @endif
                        </td>
                        <td class="px-6 py-4 font-mono font-bold text-gray-900">
                            {{ \App\Support\MoneyFormatter::format($ledger->net_payable_amount, $tenant) }}
                        </td>
                        <td class="px-6 py-4 font-mono text-blue-700">
                            {{ \App\Support\MoneyFormatter::format($ledger->paid_amount, $tenant) }}
                        </td>
                        <td class="px-6 py-4 font-mono font-bold {{ $remainingDueWithFine > 0 ? 'text-red-600' : 'text-gray-400' }}">
                            {{ \App\Support\MoneyFormatter::format($remainingDueWithFine, $tenant) }}
                        </td>
                        <td class="px-6 py-4">
                            @if($remainingDueWithFine > 0 && $ledger->isOverdue())
                                <span class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase bg-red-100 text-red-800">
                                    Overdue ({{ $ledger->due_date ? $ledger->due_date->diffInDays(now()) : 0 }}d)
                                </span>
                            @else
                                <span class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase
                                    {{ $ledger->status === 'paid' ? 'bg-green-100 text-green-800' : '' }}
                                    {{ $ledger->status === 'unpaid' ? 'bg-red-100 text-red-800' : '' }}
                                    {{ $ledger->status === 'partial' ? 'bg-amber-100 text-amber-800' : '' }}
                                    {{ $ledger->status === 'waived' ? 'bg-gray-100 text-gray-700' : '' }}">
                                    {{ $ledger->status }}
                                </span>
                            @endif
                        </td>
                        <td class="px-6 py-4 text-right space-x-2 whitespace-nowrap">
                            <a href="{{ route('tenant.students.fees.ledgers.invoice', [$student, $ledger]) }}" target="_blank"
                               class="text-blue-600 hover:text-blue-800 font-bold hover:underline">
                                Invoice PDF
                            </a>
                            <button type="button"
                                    @click="openAdjust('{{ $ledger->id }}', '{{ $ledger->invoice_number }}', '{{ \App\Support\MoneyFormatter::format($ledger->net_payable_amount, $tenant) }}')"
                                    class="text-indigo-600 hover:text-indigo-800 font-bold hover:underline">
                                Adjust
                            </button>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="11" class="px-6 py-8 text-center text-gray-400">
                            No fee invoices created for this student. Use 'Fee Structures' &rarr; 'Generate Bulk Invoices' or create a schedule.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Payments & Receipts Table -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="p-6 border-b border-gray-100 flex justify-between items-center">
            <div>
                <h3 class="font-bold text-gray-900 text-base">Receipts &amp; Payments History</h3>
                <p class="text-xs text-gray-500">Collected transactions, allocations, and cheque clearance status.</p>
            </div>
            <span class="text-xs text-gray-400 font-semibold">{{ $payments->count() }} Payments</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs text-gray-600">
                <thead class="bg-gray-50 font-bold uppercase text-gray-500 border-b border-gray-200">
                    <tr>
                        <th class="px-6 py-3.5">Receipt #</th>
                        <th class="px-6 py-3.5">Date</th>
                        <th class="px-6 py-3.5">Mode</th>
                        <th class="px-6 py-3.5">Amount</th>
                        <th class="px-6 py-3.5">Allocations</th>
                        <th class="px-6 py-3.5">Collected By</th>
                        <th class="px-6 py-3.5">Status</th>
                        <th class="px-6 py-3.5 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($payments as $payment)
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-4 font-mono font-bold text-gray-900">{{ $payment->receipt_number }}</td>
                        <td class="px-6 py-4">{{ $payment->paid_at->format('M d, Y h:i A') }}</td>
                        <td class="px-6 py-4 capitalize font-semibold">
                            {{ str_replace('_', ' ', $payment->payment_mode) }}
                            @if($payment->cheque_number)
                                <span class="text-[10px] text-gray-400 block font-mono">Chq: {{ $payment->cheque_number }}</span>
                            @endif
                        </td>
                        <td class="px-6 py-4 font-mono font-bold text-blue-700">
                            {{ \App\Support\MoneyFormatter::format($payment->total_amount, $tenant) }}
                        </td>
                        <td class="px-6 py-4">
                            @foreach($payment->allocations as $alloc)
                                <div class="text-[11px] font-mono text-gray-600">
                                    {{ $alloc->ledger?->feeHead?->name }}: {{ \App\Support\MoneyFormatter::format($alloc->allocated_amount, $tenant) }}
                                </div>
                            @endforeach
                        </td>
                        <td class="px-6 py-4">{{ $payment->collector?->name ?? 'System' }}</td>
                        <td class="px-6 py-4">
                            <span class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase
                                {{ $payment->status === 'completed' ? 'bg-green-100 text-green-800' : '' }}
                                {{ $payment->status === 'voided' ? 'bg-red-100 text-red-800' : '' }}
                                {{ $payment->status === 'refunded' ? 'bg-amber-100 text-amber-800' : '' }}">
                                {{ $payment->status }}
                            </span>
                        </td>
                        <td class="px-6 py-4 text-right space-x-2 whitespace-nowrap">
                            <a href="{{ route('tenant.students.fees.payments.receipt', [$student, $payment]) }}" target="_blank"
                               class="text-blue-600 hover:text-blue-800 font-bold hover:underline">
                                Receipt PDF
                            </a>
                            @if($payment->status === 'completed')
                            <button type="button" @click="openVoid('{{ $payment->id }}', '{{ $payment->receipt_number }}')"
                                    class="text-red-600 hover:text-red-800 font-bold hover:underline">
                                Void
                            </button>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="8" class="px-6 py-8 text-center text-gray-400">No payment receipts recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Adjustments Log Table -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="p-6 border-b border-gray-100 flex justify-between items-center">
            <div>
                <h3 class="font-bold text-gray-900 text-base">Immutable Adjustments &amp; Concessions</h3>
                <p class="text-xs text-gray-500">Credit notes, debit notes, fine additions/waivers with audited reasons.</p>
            </div>
            <span class="text-xs text-gray-400 font-semibold">{{ $adjustments->count() }} Records</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs text-gray-600">
                <thead class="bg-gray-50 font-bold uppercase text-gray-500 border-b border-gray-200">
                    <tr>
                        <th class="px-6 py-3.5">Ref #</th>
                        <th class="px-6 py-3.5">Invoice #</th>
                        <th class="px-6 py-3.5">Type</th>
                        <th class="px-6 py-3.5">Direction</th>
                        <th class="px-6 py-3.5">Amount</th>
                        <th class="px-6 py-3.5">Reason</th>
                        <th class="px-6 py-3.5">Created By</th>
                        <th class="px-6 py-3.5">Date</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($adjustments as $adj)
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-3.5 font-mono font-bold text-gray-900">{{ $adj->reference_number }}</td>
                        <td class="px-6 py-3.5 font-mono">{{ $adj->ledger?->invoice_number }}</td>
                        <td class="px-6 py-3.5 capitalize font-semibold">{{ str_replace('_', ' ', $adj->adjustment_type) }}</td>
                        <td class="px-6 py-3.5">
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase {{ $adj->direction === 'credit' ? 'bg-emerald-100 text-emerald-700' : 'bg-red-100 text-red-700' }}">
                                {{ $adj->direction }}
                            </span>
                        </td>
                        <td class="px-6 py-3.5 font-mono font-bold {{ $adj->direction === 'credit' ? 'text-emerald-700' : 'text-red-700' }}">
                            {{ $adj->direction === 'credit' ? '-' : '+' }}{{ \App\Support\MoneyFormatter::format($adj->amount, $tenant) }}
                        </td>
                        <td class="px-6 py-3.5 text-gray-700 max-w-xs truncate" title="{{ $adj->reason }}">{{ $adj->reason }}</td>
                        <td class="px-6 py-3.5">{{ $adj->creator?->name ?? 'System' }}</td>
                        <td class="px-6 py-3.5 font-mono">{{ $adj->created_at->format('M d, Y') }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="8" class="px-6 py-8 text-center text-gray-400">No adjustments logged for this student.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Comprehensive Fee Activity & Audit Logs -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="p-6 border-b border-gray-100 flex justify-between items-center">
            <div>
                <h3 class="font-bold text-gray-900 text-base">Fee Activity &amp; Audit Logs</h3>
                <p class="text-xs text-gray-500">Chronological history of fee assignment, amount updates, adjustments, and counter payments.</p>
            </div>
            <span class="text-xs text-gray-400 font-semibold">{{ $auditLogs->count() }} Entries</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs text-gray-600">
                <thead class="bg-gray-50 font-bold uppercase text-gray-500 border-b border-gray-200 text-[11px]">
                    <tr>
                        <th class="px-6 py-3.5">Timestamp</th>
                        <th class="px-6 py-3.5">Event</th>
                        <th class="px-6 py-3.5">Activity Details</th>
                        <th class="px-6 py-3.5">Actor</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($auditLogs as $log)
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-3.5 font-mono text-gray-700 whitespace-nowrap">
                            {{ $log->created_at->format('M d, Y h:i A') }}
                        </td>
                        <td class="px-6 py-3.5 whitespace-nowrap">
                            @php
                                $badgeClass = match($log->event) {
                                    'fee.assigned' => 'bg-purple-100 text-purple-800',
                                    'fee.reapplied' => 'bg-indigo-100 text-indigo-800',
                                    'fee.actual_amount_updated' => 'bg-blue-100 text-blue-800',
                                    'fee.adjustment_applied' => 'bg-amber-100 text-amber-800',
                                    'fee.payment_collected' => 'bg-green-100 text-green-800',
                                    'payment.voided' => 'bg-red-100 text-red-800',
                                    default => 'bg-gray-100 text-gray-700',
                                };
                            @endphp
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase {{ $badgeClass }}">
                                {{ str_replace(['fee.', 'payment.'], '', $log->event) }}
                            </span>
                        </td>
                        <td class="px-6 py-3.5 font-mono text-gray-800">
                            @if(!empty($log->new_values['invoice_number']))
                                <span class="font-bold text-gray-900 font-sans">Inv #{{ $log->new_values['invoice_number'] }}:</span>
                            @endif
                            @if(!empty($log->new_values['fee_structure']))
                                <span>{{ $log->new_values['fee_structure'] }} &bull;</span>
                            @endif
                            @if(isset($log->new_values['base_amount']))
                                <span>Base: {{ \App\Support\MoneyFormatter::format($log->new_values['base_amount'], $tenant) }} &bull;</span>
                            @endif
                            @if(isset($log->new_values['net_payable_amount']))
                                <span>Net: {{ \App\Support\MoneyFormatter::format($log->new_values['net_payable_amount'], $tenant) }}</span>
                            @endif
                            @if(isset($log->new_values['amount']))
                                <span>Amount: {{ \App\Support\MoneyFormatter::format($log->new_values['amount'], $tenant) }}</span>
                            @endif
                            @if(!empty($log->new_values['reason']))
                                <span class="text-gray-500 font-sans block text-[11px] mt-0.5">Note: {{ $log->new_values['reason'] }}</span>
                            @endif
                        </td>
                        <td class="px-6 py-3.5 text-gray-700 whitespace-nowrap">
                            {{ $log->user?->name ?? 'System' }}
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="4" class="px-6 py-8 text-center text-gray-400">
                            No audit activity recorded for this student yet.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal 1: Collect Payment Modal -->
    <div x-show="showCollectModal" x-cloak class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-xl" @click.away="showCollectModal = false">
            <h3 class="text-base font-bold text-gray-900 mb-1">Collect Fee Payment</h3>
            <p class="text-xs text-gray-500 mb-4">Record student counter collection or redeem advance wallet balance.</p>

            <form action="{{ route('tenant.students.fees.collect', $student) }}" method="POST" class="space-y-4">
                @csrf
                <!-- Interactive Fee Head Checkbox Selection -->
                <div>
                    <div class="flex items-center justify-between mb-1.5">
                        <label class="block text-xs font-bold text-gray-700 uppercase">Select Fee Heads to Pay</label>
                        <div class="flex items-center gap-2 text-[11px]" x-show="items.length > 0">
                            <button type="button" @click="selectAll(true)" class="text-blue-600 font-bold hover:underline">Select All</button>
                            <span class="text-gray-300">|</span>
                            <button type="button" @click="selectAll(false)" class="text-gray-500 font-bold hover:underline">Deselect All</button>
                        </div>
                    </div>

                    <div class="border border-gray-200 rounded-xl overflow-hidden divide-y divide-gray-100 max-h-48 overflow-y-auto bg-gray-50/50">
                        <template x-for="(item, idx) in items" :key="item.id">
                            <label class="flex items-center justify-between p-2.5 hover:bg-white cursor-pointer transition text-xs"
                                   :class="item.is_fine ? 'bg-amber-50/70 border-l-2 border-amber-500' : ''">
                                <div class="flex items-center gap-2.5">
                                    <input type="checkbox" x-model="item.checked" @change="calculateTotal()"
                                           class="w-4 h-4 rounded text-blue-600 border-gray-300 focus:ring-blue-500">
                                    <div>
                                        <div class="flex items-center gap-1.5">
                                            <span class="font-bold text-gray-800" x-text="item.structure_name"></span>
                                            <span x-show="item.is_fine" class="px-1.5 py-0.5 text-[9px] font-extrabold bg-amber-100 text-amber-800 border border-amber-300 rounded">FINE</span>
                                        </div>
                                        <span class="text-[10px] text-gray-400 block font-mono" x-text="item.invoice_number"></span>
                                        <span x-show="item.tier_description" class="text-[10px] text-amber-700 font-semibold block"
                                              x-text="item.tier_description"></span>
                                    </div>
                                </div>
                                <div class="text-right">
                                    <span class="font-bold font-mono text-gray-900" x-text="item.due_formatted"></span>
                                    <span class="text-[10px] text-gray-400 block" x-text="item.is_fine ? 'Late Fine' : 'Fee Due'"></span>
                                </div>
                                <input type="hidden" :name="item.field_name" :value="item.checked ? item.due_decimal : 0">
                            </label>
                        </template>
                        <div x-show="items.length === 0" class="p-4 text-center text-gray-400 text-xs">
                            All fee invoices for this student are fully settled!
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <div class="flex items-center justify-between">
                            <label class="block text-xs font-semibold text-gray-700">Amount ({{ $tenant->currencySymbol() }}) *</label>
                            <span class="text-[10px] text-gray-400 font-mono">Calculated Total</span>
                        </div>
                        <input type="number" step="0.01" min="0.01" name="amount_decimal" x-model="amountDecimal" required
                               class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs font-mono font-bold outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Payment Mode *</label>
                        <select name="payment_mode" x-model="paymentMode" required class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none bg-white">
                            <option value="cash">Cash Counter</option>
                            <option value="card">Card POS</option>
                            <option value="bank_transfer">Bank Transfer (NEFT/Wire)</option>
                            <option value="upi">UPI / Instant Mobile</option>
                            <option value="cheque">Cheque</option>
                            <option value="online_gateway">Online Payment Gateway</option>
                            @if($advanceBalance > 0)
                                <option value="advance_wallet">Advance Wallet Balance (Avail: {{ \App\Support\MoneyFormatter::format($advanceBalance, $tenant) }})</option>
                            @endif
                        </select>
                    </div>
                </div>

                <!-- Cheque Number (Visible if Cheque) -->
                <div x-show="paymentMode === 'cheque'" class="p-3 bg-gray-50 rounded-xl border border-gray-200 space-y-2">
                    <label class="block text-xs font-semibold text-gray-700">Cheque Number *</label>
                    <input type="text" name="cheque_number" placeholder="e.g. CHQ-981203" class="block w-full rounded-lg border border-gray-300 p-2 text-xs outline-none font-mono">
                </div>

                <!-- Payer Guardian -->
                <div>
                    <label class="block text-xs font-semibold text-gray-700">Payer Guardian</label>
                    <select name="guardian_id" class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none bg-white">
                        <option value="">Primary Student Family / General</option>
                        @foreach($student->guardians as $g)
                            <option value="{{ $g->id }}">{{ $g->full_name }} ({{ ucfirst($g->relationship) }})</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-700">Transaction Notes (Optional)</label>
                    <input type="text" name="notes" placeholder="Receipt remarks..." class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none">
                </div>

                <div class="p-3 bg-blue-50 border border-blue-200 rounded-xl text-[11px] text-blue-800 space-y-1">
                    <div><strong>Auto-Allocation Policy:</strong> Payment is automatically applied to oldest due invoice line items first.</div>
                    <div>Any excess amount above outstanding dues is automatically credited to the student's <strong>Advance Wallet</strong>.</div>
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="showCollectModal = false" class="px-4 py-2 text-xs font-semibold text-gray-600 bg-gray-100 rounded-lg">Cancel</button>
                    <button type="submit" class="px-5 py-2 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-lg shadow">Generate Receipt</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 2: Adjust Ledger Modal -->
    <div x-show="showAdjustModal" x-cloak class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl" @click.away="showAdjustModal = false">
            <h3 class="text-base font-bold text-gray-900 mb-1">Apply Ledger Adjustment</h3>
            <p class="text-xs text-gray-500 mb-4">
                Invoice: <strong class="text-gray-900 font-mono" x-text="targetLedgerInvoice"></strong> (Net: <span x-text="targetLedgerNet"></span>)
            </p>

            <form :action="'{{ url('/students/' . $student->id . '/fees') }}/' + targetLedgerId + '/adjust'" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-gray-700">Adjustment Type *</label>
                    <select name="adjustment_type" required class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none bg-white">
                        <option value="credit_note">Credit Note (Reduces payable / Proration concession)</option>
                        <option value="debit_note">Debit Note (Increases payable / Extra penalty / Book damage)</option>
                        <option value="fine_waived">Late Fine Waiver (Waives overdue penalty)</option>
                        <option value="discount">Post-Invoice Discount Concession</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-700">Adjustment Amount ({{ $tenant->currencySymbol() }}) *</label>
                    <input type="number" step="0.01" min="0.01" name="amount_decimal" required placeholder="e.g. 500.00"
                           class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs font-mono font-bold outline-none">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-700">Mandatory Audited Reason *</label>
                    <textarea name="reason" rows="2" required placeholder="State exact management justification..."
                              class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none"></textarea>
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="showAdjustModal = false" class="px-4 py-2 text-xs font-semibold text-gray-600 bg-gray-100 rounded-lg">Cancel</button>
                    <button type="submit" class="px-5 py-2 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 rounded-lg shadow">Apply Adjustment</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 3: Void Payment Modal -->
    <div x-show="showVoidModal" x-cloak class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl" @click.away="showVoidModal = false">
            <h3 class="text-base font-bold text-red-600 mb-1">Void Payment Receipt</h3>
            <p class="text-xs text-gray-500 mb-4">
                Receipt: <strong class="text-gray-900 font-mono" x-text="targetReceiptNumber"></strong>. This reverses all ledger allocations and restores unpaid balances.
            </p>

            <form :action="'{{ url('/students/' . $student->id . '/fees/payments') }}/' + targetPaymentId + '/void'" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-gray-700">Reason for Void / Cheque Bounce *</label>
                    <textarea name="reason" rows="2" required placeholder="e.g. Cheque returned unpaid / Teller entry error..."
                              class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none"></textarea>
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="showVoidModal = false" class="px-4 py-2 text-xs font-semibold text-gray-600 bg-gray-100 rounded-lg">Cancel</button>
                    <button type="submit" class="px-5 py-2 text-xs font-bold text-white bg-red-600 hover:bg-red-700 rounded-lg shadow">Confirm Void</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 4: Assign Fee Structure Modal -->
    <div x-show="showAssignModal" x-cloak class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl" @click.away="showAssignModal = false">
            <h3 class="text-base font-bold text-gray-900 mb-1">Assign Fee Structure</h3>
            <p class="text-xs text-gray-500 mb-4">Add a specific fee schedule to {{ $student->full_name }}.</p>

            <form action="{{ route('tenant.students.fees.assign-structure', $student) }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-gray-700">Select Fee Schedule *</label>
                    <select name="fee_structure_id" required class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none bg-white">
                        <option value="">Choose Schedule...</option>
                        @foreach($feeStructures as $st)
                            <option value="{{ $st->id }}">
                                {{ $st->name }} ({{ \App\Support\MoneyFormatter::format($st->amount, $tenant) }}) — {{ $st->schoolClass?->name ?? 'All Grades' }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-700">Apply Concession / Discount Policy (Optional)</label>
                    <select name="discount_policy_id" class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none bg-white">
                        <option value="">None (Full Standard Amount)</option>
                        @foreach($discountPolicies as $dp)
                            <option value="{{ $dp->id }}">{{ $dp->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-700">Custom Due Date (Optional Override)</label>
                    <input type="date" name="due_date" class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none">
                </div>

                <div class="flex items-center gap-2">
                    <label class="flex items-center gap-2 cursor-pointer text-xs text-gray-700">
                        <input type="checkbox" name="allow_duplicate" value="1" class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                        <span>Allow additional invoice even if already billed</span>
                    </label>
                </div>

                <div class="flex justify-end gap-2 pt-2 border-t border-gray-100">
                    <button type="button" @click="showAssignModal = false" class="px-4 py-2 text-xs font-semibold text-gray-600 bg-gray-100 rounded-lg hover:bg-gray-200">Cancel</button>
                    <button type="submit" class="px-5 py-2 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-lg shadow">Assign Fee</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
