<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\DiscountPolicy;
use App\Models\FeeHead;
use App\Models\FineRule;
use App\Models\TaxRate;
use App\Models\TenantFinanceSetting;
use App\Support\CountryHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class FinanceSettingsController extends Controller
{
    protected function authorizeFinanceAccess(): void
    {
        if (!auth()->user()?->hasAnyPermission(['fees.manage_structures', 'settings.manage'])) {
            abort(403, 'Unauthorized to manage finance settings.');
        }
    }

    public function index(): View
    {
        $this->authorizeFinanceAccess();
        $tenant = app('currentTenant');
        $settings = $tenant->financeSettings ?? TenantFinanceSetting::firstOrCreate(
            ['tenant_id' => $tenant->id],
            [
                'currency_code' => $tenant->settings['currency'] ?? 'INR',
                'currency_symbol' => $tenant->settings['currency_symbol'] ?? '₹',
                'currency_minor_units' => 2,
                'tax_label' => 'Tax',
                'invoice_prefix' => 'INV',
                'receipt_prefix' => 'RCPT',
                'credit_note_prefix' => 'CN',
                'auto_apply_advance_credit' => true,
            ]
        );

        $taxRates = TaxRate::where('tenant_id', $tenant->id)->latest()->get();
        $fineRules = FineRule::where('tenant_id', $tenant->id)->latest()->get();
        $feeHeads = FeeHead::where('tenant_id', $tenant->id)->get();
        $discountPolicies = DiscountPolicy::with('applicableFeeHead')->where('tenant_id', $tenant->id)->latest()->get();
        $currencies = CountryHelper::currencies();

        return view('tenant.finance.settings', compact(
            'tenant',
            'settings',
            'taxRates',
            'fineRules',
            'feeHeads',
            'discountPolicies',
            'currencies'
        ));
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $this->authorizeFinanceAccess();
        $tenant = app('currentTenant');

        $validated = $request->validate([
            'currency_code' => ['required', 'string', 'max:3'],
            'currency_symbol' => ['required', 'string', 'max:10'],
            'currency_minor_units' => ['required', 'integer', 'min:0', 'max:4'],
            'tax_label' => ['required', 'string', 'max:50'],
            'tax_registration_number' => ['nullable', 'string', 'max:100'],
            'invoice_prefix' => ['required', 'string', 'max:20'],
            'receipt_prefix' => ['required', 'string', 'max:20'],
            'credit_note_prefix' => ['required', 'string', 'max:20'],
            'auto_apply_advance_credit' => ['nullable', 'boolean'],
        ]);

        $settings = TenantFinanceSetting::firstOrNew(['tenant_id' => $tenant->id]);
        $settings->fill([
            'currency_code' => strtoupper($validated['currency_code']),
            'currency_symbol' => $validated['currency_symbol'],
            'currency_minor_units' => $validated['currency_minor_units'],
            'tax_label' => $validated['tax_label'],
            'tax_registration_number' => $validated['tax_registration_number'] ?? null,
            'invoice_prefix' => strtoupper($validated['invoice_prefix']),
            'receipt_prefix' => strtoupper($validated['receipt_prefix']),
            'credit_note_prefix' => strtoupper($validated['credit_note_prefix']),
            'auto_apply_advance_credit' => $request->boolean('auto_apply_advance_credit', true),
        ]);
        $settings->save();

        return back()->with('status', 'Finance & Currency settings updated successfully.');
    }

    public function storeTaxRate(Request $request): RedirectResponse
    {
        $this->authorizeFinanceAccess();
        $tenant = app('currentTenant');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'rate_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'is_inclusive' => ['nullable', 'boolean'],
        ]);

        TaxRate::create([
            'tenant_id' => $tenant->id,
            'name' => $validated['name'],
            'rate_bps' => (int) round($validated['rate_percent'] * 100),
            'is_inclusive' => $request->boolean('is_inclusive'),
            'is_active' => true,
        ]);

        return back()->with('status', "Tax rate {$validated['name']} created successfully.");
    }

    public function storeFineRule(Request $request): RedirectResponse
    {
        $this->authorizeFinanceAccess();
        $tenant = app('currentTenant');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'grace_days' => ['required', 'integer', 'min:0'],
            'fine_type' => ['required', 'in:fixed,per_day,percentage,tiered'],
            'fine_value' => ['nullable', 'numeric', 'min:0'],
            'max_fine_cap' => ['nullable', 'numeric', 'min:0'],
            'slabs' => ['nullable', 'array'],
            'slabs.*.from_day' => ['required_with:slabs', 'integer', 'min:1'],
            'slabs.*.to_day' => ['nullable', 'integer', 'min:1'],
            'slabs.*.fine_type' => ['required_with:slabs', 'in:fixed,per_day,percentage'],
            'slabs.*.fine_value' => ['required_with:slabs', 'numeric', 'min:0'],
        ]);

        $minorUnits = $tenant->currencyMinorUnits();
        $isPercentage = $validated['fine_type'] === 'percentage';

        $processedSlabs = null;
        if ($validated['fine_type'] === 'tiered' && !empty($validated['slabs'])) {
            $processedSlabs = [];
            foreach ($validated['slabs'] as $slab) {
                $sType = $slab['fine_type'] ?? 'fixed';
                $sVal = (float) ($slab['fine_value'] ?? 0);
                $processedSlabs[] = [
                    'from_day' => (int) $slab['from_day'],
                    'to_day' => !empty($slab['to_day']) ? (int) $slab['to_day'] : null,
                    'fine_type' => $sType,
                    'fine_value' => $sType === 'percentage'
                        ? (int) round($sVal * 100)
                        : (int) round($sVal * (10 ** $minorUnits)),
                ];
            }
        }

        $fineValue = 0;
        if (!empty($validated['fine_value'])) {
            $fineValue = $isPercentage
                ? (int) round($validated['fine_value'] * 100)
                : (int) round($validated['fine_value'] * (10 ** $minorUnits));
        } elseif (!empty($processedSlabs)) {
            $fineValue = $processedSlabs[0]['fine_value'] ?? 0;
        }

        FineRule::create([
            'tenant_id' => $tenant->id,
            'name' => $validated['name'],
            'grace_days' => $validated['grace_days'],
            'fine_type' => $validated['fine_type'],
            'fine_value' => $fineValue,
            'max_fine_cap' => !empty($validated['max_fine_cap'])
                ? (int) round($validated['max_fine_cap'] * (10 ** $minorUnits))
                : null,
            'slabs' => $processedSlabs,
        ]);

        return back()->with('status', "Fine rule {$validated['name']} created successfully.");
    }

    public function updateFineRule(Request $request, FineRule $fineRule): RedirectResponse
    {
        $this->authorizeFinanceAccess();
        $tenant = app('currentTenant');
        if (!$tenant || $fineRule->tenant_id !== $tenant->id) {
            abort(404);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'grace_days' => ['required', 'integer', 'min:0'],
            'fine_type' => ['required', 'in:fixed,per_day,percentage,tiered'],
            'fine_value' => ['nullable', 'numeric', 'min:0'],
            'max_fine_cap' => ['nullable', 'numeric', 'min:0'],
            'slabs' => ['nullable', 'array'],
            'slabs.*.from_day' => ['required_with:slabs', 'integer', 'min:1'],
            'slabs.*.to_day' => ['nullable', 'integer', 'min:1'],
            'slabs.*.fine_type' => ['required_with:slabs', 'in:fixed,per_day,percentage'],
            'slabs.*.fine_value' => ['required_with:slabs', 'numeric', 'min:0'],
        ]);

        $minorUnits = $tenant->currencyMinorUnits();
        $isPercentage = $validated['fine_type'] === 'percentage';

        $processedSlabs = null;
        if ($validated['fine_type'] === 'tiered' && !empty($validated['slabs'])) {
            $processedSlabs = [];
            foreach ($validated['slabs'] as $slab) {
                $sType = $slab['fine_type'] ?? 'fixed';
                $sVal = (float) ($slab['fine_value'] ?? 0);
                $processedSlabs[] = [
                    'from_day' => (int) $slab['from_day'],
                    'to_day' => !empty($slab['to_day']) ? (int) $slab['to_day'] : null,
                    'fine_type' => $sType,
                    'fine_value' => $sType === 'percentage'
                        ? (int) round($sVal * 100)
                        : (int) round($sVal * (10 ** $minorUnits)),
                ];
            }
        }

        $fineValue = 0;
        if (!empty($validated['fine_value'])) {
            $fineValue = $isPercentage
                ? (int) round($validated['fine_value'] * 100)
                : (int) round($validated['fine_value'] * (10 ** $minorUnits));
        } elseif (!empty($processedSlabs)) {
            $fineValue = $processedSlabs[0]['fine_value'] ?? 0;
        }

        $fineRule->update([
            'name' => $validated['name'],
            'grace_days' => $validated['grace_days'],
            'fine_type' => $validated['fine_type'],
            'fine_value' => $fineValue,
            'max_fine_cap' => !empty($validated['max_fine_cap'])
                ? (int) round($validated['max_fine_cap'] * (10 ** $minorUnits))
                : null,
            'slabs' => $processedSlabs,
        ]);

        return back()->with('status', "Fine rule {$fineRule->name} updated successfully.");
    }

    public function destroyFineRule(FineRule $fineRule): RedirectResponse
    {
        $this->authorizeFinanceAccess();
        $tenant = app('currentTenant');
        if (!$tenant || $fineRule->tenant_id !== $tenant->id) {
            abort(404);
        }

        \App\Models\FeeStructure::where('tenant_id', $tenant->id)
            ->where('fine_rule_id', $fineRule->id)
            ->update(['fine_rule_id' => null]);

        \App\Models\AcademicQuarter::where('tenant_id', $tenant->id)
            ->where('fine_rule_id', $fineRule->id)
            ->update(['fine_rule_id' => null]);

        $name = $fineRule->name;
        $fineRule->delete();

        return back()->with('status', "Fine rule {$name} deleted successfully.");
    }

    public function storeDiscountPolicy(Request $request): RedirectResponse
    {
        $this->authorizeFinanceAccess();
        $tenant = app('currentTenant');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'discount_type' => ['required', 'in:percentage,fixed'],
            'value' => ['required', 'numeric', 'min:0'],
            'max_discount_cap' => ['nullable', 'numeric', 'min:0'],
            'applicable_fee_head_id' => ['nullable', Rule::exists('fee_heads', 'id')->where('tenant_id', $tenant->id)],
            'requires_approval' => ['nullable', 'boolean'],
        ]);

        $minorUnits = $tenant->currencyMinorUnits();
        $isPercentage = $validated['discount_type'] === 'percentage';

        DiscountPolicy::create([
            'tenant_id' => $tenant->id,
            'name' => $validated['name'],
            'discount_type' => $validated['discount_type'],
            'value' => $isPercentage
                ? (int) round($validated['value'] * 100)
                : (int) round($validated['value'] * (10 ** $minorUnits)),
            'max_discount_cap' => !empty($validated['max_discount_cap'])
                ? (int) round($validated['max_discount_cap'] * (10 ** $minorUnits))
                : null,
            'applicable_fee_head_id' => $validated['applicable_fee_head_id'] ?? null,
            'requires_approval' => $request->boolean('requires_approval'),
            'is_active' => true,
        ]);

        return back()->with('status', "Discount policy {$validated['name']} registered.");
    }
}
