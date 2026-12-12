@extends('layouts.tenant')

@section('title', 'Parent Portal — ' . $tenant->school_name)

@section('content')
<div class="space-y-6">
    <!-- Multi-Child Switcher -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-white rounded-2xl border border-gray-200 p-5 shadow-sm">
        <div>
            <h1 class="text-xl sm:text-2xl font-extrabold text-gray-900">Parent Portal — {{ $user->name }}</h1>
            @if($selectedChild)
                <p class="text-xs text-gray-500 mt-1">
                    Viewing: <strong class="text-gray-800">{{ $selectedChild->full_name }}</strong>
                    ({{ $selectedChild->admission_number }}) &bull;
                    {{ $selectedChild->currentEnrollment?->schoolClass?->name ?? 'Unassigned' }} - {{ $selectedChild->currentEnrollment?->section?->name ?? '-' }}
                </p>
            @endif
        </div>

        @if($children->count() > 1)
            <div class="flex flex-wrap gap-2">
                @foreach($children as $child)
                    <a href="{{ route('tenant.portal.parent', ['student_id' => $child->id]) }}"
                       class="px-3.5 py-2 rounded-xl text-xs font-bold transition {{ $selectedChild && $selectedChild->id === $child->id ? 'bg-tenant-primary text-white shadow-sm' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' }}">
                        {{ $child->full_name }}
                    </a>
                @endforeach
            </div>
        @endif
    </div>

    @if($selectedChild)
        @include('tenant.partials.today_schedule')

        <!-- Attendance & Fee KPI Cards -->
        <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
            <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm">
                <span class="text-[11px] font-bold text-gray-400 uppercase">This Month Attendance</span>
                <div class="text-xl font-extrabold text-blue-700 font-mono mt-1">{{ $attendanceSummary['percentage'] }}%</div>
                <span class="text-[11px] text-gray-500">{{ $attendanceSummary['present'] }}/{{ $attendanceSummary['total'] }} days</span>
            </div>
            <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm">
                <span class="text-[11px] font-bold text-gray-400 uppercase">Total Billed</span>
                <div class="text-xl font-extrabold text-gray-900 font-mono mt-1">{{ \App\Support\MoneyFormatter::format($totalBilled, $tenant) }}</div>
            </div>
            <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm">
                <span class="text-[11px] font-bold text-gray-400 uppercase">Total Paid</span>
                <div class="text-xl font-extrabold text-emerald-700 font-mono mt-1">{{ \App\Support\MoneyFormatter::format($totalPaid, $tenant) }}</div>
            </div>
            <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm">
                <span class="text-[11px] font-bold text-gray-400 uppercase">Advance Wallet</span>
                <div class="text-xl font-extrabold text-purple-700 font-mono mt-1">{{ \App\Support\MoneyFormatter::format($advanceBalance, $tenant) }}</div>
            </div>
            <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm">
                <span class="text-[11px] font-bold text-gray-400 uppercase">Net Balance Due</span>
                <div class="text-xl font-extrabold text-red-600 font-mono mt-1">{{ \App\Support\MoneyFormatter::format($totalNetDue, $tenant) }}</div>
            </div>
        </div>

        <!-- What You Missed Today (Absentee Catchup Cards) -->
        @if($catchupCards->isNotEmpty())
            <div class="bg-amber-50/70 rounded-2xl border border-amber-200 p-6 space-y-4">
                <div class="flex items-center justify-between">
                    <h2 class="text-base font-extrabold text-amber-900">📦 What You Missed — Absentee Catchup Packs</h2>
                    <a href="{{ route('tenant.portal.student.notes', ['student_id' => $selectedChild->id]) }}" class="text-xs font-bold text-amber-800 hover:underline">
                        Open Time-Travel Notebook &rarr;
                    </a>
                </div>
                @foreach($catchupCards as $card)
                    <div class="bg-white rounded-xl border border-amber-200 p-4 space-y-2">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-amber-900">Missed Date: {{ $card['pack']->catchup_date->format('M d, Y') }}</span>
                            <form method="POST" action="{{ route('tenant.portal.student.catchup.complete', $card['pack']) }}">
                                @csrf
                                <input type="hidden" name="student_id" value="{{ $selectedChild->id }}">
                                <button type="submit" class="px-3 py-1 text-[11px] font-bold text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-lg hover:bg-emerald-100">
                                    ✓ Mark Completed
                                </button>
                            </form>
                        </div>
                        @foreach($card['notes'] as $note)
                            <div class="text-xs border-t border-gray-100 pt-2">
                                <div class="font-bold text-gray-900">{{ $note->subject?->name }}: {{ $note->topic_title }}</div>
                                <p class="text-gray-600 mt-0.5">{{ \Illuminate\Support\Str::limit($note->summary_markdown, 180) }}</p>
                                @if($note->homework_text)
                                    <div class="text-amber-800 mt-1"><strong>Homework:</strong> {{ $note->homework_text }}</div>
                                @endif
                                @if($note->attachments->isNotEmpty())
                                    <div class="flex flex-wrap gap-2 mt-1.5">
                                        @foreach($note->attachments as $att)
                                            <a href="{{ route('tenant.classroom.attachments.download', $att) }}" class="text-blue-600 font-semibold hover:underline">📎 {{ $att->original_name }}</a>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endforeach
            </div>
        @endif

        <!-- Fee Ledgers & Receipts -->
        <div id="fees-section" class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-4">
                <h2 class="text-base font-bold text-gray-900">Fee Invoices</h2>
                <div class="overflow-x-auto">
                    <table class="min-w-full text-xs text-left">
                        <thead class="bg-gray-50 text-gray-500 uppercase text-[11px]">
                            <tr>
                                <th class="px-3 py-2">Invoice / Head</th>
                                <th class="px-3 py-2 text-right">Net Payable</th>
                                <th class="px-3 py-2 text-right">Paid</th>
                                <th class="px-3 py-2">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse($ledgers as $l)
                                <tr>
                                    <td class="px-3 py-2">
                                        <div class="font-mono font-bold">{{ $l->invoice_number }}</div>
                                        <div class="text-[11px] text-gray-500">{{ $l->feeHead?->name }}</div>
                                    </td>
                                    <td class="px-3 py-2 text-right font-mono">{{ \App\Support\MoneyFormatter::format($l->net_payable_amount, $tenant) }}</td>
                                    <td class="px-3 py-2 text-right font-mono text-emerald-700">{{ \App\Support\MoneyFormatter::format($l->paid_amount, $tenant) }}</td>
                                    <td class="px-3 py-2 uppercase text-[10px] font-bold">{{ $l->status }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="px-3 py-6 text-center text-gray-400">No fee invoices found.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div id="receipts-section" class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-4">
                <h2 class="text-base font-bold text-gray-900">Payment Receipts</h2>
                <div class="overflow-x-auto">
                    <table class="min-w-full text-xs text-left">
                        <thead class="bg-gray-50 text-gray-500 uppercase text-[11px]">
                            <tr>
                                <th class="px-3 py-2">Receipt No</th>
                                <th class="px-3 py-2">Date</th>
                                <th class="px-3 py-2 text-right">Amount</th>
                                <th class="px-3 py-2 text-right">PDF</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse($payments as $p)
                                <tr>
                                    <td class="px-3 py-2 font-mono font-bold">{{ $p->receipt_number }}</td>
                                    <td class="px-3 py-2">{{ $p->paid_at?->format('M d, Y') }}</td>
                                    <td class="px-3 py-2 text-right font-mono font-bold text-emerald-700">{{ \App\Support\MoneyFormatter::format($p->total_amount, $tenant) }}</td>
                                    <td class="px-3 py-2 text-right">
                                        <a href="{{ route('tenant.students.fees.payments.receipt', ['student' => $selectedChild->id, 'payment' => $p->id]) }}"
                                           class="text-blue-600 font-bold hover:underline">Download PDF</a>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="px-3 py-6 text-center text-gray-400">No payments recorded yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- School Notices Feed -->
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-4">
            <h2 class="text-base font-bold text-gray-900">📢 School Notices</h2>
            <div class="divide-y divide-gray-100">
                @forelse($notices as $n)
                    <div class="py-3">
                        <div class="font-bold text-sm text-gray-900">{{ $n->title }}</div>
                        <p class="text-xs text-gray-600 mt-1">{{ $n->body ?? $n->content }}</p>
                    </div>
                @empty
                    <p class="text-xs text-gray-400 py-4">No notices for your child's class.</p>
                @endforelse
            </div>
        </div>
    @endif
</div>
@endsection
