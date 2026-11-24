@extends('layouts.tenant')

@section('title', ($selectedChild ? $selectedChild->full_name . ' — ' : '') . 'Parent Portal — ' . $tenant->school_name)

@section('content')
<div class="space-y-8">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2">
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase tracking-wider bg-blue-100 text-blue-800">
                    Parent Portal
                </span>
                <span class="text-xs text-gray-400">&bull;</span>
                <span class="text-xs text-gray-500 font-semibold">{{ $tenant->school_name }}</span>
            </div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900 mt-1">Hello, {{ $user->name }}</h1>
            <p class="text-sm text-gray-500">Monitor your child's academic placement, active fee schedules, and official payment receipts.</p>
        </div>

        @if($children->count() > 1)
        <!-- Multi-Child Switcher -->
        <div class="bg-white p-2 rounded-2xl border border-gray-200 shadow-sm flex items-center gap-2">
            <span class="text-xs font-bold text-gray-500 pl-2">Select Child:</span>
            <div class="flex flex-wrap items-center gap-1.5">
                @foreach($children as $child)
                    <a href="{{ route('tenant.dashboard', ['child_id' => $child->id]) }}"
                       class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition flex items-center gap-1.5 {{ $child->id === $selectedChild?->id ? 'bg-tenant-primary text-white shadow-sm' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' }}">
                        <span>👨‍🎓</span>
                        <span>{{ $child->full_name }}</span>
                        <span class="text-[10px] opacity-80 font-normal">({{ $child->currentEnrollment?->schoolClass?->name ?? 'Enrolled' }})</span>
                    </a>
                @endforeach
            </div>
        </div>
        @endif
    </div>

    @if(!$selectedChild)
        <div class="bg-white rounded-2xl p-12 text-center border border-gray-200 shadow-sm max-w-lg mx-auto">
            <div class="w-16 h-16 rounded-full bg-blue-50 text-blue-600 flex items-center justify-center text-3xl mx-auto mb-4">
                👨‍👩‍👦
            </div>
            <h2 class="text-lg font-bold text-gray-900">No Student Linked</h2>
            <p class="text-xs text-gray-500 mt-2">
                We could not find an enrolled student linked to your contact profile. Please contact the school administration office to verify your registered guardian phone number or email address.
            </p>
        </div>
    @else
        <!-- Child Profile Card -->
        <div class="bg-white rounded-2xl p-6 sm:p-8 border border-gray-200 shadow-sm">
            <div class="flex flex-col md:flex-row items-start md:items-center justify-between gap-6 pb-6 border-b border-gray-100">
                <div class="flex items-center gap-4">
                    <div class="w-16 h-16 rounded-2xl bg-gradient-to-tr from-blue-600 to-indigo-700 text-white flex items-center justify-center text-2xl font-extrabold shadow-sm">
                        {{ substr($selectedChild->first_name, 0, 1) }}{{ substr($selectedChild->last_name, 0, 1) }}
                    </div>
                    <div>
                        <div class="flex items-center gap-2">
                            <h2 class="text-xl font-bold text-gray-900">{{ $selectedChild->full_name }}</h2>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider {{ $selectedChild->status === 'active' ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-800' }}">
                                {{ ucfirst($selectedChild->status) }}
                            </span>
                        </div>
                        <p class="text-xs text-gray-500 mt-0.5">
                            Admission No: <span class="font-mono font-bold text-gray-800">{{ $selectedChild->admission_number }}</span>
                            @if($selectedChild->currentEnrollment?->roll_number)
                                &bull; Roll: <span class="font-mono font-bold text-gray-800">{{ $selectedChild->currentEnrollment->roll_number }}</span>
                            @endif
                        </p>
                    </div>
                </div>

                <!-- Academic Info Badges -->
                <div class="flex flex-wrap items-center gap-3">
                    <div class="bg-gray-50 border border-gray-200 px-3.5 py-2 rounded-xl text-center">
                        <span class="text-[10px] uppercase font-bold text-gray-400 block">Class &amp; Section</span>
                        <span class="text-xs font-bold text-gray-800">
                            {{ $selectedChild->currentEnrollment?->schoolClass?->name ?? 'Unassigned' }}
                            @if($selectedChild->currentEnrollment?->section)
                                &mdash; Section {{ $selectedChild->currentEnrollment->section->name }}
                            @endif
                        </span>
                    </div>

                    @if($selectedChild->currentEnrollment?->section?->classTeacher)
                    <div class="bg-gray-50 border border-gray-200 px-3.5 py-2 rounded-xl text-center">
                        <span class="text-[10px] uppercase font-bold text-gray-400 block">Class Teacher</span>
                        <span class="text-xs font-bold text-gray-800">
                            {{ $selectedChild->currentEnrollment->section->classTeacher->name }}
                        </span>
                    </div>
                    @endif

                    @if($selectedChild->blood_group)
                    <div class="bg-gray-50 border border-gray-200 px-3.5 py-2 rounded-xl text-center">
                        <span class="text-[10px] uppercase font-bold text-gray-400 block">Blood Group</span>
                        <span class="text-xs font-bold text-gray-800">{{ $selectedChild->blood_group }}</span>
                    </div>
                    @endif
                </div>
            </div>

            <!-- Sibling quick links if any -->
            @if($children->count() > 1)
            <div class="pt-4 flex flex-wrap items-center gap-2">
                <span class="text-xs font-semibold text-gray-400">Sibling records:</span>
                @foreach($children->where('id', '!=', $selectedChild->id) as $sib)
                    <a href="{{ route('tenant.dashboard', ['child_id' => $sib->id]) }}"
                       class="text-xs font-bold text-blue-600 hover:text-blue-800 hover:underline flex items-center gap-1">
                        <span>{{ $sib->full_name }} ({{ $sib->currentEnrollment?->schoolClass?->name }})</span>
                        <span>&rarr;</span>
                    </a>
                @endforeach
            </div>
            @endif
        </div>

        <!-- Financial Summary KPI Cards -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <!-- Total Billed -->
            <div class="bg-white rounded-2xl p-5 border border-gray-200 shadow-sm">
                <span class="text-[10px] font-bold uppercase tracking-wider text-gray-400 block">Total Billed Fees</span>
                <span class="text-xl font-extrabold text-gray-900 mt-1 block font-mono">
                    {{ \App\Support\MoneyFormatter::format($totalBilled, $tenant) }}
                </span>
                <span class="text-[11px] text-gray-400 mt-1 block">{{ $ledgers->count() }} Invoice Item(s)</span>
            </div>

            <!-- Total Paid -->
            <div class="bg-white rounded-2xl p-5 border border-gray-200 shadow-sm">
                <span class="text-[10px] font-bold uppercase tracking-wider text-green-600 block">Total Paid to Date</span>
                <span class="text-xl font-extrabold text-green-700 mt-1 block font-mono">
                    {{ \App\Support\MoneyFormatter::format($totalPaid, $tenant) }}
                </span>
                <span class="text-[11px] text-green-600 mt-1 block">{{ $payments->where('status', 'completed')->count() }} Receipt(s) Collected</span>
            </div>

            <!-- Outstanding Due -->
            <div class="bg-white rounded-2xl p-5 border {{ $totalNetDue > 0 ? 'border-amber-300 bg-amber-50/30' : 'border-gray-200' }} shadow-sm">
                <span class="text-[10px] font-bold uppercase tracking-wider {{ $totalNetDue > 0 ? 'text-amber-800' : 'text-gray-400' }} block">
                    Outstanding Balance Due
                </span>
                <span class="text-xl font-extrabold {{ $totalNetDue > 0 ? 'text-amber-900' : 'text-gray-900' }} mt-1 block font-mono">
                    {{ \App\Support\MoneyFormatter::format($totalNetDue, $tenant) }}
                </span>
                <span class="text-[11px] font-semibold {{ $totalNetDue > 0 ? 'text-amber-700' : 'text-green-600' }} mt-1 block">
                    {{ $totalNetDue > 0 ? 'Payment Pending' : '✓ All Fees Cleared' }}
                </span>
            </div>

            <!-- Advance Credit Wallet -->
            <div class="bg-white rounded-2xl p-5 border border-gray-200 shadow-sm">
                <span class="text-[10px] font-bold uppercase tracking-wider text-blue-600 block">Advance Credit Wallet</span>
                <span class="text-xl font-extrabold text-blue-700 mt-1 block font-mono">
                    {{ \App\Support\MoneyFormatter::format($advanceBalance, $tenant) }}
                </span>
                <span class="text-[11px] text-gray-400 mt-1 block">Auto-applies on future invoices</span>
            </div>
        </div>

        <!-- Invoices & Fee Ledgers Section -->
        <div id="fees-section" class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="p-6 border-b border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h3 class="font-bold text-gray-900 text-base">Fee Invoices &amp; Schedules</h3>
                    <p class="text-xs text-gray-500">Itemized schedule of termly, annual, and transport obligations for {{ $selectedChild->full_name }}.</p>
                </div>
                <span class="text-xs font-semibold px-2.5 py-1 rounded-full bg-gray-100 text-gray-700">
                    {{ $ledgers->count() }} Invoices
                </span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs text-gray-600">
                    <thead class="bg-gray-50 uppercase font-bold text-gray-500 border-b border-gray-200">
                        <tr>
                            <th class="px-6 py-3.5">Invoice #</th>
                            <th class="px-6 py-3.5">Fee Item</th>
                            <th class="px-6 py-3.5">Due Date</th>
                            <th class="px-6 py-3.5 text-right">Base Amount</th>
                            <th class="px-6 py-3.5 text-right">Concession</th>
                            <th class="px-6 py-3.5 text-right">Net Payable</th>
                            <th class="px-6 py-3.5 text-right">Amount Paid</th>
                            <th class="px-6 py-3.5 text-center">Status</th>
                            <th class="px-6 py-3.5 text-center">Invoice PDF</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        @forelse($ledgers as $ledger)
                        <tr class="hover:bg-gray-50 transition">
                            <td class="px-6 py-3.5 font-mono font-bold text-gray-900">
                                {{ $ledger->invoice_number }}
                            </td>
                            <td class="px-6 py-3.5">
                                <span class="font-bold text-gray-900 block">{{ $ledger->feeStructure?->name ?? $ledger->feeHead?->name }}</span>
                                <span class="text-[11px] text-gray-400 font-semibold">{{ $ledger->feeHead?->name }} ({{ ucfirst($ledger->feeHead?->category ?? 'other') }})</span>
                            </td>
                            <td class="px-6 py-3.5 font-mono">
                                <span>{{ $ledger->due_date->format('M d, Y') }}</span>
                                @if($ledger->isOverdue())
                                    <span class="block text-[10px] font-bold text-red-600 uppercase">Overdue</span>
                                @endif
                            </td>
                            <td class="px-6 py-3.5 text-right font-mono text-gray-700">
                                {{ \App\Support\MoneyFormatter::format($ledger->base_amount, $tenant) }}
                            </td>
                            <td class="px-6 py-3.5 text-right font-mono text-green-700">
                                @if($ledger->discount_amount > 0)
                                    -{{ \App\Support\MoneyFormatter::format($ledger->discount_amount, $tenant) }}
                                @else
                                    <span class="text-gray-300">&mdash;</span>
                                @endif
                            </td>
                            <td class="px-6 py-3.5 text-right font-mono font-bold text-gray-900">
                                {{ \App\Support\MoneyFormatter::format($ledger->net_payable_amount, $tenant) }}
                            </td>
                            <td class="px-6 py-3.5 text-right font-mono font-bold text-green-700">
                                {{ \App\Support\MoneyFormatter::format($ledger->paid_amount, $tenant) }}
                            </td>
                            <td class="px-6 py-3.5 text-center">
                                @if($ledger->status === 'paid')
                                    <span class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase bg-green-100 text-green-800">Paid</span>
                                @elseif($ledger->status === 'partial')
                                    <span class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase bg-amber-100 text-amber-800">Partial</span>
                                @elseif($ledger->status === 'waived')
                                    <span class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase bg-gray-100 text-gray-700">Waived</span>
                                @else
                                    <span class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase bg-red-100 text-red-800">Unpaid</span>
                                @endif
                            </td>
                            <td class="px-6 py-3.5 text-center">
                                <a href="{{ route('tenant.students.fees.ledgers.invoice', ['student' => $selectedChild, 'ledger' => $ledger, 'pdf' => 1]) }}"
                                   target="_blank"
                                   class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-bold text-blue-700 bg-blue-50 border border-blue-200 rounded-xl hover:bg-blue-100 transition shadow-sm">
                                    <span>📥</span>
                                    <span>Download</span>
                                </a>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="9" class="px-6 py-12 text-center text-gray-400">
                                No fee invoices have been generated for this academic session yet.
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Payment History Receipts Section -->
        <div id="receipts-section" class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="p-6 border-b border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h3 class="font-bold text-gray-900 text-base">Payment Receipts &amp; History</h3>
                    <p class="text-xs text-gray-500">Official receipt documents for all confirmed fees collected by the bursar.</p>
                </div>
                <span class="text-xs font-semibold px-2.5 py-1 rounded-full bg-gray-100 text-gray-700">
                    {{ $payments->count() }} Payments Recorded
                </span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs text-gray-600">
                    <thead class="bg-gray-50 uppercase font-bold text-gray-500 border-b border-gray-200">
                        <tr>
                            <th class="px-6 py-3.5">Receipt #</th>
                            <th class="px-6 py-3.5">Date &amp; Time</th>
                            <th class="px-6 py-3.5">Payment Method</th>
                            <th class="px-6 py-3.5">Reference / Transaction ID</th>
                            <th class="px-6 py-3.5 text-right">Amount Paid</th>
                            <th class="px-6 py-3.5 text-center">Status</th>
                            <th class="px-6 py-3.5 text-center">Receipt PDF</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        @forelse($payments as $pmt)
                        <tr class="hover:bg-gray-50 transition">
                            <td class="px-6 py-3.5 font-mono font-bold text-gray-900">
                                {{ $pmt->receipt_number }}
                            </td>
                            <td class="px-6 py-3.5 font-mono text-gray-600">
                                {{ $pmt->paid_at->format('M d, Y &bull; H:i') }}
                            </td>
                            <td class="px-6 py-3.5 font-semibold text-gray-800 uppercase">
                                {{ str_replace('_', ' ', $pmt->payment_mode) }}
                            </td>
                            <td class="px-6 py-3.5 font-mono text-gray-500">
                                {{ $pmt->gateway_transaction_id ?? ($pmt->cheque_number ? 'Cheque: ' . $pmt->cheque_number : 'Cash Counter') }}
                            </td>
                            <td class="px-6 py-3.5 text-right font-mono font-bold text-gray-900">
                                {{ \App\Support\MoneyFormatter::format($pmt->total_amount, $tenant) }}
                            </td>
                            <td class="px-6 py-3.5 text-center">
                                @if($pmt->status === 'completed')
                                    <span class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase bg-green-100 text-green-800">Cleared</span>
                                @elseif($pmt->status === 'voided')
                                    <span class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase bg-red-100 text-red-800">
                                        {{ $pmt->cheque_status === 'bounced' ? 'Bounced' : 'Voided' }}
                                    </span>
                                @else
                                    <span class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase bg-gray-100 text-gray-800">{{ ucfirst($pmt->status) }}</span>
                                @endif
                            </td>
                            <td class="px-6 py-3.5 text-center">
                                <a href="{{ route('tenant.students.fees.payments.receipt', ['student' => $selectedChild, 'payment' => $pmt, 'pdf' => 1]) }}"
                                   target="_blank"
                                   class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-bold text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-xl hover:bg-emerald-100 transition shadow-sm">
                                    <span>🧾</span>
                                    <span>Receipt</span>
                                </a>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="7" class="px-6 py-12 text-center text-gray-400">
                                No payment receipts recorded for this student yet.
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
@endsection
