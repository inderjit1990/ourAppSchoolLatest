<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\DiscountPolicy;
use App\Models\FeeAdjustment;
use App\Models\FeeHead;
use App\Models\FeeRefund;
use App\Models\FeeStructure;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentAdvanceWallet;
use App\Models\StudentFeeLedger;
use App\Models\StudentPayerSplit;
use App\Models\Tenant;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class UniversalFeeService
{
    /**
     * Generate unique sequential invoice number
     */
    public function generateInvoiceNumber(?Tenant $tenant = null): string
    {
        $tenant = $tenant ?? app('currentTenant');
        $prefix = $tenant?->financeSettings?->invoice_prefix ?? 'INV';
        $year = date('Y');
        $count = StudentFeeLedger::where('tenant_id', $tenant->id)->count() + 1;

        return sprintf('%s-%s-%05d', $prefix, $year, $count);
    }

    /**
     * Generate unique sequential receipt number
     */
    public function generateReceiptNumber(?Tenant $tenant = null): string
    {
        $tenant = $tenant ?? app('currentTenant');
        $prefix = $tenant?->financeSettings?->receipt_prefix ?? 'RCPT';
        $year = date('Y');
        $count = Payment::where('tenant_id', $tenant->id)->count() + 1;

        return sprintf('%s-%s-%05d', $prefix, $year, $count);
    }

    /**
     * Generate unique reference number for adjustments / credit notes
     */
    public function generateAdjustmentNumber(string $direction, ?Tenant $tenant = null): string
    {
        $tenant = $tenant ?? app('currentTenant');
        $prefix = $direction === 'credit'
            ? ($tenant?->financeSettings?->credit_note_prefix ?? 'CN')
            : 'DN';
        $year = date('Y');
        $count = FeeAdjustment::where('tenant_id', $tenant->id)->count() + 1;

        return sprintf('%s-%s-%05d', $prefix, $year, $count);
    }

    /**
     * Generate unique refund number
     */
    public function generateRefundNumber(?Tenant $tenant = null): string
    {
        $tenant = $tenant ?? app('currentTenant');
        $year = date('Y');
        $count = FeeRefund::where('tenant_id', $tenant->id)->count() + 1;

        return sprintf('REF-%s-%05d', $year, $count);
    }

    /**
     * Generate Student Fee Ledger(s) from a Fee Structure (accounting for Payer Splits, Discounts, and Taxes)
     */
    public function generateStudentFeeLedger(
        Student $student,
        FeeStructure $structure,
        ?DiscountPolicy $discountPolicy = null,
        ?User $createdBy = null
    ): Collection {
        $tenant = $student->tenant ?? app('currentTenant');
        $createdLedgers = new Collection();

        DB::transaction(function () use ($tenant, $student, $structure, $discountPolicy, $createdBy, &$createdLedgers) {
            // Check for student payer splits for this academic year & fee head
            $splits = StudentPayerSplit::where('tenant_id', $tenant->id)
                ->where('student_id', $student->id)
                ->where('academic_year_id', $structure->academic_year_id)
                ->where(function ($q) use ($structure) {
                    $q->whereNull('fee_head_id')
                      ->orWhere('fee_head_id', $structure->fee_head_id);
                })
                ->get();

            $feeHead = $structure->feeHead()->with('taxRate')->first();
            $taxRate = $feeHead?->taxRate;

            if ($splits->isNotEmpty()) {
                foreach ($splits as $split) {
                    $splitBase = (int) round(($structure->amount * $split->split_percentage_bps) / 10000);
                    $ledger = $this->createLedgerRecord(
                        tenant: $tenant,
                        student: $student,
                        structure: $structure,
                        feeHead: $feeHead,
                        baseAmount: $splitBase,
                        taxRate: $taxRate,
                        discountPolicy: $discountPolicy,
                        payerSplit: $split,
                        createdBy: $createdBy
                    );
                    $createdLedgers->push($ledger);
                }
            } else {
                $ledger = $this->createLedgerRecord(
                    tenant: $tenant,
                    student: $student,
                    structure: $structure,
                    feeHead: $feeHead,
                    baseAmount: $structure->amount,
                    taxRate: $taxRate,
                    discountPolicy: $discountPolicy,
                    payerSplit: null,
                    createdBy: $createdBy
                );
                $createdLedgers->push($ledger);
            }
        });

        return $createdLedgers;
    }

    /**
     * Helper to compute discount, tax, and insert ledger record
     */
    protected function createLedgerRecord(
        Tenant $tenant,
        Student $student,
        FeeStructure $structure,
        FeeHead $feeHead,
        int $baseAmount,
        $taxRate,
        ?DiscountPolicy $discountPolicy,
        ?StudentPayerSplit $payerSplit,
        ?User $createdBy
    ): StudentFeeLedger {
        // 1. Discount Calculation
        $discountAmount = 0;
        if ($discountPolicy && ($discountPolicy->is_active ?? true)) {
            // Verify fee head applicability
            if (is_null($discountPolicy->applicable_fee_head_id) || $discountPolicy->applicable_fee_head_id === $feeHead->id) {
                if ($discountPolicy->discount_type === 'percentage') {
                    $discountAmount = (int) round(($baseAmount * $discountPolicy->value) / 10000);
                    if ($discountPolicy->max_discount_cap) {
                        $discountAmount = min($discountAmount, $discountPolicy->max_discount_cap);
                    }
                } else {
                    $discountAmount = min($baseAmount, (int) $discountPolicy->value);
                }
            }
        }

        $amountAfterDiscount = max(0, $baseAmount - $discountAmount);

        // 2. Tax Calculation
        $taxAmount = 0;
        $netPayable = $amountAfterDiscount;

        if ($taxRate && ($taxRate->is_active ?? true) && $taxRate->rate_bps > 0) {
            if ($taxRate->is_inclusive) {
                // Inclusive: tax is already included in amount
                // Formula: Tax = Amount - (Amount / (1 + rate)) = (Amount * rate) / (10000 + rate)
                $taxAmount = (int) round(($amountAfterDiscount * $taxRate->rate_bps) / (10000 + $taxRate->rate_bps));
                $netPayable = $amountAfterDiscount;
            } else {
                // Exclusive: tax is added on top
                $taxAmount = (int) round(($amountAfterDiscount * $taxRate->rate_bps) / 10000);
                $netPayable = $amountAfterDiscount + $taxAmount;
            }
        }

        $invoiceNumber = $this->generateInvoiceNumber($tenant);

        $ledger = StudentFeeLedger::create([
            'tenant_id' => $tenant->id,
            'invoice_number' => $invoiceNumber,
            'student_id' => $student->id,
            'academic_year_id' => $structure->academic_year_id,
            'fee_structure_id' => $structure->id,
            'fee_head_id' => $feeHead->id,
            'payer_split_id' => $payerSplit?->id,
            'base_amount' => $baseAmount,
            'discount_amount' => $discountAmount,
            'tax_amount' => $taxAmount,
            'fine_amount' => 0,
            'adjustment_net_amount' => 0,
            'net_payable_amount' => $netPayable,
            'paid_amount' => 0,
            'due_date' => $structure->effective_due_date ?? $structure->due_date,
            'status' => $netPayable === 0 ? 'waived' : 'unpaid',
        ]);

        // If discount applied, log initial discount adjustment
        if ($discountAmount > 0) {
            FeeAdjustment::create([
                'tenant_id' => $tenant->id,
                'reference_number' => $this->generateAdjustmentNumber('credit', $tenant),
                'student_fee_ledger_id' => $ledger->id,
                'adjustment_type' => 'discount',
                'amount' => $discountAmount,
                'direction' => 'credit',
                'reason' => "Initial policy discount: {$discountPolicy->name}",
                'discount_policy_id' => $discountPolicy->id,
                'approved_by' => $createdBy?->id,
                'created_by' => $createdBy?->id ?? auth()->id() ?? User::where('tenant_id', $tenant->id)->first()?->id,
            ]);
        }

        // Audit Log for fee assignment
        \App\Models\AuditLog::log(
            event: 'fee.assigned',
            auditable: $ledger,
            oldValues: null,
            newValues: [
                'student_id' => $student->id,
                'student_name' => $student->full_name,
                'invoice_number' => $ledger->invoice_number,
                'fee_structure' => $structure->name,
                'fee_head' => $feeHead->name,
                'base_amount' => $baseAmount,
                'discount_amount' => $discountAmount,
                'tax_amount' => $taxAmount,
                'net_payable_amount' => $netPayable,
                'due_date' => $ledger->due_date?->format('Y-m-d'),
            ],
            tenantId: $tenant->id,
            userId: $createdBy?->id ?? auth()->id()
        );

        return $ledger;
    }

    /**
     * Validate whether a fee structure can be assigned to a student.
     * Prevents duplicate assignments, duplicate admission fees, and duplicate heads in same quarter.
     *
     * @return array{allowed: bool, reason: ?string, existing_invoice: ?string}
     */
    public function canAssignToStudent(Student $student, FeeStructure $structure): array
    {
        // 1. One-Time Fee check: can only be assigned once in student lifetime for this fee head / structure
        if ($structure->is_one_time) {
            $oneTimeExisting = StudentFeeLedger::where('student_id', $student->id)
                ->where('status', '!=', 'cancelled')
                ->where(function ($q) use ($structure) {
                    $q->where('fee_structure_id', $structure->id)
                      ->orWhere('fee_head_id', $structure->fee_head_id);
                    if ($structure->is_admission_fee) {
                        $q->orWhereHas('feeStructure', function ($sq) {
                            $sq->where('is_admission_fee', true)
                               ->where(function ($ssq) {
                                   $ssq->whereRaw('LOWER(name) LIKE ?', ['%admission%'])
                                       ->orWhereHas('feeHead', function ($fHeadQ) {
                                           $fHeadQ->whereRaw('LOWER(name) LIKE ?', ['%admission%'])
                                                  ->orWhere('category', 'admission');
                                       });
                               });
                        });
                    }
                })
                ->first();

            if ($oneTimeExisting) {
                $feeLabel = $structure->is_admission_fee ? 'a one-time admission fee' : "one-time fee '{$structure->name}'";
                return [
                    'allowed' => false,
                    'reason' => "Student {$student->full_name} has already been charged {$feeLabel} (Invoice #{$oneTimeExisting->invoice_number}). One-time fees cannot be assigned multiple times.",
                    'existing_invoice' => $oneTimeExisting->invoice_number,
                ];
            }
        }

        // 2. Exact same fee structure duplicate check
        $exactExisting = StudentFeeLedger::where('student_id', $student->id)
            ->where('fee_structure_id', $structure->id)
            ->where('status', '!=', 'cancelled')
            ->first();

        if ($exactExisting) {
            return [
                'allowed' => false,
                'reason' => "Student {$student->full_name} is already assigned fee schedule '{$structure->name}' (Invoice #{$exactExisting->invoice_number}).",
                'existing_invoice' => $exactExisting->invoice_number,
            ];
        }

        // 3. Quarter + Fee Head check: cannot assign same fee head twice in the same quarter
        if ($structure->academic_quarter_id) {
            $quarterExisting = StudentFeeLedger::where('student_id', $student->id)
                ->where('fee_head_id', $structure->fee_head_id)
                ->where('status', '!=', 'cancelled')
                ->whereHas('feeStructure', function ($q) use ($structure) {
                    $q->where('academic_quarter_id', $structure->academic_quarter_id);
                })
                ->first();

            if ($quarterExisting) {
                $quarterName = $structure->academicQuarter?->name ?? 'this quarter';
                $headName = $structure->feeHead?->name ?? 'fee head';
                return [
                    'allowed' => false,
                    'reason' => "Student {$student->full_name} already has '{$headName}' assigned for {$quarterName} (Invoice #{$quarterExisting->invoice_number}).",
                    'existing_invoice' => $quarterExisting->invoice_number,
                ];
            }
        }

        return [
            'allowed' => true,
            'reason' => null,
            'existing_invoice' => null,
        ];
    }

    /**
     * Bulk generate invoices for an entire class
     *
     * @return array{generated: int, updated: int, skipped: int, total: int, skipped_details: array}
     */
    public function generateBulkClassInvoices(
        FeeStructure $structure,
        SchoolClass $schoolClass,
        ?DiscountPolicy $discountPolicy = null,
        ?User $createdBy = null,
        bool $forceReapply = false
    ): array {
        $students = $schoolClass->students()->where('students.status', 'active')->get();
        $generatedCount = 0;
        $updatedCount = 0;
        $skippedCount = 0;
        $skippedDetails = [];
        $tenant = $structure->tenant ?? app('currentTenant');

        foreach ($students as $student) {
            $validation = $this->canAssignToStudent($student, $structure);

            if ($validation['allowed']) {
                $this->generateStudentFeeLedger($student, $structure, $discountPolicy, $createdBy);
                $generatedCount++;
            } elseif ($forceReapply) {
                // Reapply mode: Check if existing ledger for this fee structure exists and can be updated
                $existingLedger = StudentFeeLedger::where('tenant_id', $tenant->id)
                    ->where('student_id', $student->id)
                    ->where('fee_structure_id', $structure->id)
                    ->where('status', '!=', 'cancelled')
                    ->first();

                if ($existingLedger && $existingLedger->paid_amount == 0) {
                    $feeHead = $structure->feeHead()->with('taxRate')->first();
                    $taxRate = $feeHead?->taxRate;
                    $baseAmount = $structure->amount;

                    $discountAmount = 0;
                    if ($discountPolicy && ($discountPolicy->is_active ?? true)) {
                        if (is_null($discountPolicy->applicable_fee_head_id) || $discountPolicy->applicable_fee_head_id === $feeHead->id) {
                            if ($discountPolicy->discount_type === 'percentage') {
                                $discountAmount = (int) round(($baseAmount * $discountPolicy->value) / 10000);
                                if ($discountPolicy->max_discount_cap) {
                                    $discountAmount = min($discountAmount, $discountPolicy->max_discount_cap);
                                }
                            } else {
                                $discountAmount = min($baseAmount, (int) $discountPolicy->value);
                            }
                        }
                    }

                    $amountAfterDiscount = max(0, $baseAmount - $discountAmount);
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

                    $oldValues = [
                        'base_amount' => $existingLedger->base_amount,
                        'discount_amount' => $existingLedger->discount_amount,
                        'tax_amount' => $existingLedger->tax_amount,
                        'net_payable_amount' => $existingLedger->net_payable_amount,
                        'due_date' => $existingLedger->due_date?->format('Y-m-d'),
                    ];

                    $existingLedger->update([
                        'base_amount' => $baseAmount,
                        'discount_amount' => $discountAmount,
                        'tax_amount' => $taxAmount,
                        'net_payable_amount' => $netPayable,
                        'due_date' => $structure->effective_due_date ?? $structure->due_date ?? $existingLedger->due_date,
                        'status' => $netPayable === 0 ? 'waived' : 'unpaid',
                    ]);

                    \App\Models\AuditLog::log(
                        event: 'fee.reapplied',
                        auditable: $existingLedger,
                        oldValues: $oldValues,
                        newValues: [
                            'student_id' => $student->id,
                            'student_name' => $student->full_name,
                            'invoice_number' => $existingLedger->invoice_number,
                            'fee_structure' => $structure->name,
                            'base_amount' => $baseAmount,
                            'discount_amount' => $discountAmount,
                            'tax_amount' => $taxAmount,
                            'net_payable_amount' => $netPayable,
                            'due_date' => $existingLedger->due_date?->format('Y-m-d'),
                        ],
                        tenantId: $tenant->id,
                        userId: $createdBy?->id ?? auth()->id()
                    );

                    $updatedCount++;
                } else {
                    $skippedCount++;
                    $skippedDetails[] = "{$student->full_name}: " . ($existingLedger ? 'Already has payments recorded, cannot overwrite' : $validation['reason']);
                }
            } else {
                $skippedCount++;
                $skippedDetails[] = "{$student->full_name}: {$validation['reason']}";
            }
        }

        return [
            'generated' => $generatedCount,
            'updated' => $updatedCount,
            'skipped' => $skippedCount,
            'total' => $students->count(),
            'skipped_details' => $skippedDetails,
        ];
    }

    /**
     * Bulk generate invoices across all classes in the tenant
     *
     * @return array{generated: int, updated: int, skipped: int, total: int}
     */
    public function generateBulkAllClassesInvoices(
        FeeStructure $structure,
        ?DiscountPolicy $discountPolicy = null,
        ?User $createdBy = null,
        bool $forceReapply = false
    ): array {
        $tenant = $structure->tenant ?? app('currentTenant');
        $classes = SchoolClass::where('tenant_id', $tenant->id)->get();

        $totalGenerated = 0;
        $totalUpdated = 0;
        $totalSkipped = 0;
        $totalStudents = 0;

        foreach ($classes as $schoolClass) {
            $result = $this->generateBulkClassInvoices($structure, $schoolClass, $discountPolicy, $createdBy, $forceReapply);
            $totalGenerated += $result['generated'];
            $totalUpdated += $result['updated'] ?? 0;
            $totalSkipped += $result['skipped'];
            $totalStudents += $result['total'];
        }

        return [
            'generated' => $totalGenerated,
            'updated' => $totalUpdated,
            'skipped' => $totalSkipped,
            'total' => $totalStudents,
        ];
    }

    /**
     * Apply all fee structures belonging to a particular quarter to a target class (or all classes)
     *
     * @return array{structures_count: int, generated: int, updated: int, skipped: int, total: int}
     */
    public function applyQuarterFeesToClass(
        string $quarterId,
        string $schoolClassId,
        bool $forceReapply = false,
        ?DiscountPolicy $discountPolicy = null,
        ?User $createdBy = null
    ): array {
        $tenant = app('currentTenant');

        $query = FeeStructure::where('tenant_id', $tenant->id)
            ->where('academic_quarter_id', $quarterId);

        if ($schoolClassId !== 'all') {
            $query->where(function ($q) use ($schoolClassId) {
                $q->where('school_class_id', $schoolClassId)
                  ->orWhereNull('school_class_id');
            });
        }

        $structures = $query->get();

        $totalGenerated = 0;
        $totalUpdated = 0;
        $totalSkipped = 0;
        $totalStudents = 0;

        foreach ($structures as $structure) {
            if ($schoolClassId === 'all') {
                $res = $this->generateBulkAllClassesInvoices($structure, $discountPolicy, $createdBy, $forceReapply);
            } else {
                $schoolClass = SchoolClass::where('tenant_id', $tenant->id)->findOrFail($schoolClassId);
                $res = $this->generateBulkClassInvoices($structure, $schoolClass, $discountPolicy, $createdBy, $forceReapply);
            }

            $totalGenerated += $res['generated'];
            $totalUpdated += $res['updated'] ?? 0;
            $totalSkipped += $res['skipped'];
            $totalStudents += $res['total'];
        }

        return [
            'structures_count' => $structures->count(),
            'generated' => $totalGenerated,
            'updated' => $totalUpdated,
            'skipped' => $totalSkipped,
            'total' => $totalStudents,
        ];
    }

    /**
     * Universal Adjustment Engine: Issue Credit Note, Debit Note, Fine Waiver, Concession
     */
    public function applyAdjustment(
        StudentFeeLedger $ledger,
        string $adjustmentType,
        int $amount,
        string $reason,
        ?DiscountPolicy $policy = null,
        ?User $approvedBy = null,
        ?User $createdBy = null
    ): FeeAdjustment {
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Adjustment amount must be a positive integer.']);
        }

        $tenant = $ledger->tenant ?? app('currentTenant');
        $adjustment = null;

        DB::transaction(function () use ($tenant, $ledger, $adjustmentType, $amount, $reason, $policy, $approvedBy, $createdBy, &$adjustment) {
            $ledger = StudentFeeLedger::where('id', $ledger->id)->lockForUpdate()->first();

            $direction = in_array($adjustmentType, ['discount', 'credit_note', 'fine_waived', 'proration_refund']) ? 'credit' : 'debit';
            $refNumber = $this->generateAdjustmentNumber($direction, $tenant);

            $oldPayable = $ledger->net_payable_amount;

            if ($direction === 'credit') {
                $ledger->net_payable_amount = max(0, $ledger->net_payable_amount - $amount);
                $ledger->adjustment_net_amount -= $amount;

                if ($adjustmentType === 'discount') {
                    $ledger->discount_amount += $amount;
                }

                if ($adjustmentType === 'fine_waived') {
                    $ledger->fine_amount = max(0, $ledger->fine_amount - $amount);
                }

                // If Credit Note lowers net payable below already paid amount:
                // Excess is automatically deposited into student_advance_wallets
                if ($ledger->paid_amount > $ledger->net_payable_amount) {
                    $excess = $ledger->paid_amount - $ledger->net_payable_amount;
                    $ledger->paid_amount = $ledger->net_payable_amount;

                    $wallet = StudentAdvanceWallet::firstOrCreate(
                        ['tenant_id' => $tenant->id, 'student_id' => $ledger->student_id],
                        ['balance' => 0]
                    );
                    $wallet->increment('balance', $excess);

                    AuditLog::log(
                        event: 'fee.advance_credited',
                        auditable: $wallet,
                        oldValues: null,
                        newValues: ['amount' => $excess, 'reason' => "Credit note {$refNumber} adjustment excess"],
                        tenantId: $tenant->id,
                        userId: $createdBy?->id ?? auth()->id()
                    );
                }
            } else {
                // Debit adjustment
                $ledger->net_payable_amount += $amount;
                $ledger->adjustment_net_amount += $amount;

                if ($adjustmentType === 'fine_added') {
                    $ledger->fine_amount += $amount;
                }
            }

            // Recalculate status
            if ($ledger->net_payable_amount <= 0) {
                $ledger->status = 'waived';
            } elseif ($ledger->paid_amount >= $ledger->net_payable_amount) {
                $ledger->status = 'paid';
            } elseif ($ledger->paid_amount > 0) {
                $ledger->status = 'partial';
            } else {
                $ledger->status = 'unpaid';
            }

            $ledger->save();

            $creatorId = $createdBy?->id ?? auth()->id() ?? User::where('tenant_id', $tenant->id)->first()?->id;

            $adjustment = FeeAdjustment::create([
                'tenant_id' => $tenant->id,
                'reference_number' => $refNumber,
                'student_fee_ledger_id' => $ledger->id,
                'adjustment_type' => $adjustmentType,
                'amount' => $amount,
                'direction' => $direction,
                'reason' => $reason,
                'discount_policy_id' => $policy?->id,
                'approved_by' => $approvedBy?->id,
                'created_by' => $creatorId,
            ]);

            AuditLog::log(
                event: 'fee.adjustment_applied',
                auditable: $adjustment,
                oldValues: ['net_payable' => $oldPayable],
                newValues: [
                    'reference_number' => $refNumber,
                    'type' => $adjustmentType,
                    'direction' => $direction,
                    'amount' => $amount,
                    'new_payable' => $ledger->net_payable_amount,
                ],
                tenantId: $tenant->id,
                userId: $creatorId
            );
        });

        return $adjustment;
    }

    /**
     * Late Fine Engine: Calculate and apply late fines idempotently
     */
    public function calculateAndApplyLateFines(?Tenant $tenant = null, ?string $asOfDate = null): int
    {
        $tenant = $tenant ?? app('currentTenant');
        $checkDate = $asOfDate ? Carbon::parse($asOfDate) : Carbon::today();
        $appliedCount = 0;

        $overdueLedgers = StudentFeeLedger::with(['feeStructure.fineRule', 'feeStructure.academicQuarter.fineRule'])
            ->where('tenant_id', $tenant->id)
            ->whereIn('status', ['unpaid', 'partial'])
            ->where('due_date', '<', $checkDate)
            ->get();

        foreach ($overdueLedgers as $ledger) {
            $fineRule = $ledger->feeStructure?->effective_fine_rule ?? $ledger->feeStructure?->fineRule;
            if (!$fineRule) {
                continue;
            }

            $calculatedFine = $ledger->calculateAccruedFine($checkDate);
            $deltaFine = $calculatedFine - $ledger->fine_amount;

            if ($deltaFine > 0) {
                $daysLate = $ledger->due_date ? $ledger->due_date->diffInDays($checkDate, false) : 0;
                $details = $ledger->accruedFineDetails($checkDate);
                $tierDesc = !empty($details['tier_description']) ? " [{$details['tier_description']}]" : '';

                $this->applyAdjustment(
                    ledger: $ledger,
                    adjustmentType: 'fine_added',
                    amount: $deltaFine,
                    reason: "Late fee penalty ({$daysLate} days overdue){$tierDesc}"
                );
                $appliedCount++;
            }
        }

        return $appliedCount;
    }

    /**
     * Payment Collection Engine: Auto or manual allocation across ledgers, advance wallet deposits
     */
    public function recordPayment(
        Student $student,
        int $totalAmount,
        string $paymentMode,
        array $ledgerAllocations = [],
        array $options = [],
        ?User $collector = null
    ): Payment {
        if ($totalAmount <= 0) {
            throw ValidationException::withMessages(['total_amount' => 'Payment amount must be greater than zero.']);
        }

        $tenant = $student->tenant ?? app('currentTenant');
        $payment = null;

        DB::transaction(function () use ($tenant, $student, $totalAmount, $paymentMode, $ledgerAllocations, $options, $collector, &$payment) {
            // 1. Advance Wallet Payment Handling
            if ($paymentMode === 'advance_wallet') {
                $wallet = StudentAdvanceWallet::where('tenant_id', $tenant->id)
                    ->where('student_id', $student->id)
                    ->lockForUpdate()
                    ->first();

                if (!$wallet || $wallet->balance < $totalAmount) {
                    $available = $wallet?->balance ?? 0;
                    throw ValidationException::withMessages([
                        'payment_mode' => "Insufficient advance wallet balance. Available: {$available}, Requested: {$totalAmount}.",
                    ]);
                }

                $wallet->decrement('balance', $totalAmount);
            }

            $receiptNumber = $this->generateReceiptNumber($tenant);
            $collectorId = $collector?->id ?? auth()->id() ?? User::where('tenant_id', $tenant->id)->first()?->id;

            $payment = Payment::create([
                'tenant_id' => $tenant->id,
                'receipt_number' => $receiptNumber,
                'student_id' => $student->id,
                'guardian_id' => $options['guardian_id'] ?? null,
                'collected_by' => $collectorId,
                'payment_mode' => $paymentMode,
                'total_amount' => $totalAmount,
                'gateway_name' => $options['gateway_name'] ?? null,
                'gateway_transaction_id' => $options['gateway_transaction_id'] ?? null,
                'cheque_number' => $options['cheque_number'] ?? null,
                'cheque_status' => $options['cheque_status'] ?? ($paymentMode === 'cheque' ? 'pending' : null),
                'paid_at' => $options['paid_at'] ?? now(),
                'status' => 'completed',
                'notes' => $options['notes'] ?? null,
            ]);

            $remainingToAllocate = $totalAmount;

            // 2. Allocate payment
            if (!empty($ledgerAllocations)) {
                // Manual Allocation
                foreach ($ledgerAllocations as $ledgerId => $allocatedAmount) {
                    if ($allocatedAmount <= 0 || $remainingToAllocate <= 0) {
                        continue;
                    }

                    $ledger = StudentFeeLedger::where('tenant_id', $tenant->id)
                        ->where('id', $ledgerId)
                        ->lockForUpdate()
                        ->first();

                    if (!$ledger) {
                        continue;
                    }

                    $actualAllocation = min($allocatedAmount, $remainingToAllocate, $ledger->remainingDue());
                    if ($actualAllocation <= 0) {
                        continue;
                    }

                    $ledger->paid_amount += $actualAllocation;
                    $ledger->status = $ledger->paid_amount >= $ledger->net_payable_amount ? 'paid' : 'partial';
                    $ledger->save();

                    PaymentAllocation::create([
                        'payment_id' => $payment->id,
                        'student_fee_ledger_id' => $ledger->id,
                        'allocated_amount' => $actualAllocation,
                    ]);

                    $remainingToAllocate -= $actualAllocation;
                }
            } else {
                // Auto Allocation: Oldest due date first
                $dueLedgers = StudentFeeLedger::where('tenant_id', $tenant->id)
                    ->where('student_id', $student->id)
                    ->whereIn('status', ['unpaid', 'partial'])
                    ->orderBy('due_date', 'asc')
                    ->lockForUpdate()
                    ->get();

                foreach ($dueLedgers as $ledger) {
                    if ($remainingToAllocate <= 0) {
                        break;
                    }

                    $due = $ledger->remainingDue();
                    if ($due <= 0) {
                        continue;
                    }

                    $actualAllocation = min($remainingToAllocate, $due);

                    $ledger->paid_amount += $actualAllocation;
                    $ledger->status = $ledger->paid_amount >= $ledger->net_payable_amount ? 'paid' : 'partial';
                    $ledger->save();

                    PaymentAllocation::create([
                        'payment_id' => $payment->id,
                        'student_fee_ledger_id' => $ledger->id,
                        'allocated_amount' => $actualAllocation,
                    ]);

                    $remainingToAllocate -= $actualAllocation;
                }
            }

            // 3. Excess Overpayment -> Deposit to Student Advance Wallet
            if ($remainingToAllocate > 0) {
                $wallet = StudentAdvanceWallet::firstOrCreate(
                    ['tenant_id' => $tenant->id, 'student_id' => $student->id],
                    ['balance' => 0]
                );
                $wallet->increment('balance', $remainingToAllocate);

                AuditLog::log(
                    event: 'fee.overpayment_credited',
                    auditable: $wallet,
                    oldValues: null,
                    newValues: [
                        'payment_receipt' => $receiptNumber,
                        'excess_amount' => $remainingToAllocate,
                        'new_wallet_balance' => $wallet->balance,
                    ],
                    tenantId: $tenant->id,
                    userId: $collectorId
                );
            }

            AuditLog::log(
                event: 'fee.payment_collected',
                auditable: $payment,
                oldValues: null,
                newValues: [
                    'receipt_number' => $receiptNumber,
                    'student_id' => $student->id,
                    'amount' => $totalAmount,
                    'payment_mode' => $paymentMode,
                    'excess_to_wallet' => $remainingToAllocate,
                ],
                tenantId: $tenant->id,
                userId: $collectorId
            );
        });

        return $payment;
    }

    /**
     * Payment Voiding & Cheque Bounce Reversal
     */
    public function voidPayment(Payment $payment, string $reason, ?User $voidedBy = null): void
    {
        $tenant = $payment->tenant ?? app('currentTenant');

        DB::transaction(function () use ($tenant, $payment, $reason, $voidedBy) {
            $payment = Payment::where('id', $payment->id)->lockForUpdate()->first();

            if ($payment->status === 'voided') {
                return;
            }

            $userId = $voidedBy?->id ?? auth()->id() ?? User::where('tenant_id', $tenant->id)->first()?->id;

            // Reverse all ledger payment allocations
            $allocations = PaymentAllocation::where('payment_id', $payment->id)->get();
            foreach ($allocations as $allocation) {
                $ledger = StudentFeeLedger::where('id', $allocation->student_fee_ledger_id)->lockForUpdate()->first();
                if ($ledger) {
                    $ledger->paid_amount = max(0, $ledger->paid_amount - $allocation->allocated_amount);
                    $ledger->status = $ledger->paid_amount <= 0 ? 'unpaid' : 'partial';
                    $ledger->save();
                }
            }

            // If paid from advance wallet, refund wallet balance
            if ($payment->payment_mode === 'advance_wallet') {
                $wallet = StudentAdvanceWallet::firstOrCreate(
                    ['tenant_id' => $tenant->id, 'student_id' => $payment->student_id],
                    ['balance' => 0]
                );
                $wallet->increment('balance', $payment->total_amount);
            }

            $payment->update([
                'status' => 'voided',
                'void_or_refund_reason' => $reason,
                'cheque_status' => $payment->payment_mode === 'cheque' ? 'bounced' : null,
            ]);

            AuditLog::log(
                event: 'payment.voided',
                auditable: $payment,
                oldValues: ['status' => 'completed'],
                newValues: ['status' => 'voided', 'reason' => $reason],
                tenantId: $tenant->id,
                userId: $userId
            );
        });
    }

    /**
     * Process Refund: payout or refund to advance wallet
     */
    public function processRefund(
        Student $student,
        int $amount,
        string $refundMode,
        string $reason,
        ?Payment $payment = null,
        ?StudentFeeLedger $ledger = null,
        ?User $processedBy = null
    ): FeeRefund {
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Refund amount must be positive.']);
        }

        $tenant = $student->tenant ?? app('currentTenant');
        $refund = null;

        DB::transaction(function () use ($tenant, $student, $amount, $refundMode, $reason, $payment, $ledger, $processedBy, &$refund) {
            $processorId = $processedBy?->id ?? auth()->id() ?? User::where('tenant_id', $tenant->id)->first()?->id;

            if ($refundMode === 'to_advance_wallet') {
                $wallet = StudentAdvanceWallet::firstOrCreate(
                    ['tenant_id' => $tenant->id, 'student_id' => $student->id],
                    ['balance' => 0]
                );
                $wallet->increment('balance', $amount);
            }

            if ($ledger) {
                $ledger = StudentFeeLedger::where('id', $ledger->id)->lockForUpdate()->first();
                $ledger->paid_amount = max(0, $ledger->paid_amount - $amount);
                $ledger->status = $ledger->paid_amount >= $ledger->net_payable_amount ? 'paid' : ($ledger->paid_amount > 0 ? 'partial' : 'unpaid');
                $ledger->save();
            }

            if ($payment) {
                $payment = Payment::where('id', $payment->id)->lockForUpdate()->first();
                $payment->update([
                    'status' => 'refunded',
                    'void_or_refund_reason' => $reason,
                ]);
            }

            $refundNumber = $this->generateRefundNumber($tenant);

            $refund = FeeRefund::create([
                'tenant_id' => $tenant->id,
                'refund_number' => $refundNumber,
                'student_id' => $student->id,
                'payment_id' => $payment?->id,
                'student_fee_ledger_id' => $ledger?->id,
                'refund_mode' => $refundMode,
                'amount' => $amount,
                'reason' => $reason,
                'processed_by' => $processorId,
                'refunded_at' => now(),
            ]);

            AuditLog::log(
                event: 'payment.refunded',
                auditable: $refund,
                oldValues: null,
                newValues: [
                    'refund_number' => $refundNumber,
                    'amount' => $amount,
                    'refund_mode' => $refundMode,
                    'reason' => $reason,
                ],
                tenantId: $tenant->id,
                userId: $processorId
            );
        });

        return $refund;
    }
}
