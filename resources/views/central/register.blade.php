@extends('layouts.central')

@section('title', 'Register Your School — 1-Month Free Trial')

@section('content')
<div class="py-12 sm:py-16 bg-gray-50 flex items-center justify-center">
    <div class="max-w-2xl w-full mx-auto px-4 sm:px-6"
         x-data="{
            domainType: 'subdomain',
            subdomain: '{{ old('subdomain', '') }}',
            customDomain: '{{ old('custom_domain', '') }}',
            status: null,
            message: '',
            checking: false,
            timer: null,

            checkAvailability() {
                if (!this.subdomain || this.subdomain.length < 3) {
                    this.status = null;
                    this.message = '';
                    return;
                }
                this.checking = true;
                clearTimeout(this.timer);
                this.timer = setTimeout(() => {
                    fetch('{{ route('api.check-subdomain') }}?subdomain=' + encodeURIComponent(this.subdomain))
                        .then(res => res.json().then(data => ({ status: res.status, body: data })))
                        .then(result => {
                            this.checking = false;
                            this.status = result.status === 200 ? 'available' : 'unavailable';
                            this.message = result.body.message;
                        })
                        .catch(() => {
                            this.checking = false;
                            this.status = 'error';
                            this.message = 'Error verifying subdomain.';
                        });
                }, 350);
            },

            autoSlugify(name) {
                if (!this.subdomain || this.subdomain === '') {
                    this.subdomain = name.toLowerCase().replace(/[^a-z0-9]/g, '-').replace(/-+/g, '-').replace(/^-|-$/g, '').substring(0, 30);
                    this.checkAvailability();
                }
            }
         }">

        <div class="bg-white py-8 px-6 sm:px-10 rounded-2xl shadow-sm border border-gray-200">
            <div class="text-center mb-8">
                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-blue-100 text-blue-700 mb-2">
                    30-Day Free Trial
                </span>
                <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">Create School Workspace</h1>
                <p class="text-sm text-gray-500 mt-2">Get started with a full-featured trial. Verify your email to activate.</p>
            </div>

            @if ($errors->any())
                <div class="mb-6 p-4 rounded-xl bg-red-50 border border-red-200 text-sm text-red-700">
                    <p class="font-bold mb-1">Please fix the following issues:</p>
                    <ul class="list-disc list-inside space-y-1">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form action="{{ route('register') }}" method="POST" class="space-y-6">
                @csrf

                <!-- School Profile -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="school_name" class="block text-sm font-semibold text-gray-700">School Name</label>
                        <input type="text" name="school_name" id="school_name" value="{{ old('school_name') }}" required
                               @input="autoSlugify($event.target.value)"
                               placeholder="e.g. St. Xavier International Academy"
                               class="mt-1.5 block w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm focus:border-blue-600 focus:ring-1 focus:ring-blue-600 outline-none">
                    </div>
                    <div>
                        <label for="country_code" class="block text-sm font-semibold text-gray-700">Country / Region</label>
                        <select name="country_code" id="country_code" required
                                class="mt-1.5 block w-full rounded-xl border border-gray-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:ring-1 focus:ring-blue-600 outline-none bg-white">
                            @foreach($countries ?? [] as $code => $country)
                                <option value="{{ $code }}" {{ old('country_code', 'US') === $code ? 'selected' : '' }}>
                                    {{ $country['flag'] }} {{ $country['name'] }} ({{ $country['currency'] }}, {{ $country['dial_code'] }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <!-- Domain Options Toggle -->
                <div class="p-4 bg-gray-50 rounded-xl border border-gray-200">
                    <label class="block text-sm font-semibold text-gray-900 mb-2">Portal Domain Choice</label>
                    <div class="grid grid-cols-2 gap-2 mb-4">
                        <button type="button"
                                @click="domainType = 'subdomain'"
                                :class="domainType === 'subdomain' ? 'bg-blue-600 text-white shadow-sm' : 'bg-white text-gray-700 hover:bg-gray-100 border border-gray-200'"
                                class="py-2 px-3 text-xs font-bold rounded-lg transition text-center">
                            Option 1: Subdomain
                        </button>
                        <button type="button"
                                @click="domainType = 'custom'"
                                :class="domainType === 'custom' ? 'bg-blue-600 text-white shadow-sm' : 'bg-white text-gray-700 hover:bg-gray-100 border border-gray-200'"
                                class="py-2 px-3 text-xs font-bold rounded-lg transition text-center">
                            Option 2: Custom Domain
                        </button>
                    </div>

                    <input type="hidden" name="domain_type" :value="domainType">

                    <!-- Subdomain Field -->
                    <div>
                        <label for="subdomain" class="block text-xs font-semibold text-gray-600">Subdomain (Primary / Fallback URL)</label>
                        <div class="mt-1 flex rounded-xl shadow-sm">
                            <input type="text" name="subdomain" id="subdomain"
                                   x-model="subdomain"
                                   @input="checkAvailability()"
                                   placeholder="stxavier"
                                   required
                                   class="block w-full min-w-0 flex-1 rounded-none rounded-l-xl border border-gray-300 px-4 py-2.5 text-sm lowercase focus:border-blue-600 focus:ring-1 focus:ring-blue-600 outline-none">
                            <span class="inline-flex items-center px-4 rounded-r-xl border border-l-0 border-gray-300 bg-gray-100 text-gray-500 text-sm font-medium">
                                .{{ config('app.central_domain', 'schoolsaas.test') }}
                            </span>
                        </div>

                        <!-- Live Availability Feedback -->
                        <div class="mt-2 text-xs flex items-center gap-1.5" x-cloak>
                            <span x-show="checking" class="text-gray-500 animate-pulse">Checking availability...</span>
                            <span x-show="!checking && status === 'available'" class="text-green-600 font-semibold flex items-center gap-1">
                                ✓ <span x-text="message"></span>
                            </span>
                            <span x-show="!checking && status === 'unavailable'" class="text-red-600 font-semibold flex items-center gap-1">
                                ✗ <span x-text="message"></span>
                            </span>
                        </div>
                    </div>

                    <!-- Custom Domain Field (Revealed if Option 2) -->
                    <div x-show="domainType === 'custom'" class="mt-4 pt-4 border-t border-gray-200" x-cloak>
                        <label for="custom_domain" class="block text-xs font-semibold text-gray-600">Your School Custom Domain</label>
                        <input type="text" name="custom_domain" id="custom_domain"
                               x-model="customDomain"
                               value="{{ old('custom_domain') }}"
                               placeholder="portal.stxavier.edu.in"
                               class="mt-1 block w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm focus:border-blue-600 focus:ring-1 focus:ring-blue-600 outline-none">

                        <div class="mt-3 p-3 bg-blue-50 border border-blue-200 rounded-lg text-xs text-blue-800">
                            <strong>CNAME DNS Setup:</strong> Point your custom domain's CNAME record to:
                            <code class="block mt-1 font-mono font-bold bg-white px-2 py-1 rounded border border-blue-200 text-blue-900">
                                cname.{{ config('app.central_domain', 'schoolsaas.test') }}
                            </code>
                            <span class="text-blue-600 mt-1 block">You can use your assigned subdomain immediately while DNS propagates.</span>
                        </div>
                    </div>
                </div>

                <!-- Admin Details -->
                <div class="border-t border-gray-200 pt-6">
                    <h2 class="text-sm font-bold text-gray-900 mb-4">Initial School Administrator Account</h2>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="sm:col-span-2">
                            <label for="admin_name" class="block text-sm font-semibold text-gray-700">Administrator Full Name</label>
                            <input type="text" name="admin_name" id="admin_name" value="{{ old('admin_name') }}" required
                                   placeholder="Dr. Rajesh Sharma"
                                   class="mt-1.5 block w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm focus:border-blue-600 focus:ring-1 focus:ring-blue-600 outline-none">
                        </div>

                        <div>
                            <label for="email" class="block text-sm font-semibold text-gray-700">Admin Email Address</label>
                            <input type="email" name="email" id="email" value="{{ old('email') }}" required
                                   placeholder="admin@stxavier.edu"
                                   class="mt-1.5 block w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm focus:border-blue-600 focus:ring-1 focus:ring-blue-600 outline-none">
                            <p class="text-xs text-gray-500 mt-1">Verification link will be sent here.</p>
                        </div>

                        <div>
                            <label for="phone" class="block text-sm font-semibold text-gray-700">Admin Phone Number</label>
                            <div class="mt-1.5 flex rounded-xl shadow-sm">
                                <select name="phone_dial_code" class="rounded-l-xl border border-r-0 border-gray-300 bg-gray-50 px-3 py-2.5 text-xs font-semibold text-gray-700 focus:border-blue-600 focus:ring-1 focus:ring-blue-600 outline-none">
                                    @foreach($dialCodes ?? [] as $item)
                                        <option value="{{ $item['dial_code'] }}" {{ old('phone_dial_code', '+1') === $item['dial_code'] ? 'selected' : '' }}>
                                            {{ $item['flag'] }} {{ $item['dial_code'] }}
                                        </option>
                                    @endforeach
                                </select>
                                <input type="text" name="phone" id="phone" value="{{ old('phone') }}"
                                       placeholder="415 555 2671"
                                       class="block w-full min-w-0 flex-1 rounded-none rounded-r-xl border border-gray-300 px-4 py-2.5 text-sm focus:border-blue-600 focus:ring-1 focus:ring-blue-600 outline-none">
                            </div>
                            <p class="text-xs text-gray-400 mt-1">Country code prefix will be formatted automatically.</p>
                        </div>

                        <div>
                            <label for="password" class="block text-sm font-semibold text-gray-700">Password</label>
                            <input type="password" name="password" id="password" required minlength="8"
                                   placeholder="••••••••"
                                   class="mt-1.5 block w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm focus:border-blue-600 focus:ring-1 focus:ring-blue-600 outline-none">
                        </div>

                        <div>
                            <label for="password_confirmation" class="block text-sm font-semibold text-gray-700">Confirm Password</label>
                            <input type="password" name="password_confirmation" id="password_confirmation" required minlength="8"
                                   placeholder="••••••••"
                                   class="mt-1.5 block w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm focus:border-blue-600 focus:ring-1 focus:ring-blue-600 outline-none">
                        </div>
                    </div>
                </div>

                <div class="pt-4">
                    <button type="submit"
                            class="w-full py-3.5 px-4 text-base font-bold text-white bg-blue-600 rounded-xl hover:bg-blue-700 shadow-lg shadow-blue-500/25 transition">
                        Register School & Send Verification Email &rarr;
                    </button>
                    <p class="text-xs text-gray-500 text-center mt-3">
                        By continuing, you agree to our Terms of Service and Privacy Policy.
                    </p>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
