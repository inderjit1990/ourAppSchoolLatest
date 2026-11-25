<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudentFeeLedger extends Model
{
    use HasFactory, HasUuids, BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'invoice_number',
        'student_id',
        'academic_year_id',
        'fee_structure_id',
        'fee_head_id',
        'payer_split_id',
        'base_amount',
        'discount_amount',
        'tax_amount',
        'fine_amount',
        'adjustment_net_amount',
        'net_payable_amount',
        'paid_amount',
        'due_date',
        'status',
    ];

    protected $casts = [
        'base_amount' => 'integer',
        'discount_amount' => 'integer',
        'tax_amount' => 'integer',
        'fine_amount' => 'integer',
        'adjustment_net_amount' => 'integer',
        'net_payable_amount' => 'integer',
        'paid_amount' => 'integer',
        'due_date' => 'date',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function feeStructure(): BelongsTo
    {
        return $this->belongsTo(FeeStructure::class);
    }

    public function feeHead(): BelongsTo
    {
        return $this->belongsTo(FeeHead::class);
    }

    public function payerSplit(): BelongsTo
    {
        return $this->belongsTo(StudentPayerSplit::class, 'payer_split_id');
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(FeeAdjustment::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(FeeRefund::class);
    }

    public function remainingDue(): int
    {
        return max(0, $this->net_payable_amount - $this->paid_amount);
    }

    public function isOverdue(): bool
    {
        return $this->remainingDue() > 0 && $this->due_date && $this->due_date->isPast();
    }

    /**
     * Calculate dynamic accrued late fine based on quarter/structure fine rule and days late.
     */
    public function calculateAccruedFine(?\Carbon\Carbon $asOfDate = null): int
    {
        if ($this->remainingDue() <= 0) {
            return 0;
        }

        $fineRule = $this->feeStructure?->effective_fine_rule;
        if (!$fineRule) {
            return 0;
        }

        $checkDate = $asOfDate ?? \Carbon\Carbon::today();
        $effectiveDueDate = $this->due_date ?? $this->feeStructure?->effective_due_date;
        if (!$effectiveDueDate || $effectiveDueDate->greaterThanOrEqualTo($checkDate)) {
            return 0;
        }

        $daysLate = $effectiveDueDate->diffInDays($checkDate);
        if ($daysLate <= $fineRule->grace_days) {
            return 0;
        }

        $effectiveDays = $daysLate - $fineRule->grace_days;

        $fineAmount = 0;
        if ($fineRule->fine_type === 'fixed') {
            $fineAmount = (int) $fineRule->fine_value;
        } elseif ($fineRule->fine_type === 'per_day') {
            $fineAmount = (int) ($fineRule->fine_value * $effectiveDays);
        } elseif ($fineRule->fine_type === 'percentage') {
            $fineAmount = (int) round(($this->base_amount * $fineRule->fine_value) / 10000);
        }

        if ($fineRule->max_fine_cap) {
            $fineAmount = min($fineAmount, (int) $fineRule->max_fine_cap);
        }

        return max(0, $fineAmount);
    }

    /**
     * Breakdown details of accrued late fine for display and payment collection
     */
    public function accruedFineDetails(?\Carbon\Carbon $asOfDate = null): array
    {
        $fineRule = $this->feeStructure?->effective_fine_rule;
        $checkDate = $asOfDate ?? \Carbon\Carbon::today();
        $effectiveDueDate = $this->due_date ?? $this->feeStructure?->effective_due_date;

        $daysLate = ($effectiveDueDate && $effectiveDueDate->lessThan($checkDate))
            ? $effectiveDueDate->diffInDays($checkDate)
            : 0;

        $graceDays = $fineRule ? (int) $fineRule->grace_days : 0;
        $effectiveDays = max(0, $daysLate - $graceDays);
        $accruedAmount = $this->calculateAccruedFine($checkDate);
        $unapplied = max(0, $accruedAmount - $this->fine_amount);

        return [
            'has_fine_rule' => !is_null($fineRule),
            'rule_name' => $fineRule?->name ?? 'None',
            'fine_type' => $fineRule?->fine_type ?? 'fixed',
            'fine_value' => $fineRule?->fine_value ?? 0,
            'grace_days' => $graceDays,
            'days_late' => $daysLate,
            'effective_days' => $effectiveDays,
            'accrued_amount' => $accruedAmount,
            'already_billed_fine' => $this->fine_amount,
            'unapplied_fine' => $unapplied,
            'is_fine_active' => $unapplied > 0,
        ];
    }

    /**
     * Total due balance including any dynamic accrued late fee not yet posted
     */
    public function totalDueWithAccruedFine(?\Carbon\Carbon $asOfDate = null): int
    {
        $unapplied = max(0, $this->calculateAccruedFine($asOfDate) - $this->fine_amount);
        return $this->remainingDue() + $unapplied;
    }

    public function unappliedAccruedFine(?\Carbon\Carbon $asOfDate = null): int
    {
        return max(0, $this->calculateAccruedFine($asOfDate) - $this->fine_amount);
    }
}
