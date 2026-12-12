<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\AcademicQuarter;
use App\Models\AcademicYear;
use App\Models\DiscountPolicy;
use App\Models\FeeHead;
use App\Models\FeeStructure;
use App\Models\FineRule;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentFeeLedger;
use App\Models\TaxRate;
use App\Services\UniversalFeeService;
use App\Support\MoneyFormatter;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class FeeStructureController extends Controller
{
    protected function authorizeFeeView(): void
    {
        if (!auth()->user()?->hasAnyPermission(['fees.view', 'fees.manage_structures'])) {
            abort(403, 'Unauthorized to view fee structures.');
        }
    }

    protected function authorizeFeeManage(): void
    {
        if (!auth()->user()?->hasPermission('fees.manage_structures')) {
            abort(403, 'Missing permission: fees.manage_structures');
        }
    }

    public function index(): View
    {
        $this->authorizeFeeView();
        $tenant = app('currentTenant');
        $academicYears = AcademicYear::where('tenant_id', $tenant->id)->latest('start_date')->get();
        $currentYear = $tenant->currentAcademicYear()->first() ?? $academicYears->first();

        $classes = SchoolClass::where('tenant_id', $tenant->id)->orderBy('numeric_order')->get();
        $taxRates = TaxRate::where('tenant_id', $tenant->id)->where('is_active', true)->get();
        $feeHeads = FeeHead::with('taxRate')->where('tenant_id', $tenant->id)->get();
        $fineRules = FineRule::where('tenant_id', $tenant->id)->get();
        $discountPolicies = DiscountPolicy::where('tenant_id', $tenant->id)->where('is_active', true)->get();
        $quarters = AcademicQuarter::with(['academicYear', 'fineRule'])->where('tenant_id', $tenant->id)->orderBy('start_date')->get();
        $students = Student::with(['currentEnrollment.schoolClass'])->where('tenant_id', $tenant->id)->where('status', 'active')->orderBy('first_name')->get();

        $assignedMap = StudentFeeLedger::where('tenant_id', $tenant->id)
            ->where('status', '!=', 'cancelled')
            ->whereNotNull('fee_structure_id')
            ->get(['student_id', 'fee_structure_id'])
            ->groupBy('student_id')
            ->map(fn ($ledgers) => $ledgers->pluck('fee_structure_id')->unique()->values()->all());

        $structures = FeeStructure::with(['academicYear', 'academicQuarter.fineRule', 'schoolClass', 'feeHead', 'fineRule'])
            ->where('tenant_id', $tenant->id)
            ->latest('due_date')
            ->get();

        // Group Fee Structures by Class and Quarter for section-wise management
        $groupedStructures = [];

        // Pre-seed "All Classes" section
        $groupedStructures['all'] = [
            'class_id' => 'all',
            'class_name' => 'All Classes (Campus-Wide)',
            'quarters' => [],
        ];

        foreach ($classes as $c) {
            $groupedStructures[$c->id] = [
                'class_id' => $c->id,
                'class_name' => $c->name,
                'quarters' => [],
            ];
        }

        foreach ($structures as $st) {
            $cKey = $st->school_class_id ?? 'all';
            if (!isset($groupedStructures[$cKey])) {
                $groupedStructures[$cKey] = [
                    'class_id' => $cKey,
                    'class_name' => $st->schoolClass?->name ?? 'Class ' . $cKey,
                    'quarters' => [],
                ];
            }

            $qKey = $st->academic_quarter_id ? $st->academic_quarter_id : ($st->is_one_time ? 'one_time' : 'other');
            $qName = $st->academicQuarter?->name ?? ($st->is_one_time ? '📌 One-Time Fee Schedules' : 'Annual & General Fee Schedules');

            if (!isset($groupedStructures[$cKey]['quarters'][$qKey])) {
                $groupedStructures[$cKey]['quarters'][$qKey] = [
                    'quarter_id' => $st->academic_quarter_id,
                    'quarter_name' => $qName,
                    'quarter_code' => $st->academicQuarter?->code,
                    'due_date' => $st->academicQuarter?->due_date,
                    'fine_rule' => $st->academicQuarter?->fineRule,
                    'structures' => collect(),
                    'total_amount' => 0,
                ];
            }

            $groupedStructures[$cKey]['quarters'][$qKey]['structures']->push($st);
            $groupedStructures[$cKey]['quarters'][$qKey]['total_amount'] += $st->amount;
        }

        return view('tenant.finance.structures', compact(
            'tenant',
            'academicYears',
            'currentYear',
            'classes',
            'taxRates',
            'feeHeads',
            'fineRules',
            'discountPolicies',
            'quarters',
            'students',
            'assignedMap',
            'structures',
            'groupedStructures'
        ));
    }

    public function storeFeeHead(Request $request): RedirectResponse
    {
        $this->authorizeFeeManage();
        $tenant = app('currentTenant');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['nullable', 'in:fee,fine,other'],
            'code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('fee_heads', 'code')->where('tenant_id', $tenant->id),
            ],
            'category' => ['required', 'in:tuition,transport,boarding,activity,deposit,other'],
            'tax_rate_id' => ['nullable', Rule::exists('tax_rates', 'id')->where('tenant_id', $tenant->id)],
            'is_refundable' => ['nullable', 'boolean'],
        ]);

        FeeHead::create([
            'tenant_id' => $tenant->id,
            'name' => $validated['name'],
            'type' => $validated['type'] ?? 'fee',
            'code' => strtoupper($validated['code']),
            'category' => $validated['category'],
            'tax_rate_id' => $validated['tax_rate_id'] ?? null,
            'is_refundable' => $request->boolean('is_refundable'),
        ]);

        return back()->with('status', "Fee head {$validated['name']} registered.");
    }

    public function updateFeeHead(Request $request, FeeHead $feeHead): RedirectResponse
    {
        $this->authorizeFeeManage();
        $tenant = app('currentTenant');
        if ($feeHead->tenant_id !== $tenant->id) {
            abort(404);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['nullable', 'in:fee,fine,other'],
            'code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('fee_heads', 'code')->where('tenant_id', $tenant->id)->ignore($feeHead->id),
            ],
            'category' => ['required', 'in:tuition,transport,boarding,activity,deposit,other'],
            'tax_rate_id' => ['nullable', Rule::exists('tax_rates', 'id')->where('tenant_id', $tenant->id)],
            'is_refundable' => ['nullable', 'boolean'],
        ]);

        $feeHead->update([
            'name' => $validated['name'],
            'type' => $validated['type'] ?? $feeHead->type ?? 'fee',
            'code' => strtoupper($validated['code']),
            'category' => $validated['category'],
            'tax_rate_id' => $validated['tax_rate_id'] ?? null,
            'is_refundable' => $request->boolean('is_refundable'),
        ]);

        return back()->with('status', "Fee head {$feeHead->name} updated successfully.");
    }

    public function storeFeeStructure(Request $request): RedirectResponse
    {
        $this->authorizeFeeManage();
        $tenant = app('currentTenant');

        $validated = $request->validate([
            'academic_year_id' => ['required', Rule::exists('academic_years', 'id')->where('tenant_id', $tenant->id)],
            'academic_quarter_id' => ['nullable', Rule::exists('academic_quarters', 'id')->where('tenant_id', $tenant->id)],
            'school_class_id' => ['nullable', Rule::exists('school_classes', 'id')->where('tenant_id', $tenant->id)],
            'fee_head_id' => ['required', Rule::exists('fee_heads', 'id')->where('tenant_id', $tenant->id)],
            'fine_rule_id' => ['nullable', Rule::exists('fine_rules', 'id')->where('tenant_id', $tenant->id)],
            'name' => ['nullable', 'string', 'max:255'],
            'billing_cycle' => ['nullable', 'in:one_time,monthly,quarterly,termly,annual'],
            'amount_decimal' => ['required', 'numeric', 'min:0'],
            'due_date' => ['nullable', 'date'],
            'is_optional' => ['nullable', 'boolean'],
            'is_admission_fee' => ['nullable', 'boolean'],
            'is_one_time' => ['nullable', 'boolean'],
        ]);

        $feeHead = FeeHead::where('tenant_id', $tenant->id)->findOrFail($validated['fee_head_id']);
        $scheduleName = !empty($validated['name']) && trim($validated['name']) !== ''
            ? trim($validated['name'])
            : $feeHead->name;

        $isOneTime = $request->boolean('is_one_time') || $request->boolean('is_admission_fee');
        $isAdmissionFee = $request->boolean('is_admission_fee')
            || (stripos($feeHead->name, 'admission') !== false || stripos($scheduleName, 'admission') !== false || strtolower($feeHead->code) === 'adm');

        $quarter = !empty($validated['academic_quarter_id'])
            ? AcademicQuarter::where('tenant_id', $tenant->id)->find($validated['academic_quarter_id'])
            : null;

        if ($quarter) {
            $billingCycle = 'quarterly';
            $dueDate = !empty($validated['due_date']) ? $validated['due_date'] : ($quarter->due_date?->format('Y-m-d') ?? $quarter->end_date?->format('Y-m-d'));
            $fineRuleId = !empty($validated['fine_rule_id']) ? $validated['fine_rule_id'] : $quarter->fine_rule_id;
        } elseif ($isOneTime) {
            $billingCycle = 'one_time';
            $dueDate = !empty($validated['due_date']) ? $validated['due_date'] : date('Y-m-d');
            $fineRuleId = $validated['fine_rule_id'] ?? null;
        } else {
            if (empty($validated['billing_cycle'])) {
                throw ValidationException::withMessages(['billing_cycle' => 'Billing cycle is required when no quarter is selected.']);
            }
            if (empty($validated['due_date'])) {
                throw ValidationException::withMessages(['due_date' => 'Due date is required when no quarter is selected.']);
            }
            $billingCycle = $validated['billing_cycle'];
            $dueDate = $validated['due_date'];
            $fineRuleId = $validated['fine_rule_id'] ?? null;
        }

        $minorUnits = $tenant->currencyMinorUnits();
        $amountMinor = MoneyFormatter::toMinor($validated['amount_decimal'], $minorUnits);

        FeeStructure::create([
            'tenant_id' => $tenant->id,
            'academic_year_id' => $validated['academic_year_id'],
            'academic_quarter_id' => $validated['academic_quarter_id'] ?? null,
            'school_class_id' => $validated['school_class_id'] ?? null,
            'fee_head_id' => $validated['fee_head_id'],
            'fine_rule_id' => $fineRuleId,
            'name' => $scheduleName,
            'billing_cycle' => $billingCycle,
            'amount' => $amountMinor,
            'due_date' => $dueDate,
            'is_optional' => $request->boolean('is_optional'),
            'is_admission_fee' => $isAdmissionFee && $isOneTime,
            'is_one_time' => $isOneTime,
        ]);

        return back()->with('status', "Fee structure {$scheduleName} created successfully.");
    }

    public function updateFeeStructure(Request $request, FeeStructure $feeStructure): RedirectResponse
    {
        $this->authorizeFeeManage();
        $tenant = app('currentTenant');
        if ($feeStructure->tenant_id !== $tenant->id) {
            abort(404);
        }

        $validated = $request->validate([
            'academic_year_id' => ['required', Rule::exists('academic_years', 'id')->where('tenant_id', $tenant->id)],
            'academic_quarter_id' => ['nullable', Rule::exists('academic_quarters', 'id')->where('tenant_id', $tenant->id)],
            'school_class_id' => ['nullable', Rule::exists('school_classes', 'id')->where('tenant_id', $tenant->id)],
            'fee_head_id' => ['required', Rule::exists('fee_heads', 'id')->where('tenant_id', $tenant->id)],
            'fine_rule_id' => ['nullable', Rule::exists('fine_rules', 'id')->where('tenant_id', $tenant->id)],
            'name' => ['nullable', 'string', 'max:255'],
            'billing_cycle' => ['nullable', 'in:one_time,monthly,quarterly,termly,annual'],
            'amount_decimal' => ['required', 'numeric', 'min:0'],
            'due_date' => ['nullable', 'date'],
            'is_optional' => ['nullable', 'boolean'],
            'is_admission_fee' => ['nullable', 'boolean'],
            'is_one_time' => ['nullable', 'boolean'],
        ]);

        $feeHead = FeeHead::where('tenant_id', $tenant->id)->findOrFail($validated['fee_head_id']);
        $scheduleName = !empty($validated['name']) && trim($validated['name']) !== ''
            ? trim($validated['name'])
            : $feeHead->name;

        $isOneTime = $request->boolean('is_one_time') || $request->boolean('is_admission_fee');
        $isAdmissionFee = $request->boolean('is_admission_fee')
            || (stripos($feeHead->name, 'admission') !== false || stripos($scheduleName, 'admission') !== false || strtolower($feeHead->code) === 'adm');

        $quarter = !empty($validated['academic_quarter_id'])
            ? AcademicQuarter::where('tenant_id', $tenant->id)->find($validated['academic_quarter_id'])
            : null;

        if ($quarter) {
            $billingCycle = 'quarterly';
            $dueDate = !empty($validated['due_date']) ? $validated['due_date'] : ($quarter->due_date?->format('Y-m-d') ?? $quarter->end_date?->format('Y-m-d'));
            $fineRuleId = !empty($validated['fine_rule_id']) ? $validated['fine_rule_id'] : $quarter->fine_rule_id;
        } elseif ($isOneTime) {
            $billingCycle = 'one_time';
            $dueDate = !empty($validated['due_date']) ? $validated['due_date'] : date('Y-m-d');
            $fineRuleId = $validated['fine_rule_id'] ?? null;
        } else {
            if (empty($validated['billing_cycle'])) {
                throw ValidationException::withMessages(['billing_cycle' => 'Billing cycle is required when no quarter is selected.']);
            }
            if (empty($validated['due_date'])) {
                throw ValidationException::withMessages(['due_date' => 'Due date is required when no quarter is selected.']);
            }
            $billingCycle = $validated['billing_cycle'];
            $dueDate = $validated['due_date'];
            $fineRuleId = $validated['fine_rule_id'] ?? null;
        }

        $minorUnits = $tenant->currencyMinorUnits();
        $amountMinor = MoneyFormatter::toMinor($validated['amount_decimal'], $minorUnits);

        $feeStructure->update([
            'academic_year_id' => $validated['academic_year_id'],
            'academic_quarter_id' => $validated['academic_quarter_id'] ?? null,
            'school_class_id' => $validated['school_class_id'] ?? null,
            'fee_head_id' => $validated['fee_head_id'],
            'fine_rule_id' => $fineRuleId,
            'name' => $scheduleName,
            'billing_cycle' => $billingCycle,
            'amount' => $amountMinor,
            'due_date' => $dueDate,
            'is_optional' => $request->boolean('is_optional'),
            'is_admission_fee' => $isAdmissionFee && $isOneTime,
            'is_one_time' => $isOneTime,
        ]);

        return back()->with('status', "Fee structure {$scheduleName} updated successfully.");
    }

    public function storeQuarter(Request $request): RedirectResponse
    {
        $this->authorizeFeeManage();
        $tenant = app('currentTenant');

        $validated = $request->validate([
            'academic_year_id' => ['required', Rule::exists('academic_years', 'id')->where('tenant_id', $tenant->id)],
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:50'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'due_date' => ['nullable', 'date'],
            'fine_rule_id' => ['nullable', Rule::exists('fine_rules', 'id')->where('tenant_id', $tenant->id)],
            'is_active' => ['nullable', 'boolean'],
        ]);

        AcademicQuarter::create([
            'tenant_id' => $tenant->id,
            'academic_year_id' => $validated['academic_year_id'],
            'name' => $validated['name'],
            'code' => $validated['code'] ? strtoupper($validated['code']) : null,
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
            'due_date' => $validated['due_date'] ?? null,
            'fine_rule_id' => $validated['fine_rule_id'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return back()->with('status', "Quarter '{$validated['name']}' registered successfully.");
    }

    public function updateQuarter(Request $request, AcademicQuarter $quarter): RedirectResponse
    {
        $this->authorizeFeeManage();
        $tenant = app('currentTenant');
        if ($quarter->tenant_id !== $tenant->id) {
            abort(404);
        }

        $validated = $request->validate([
            'academic_year_id' => ['required', Rule::exists('academic_years', 'id')->where('tenant_id', $tenant->id)],
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:50'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'due_date' => ['nullable', 'date'],
            'fine_rule_id' => ['nullable', Rule::exists('fine_rules', 'id')->where('tenant_id', $tenant->id)],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $quarter->update([
            'academic_year_id' => $validated['academic_year_id'],
            'name' => $validated['name'],
            'code' => $validated['code'] ? strtoupper($validated['code']) : null,
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
            'due_date' => $validated['due_date'] ?? null,
            'fine_rule_id' => $validated['fine_rule_id'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return back()->with('status', "Quarter '{$quarter->name}' updated successfully.");
    }

    public function destroyQuarter(AcademicQuarter $quarter): RedirectResponse
    {
        $this->authorizeFeeManage();
        $tenant = app('currentTenant');
        if ($quarter->tenant_id !== $tenant->id) {
            abort(404);
        }

        $name = $quarter->name;
        $quarter->delete();

        return back()->with('status', "Quarter '{$name}' removed.");
    }

    public function generateDefaultQuarters(Request $request): RedirectResponse
    {
        $this->authorizeFeeManage();
        $tenant = app('currentTenant');
        $academicYear = $request->filled('academic_year_id')
            ? AcademicYear::where('tenant_id', $tenant->id)->findOrFail($request->input('academic_year_id'))
            : $tenant->currentAcademicYear()->first();

        if (!$academicYear) {
            return back()->withErrors(['academic_year_id' => 'No active academic year found to generate billing periods.']);
        }

        $start = Carbon::parse($academicYear->start_date);
        $end = Carbon::parse($academicYear->end_date);
        $periodType = $request->input('period_type', 'quarters');

        if ($periodType === 'terms' || $periodType === 'terms_3') {
            // 3 Terms (Cambridge, IB, British, UAE/Gulf)
            $periods = [
                [
                    'name' => 'Term 1',
                    'code' => 'T1',
                    'start_date' => $start->copy()->format('Y-m-d'),
                    'end_date' => $start->copy()->addMonths(4)->subDay()->format('Y-m-d'),
                    'due_date' => $start->copy()->addDays(15)->format('Y-m-d'),
                ],
                [
                    'name' => 'Term 2',
                    'code' => 'T2',
                    'start_date' => $start->copy()->addMonths(4)->format('Y-m-d'),
                    'end_date' => $start->copy()->addMonths(8)->subDay()->format('Y-m-d'),
                    'due_date' => $start->copy()->addMonths(4)->addDays(15)->format('Y-m-d'),
                ],
                [
                    'name' => 'Term 3',
                    'code' => 'T3',
                    'start_date' => $start->copy()->addMonths(8)->format('Y-m-d'),
                    'end_date' => $end->format('Y-m-d'),
                    'due_date' => $start->copy()->addMonths(8)->addDays(15)->format('Y-m-d'),
                ],
            ];
            $label = '3 Terms (Term 1 to Term 3)';
        } elseif ($periodType === 'semesters' || $periodType === 'semesters_2') {
            // 2 Semesters (American, Collegiate)
            $periods = [
                [
                    'name' => 'Semester 1',
                    'code' => 'SEM1',
                    'start_date' => $start->copy()->format('Y-m-d'),
                    'end_date' => $start->copy()->addMonths(6)->subDay()->format('Y-m-d'),
                    'due_date' => $start->copy()->addDays(15)->format('Y-m-d'),
                ],
                [
                    'name' => 'Semester 2',
                    'code' => 'SEM2',
                    'start_date' => $start->copy()->addMonths(6)->format('Y-m-d'),
                    'end_date' => $end->format('Y-m-d'),
                    'due_date' => $start->copy()->addMonths(6)->addDays(15)->format('Y-m-d'),
                ],
            ];
            $label = '2 Semesters (Semester 1 & 2)';
        } elseif ($periodType === 'annual' || $periodType === 'annual_1') {
            // 1 Annual Session
            $periods = [
                [
                    'name' => 'Annual Session',
                    'code' => 'ANN',
                    'start_date' => $start->copy()->format('Y-m-d'),
                    'end_date' => $end->format('Y-m-d'),
                    'due_date' => $start->copy()->addDays(30)->format('Y-m-d'),
                ],
            ];
            $label = 'Annual Session Period';
        } else {
            // Standard 4 Quarters (CBSE, ICSE, State Boards)
            $periods = [
                [
                    'name' => 'Quarter 1',
                    'code' => 'Q1',
                    'start_date' => $start->copy()->format('Y-m-d'),
                    'end_date' => $start->copy()->addMonths(3)->subDay()->format('Y-m-d'),
                    'due_date' => $start->copy()->addDays(15)->format('Y-m-d'),
                ],
                [
                    'name' => 'Quarter 2',
                    'code' => 'Q2',
                    'start_date' => $start->copy()->addMonths(3)->format('Y-m-d'),
                    'end_date' => $start->copy()->addMonths(6)->subDay()->format('Y-m-d'),
                    'due_date' => $start->copy()->addMonths(3)->addDays(15)->format('Y-m-d'),
                ],
                [
                    'name' => 'Quarter 3',
                    'code' => 'Q3',
                    'start_date' => $start->copy()->addMonths(6)->format('Y-m-d'),
                    'end_date' => $start->copy()->addMonths(9)->subDay()->format('Y-m-d'),
                    'due_date' => $start->copy()->addMonths(6)->addDays(15)->format('Y-m-d'),
                ],
                [
                    'name' => 'Quarter 4',
                    'code' => 'Q4',
                    'start_date' => $start->copy()->addMonths(9)->format('Y-m-d'),
                    'end_date' => $end->format('Y-m-d'),
                    'due_date' => $start->copy()->addMonths(9)->addDays(15)->format('Y-m-d'),
                ],
            ];
            $label = 'Standard 4 Quarters (Q1 to Q4)';
        }

        foreach ($periods as $qData) {
            AcademicQuarter::updateOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'academic_year_id' => $academicYear->id,
                    'code' => $qData['code'],
                ],
                [
                    'name' => $qData['name'],
                    'start_date' => $qData['start_date'],
                    'end_date' => $qData['end_date'],
                    'due_date' => $qData['due_date'],
                    'is_active' => true,
                ]
            );
        }

        return back()->with('status', "{$label} successfully generated for {$academicYear->name}.");
    }

    public function generateBulkInvoices(Request $request, UniversalFeeService $feeService): RedirectResponse
    {
        $this->authorizeFeeManage();
        $tenant = app('currentTenant');

        $validated = $request->validate([
            'fee_structure_id' => ['required', Rule::exists('fee_structures', 'id')->where('tenant_id', $tenant->id)],
            'school_class_id' => ['required', 'string'],
            'discount_policy_id' => ['nullable', Rule::exists('discount_policies', 'id')->where('tenant_id', $tenant->id)],
            'force_reapply' => ['nullable', 'boolean'],
        ]);

        $structure = FeeStructure::where('tenant_id', $tenant->id)->findOrFail($validated['fee_structure_id']);
        $discountPolicy = !empty($validated['discount_policy_id'])
            ? DiscountPolicy::where('tenant_id', $tenant->id)->find($validated['discount_policy_id'])
            : null;
        $forceReapply = $request->boolean('force_reapply');

        if ($validated['school_class_id'] === 'all') {
            $result = $feeService->generateBulkAllClassesInvoices(
                structure: $structure,
                discountPolicy: $discountPolicy,
                createdBy: auth()->user(),
                forceReapply: $forceReapply
            );
            $targetLabel = "all classes";
        } else {
            $schoolClass = SchoolClass::where('tenant_id', $tenant->id)->findOrFail($validated['school_class_id']);
            $result = $feeService->generateBulkClassInvoices(
                structure: $structure,
                schoolClass: $schoolClass,
                discountPolicy: $discountPolicy,
                createdBy: auth()->user(),
                forceReapply: $forceReapply
            );
            $targetLabel = $schoolClass->name;
        }

        $generated = $result['generated'];
        $updated = $result['updated'] ?? 0;
        $skipped = $result['skipped'];

        if ($generated === 0 && $updated === 0 && $skipped > 0) {
            $msg = "Validation Notice: All {$result['total']} active student(s) in {$targetLabel} already have '{$structure->name}' assigned. No duplicate invoices were created.";
        } else {
            $msg = "Processed '{$structure->name}' for {$targetLabel}: {$generated} new invoice(s) generated";
            if ($updated > 0) {
                $msg .= ", {$updated} existing invoice(s) re-applied/updated";
            }
            if ($skipped > 0) {
                $msg .= " ({$skipped} student(s) skipped).";
            } else {
                $msg .= ".";
            }
        }

        return back()->with('status', $msg);
    }

    /**
     * One-button action to apply all fee structures for a specific quarter to a class (or all classes)
     */
    public function applyQuarterFees(Request $request, UniversalFeeService $feeService): RedirectResponse
    {
        $this->authorizeFeeManage();
        $tenant = app('currentTenant');

        $validated = $request->validate([
            'academic_quarter_id' => ['required', Rule::exists('academic_quarters', 'id')->where('tenant_id', $tenant->id)],
            'school_class_id' => ['required', 'string'],
            'discount_policy_id' => ['nullable', Rule::exists('discount_policies', 'id')->where('tenant_id', $tenant->id)],
            'force_reapply' => ['nullable', 'boolean'],
        ]);

        $quarter = AcademicQuarter::where('tenant_id', $tenant->id)->findOrFail($validated['academic_quarter_id']);
        $discountPolicy = !empty($validated['discount_policy_id'])
            ? DiscountPolicy::where('tenant_id', $tenant->id)->find($validated['discount_policy_id'])
            : null;
        $forceReapply = $request->boolean('force_reapply');

        $targetLabel = $validated['school_class_id'] === 'all'
            ? 'All Classes'
            : (SchoolClass::where('tenant_id', $tenant->id)->find($validated['school_class_id'])?->name ?? 'Selected Class');

        $result = $feeService->applyQuarterFeesToClass(
            quarterId: $quarter->id,
            schoolClassId: $validated['school_class_id'],
            forceReapply: $forceReapply,
            discountPolicy: $discountPolicy,
            createdBy: auth()->user()
        );

        if ($result['structures_count'] === 0) {
            return back()->with('error', "No fee schedules found linked to quarter '{$quarter->name}' for {$targetLabel}.");
        }

        $msg = "Applied {$result['structures_count']} fee schedule(s) for '{$quarter->name}' to {$targetLabel}: {$result['generated']} invoice(s) generated";
        if (($result['updated'] ?? 0) > 0) {
            $msg .= ", {$result['updated']} invoice(s) re-applied/updated";
        }
        if ($result['skipped'] > 0) {
            $msg .= ", {$result['skipped']} student(s) skipped (already assigned/paid).";
        } else {
            $msg .= ".";
        }

        return back()->with('status', $msg);
    }

    /**
     * Class-wide / campus-wide student fee matrix & adjustment view grouped by student and quarter
     */
    public function classFees(Request $request): View
    {
        $this->authorizeFeeView();
        $tenant = app('currentTenant');

        $classes = SchoolClass::with('sections')->where('tenant_id', $tenant->id)->orderBy('numeric_order')->get();
        $feeStructures = FeeStructure::where('tenant_id', $tenant->id)->orderBy('name')->get();
        $discountPolicies = DiscountPolicy::where('tenant_id', $tenant->id)->where('is_active', true)->get();

        // 1. Build Base Ledger Query for Global KPI Cards
        $ledgerQuery = StudentFeeLedger::where('tenant_id', $tenant->id);

        if ($request->filled('school_class_id')) {
            $classId = $request->input('school_class_id');
            $ledgerQuery->whereHas('student.currentEnrollment', fn ($q) => $q->where('school_class_id', $classId));
        }

        if ($request->filled('section_id')) {
            $sectionId = $request->input('section_id');
            $ledgerQuery->whereHas('student.currentEnrollment', fn ($q) => $q->where('section_id', $sectionId));
        }

        if ($request->filled('fee_structure_id')) {
            $ledgerQuery->where('fee_structure_id', $request->input('fee_structure_id'));
        }

        if ($request->filled('status')) {
            $ledgerQuery->where('status', $request->input('status'));
        }

        if ($request->filled('search')) {
            $search = '%' . strtolower(trim($request->input('search'))) . '%';
            $ledgerQuery->whereHas('student', function ($q) use ($search) {
                $q->whereRaw('LOWER(first_name) LIKE ?', [$search])
                  ->orWhereRaw('LOWER(last_name) LIKE ?', [$search])
                  ->orWhereRaw('LOWER(admission_number) LIKE ?', [$search]);
            });
        }

        // Aggregate Global KPIs
        $totalsQuery = clone $ledgerQuery;
        $totalBilled = (int) $totalsQuery->sum('base_amount');
        $totalDiscount = (int) $totalsQuery->sum('discount_amount');
        $totalNetPayable = (int) $totalsQuery->sum('net_payable_amount');
        $totalPaid = (int) $totalsQuery->sum('paid_amount');
        $totalDue = max(0, $totalNetPayable - $totalPaid);
        $totalStudents = $totalsQuery->distinct('student_id')->count('student_id');

        // 2. Query Students with their enrollments and fee ledgers
        $studentQuery = Student::with([
            'currentEnrollment.schoolClass',
            'currentEnrollment.section',
            'guardians',
            'advanceWallet',
            'feeLedgers' => function ($q) use ($request) {
                $q->with([
                    'feeHead',
                    'feeStructure.fineRule',
                    'feeStructure.academicQuarter.fineRule',
                    'childFines',
                    'adjustments',
                ]);
                if ($request->filled('fee_structure_id')) {
                    $q->where('fee_structure_id', $request->input('fee_structure_id'));
                }
                if ($request->filled('status')) {
                    $q->where('status', $request->input('status'));
                }
                $q->orderBy('due_date');
            }
        ])
        ->where('tenant_id', $tenant->id)
        ->where('status', 'active');

        if ($request->filled('school_class_id')) {
            $classId = $request->input('school_class_id');
            $studentQuery->whereHas('currentEnrollment', fn ($q) => $q->where('school_class_id', $classId));
        }

        if ($request->filled('section_id')) {
            $sectionId = $request->input('section_id');
            $studentQuery->whereHas('currentEnrollment', fn ($q) => $q->where('section_id', $sectionId));
        }

        if ($request->filled('fee_structure_id')) {
            $studentQuery->whereHas('feeLedgers', fn ($q) => $q->where('fee_structure_id', $request->input('fee_structure_id')));
        }

        if ($request->filled('status')) {
            $studentQuery->whereHas('feeLedgers', fn ($q) => $q->where('status', $request->input('status')));
        } else {
            // When no specific status or class is chosen, display students who have fee ledgers
            if (!$request->filled('school_class_id')) {
                $studentQuery->whereHas('feeLedgers');
            }
        }

        if ($request->filled('search')) {
            $search = '%' . strtolower(trim($request->input('search'))) . '%';
            $studentQuery->where(function ($q) use ($search) {
                $q->whereRaw('LOWER(first_name) LIKE ?', [$search])
                  ->orWhereRaw('LOWER(last_name) LIKE ?', [$search])
                  ->orWhereRaw('LOWER(admission_number) LIKE ?', [$search]);
            });
        }

        $students = $studentQuery->orderBy('first_name')->paginate(10)->withQueryString();

        // 3. Transform students: group fee ledgers into quarter/billing periods with subtotals
        $students->getCollection()->transform(function ($student) {
            $quarters = [];
            foreach ($student->feeLedgers as $ledger) {
                $groupKey = $this->resolveQuarterGroup($ledger);
                if (!isset($quarters[$groupKey])) {
                    $quarters[$groupKey] = [
                        'name' => $groupKey,
                        'ledgers' => collect(),
                        'total_base' => 0,
                        'total_discount' => 0,
                        'total_net' => 0,
                        'total_paid' => 0,
                        'total_due' => 0,
                    ];
                }
                $quarters[$groupKey]['ledgers']->push($ledger);
                $quarters[$groupKey]['total_base'] += $ledger->base_amount;
                $quarters[$groupKey]['total_discount'] += $ledger->discount_amount;
                $quarters[$groupKey]['total_net'] += $ledger->net_payable_amount;
                $quarters[$groupKey]['total_paid'] += $ledger->paid_amount;
                $quarters[$groupKey]['total_due'] += max(0, $ledger->net_payable_amount - $ledger->paid_amount);
            }
            $student->quarterGroups = $quarters;
            return $student;
        });

        $allStudents = Student::with('currentEnrollment.schoolClass')
            ->where('tenant_id', $tenant->id)
            ->where('status', 'active')
            ->orderBy('first_name')
            ->get();

        $assignedMap = StudentFeeLedger::where('tenant_id', $tenant->id)
            ->where('status', '!=', 'cancelled')
            ->whereNotNull('fee_structure_id')
            ->get(['student_id', 'fee_structure_id'])
            ->groupBy('student_id')
            ->map(fn ($ledgers) => $ledgers->pluck('fee_structure_id')->unique()->values()->all());

        $feeLogs = \App\Models\AuditLog::with('user')
            ->where('tenant_id', $tenant->id)
            ->where(function ($q) {
                $q->where('event', 'like', 'fee.%')
                  ->orWhere('event', 'like', 'payment.%');
            })
            ->latest('created_at')
            ->take(50)
            ->get();

        return view('tenant.finance.class_fees', compact(
            'tenant',
            'classes',
            'feeStructures',
            'discountPolicies',
            'students',
            'allStudents',
            'assignedMap',
            'feeLogs',
            'totalBilled',
            'totalDiscount',
            'totalNetPayable',
            'totalPaid',
            'totalDue',
            'totalStudents'
        ));
    }

    /**
     * Helper to classify a fee ledger into its quarter / billing period group
     */
    protected function resolveQuarterGroup(StudentFeeLedger $ledger): string
    {
        if ($ledger->feeStructure?->academicQuarter) {
            $quarter = $ledger->feeStructure->academicQuarter;
            $dates = ($quarter->start_date && $quarter->end_date)
                ? " (" . $quarter->start_date->format('M d') . " – " . $quarter->end_date->format('M d, Y') . ")"
                : '';
            return $quarter->name . $dates;
        }

        $name = $ledger->feeStructure?->name ?? '';
        $cycle = $ledger->feeStructure?->billing_cycle ?? '';

        // Match Q1, Q2, Q3, Q4 or Quarter 1..4
        if (preg_match('/\b(q[1-4]|quarter\s*[1-4])\b/i', $name, $matches)) {
            $num = preg_replace('/[^1-4]/', '', strtolower($matches[0]));
            return "Quarter {$num}";
        }

        // Match Term 1..4
        if (preg_match('/\b(term\s*[1-4])\b/i', $name, $matches)) {
            return ucfirst(strtolower($matches[0]));
        }

        if ($cycle === 'quarterly') {
            if ($ledger->due_date) {
                $q = ceil($ledger->due_date->month / 3);
                return "Quarter {$q}";
            }
            return "Quarterly Fees";
        }

        if ($cycle === 'annual') {
            return "Annual Fees";
        }

        if ($cycle === 'one_time') {
            return "One-Time / Admission Fees";
        }

        if ($cycle === 'monthly') {
            return $ledger->due_date ? $ledger->due_date->format('F Y') . ' Fees' : 'Monthly Fees';
        }

        return $name ?: 'General Fees';
    }
}
