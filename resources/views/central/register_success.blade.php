@extends('layouts.central')

@section('title', 'Registration Successful — Check Your Email')

@section('content')
<div class="py-16 bg-gray-50 flex items-center justify-center">
    <div class="max-w-md w-full mx-auto px-4 text-center">
        <div class="w-16 h-16 rounded-2xl bg-blue-100 text-blue-600 flex items-center justify-center text-3xl mx-auto mb-6 shadow-sm">
            ✉️
        </div>

        <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">Check Your Inbox!</h1>
        <p class="mt-3 text-sm text-gray-600">
            We have dispatched a signed verification link to your email address:
            <strong class="text-gray-900 block mt-1 font-semibold">{{ session('email', 'your email address') }}</strong>
        </p>

        <div class="mt-8 bg-white p-6 rounded-2xl border border-gray-200 shadow-sm text-left text-sm text-gray-600 space-y-3">
            <div class="flex items-start gap-3">
                <span class="font-bold text-blue-600">1.</span>
                <span>Open the verification email and click <strong>Activate 30-Day Free Trial</strong>.</span>
            </div>
            <div class="flex items-start gap-3">
                <span class="font-bold text-blue-600">2.</span>
                <span>You will be redirected straight to your school portal login.</span>
            </div>
            <div class="flex items-start gap-3">
                <span class="font-bold text-blue-600">3.</span>
                <span>Sign in with your admin credentials to complete the onboarding checklist.</span>
            </div>
        </div>

        <div class="mt-8">
            <a href="{{ route('central.landing') }}" class="text-sm font-semibold text-blue-600 hover:text-blue-700">
                &larr; Return to Home
            </a>
        </div>
    </div>
</div>
@endsection
