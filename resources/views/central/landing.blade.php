@extends('layouts.central')

@section('title', 'EduSaaS — Modern School Management Platform with 1-Month Free Trial')

@section('content')
<!-- Hero Section -->
<section class="relative overflow-hidden pt-16 pb-20 lg:pt-24 lg:pb-28 bg-gradient-to-b from-blue-50/50 to-white">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 text-center">
        <span class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full text-xs font-semibold bg-blue-100 text-blue-700 mb-6">
            ✨ Start Your 1-Month Free Trial • No Credit Card Required
        </span>
        <h1 class="text-4xl sm:text-5xl lg:text-6xl font-extrabold text-gray-900 tracking-tight leading-tight max-w-4xl mx-auto">
            Everything your school needs, unified in a <span class="text-blue-600">multi-tenant workspace</span>.
        </h1>
        <p class="mt-6 text-lg sm:text-xl text-gray-600 max-w-2xl mx-auto">
            From student records, daily attendance alerts, and fee receipts to custom domains and parent portals — launch your school's digital portal in 60 seconds.
        </p>

        <div class="mt-10 flex flex-col sm:flex-row items-center justify-center gap-4">
            <a href="{{ route('register') }}" class="w-full sm:w-auto px-8 py-3.5 text-base font-bold text-white bg-blue-600 rounded-xl hover:bg-blue-700 shadow-lg shadow-blue-500/25 transition">
                Start Your 1-Month Free Trial &rarr;
            </a>
            <a href="#pricing" class="w-full sm:w-auto px-8 py-3.5 text-base font-semibold text-gray-700 bg-white border border-gray-300 rounded-xl hover:bg-gray-50 transition">
                View Pricing & Plans
            </a>
        </div>

        <div class="mt-12 text-xs text-gray-500 flex items-center justify-center gap-6">
            <span>✓ Dedicated Subdomain</span>
            <span>✓ Custom Domain Ready</span>
            <span>✓ Instant Setup</span>
            <span>✓ Role-Based Access</span>
        </div>
    </div>
</section>

