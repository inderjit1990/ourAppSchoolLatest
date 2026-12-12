@extends('layouts.tenant')

@section('title', 'Mock Payment Checkout')

@section('content')
<div class="max-w-lg mx-auto bg-white rounded-2xl border border-gray-200 shadow-sm p-8 space-y-6 text-center">
    <h1 class="text-xl font-bold text-gray-900">Mock Payment Gateway Simulator</h1>
    <p class="text-sm text-gray-500">Order Reference: <strong>{{ $order->order_reference }}</strong></p>
    <div class="text-3xl font-extrabold text-indigo-600">{{ $tenant->formatMoney($order->amount) }}</div>
    <form method="POST" action="{{ route('tenant.portal.parent.fees.mock-complete', $order) }}">
        @csrf
        <button type="submit" class="w-full py-3 rounded-xl bg-emerald-600 text-white font-semibold hover:bg-emerald-700">
            Simulate Successful Payment
        </button>
    </form>
</div>
@endsection
