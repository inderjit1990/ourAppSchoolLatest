@extends('layouts.tenant')

@section('title', 'Payment Successful')

@section('content')
<div class="max-w-xl mx-auto bg-white rounded-2xl border border-emerald-200 shadow-sm p-8 text-center space-y-4">
    <div class="text-4xl">✅</div>
    <h1 class="text-2xl font-bold text-gray-900">Payment Successful</h1>
    <p class="text-sm text-gray-600">Order <strong>{{ $order->order_reference }}</strong> for {{ $order->student?->full_name }} has been recorded.</p>
    @if($order->payment)
        <p class="text-sm font-semibold text-emerald-700">Receipt No: {{ $order->payment->receipt_number }}</p>
    @endif
    <div class="pt-4 flex justify-center gap-3">
        <a href="{{ route('tenant.portal.parent.fees') }}" class="px-4 py-2 rounded-xl border text-sm font-semibold">Back to Fees</a>
    </div>
</div>
@endsection