<!-- Features Grid -->
<section id="features" class="py-20 bg-white border-t border-gray-100">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center max-w-3xl mx-auto mb-16">
            <h2 class="text-xs font-bold tracking-widest text-blue-600 uppercase">Core Architecture & Capabilities</h2>
            <p class="mt-2 text-3xl font-extrabold text-gray-900 tracking-tight sm:text-4xl">
                Engineered for Complete Educational Governance
            </p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
            <!-- Feature 1 -->
            <div class="p-6 rounded-2xl border border-gray-200 hover:border-blue-400 hover:shadow-md transition bg-gray-50/50">
                <div class="w-12 h-12 rounded-xl bg-blue-100 text-blue-600 flex items-center justify-center text-2xl mb-4">
                    🏫
                </div>
                <h3 class="text-xl font-bold text-gray-900">Student Information System</h3>
                <p class="mt-2 text-sm text-gray-600">
                    Comprehensive student dossiers, academic year transitions, section assignments, and sibling-linked guardian profiles.
                </p>
            </div>

            <!-- Feature 2 -->
            <div class="p-6 rounded-2xl border border-gray-200 hover:border-blue-400 hover:shadow-md transition bg-gray-50/50">
                <div class="w-12 h-12 rounded-xl bg-green-100 text-green-600 flex items-center justify-center text-2xl mb-4">
                    📋
                </div>
                <h3 class="text-xl font-bold text-gray-900">One-Tap Daily Attendance</h3>
                <p class="mt-2 text-sm text-gray-600">
                    Mobile-optimized class attendance grid with queued parent absence email alerts dispatched automatically.
                </p>
            </div>

            <!-- Feature 3 -->
            <div class="p-6 rounded-2xl border border-gray-200 hover:border-blue-400 hover:shadow-md transition bg-gray-50/50">
                <div class="w-12 h-12 rounded-xl bg-purple-100 text-purple-600 flex items-center justify-center text-2xl mb-4">
                    💳
                </div>
                <h3 class="text-xl font-bold text-gray-900">Fee Ledger & Receipts</h3>
                <p class="mt-2 text-sm text-gray-600">
                    Pessimistic locking payment allocations, minor units currency accuracy, partial payments, and PDF receipt printing.
                </p>
            </div>

            <!-- Feature 4 -->
            <div class="p-6 rounded-2xl border border-gray-200 hover:border-blue-400 hover:shadow-md transition bg-gray-50/50">
                <div class="w-12 h-12 rounded-xl bg-yellow-100 text-yellow-600 flex items-center justify-center text-2xl mb-4">
                    📥
                </div>
                <h3 class="text-xl font-bold text-gray-900">Bulk Excel / CSV Onboarding</h3>
                <p class="mt-2 text-sm text-gray-600">
                    Dry-run validation engine previewing row errors before atomic import of classes, sections, and deduplicated guardians.
                </p>
            </div>

            <!-- Feature 5 -->
            <div class="p-6 rounded-2xl border border-gray-200 hover:border-blue-400 hover:shadow-md transition bg-gray-50/50">
                <div class="w-12 h-12 rounded-xl bg-indigo-100 text-indigo-600 flex items-center justify-center text-2xl mb-4">
                    👨‍👩‍👦
                </div>
                <h3 class="text-xl font-bold text-gray-900">Parent Portal & Circulars</h3>
                <p class="mt-2 text-sm text-gray-600">
                    Dedicated multi-child switcher for parents to inspect attendance histories, homework assignments, and fee status.
                </p>
            </div>

            <!-- Feature 6 -->
            <div class="p-6 rounded-2xl border border-gray-200 hover:border-blue-400 hover:shadow-md transition bg-gray-50/50">
                <div class="w-12 h-12 rounded-xl bg-red-100 text-red-600 flex items-center justify-center text-2xl mb-4">
                    🌐
                </div>
                <h3 class="text-xl font-bold text-gray-900">Subdomain & Custom Domain</h3>
                <p class="mt-2 text-sm text-gray-600">
                    Instant <code class="text-xs bg-gray-100 px-1 py-0.5 rounded">{school}.schoolsaas.test</code> routing, plus verified CNAME mapping for school domains.
                </p>
            </div>
        </div>
    </div>
</section>

