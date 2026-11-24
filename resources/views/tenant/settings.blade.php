@extends('layouts.tenant')

@section('title', 'School Settings — ' . $tenant->school_name)

@section('content')
<div class="max-w-4xl mx-auto space-y-8">
    <div>
        <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">School Profile & Settings</h1>
        <p class="text-sm text-gray-500 mt-1">Manage school identity, branding colors, receipt prefixes, and custom domains.</p>
    </div>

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

    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 sm:p-8">
        <form action="{{ route('tenant.settings.update') }}" method="POST" enctype="multipart/form-data" class="space-y-6">
            @csrf

            <!-- School Name -->
            <div>
                <label for="school_name" class="block text-sm font-semibold text-gray-700">School Name</label>
                <input type="text" name="school_name" id="school_name" value="{{ old('school_name', $tenant->school_name) }}" required
                       class="mt-1.5 block w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm focus:border-blue-600 focus:ring-1 focus:ring-blue-600 outline-none">
            </div>

            <!-- Primary Color & Receipt Prefix -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                <div>
                    <label for="primary_color" class="block text-sm font-semibold text-gray-700">Primary Brand Color</label>
                    <div class="mt-1.5 flex items-center gap-3">
                        <input type="color" name="primary_color" id="primary_color" value="{{ old('primary_color', $tenant->primary_color) }}"
                               class="h-10 w-16 rounded cursor-pointer border border-gray-300">
                        <span class="text-sm font-mono text-gray-600">{{ $tenant->primary_color }}</span>
                    </div>
                </div>

                <div>
                    <label for="receipt_prefix" class="block text-sm font-semibold text-gray-700">Fee Receipt Prefix</label>
                    <input type="text" name="receipt_prefix" id="receipt_prefix"
                           value="{{ old('receipt_prefix', $tenant->settings['receipt_prefix'] ?? 'REC-') }}" required
                           class="mt-1.5 block w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm focus:border-blue-600 focus:ring-1 focus:ring-blue-600 outline-none">
                    <p class="text-xs text-gray-400 mt-1">Example: REC-2024/ or DPS-</p>
                </div>
            </div>

            <!-- International & Regional Localization Settings -->
            <div class="p-6 bg-gray-50 rounded-2xl border border-gray-200 space-y-4">
                <div class="border-b border-gray-200 pb-2">
                    <h3 class="text-sm font-bold text-gray-900 flex items-center gap-2">
                        <span>🌍</span> International &amp; Regional Localization
                    </h3>
                    <p class="text-xs text-gray-500 mt-0.5">Configure overseas currency, timezones, and regional formats for this school campus.</p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    <div>
                        <label for="country_code" class="block text-xs font-semibold text-gray-700">Country / Region</label>
                        <select name="country_code" id="country_code"
                                class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs bg-white outline-none">
                            @foreach($countries ?? [] as $code => $country)
                                <option value="{{ $code }}" {{ old('country_code', $tenant->settings['country_code'] ?? 'US') === $code ? 'selected' : '' }}>
                                    {{ $country['flag'] }} {{ $country['name'] }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="currency" class="block text-xs font-semibold text-gray-700">Operating Currency</label>
                        <select name="currency" id="currency"
                                class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs bg-white outline-none">
                            @foreach($currencies ?? [] as $code => $c)
                                <option value="{{ $code }}" {{ old('currency', $tenant->settings['currency'] ?? 'USD') === $code ? 'selected' : '' }}>
                                    {{ $code }} ({{ $c['symbol'] }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="timezone" class="block text-xs font-semibold text-gray-700">Campus Timezone</label>
                        <select name="timezone" id="timezone"
                                class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs bg-white outline-none">
                            @foreach($timezones ?? [] as $tzKey => $tzLabel)
                                <option value="{{ $tzKey }}" {{ old('timezone', $tenant->settings['timezone'] ?? 'UTC') === $tzKey ? 'selected' : '' }}>
                                    {{ $tzLabel }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="date_format" class="block text-xs font-semibold text-gray-700">Date Format</label>
                        <select name="date_format" id="date_format"
                                class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs bg-white outline-none">
                            <option value="Y-m-d" {{ old('date_format', $tenant->settings['date_format'] ?? 'Y-m-d') === 'Y-m-d' ? 'selected' : '' }}>YYYY-MM-DD (2026-11-24)</option>
                            <option value="d/m/Y" {{ old('date_format', $tenant->settings['date_format'] ?? '') === 'd/m/Y' ? 'selected' : '' }}>DD/MM/YYYY (24/11/2026)</option>
                            <option value="m/d/Y" {{ old('date_format', $tenant->settings['date_format'] ?? '') === 'm/d/Y' ? 'selected' : '' }}>MM/DD/YYYY (11/24/2026)</option>
                            <option value="d-m-Y" {{ old('date_format', $tenant->settings['date_format'] ?? '') === 'd-m-Y' ? 'selected' : '' }}>DD-MM-YYYY (24-11-2026)</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Logo Upload -->
            <div>
                <label class="block text-sm font-semibold text-gray-700">School Logo</label>
                <div class="mt-1.5 flex items-center gap-4">
                    @if($tenant->logo_path)
                        <img src="{{ $tenant->logo_path }}" alt="Logo" class="w-14 h-14 object-contain rounded-xl border border-gray-200 p-1">
                    @endif
                    <input type="file" name="logo" accept="image/*"
                           class="block w-full text-xs text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100 cursor-pointer">
                </div>
            </div>

            <!-- Custom Domain Section -->
            <div class="pt-6 border-t border-gray-200">
                <h2 class="text-base font-bold text-gray-900 mb-2">Custom Domain Mapping</h2>
                <label for="custom_domain" class="block text-xs font-semibold text-gray-600">Custom Domain Hostname</label>
                <input type="text" name="custom_domain" id="custom_domain"
                       value="{{ old('custom_domain', $tenant->custom_domain) }}"
                       placeholder="portal.stxavier.edu.in"
                       class="mt-1 block w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm focus:border-blue-600 focus:ring-1 focus:ring-blue-600 outline-none">

                <div class="mt-3 flex items-center gap-2">
                    <span class="text-xs font-semibold">Verification Status:</span>
                    @if($tenant->custom_domain_verified)
                        <span class="px-2 py-0.5 text-xs font-bold rounded-full bg-green-100 text-green-700">✓ Verified & Active</span>
                    @elseif($tenant->custom_domain)
                        <span class="px-2 py-0.5 text-xs font-bold rounded-full bg-amber-100 text-amber-700">⏳ Pending DNS Verification</span>
                    @else
                        <span class="text-xs text-gray-400">None configured</span>
                    @endif
                </div>

                <div class="mt-4 p-4 bg-gray-50 rounded-xl border border-gray-200 text-xs text-gray-700 space-y-1">
                    <p class="font-bold text-gray-900">DNS Setup Instructions:</p>
                    <p>Create a DNS <strong>CNAME</strong> record pointing your custom domain to:</p>
                    <code class="block font-mono font-bold bg-white px-2 py-1 rounded border border-gray-200 text-blue-800">
                        cname.{{ config('app.central_domain', 'schoolsaas.test') }}
                    </code>
                </div>
            </div>

            <div class="pt-4">
                <button type="submit"
                        class="px-6 py-3 text-sm font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-xl shadow-md transition">
                    Save School Settings
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
