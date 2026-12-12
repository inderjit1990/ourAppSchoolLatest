@extends('layouts.tenant')

@section('title', 'Pay Fees Online')

@section('content')
<div class="max-w-5xl mx-auto space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-gray-900">Pay School Fees Online — {{ $student->full_name }}</h1>
        <p class="text-sm text-gray-500">Select unpaid fee ledgers and complete payment securely.</p>
    </div>

    @if($ledgers->isEmpty())
        <div class="bg-white rounded-2xl border border-gray-200 p-8 text-center text-gray-500">All fee ledgers are paid!</div>
    @elseif($gateways->isEmpty())
        <div class="bg-white rounded-2xl border border-amber-200 p-6 text-amber-800 text-sm">No online payment gateways are currently enabled by your school.</div>
    @else
        <form method="POST" action="{{ route('tenant.portal.parent.fees.checkout') }}" class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-4">
            @csrf
            <input type="hidden" name="student_id" value="{{ $student->id }}">

            <div class="space-y-2">
                @foreach($ledgers as $ledger)
                    <label class="flex items-center justify-between p-4 rounded-xl border border-gray-200 hover:bg-gray-50 cursor-pointer">
                        <span class="flex items-center gap-3">
                            <input type="checkbox" name="ledger_ids[]" value="{{ $ledger->id }}" checked class="rounded text-indigo-600">
                            <div>
                                <div class="font-bold text-gray-900">{{ $ledger->feeStructure?->name ?? 'Fee Ledger' }}</div>
                                <div class="text-xs text-gray-500">Due: {{ $ledger->due_date?->format('d M Y') }}</div>
                            </div>
                        </span>
                        <span class="font-bold text-gray-900">{{ $tenant->formatMoney($ledger->remainingDue()) }}</span>
                    </label>
                @endforeach
            </div>

            @if($student->advanceWallet && $student->advanceWallet->balance > 0)
                <label class="inline-flex items-center gap-2 text-sm text-indigo-700 font-semibold">
                    <input type="checkbox" name="use_wallet" value="1" class="rounded">
                    Apply Advance Wallet Balance ({{ $tenant->formatMoney($student->advanceWallet->balance) }})
                </label>
            @endif

            <div class="flex flex-wrap items-center justify-between gap-4 pt-3 border-t border-gray-100">
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Payment Gateway</label>
                    <select name="provider" class="rounded-xl border-gray-300 text-sm">
                        @foreach($gateways as $gw)
                            <option value="{{ $gw->provider }}">{{ strtoupper($gw->provider) }} {{ $gw->is_test_mode ? '(Test Mode)' : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="px-6 py-2.5 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700">Pay Now</button>
            </div>
        </form>
    @endif
</div>
@endsection