<!-- Dynamic Pricing Table -->
<section id="pricing" class="py-20 bg-gray-50 border-t border-gray-200">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center max-w-3xl mx-auto mb-16">
            <h2 class="text-xs font-bold tracking-widest text-blue-600 uppercase">Transparent Subscription Plans</h2>
            <p class="mt-2 text-3xl font-extrabold text-gray-900 tracking-tight sm:text-4xl">
                Choose the Right Tier for Your Student Body
            </p>
            <p class="mt-4 text-gray-600">All tiers include an unrestricted 30-day free trial on signup.</p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
            @foreach($plans as $plan)
            <div class="bg-white rounded-2xl shadow-sm border {{ $plan->slug === 'growth' ? 'border-blue-600 ring-2 ring-blue-600 ring-opacity-20' : 'border-gray-200' }} p-8 flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between mb-4">
                        <h3 class="text-2xl font-bold text-gray-900">{{ $plan->name }}</h3>
                        @if($plan->slug === 'growth')
                            <span class="px-3 py-1 text-xs font-bold uppercase tracking-wider bg-blue-100 text-blue-700 rounded-full">
                                Most Popular
                            </span>
                        @endif
                    </div>
                    <div class="mb-6">
                        <span class="text-4xl font-extrabold text-gray-900">₹{{ number_format($plan->price_monthly / 100) }}</span>
                        <span class="text-sm text-gray-500 font-medium">/ month</span>
                        <div class="text-xs text-gray-500 mt-1">₹{{ number_format($plan->price_yearly / 100) }} billed annually</div>
                    </div>

                    <div class="border-t border-gray-100 pt-6 mb-6">
                        <div class="text-xs font-semibold text-gray-400 uppercase tracking-wider mb-4">Capacity & Gated Features</div>
                        <ul class="space-y-3 text-sm text-gray-600">
                            <li class="flex items-center gap-3">
                                <span class="text-blue-600 font-bold">✓</span>
                                Up to <strong class="text-gray-900">{{ $plan->max_students }} Students</strong>
                            </li>
                            <li class="flex items-center gap-3">
                                <span class="{{ $plan->hasFeature('attendance') ? 'text-blue-600' : 'text-gray-300' }} font-bold">✓</span>
                                Daily Attendance Grid
                            </li>
                            <li class="flex items-center gap-3">
                                <span class="{{ $plan->hasFeature('fees') ? 'text-blue-600' : 'text-gray-300' }} font-bold">✓</span>
                                Fee Management & Receipts
                            </li>
                            <li class="flex items-center gap-3">
                                <span class="{{ $plan->hasFeature('bulk_import') ? 'text-blue-600' : 'text-gray-300' }} font-bold">✓</span>
                                Bulk Excel Import
                            </li>
                            <li class="flex items-center gap-3">
                                <span class="{{ $plan->hasFeature('sms_alerts') ? 'text-blue-600' : 'text-gray-300' }} font-bold">{{ $plan->hasFeature('sms_alerts') ? '✓' : '✗' }}</span>
                                <span class="{{ $plan->hasFeature('sms_alerts') ? '' : 'text-gray-400 line-through' }}">SMS Alerts</span>
                            </li>
                            <li class="flex items-center gap-3">
                                <span class="{{ $plan->hasFeature('custom_domain') ? 'text-blue-600' : 'text-gray-300' }} font-bold">✓</span>
                                Custom Domain Mapping
                            </li>
                        </ul>
                    </div>
                </div>

                <a href="{{ route('register') }}" class="w-full text-center py-3 px-4 rounded-xl font-bold text-sm {{ $plan->slug === 'growth' ? 'bg-blue-600 hover:bg-blue-700 text-white shadow-md' : 'bg-gray-100 hover:bg-gray-200 text-gray-800' }} transition">
                    Start {{ $plan->trial_days }}-Day Free Trial
                </a>
            </div>
            @endforeach
        </div>
    </div>
</section>

<!-- FAQ Section -->
<section id="faq" class="py-20 bg-white border-t border-gray-200">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
        <h2 class="text-3xl font-extrabold text-center text-gray-900 mb-12">Frequently Asked Questions</h2>
        <div class="space-y-6">
            <div class="p-6 bg-gray-50 rounded-xl border border-gray-100">
                <h3 class="font-bold text-gray-900 text-lg">How does the 1-month free trial work?</h3>
                <p class="mt-2 text-sm text-gray-600">Register your school with your admin email. You will receive an activation email; clicking it immediately activates your 30-day trial with full plan features. No credit card is required upfront.</p>
            </div>
            <div class="p-6 bg-gray-50 rounded-xl border border-gray-100">
                <h3 class="font-bold text-gray-900 text-lg">Can we use our school's own domain name?</h3>
                <p class="mt-2 text-sm text-gray-600">Yes! You can choose a free subdomain like <code class="bg-gray-200 px-1 py-0.5 rounded text-xs">dps.schoolsaas.test</code> or map your custom domain (e.g. <code class="bg-gray-200 px-1 py-0.5 rounded text-xs">portal.myschool.edu</code>) via CNAME.</p>
            </div>
            <div class="p-6 bg-gray-50 rounded-xl border border-gray-100">
                <h3 class="font-bold text-gray-900 text-lg">Is tenant data strictly isolated?</h3>
                <p class="mt-2 text-sm text-gray-600">Yes. Every school operates in an isolated tenant context enforced at the database level with global Eloquent tenant scopes and unique UUID keys.</p>
            </div>
        </div>
    </div>
</section>
@endsection
