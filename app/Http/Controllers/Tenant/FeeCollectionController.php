<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\DiscountPolicy;
use App\Models\FeeAdjustment;
use App\Models\FeeHead;
use App\Models\FeeStructure;
use App\Models\Payment;
use App\Models\Student;
use App\Models\StudentFeeLedger;
use App\Services\UniversalFeeService;
use App\Support\MoneyFormatter;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class FeeCollectionController extends Controller
{
    public function index(Student $student): View|RedirectResponse
    {
        $tenant = app('currentTenant');
        if (!$tenant || $student->tenant_id !== $tenant->id) {
            abort(404);
        }

        if (auth()->user()?->isParent()) {
            return redirect()->route('tenant.dashboard', ['child_id' => $student->id]);
        }

        $student->load([
            'currentEnrollment.schoolClass',
            'currentEnrollment.section',
            'guardians',
            'advanceWallet',
        ]);

        $ledgers = StudentFeeLedger::with([
            'feeHead',
            'feeStructure.fineRule',
            'feeStructure.academicQuarter.fineRule',
            'childFines',
            'adjustments.creator',
            'allocations.payment',
        ])
            ->where('tenant_id', $tenant->id)
            ->where('student_id', $student->id)
            ->latest('due_date')
            ->get();

        $payments = Payment::with(['collector', 'allocations.ledger.feeHead'])
            ->where('tenant_id', $tenant->id)
            ->where('student_id', $student->id)
            ->latest('paid_at')
            ->get();

        $adjustments = FeeAdjustment::with(['ledger.feeHead', 'creator', 'approver'])
            ->where('tenant_id', $tenant->id)
            ->whereHas('ledger', fn ($q) => $q->where('student_id', $student->id))
            ->latest()
            ->get();

        // Calculate Totals in Minor Units
        $totalBilled = $ledgers->sum('base_amount');
        $totalDiscounts = $ledgers->sum('discount_amount');
        $totalTaxes = $ledgers->sum('tax_amount');
        $totalFines = $ledgers->sum('fine_amount');
        $totalNetAdjustments = $ledgers->sum('adjustment_net_amount');
        $totalNetPayable = $ledgers->sum('net_payable_amount');
        $totalPaid = $ledgers->sum('paid_amount');
        $advanceBalance = $student->advanceBalance();
        $totalNetDue = max(0, $totalNetPayable - $totalPaid);

        $feeStructures = FeeStructure::where('tenant_id', $tenant->id)->orderBy('name')->get();
        $discountPolicies = DiscountPolicy::where('tenant_id', $tenant->id)->where('is_active', true)->get();

        $auditLogs = \App\Models\AuditLog::with('user')
            ->where('tenant_id', $tenant->id)
            ->where(function ($q) use ($student, $ledgers, $payments) {
                $q->where(function ($sq) use ($student) {
                    $sq->where('auditable_type', Student::class)
                       ->where('auditable_id', $student->id);
                })->orWhere(function ($sq) use ($ledgers) {
                    $sq->where('auditable_type', StudentFeeLedger::class)
                       ->whereIn('auditable_id', $ledgers->pluck('id'));
                })->orWhere(function ($sq) use ($payments) {
                    $sq->where('auditable_type', Payment::class)
                       ->whereIn('auditable_id', $payments->pluck('id'));
                });
            })
            ->latest('created_at')
            ->take(50)
            ->get();

        return view('tenant.finance.student_fees', compact(
            'tenant',
            'student',
            'ledgers',
            'payments',
            'adjustments',
            'feeStructures',
            'discountPolicies',
            'auditLogs',
            'totalBilled',
            'totalDiscounts',
            'totalTaxes',
            'totalFines',
            'totalNetAdjustments',
            'totalNetPayable',
            'totalPaid',
            'advanceBalance',
            'totalNetDue'
        ));
    }

    public function collect(Request $request, Student $student, UniversalFeeService $feeService): RedirectResponse
    {
        $tenant = app('currentTenant');
        if (!$tenant || $student->tenant_id !== $tenant->id) {
            abort(404);
        }

        if (!auth()->user()?->can('fees.collect')) {
            abort(403, 'Unauthorized to collect fees.');
        }

        $validated = $request->validate([
            'amount_decimal' => ['required', 'numeric', 'min:0.01', 'max:999999999'],
            'payment_mode' => ['required', 'in:cash,card,bank_transfer,upi,cheque,online_gateway,advance_wallet'],
            'guardian_id' => ['nullable', Rule::exists('guardians', 'id')->where('tenant_id', $tenant->id)],
            'cheque_number' => ['nullable', 'string', 'max:50'],
            'gateway_transaction_id' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
            'allocations' => ['nullable', 'array'],
        ]);

        $minorUnits = $tenant->currencyMinorUnits();
        $totalAmountMinor = MoneyFormatter::toMinor($validated['amount_decimal'], $minorUnits);

        // Ensure Late Fee Fine Head exists
        $fineHead = FeeHead::firstOrCreate(
            ['tenant_id' => $tenant->id, 'type' => 'fine', 'code' => 'LATE-FINE'],
            [
                'name' => 'Late Fee Fine',
                'category' => 'other',
                'is_refundable' => false,
            ]
        );

        $fineAllocationsMinor = [];

        // 1. Explicit fine_allocations from interactive checkboxes
        $inputFineAllocations = $request->input('fine_allocations', []);
        if (is_array($inputFineAllocations)) {
            foreach ($inputFineAllocations as $targetLedgerId => $fineDec) {
                if ((float) $fineDec > 0) {
                    $targetLedger = StudentFeeLedger::where('tenant_id', $tenant->id)
                        ->where('student_id', $student->id)
                        ->find($targetLedgerId);

                    if ($targetLedger) {
                        $fineMinor = MoneyFormatter::toMinor($fineDec, $minorUnits);
                        $fineInvoice = $feeService->generateInvoiceNumber($tenant);

                        $fineLedger = StudentFeeLedger::create([
                            'tenant_id' => $tenant->id,
                            'invoice_number' => $fineInvoice,
                            'student_id' => $student->id,
                            'parent_ledger_id' => $targetLedger->id,
                            'academic_year_id' => $targetLedger->academic_year_id,
                            'fee_structure_id' => $targetLedger->fee_structure_id,
                            'fee_head_id' => $fineHead->id,
                            'base_amount' => $fineMinor,
                            'discount_amount' => 0,
                            'tax_amount' => 0,
                            'fine_amount' => 0,
                            'adjustment_net_amount' => 0,
                            'net_payable_amount' => $fineMinor,
                            'paid_amount' => 0,
                            'due_date' => now()->toDateString(),
                            'status' => 'unpaid',
                        ]);

                        $fineAllocationsMinor[$fineLedger->id] = $fineMinor;
                    }
                }
            }
        }

        // 2. Base ledger allocations
        $ledgerAllocationsMinor = [];
        if (!empty($validated['allocations'])) {
            foreach ($validated['allocations'] as $ledgerId => $allocDec) {
                if ((float) $allocDec > 0) {
                    $l = StudentFeeLedger::where('tenant_id', $tenant->id)
                        ->where('student_id', $student->id)
                        ->find($ledgerId);

                    if (!$l) {
                        continue;
                    }

                    $allocMinor = MoneyFormatter::toMinor($allocDec, $minorUnits);
                    $remDue = $l->remainingDue();

                    // If allocation exceeds remaining base due, and there's an unapplied accrued fine not already in fine_allocations
                    if ($allocMinor > $remDue && $l->unappliedAccruedFine() > 0 && !isset($inputFineAllocations[$ledgerId])) {
                        $baseAlloc = min($allocMinor, $remDue);
                        $finePart = min($allocMinor - $baseAlloc, $l->unappliedAccruedFine());

                        if ($baseAlloc > 0) {
                            $ledgerAllocationsMinor[$l->id] = $baseAlloc;
                        }

                        if ($finePart > 0) {
                            $fineInvoice = $feeService->generateInvoiceNumber($tenant);
                            $fineLedger = StudentFeeLedger::create([
                                'tenant_id' => $tenant->id,
                                'invoice_number' => $fineInvoice,
                                'student_id' => $student->id,
                                'parent_ledger_id' => $l->id,
                                'academic_year_id' => $l->academic_year_id,
                                'fee_structure_id' => $l->fee_structure_id,
                                'fee_head_id' => $fineHead->id,
                                'base_amount' => $finePart,
                                'discount_amount' => 0,
                                'tax_amount' => 0,
                                'fine_amount' => 0,
                                'adjustment_net_amount' => 0,
                                'net_payable_amount' => $finePart,
                                'paid_amount' => 0,
                                'due_date' => now()->toDateString(),
                                'status' => 'unpaid',
                            ]);
                            $fineAllocationsMinor[$fineLedger->id] = $finePart;
                        }
                    } else {
                        $ledgerAllocationsMinor[$ledgerId] = $allocMinor;
                    }
                }
            }
        }

        // Combine base allocations and separate fine allocations
        $allAllocationsMinor = $ledgerAllocationsMinor + $fineAllocationsMinor;

        $payment = $feeService->recordPayment(
            student: $student,
            totalAmount: $totalAmountMinor,
            paymentMode: $validated['payment_mode'],
            ledgerAllocations: $allAllocationsMinor,
            options: [
                'guardian_id' => $validated['guardian_id'] ?? null,
                'cheque_number' => $validated['cheque_number'] ?? null,
                'gateway_transaction_id' => $validated['gateway_transaction_id'] ?? null,
                'notes' => $validated['notes'] ?? null,
            ],
            collector: auth()->user()
        );

        $formattedAmount = MoneyFormatter::format($payment->total_amount, $tenant);
        return back()
            ->with('status', "Payment of {$formattedAmount} recorded successfully (Receipt: {$payment->receipt_number}).")
            ->with('receipt_id', $payment->id)
            ->with('receipt_number', $payment->receipt_number);
    }

    public function assignStructure(Request $request, Student $student, UniversalFeeService $feeService): RedirectResponse
    {
        $tenant = app('currentTenant');
        if (!$tenant || $student->tenant_id !== $tenant->id) {
            abort(404);
        }

        if (auth()->user()?->isParent()) {
            abort(403, 'Parent accounts are not authorized to assign fees.');
        }

        $validated = $request->validate([
            'fee_structure_id' => ['required', Rule::exists('fee_structures', 'id')->where('tenant_id', $tenant->id)],
            'discount_policy_id' => ['nullable', Rule::exists('discount_policies', 'id')->where('tenant_id', $tenant->id)],
            'due_date' => ['nullable', 'date'],
        ]);

        $structure = FeeStructure::where('tenant_id', $tenant->id)->findOrFail($validated['fee_structure_id']);
        $discountPolicy = !empty($validated['discount_policy_id'])
            ? DiscountPolicy::where('tenant_id', $tenant->id)->find($validated['discount_policy_id'])
            : null;

        $validation = $feeService->canAssignToStudent($student, $structure);
        if (!$validation['allowed'] && !$request->boolean('allow_duplicate')) {
            return back()->withErrors(['fee_structure_id' => $validation['reason']])
                ->with('error', $validation['reason']);
        }

        $ledgers = $feeService->generateStudentFeeLedger(
            student: $student,
            structure: $structure,
            discountPolicy: $discountPolicy,
            createdBy: auth()->user()
        );

        if (!empty($validated['due_date'])) {
            foreach ($ledgers as $ledger) {
                $ledger->update(['due_date' => $validated['due_date']]);
            }
        }

        return back()->with('status', "Fee schedule '{$structure->name}' assigned to {$student->full_name} successfully.");
    }

    public function assignStudentFee(Request $request, UniversalFeeService $feeService): RedirectResponse
    {
        $tenant = app('currentTenant');

        if (auth()->user()?->isParent()) {
            abort(403, 'Parent accounts are not authorized to assign fees.');
        }

        $validated = $request->validate([
            'student_id' => ['required', Rule::exists('students', 'id')->where('tenant_id', $tenant->id)],
            'fee_structure_id' => ['required', Rule::exists('fee_structures', 'id')->where('tenant_id', $tenant->id)],
            'discount_policy_id' => ['nullable', Rule::exists('discount_policies', 'id')->where('tenant_id', $tenant->id)],
            'due_date' => ['nullable', 'date'],
        ]);

        $student = Student::where('tenant_id', $tenant->id)->findOrFail($validated['student_id']);
        $structure = FeeStructure::where('tenant_id', $tenant->id)->findOrFail($validated['fee_structure_id']);
        $discountPolicy = !empty($validated['discount_policy_id'])
            ? DiscountPolicy::where('tenant_id', $tenant->id)->find($validated['discount_policy_id'])
            : null;

        $validation = $feeService->canAssignToStudent($student, $structure);
        if (!$validation['allowed'] && !$request->boolean('allow_duplicate')) {
            return back()->withErrors(['fee_structure_id' => $validation['reason']])
                ->with('error', $validation['reason']);
        }

        $ledgers = $feeService->generateStudentFeeLedger(
            student: $student,
            structure: $structure,
            discountPolicy: $discountPolicy,
            createdBy: auth()->user()
        );

        if (!empty($validated['due_date'])) {
            foreach ($ledgers as $ledger) {
                $ledger->update(['due_date' => $validated['due_date']]);
            }
        }

        return back()->with('status', "Fee '{$structure->name}' assigned to {$student->full_name} successfully.");
    }

    public function adjust(
        Request $request,
        Student $student,
        StudentFeeLedger $ledger,
        UniversalFeeService $feeService
    ): RedirectResponse {
        $tenant = app('currentTenant');

        if (!auth()->user()?->can('fees.adjust')) {
            abort(403, 'Unauthorized to adjust fees.');
        }

        // Security check
        if (!$tenant || $student->tenant_id !== $tenant->id || $ledger->tenant_id !== $tenant->id || $ledger->student_id !== $student->id) {
            abort(404, 'Unauthorized ledger access.');
        }

        $validated = $request->validate([
            'adjustment_type' => ['required', 'in:discount,credit_note,debit_note,fine_added,fine_waived,proration_refund'],
            'amount_decimal' => ['required', 'numeric', 'min:0.01', 'max:999999999'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $minorUnits = $tenant->currencyMinorUnits();
        $amountMinor = MoneyFormatter::toMinor($validated['amount_decimal'], $minorUnits);

        $adjustment = $feeService->applyAdjustment(
            ledger: $ledger,
            adjustmentType: $validated['adjustment_type'],
            amount: $amountMinor,
            reason: $validated['reason'],
            createdBy: auth()->user()
        );

        $formatted = MoneyFormatter::format($amountMinor, $tenant);
        return back()->with('status', "Adjustment {$adjustment->reference_number} of {$formatted} ({$adjustment->adjustment_type}) applied.");
    }

    public function voidPayment(
        Request $request,
        Student $student,
        Payment $payment,
        UniversalFeeService $feeService
    ): RedirectResponse {
        $tenant = app('currentTenant');

        if (!auth()->user()?->can('fees.void_payment')) {
            abort(403, 'Unauthorized to void payments.');
        }

        if (!$tenant || $student->tenant_id !== $tenant->id || $payment->tenant_id !== $tenant->id || $payment->student_id !== $student->id) {
            abort(404, 'Unauthorized payment access.');
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $feeService->voidPayment(
            payment: $payment,
            reason: $validated['reason'],
            voidedBy: auth()->user()
        );

        return back()->with('status', "Payment {$payment->receipt_number} has been voided. Ledger balances restored.");
    }

    /**
     * Direct update of student actual fee base amount with full recalculation and audit logging
     */
    public function updateActualFee(Request $request, $param1, $param2 = null): RedirectResponse
    {
        $tenant = app('currentTenant');
        if (!auth()->user()?->can('fees.adjust')) {
            abort(403, 'Unauthorized to adjust fee amounts.');
        }

        $ledger = ($param2 instanceof StudentFeeLedger)
            ? $param2
            : ($param1 instanceof StudentFeeLedger ? $param1 : StudentFeeLedger::where('tenant_id', $tenant->id)->findOrFail($param2 ?? $param1));

        if (!$tenant || $ledger->tenant_id !== $tenant->id) {
            abort(404, 'Unauthorized ledger access.');
        }

        $validated = $request->validate([
            'base_amount_decimal' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $newBaseMinor = MoneyFormatter::toMinor($validated['base_amount_decimal'], $tenant->currencyMinorUnits());
        $oldValues = [
            'base_amount' => $ledger->base_amount,
            'discount_amount' => $ledger->discount_amount,
            'tax_amount' => $ledger->tax_amount,
            'net_payable_amount' => $ledger->net_payable_amount,
            'status' => $ledger->status,
        ];

        $feeHead = $ledger->feeHead()->with('taxRate')->first();
        $taxRate = $feeHead?->taxRate;

        // Proportional discount recalculation if discount was active
        $discountAmount = 0;
        if ($ledger->base_amount > 0 && $ledger->discount_amount > 0) {
            $discountRatio = $ledger->discount_amount / $ledger->base_amount;
            $discountAmount = (int) round($newBaseMinor * $discountRatio);
        }

        $amountAfterDiscount = max(0, $newBaseMinor - $discountAmount);
        $taxAmount = 0;
        $netPayable = $amountAfterDiscount;

        if ($taxRate && ($taxRate->is_active ?? true) && $taxRate->rate_bps > 0) {
            if ($taxRate->is_inclusive) {
                $taxAmount = (int) round(($amountAfterDiscount * $taxRate->rate_bps) / (10000 + $taxRate->rate_bps));
                $netPayable = $amountAfterDiscount;
            } else {
                $taxAmount = (int) round(($amountAfterDiscount * $taxRate->rate_bps) / 10000);
                $netPayable = $amountAfterDiscount + $taxAmount;
            }
        }

        $netPayable += $ledger->fine_amount;
        $netPayable = max(0, $netPayable + $ledger->adjustment_net_amount);

        $status = 'unpaid';
        if ($netPayable <= 0) {
            $status = 'waived';
        } elseif ($ledger->paid_amount >= $netPayable) {
            $status = 'paid';
        } elseif ($ledger->paid_amount > 0) {
            $status = 'partial';
        }

        $ledger->update([
            'base_amount' => $newBaseMinor,
            'discount_amount' => $discountAmount,
            'tax_amount' => $taxAmount,
            'net_payable_amount' => $netPayable,
            'status' => $status,
        ]);

        $newValues = [
            'base_amount' => $newBaseMinor,
            'discount_amount' => $discountAmount,
            'tax_amount' => $taxAmount,
            'net_payable_amount' => $netPayable,
            'status' => $status,
            'reason' => $validated['reason'] ?? 'Actual base fee updated by staff',
        ];

        \App\Models\AuditLog::log(
            event: 'fee.actual_amount_updated',
            auditable: $ledger,
            oldValues: $oldValues,
            newValues: $newValues,
            tenantId: $tenant->id,
            userId: auth()->id()
        );

        $formatted = MoneyFormatter::format($newBaseMinor, $tenant);
        return back()->with('status', "Actual fee for {$ledger->feeHead?->name} updated to {$formatted} successfully.");
    }

    public function printReceipt(Student $student, Payment $payment, Request $request): Response
    {
        $tenant = app('currentTenant');

        if (!$tenant || $student->tenant_id !== $tenant->id || $payment->tenant_id !== $tenant->id || $payment->student_id !== $student->id) {
            abort(404, 'Unauthorized access.');
        }

        if (auth()->user()?->isParent()) {
            $isOwnChild = auth()->user()->children()->contains('id', $student->id);
            if (!$isOwnChild) {
                abort(404, 'Unauthorized child access.');
            }
        }

        $payment->load(['allocations.ledger.feeHead', 'student.currentEnrollment.schoolClass', 'student.currentEnrollment.section', 'guardian', 'collector']);

        $viewData = compact('tenant', 'student', 'payment');

        if ($request->has('pdf')) {
            $pdf = Pdf::loadView('tenant.finance.pdf.receipt', $viewData)->setPaper('a5', 'landscape');
            return $pdf->download("Receipt_{$payment->receipt_number}.pdf");
        }

        return response()->view('tenant.finance.pdf.receipt', $viewData);
    }

    public function printInvoice(Student $student, StudentFeeLedger $ledger, Request $request): Response
    {
        $tenant = app('currentTenant');

        if (!$tenant || $student->tenant_id !== $tenant->id || $ledger->tenant_id !== $tenant->id || $ledger->student_id !== $student->id) {
            abort(404, 'Unauthorized access.');
        }

        if (auth()->user()?->isParent()) {
            $isOwnChild = auth()->user()->children()->contains('id', $student->id);
            if (!$isOwnChild) {
                abort(404, 'Unauthorized child access.');
            }
        }

        $ledger->load(['feeHead.taxRate', 'feeStructure', 'student.currentEnrollment.schoolClass', 'student.currentEnrollment.section', 'adjustments']);

        $viewData = compact('tenant', 'student', 'ledger');

        if ($request->has('pdf')) {
            $pdf = Pdf::loadView('tenant.finance.pdf.invoice', $viewData)->setPaper('a4', 'portrait');
            return $pdf->download("Invoice_{$ledger->invoice_number}.pdf");
        }

        return response()->view('tenant.finance.pdf.invoice', $viewData);
    }
}
