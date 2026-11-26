@extends('layouts.tenant')

@section('title', 'Finance & Currency Settings — ' . $tenant->school_name)

@section('content')
<div class="max-w-6xl mx-auto space-y-8" x-data="{ activeTab: 'settings', showTaxModal: false, showFineModal: false, showDiscountModal: false }">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">Finance &amp; Currency Settings</h1>
            <p class="text-sm text-gray-500 mt-1">Configure campus operating currency, tax profiles, fine rules, and discount policies.</p>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('tenant.finance.structures') }}" class="px-4 py-2 text-xs font-bold text-gray-700 bg-white border border-gray-300 rounded-xl hover:bg-gray-50 shadow-sm transition">
                &larr; Fee Structures
            </a>
        </div>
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

    <!-- Navigation Tabs -->
    <div class="flex gap-2 border-b border-gray-200 pb-2">
        <button type="button" @click="activeTab = 'settings'"
                :class="activeTab === 'settings' ? 'bg-blue-600 text-white shadow-sm' : 'bg-gray-100 text-gray-600 hover:bg-gray-200'"
                class="px-4 py-2 rounded-xl text-xs font-bold transition">
            ⚙️ Currency &amp; Prefixes
        </button>
        <button type="button" @click="activeTab = 'taxes'"
                :class="activeTab === 'taxes' ? 'bg-blue-600 text-white shadow-sm' : 'bg-gray-100 text-gray-600 hover:bg-gray-200'"
                class="px-4 py-2 rounded-xl text-xs font-bold transition">
            🏛 Tax Rates ({{ $taxRates->count() }})
        </button>
        <button type="button" @click="activeTab = 'fines'"
                :class="activeTab === 'fines' ? 'bg-blue-600 text-white shadow-sm' : 'bg-gray-100 text-gray-600 hover:bg-gray-200'"
                class="px-4 py-2 rounded-xl text-xs font-bold transition">
            ⏳ Late Fine Rules ({{ $fineRules->count() }})
        </button>
        <button type="button" @click="activeTab = 'discounts'"
                :class="activeTab === 'discounts' ? 'bg-blue-600 text-white shadow-sm' : 'bg-gray-100 text-gray-600 hover:bg-gray-200'"
                class="px-4 py-2 rounded-xl text-xs font-bold transition">
            🏷 Discount Policies ({{ $discountPolicies->count() }})
        </button>
    </div>

    <!-- Tab 1: Single Currency & Prefix Settings -->
    <div x-show="activeTab === 'settings'" class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 sm:p-8">
        <form action="{{ route('tenant.finance.settings.update') }}" method="POST" class="space-y-6">
            @csrf

            <div class="border-b border-gray-100 pb-4">
                <h2 class="text-base font-bold text-gray-900">Campus Single-Currency Profile</h2>
                <p class="text-xs text-gray-500 mt-1">Every school operates exclusively in its configured single currency. All ledgers and receipts store and display in this currency without exchange conversion.</p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-6">
                <div>
                    <label for="currency_code" class="block text-xs font-semibold text-gray-700">Currency Code (ISO 4217)</label>
                    <select name="currency_code" id="currency_code" required class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs bg-white outline-none">
                        @foreach($currencies as $code => $c)
                            <option value="{{ $code }}" {{ old('currency_code', $settings->currency_code) === $code ? 'selected' : '' }}>
                                {{ $code }} — {{ $c['name'] }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="currency_symbol" class="block text-xs font-semibold text-gray-700">Currency Symbol</label>
                    <input type="text" name="currency_symbol" id="currency_symbol" value="{{ old('currency_symbol', $settings->currency_symbol) }}" required
                           placeholder="e.g. ₹, $, £, AED, €"
                           class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                </div>

                <div>
                    <label for="currency_minor_units" class="block text-xs font-semibold text-gray-700">Minor Units (Decimals)</label>
                    <select name="currency_minor_units" id="currency_minor_units" required class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs bg-white outline-none">
                        <option value="2" {{ old('currency_minor_units', $settings->currency_minor_units) == 2 ? 'selected' : '' }}>2 Decimals (e.g. 100.00 for USD, INR, AED, EUR)</option>
                        <option value="0" {{ old('currency_minor_units', $settings->currency_minor_units) == 0 ? 'selected' : '' }}>0 Decimals (e.g. 100 for JPY, KRW)</option>
                        <option value="3" {{ old('currency_minor_units', $settings->currency_minor_units) == 3 ? 'selected' : '' }}>3 Decimals (e.g. 100.000 for KWD, BHD, OMR)</option>
                    </select>
                </div>
            </div>

            <div class="border-t border-gray-100 pt-6">
                <h2 class="text-base font-bold text-gray-900 mb-4">Tax &amp; Document Numbering Prefixes</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                    <div>
                        <label for="tax_label" class="block text-xs font-semibold text-gray-700">Tax Label</label>
                        <input type="text" name="tax_label" id="tax_label" value="{{ old('tax_label', $settings->tax_label) }}" required
                               placeholder="GST, VAT, Sales Tax"
                               class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                    </div>

                    <div>
                        <label for="tax_registration_number" class="block text-xs font-semibold text-gray-700">Tax Registration Number</label>
                        <input type="text" name="tax_registration_number" id="tax_registration_number" value="{{ old('tax_registration_number', $settings->tax_registration_number) }}"
                               placeholder="e.g. GSTIN, TRN, VAT ID"
                               class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                    </div>

                    <div>
                        <label for="invoice_prefix" class="block text-xs font-semibold text-gray-700">Invoice Prefix</label>
                        <input type="text" name="invoice_prefix" id="invoice_prefix" value="{{ old('invoice_prefix', $settings->invoice_prefix) }}" required
                               class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs uppercase outline-none font-mono">
                    </div>

                    <div>
                        <label for="receipt_prefix" class="block text-xs font-semibold text-gray-700">Receipt Prefix</label>
                        <input type="text" name="receipt_prefix" id="receipt_prefix" value="{{ old('receipt_prefix', $settings->receipt_prefix) }}" required
                               class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs uppercase outline-none font-mono">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 mt-4">
                    <div>
                        <label for="credit_note_prefix" class="block text-xs font-semibold text-gray-700">Credit Note Prefix</label>
                        <input type="text" name="credit_note_prefix" id="credit_note_prefix" value="{{ old('credit_note_prefix', $settings->credit_note_prefix) }}" required
                               class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs uppercase outline-none font-mono">
                    </div>

                    <div class="flex items-center pt-5">
                        <label class="flex items-center gap-2 cursor-pointer text-xs font-semibold text-gray-700">
                            <input type="checkbox" name="auto_apply_advance_credit" value="1" {{ old('auto_apply_advance_credit', $settings->auto_apply_advance_credit) ? 'checked' : '' }}
                                   class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                            <span>Auto-deposit overpayment &amp; adjustment excess into student's advance wallet</span>
                        </label>
                    </div>
                </div>
            </div>

            <div class="pt-4 border-t border-gray-100 flex justify-end">
                <button type="submit" class="px-6 py-2.5 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-xl shadow transition">
                    Save Finance Settings
                </button>
            </div>
        </form>
    </div>

    <!-- Tab 2: Tax Rates -->
    <div x-show="activeTab === 'taxes'" class="space-y-4" x-cloak>
        <div class="flex justify-between items-center bg-white p-4 rounded-xl border border-gray-200">
            <div>
                <h3 class="text-sm font-bold text-gray-900">Tax Profiles</h3>
                <p class="text-xs text-gray-500">Configure sales tax, VAT, or GST rates applicable to fee heads.</p>
            </div>
            <button type="button" @click="showTaxModal = true" class="px-3.5 py-2 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-lg shadow transition">
                + Add Tax Rate
            </button>
        </div>

        <div class="bg-white rounded-2xl border border-gray-200 overflow-hidden shadow-sm">
            <table class="w-full text-left text-xs text-gray-600">
                <thead class="bg-gray-50 font-bold uppercase text-gray-500 border-b border-gray-200">
                    <tr>
                        <th class="px-6 py-3.5">Tax Name</th>
                        <th class="px-6 py-3.5">Rate (%)</th>
                        <th class="px-6 py-3.5">Type</th>
                        <th class="px-6 py-3.5">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($taxRates as $tax)
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-3.5 font-bold text-gray-900">{{ $tax->name }}</td>
                        <td class="px-6 py-3.5 font-mono">{{ number_format($tax->rate_bps / 100, 2) }}%</td>
                        <td class="px-6 py-3.5">
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $tax->is_inclusive ? 'bg-indigo-100 text-indigo-700' : 'bg-gray-100 text-gray-700' }}">
                                {{ $tax->is_inclusive ? 'Inclusive' : 'Exclusive (Added on top)' }}
                            </span>
                        </td>
                        <td class="px-6 py-3.5 text-green-600 font-semibold">Active</td>
                    </tr>
                    @empty
                    <tr><td colspan="4" class="px-6 py-8 text-center text-gray-400">No tax rates defined. Click '+ Add Tax Rate' to create one.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Tab 3: Fine Rules -->
    <div x-show="activeTab === 'fines'" class="space-y-4" x-cloak>
        <div class="flex justify-between items-center bg-white p-4 rounded-xl border border-gray-200">
            <div>
                <h3 class="text-sm font-bold text-gray-900">Late Fine Rules</h3>
                <p class="text-xs text-gray-500">Automated penalties calculated when payments pass due dates and grace periods.</p>
            </div>
            <button type="button" @click="showFineModal = true" class="px-3.5 py-2 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-lg shadow transition">
                + Add Fine Rule
            </button>
        </div>

        <div class="bg-white rounded-2xl border border-gray-200 overflow-hidden shadow-sm">
            <table class="w-full text-left text-xs text-gray-600">
                <thead class="bg-gray-50 font-bold uppercase text-gray-500 border-b border-gray-200">
                    <tr>
                        <th class="px-6 py-3.5">Rule Name</th>
                        <th class="px-6 py-3.5">Grace Period</th>
                        <th class="px-6 py-3.5">Calculation Type</th>
                        <th class="px-6 py-3.5">Fine Value</th>
                        <th class="px-6 py-3.5">Max Cap</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($fineRules as $fine)
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-3.5 font-bold text-gray-900">{{ $fine->name }}</td>
                        <td class="px-6 py-3.5">{{ $fine->grace_days }} days</td>
                        <td class="px-6 py-3.5 capitalize">{{ str_replace('_', ' ', $fine->fine_type) }}</td>
                        <td class="px-6 py-3.5 font-mono font-bold">
                            @if($fine->fine_type === 'percentage')
                                {{ number_format($fine->fine_value / 100, 2) }}%
                            @else
                                {{ \App\Support\MoneyFormatter::format($fine->fine_value, $tenant) }}
                            @endif
                        </td>
                        <td class="px-6 py-3.5 font-mono">
                            {{ $fine->max_fine_cap ? \App\Support\MoneyFormatter::format($fine->max_fine_cap, $tenant) : 'No Cap' }}
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="px-6 py-8 text-center text-gray-400">No late fine rules configured.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- Configured Fine Heads (Late Fee Fine, Library Fine, etc.) -->
        <div class="bg-white rounded-xl border border-gray-200 p-5 space-y-3">
            <div class="flex items-center justify-between">
                <div>
                    <h4 class="text-xs font-bold text-gray-900 uppercase tracking-wider">⚠️ Configured Late Fee &amp; Fine Heads</h4>
                    <p class="text-[11px] text-gray-500">Fine fee heads attached to collected penalties and late fee invoices.</p>
                </div>
                <a href="{{ route('tenant.finance.structures') }}" class="text-xs font-bold text-blue-600 hover:underline">
                    Manage in Fee Heads &rarr;
                </a>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-3">
                @forelse($feeHeads->where('type', 'fine') as $fineHead)
                    <div class="p-3 bg-amber-50/50 border border-amber-200 rounded-xl flex items-center justify-between">
                        <div>
                            <span class="text-xs font-bold text-gray-900 block">{{ $fineHead->name }}</span>
                            <span class="text-[10px] font-mono text-gray-500 uppercase">{{ $fineHead->code }} &bull; {{ $fineHead->category }}</span>
                        </div>
                        <span class="px-2 py-0.5 text-[9px] font-extrabold uppercase bg-amber-100 text-amber-800 border border-amber-300 rounded">
                            FINE
                        </span>
                    </div>
                @empty
                    <div class="col-span-3 text-center py-4 text-xs text-gray-400 bg-gray-50 rounded-xl border border-dashed border-gray-200">
                        No dedicated fine heads configured yet. Default "Late Fee Fine" head is automatically utilized upon collection.
                    </div>
                @endforelse
            </div>
        </div>
    </div>

    <!-- Tab 4: Discount Policies -->
    <div x-show="activeTab === 'discounts'" class="space-y-4" x-cloak>
        <div class="flex justify-between items-center bg-white p-4 rounded-xl border border-gray-200">
            <div>
                <h3 class="text-sm font-bold text-gray-900">Scholarship &amp; Discount Policies</h3>
                <p class="text-xs text-gray-500">Concessions for siblings, merit scholarships, staff wards, or financial aid.</p>
            </div>
            <button type="button" @click="showDiscountModal = true" class="px-3.5 py-2 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-lg shadow transition">
                + Add Discount Policy
            </button>
        </div>

        <div class="bg-white rounded-2xl border border-gray-200 overflow-hidden shadow-sm">
            <table class="w-full text-left text-xs text-gray-600">
                <thead class="bg-gray-50 font-bold uppercase text-gray-500 border-b border-gray-200">
                    <tr>
                        <th class="px-6 py-3.5">Policy Name</th>
                        <th class="px-6 py-3.5">Type</th>
                        <th class="px-6 py-3.5">Discount Value</th>
                        <th class="px-6 py-3.5">Max Cap</th>
                        <th class="px-6 py-3.5">Applicable Head</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($discountPolicies as $policy)
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-3.5 font-bold text-gray-900">{{ $policy->name }}</td>
                        <td class="px-6 py-3.5 capitalize">{{ $policy->discount_type }}</td>
                        <td class="px-6 py-3.5 font-mono font-bold text-green-700">
                            @if($policy->discount_type === 'percentage')
                                {{ number_format($policy->value / 100, 2) }}%
                            @else
                                {{ \App\Support\MoneyFormatter::format($policy->value, $tenant) }}
                            @endif
                        </td>
                        <td class="px-6 py-3.5 font-mono">
                            {{ $policy->max_discount_cap ? \App\Support\MoneyFormatter::format($policy->max_discount_cap, $tenant) : 'No Cap' }}
                        </td>
                        <td class="px-6 py-3.5">{{ $policy->applicableFeeHead?->name ?? 'All Fee Heads' }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="px-6 py-8 text-center text-gray-400">No discount policies configured.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal 1: Add Tax Rate -->
    <div x-show="showTaxModal" x-cloak class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl" @click.away="showTaxModal = false">
            <h3 class="text-base font-bold text-gray-900 mb-4">Add Tax Profile</h3>
            <form action="{{ route('tenant.finance.tax-rates.store') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-gray-700">Tax Name *</label>
                    <input type="text" name="name" required placeholder="e.g. Standard VAT (5%) or GST (18%)"
                           class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700">Rate Percentage (%) *</label>
                    <input type="number" step="0.01" min="0" max="100" name="rate_percent" required placeholder="e.g. 5.00"
                           class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none font-mono">
                </div>
                <div class="flex items-center gap-2 pt-1">
                    <label class="flex items-center gap-2 cursor-pointer text-xs text-gray-700">
                        <input type="checkbox" name="is_inclusive" value="1" class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                        <span>Price is Tax-Inclusive (tax already built into tuition amount)</span>
                    </label>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="showTaxModal = false" class="px-4 py-2 text-xs font-semibold text-gray-600 bg-gray-100 rounded-lg">Cancel</button>
                    <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-lg shadow">Save Tax Rate</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 2: Add Fine Rule -->
    <div x-show="showFineModal" x-cloak class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl" @click.away="showFineModal = false">
            <h3 class="text-base font-bold text-gray-900 mb-4">Add Late Fine Rule</h3>
            <form action="{{ route('tenant.finance.fine-rules.store') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-gray-700">Rule Name *</label>
                    <input type="text" name="name" required placeholder="e.g. 10 Days Grace + 50/day"
                           class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Grace Period (Days)</label>
                        <input type="number" min="0" name="grace_days" value="0" required class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none font-mono">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Fine Type</label>
                        <select name="fine_type" required class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none bg-white">
                            <option value="fixed">Fixed Penalty</option>
                            <option value="per_day">Per-Day Penalty</option>
                            <option value="percentage">Percentage of Base (%)</option>
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Fine Value *</label>
                        <input type="number" step="0.01" min="0" name="fine_value" required placeholder="Amount or %" class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none font-mono">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Max Cap (Optional)</label>
                        <input type="number" step="0.01" min="0" name="max_fine_cap" placeholder="Max cap" class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none font-mono">
                    </div>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="showFineModal = false" class="px-4 py-2 text-xs font-semibold text-gray-600 bg-gray-100 rounded-lg">Cancel</button>
                    <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-lg shadow">Save Fine Rule</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 3: Add Discount Policy -->
    <div x-show="showDiscountModal" x-cloak class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl" @click.away="showDiscountModal = false">
            <h3 class="text-base font-bold text-gray-900 mb-4">Add Discount / Scholarship Policy</h3>
            <form action="{{ route('tenant.finance.discount-policies.store') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-gray-700">Policy Name *</label>
                    <input type="text" name="name" required placeholder="e.g. Sibling Concession 15%"
                           class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Type</label>
                        <select name="discount_type" required class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none bg-white">
                            <option value="percentage">Percentage (%)</option>
                            <option value="fixed">Fixed Amount</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Discount Value *</label>
                        <input type="number" step="0.01" min="0" name="value" required placeholder="e.g. 15 or 500" class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none font-mono">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Max Discount Cap (Optional)</label>
                        <input type="number" step="0.01" min="0" name="max_discount_cap" placeholder="Max amount" class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none font-mono">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Applicable Fee Head</label>
                        <select name="applicable_fee_head_id" class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none bg-white">
                            <option value="">All Fee Heads</option>
                            @foreach($feeHeads as $head)
                                <option value="{{ $head->id }}">{{ $head->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="showDiscountModal = false" class="px-4 py-2 text-xs font-semibold text-gray-600 bg-gray-100 rounded-lg">Cancel</button>
                    <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-lg shadow">Register Policy</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
