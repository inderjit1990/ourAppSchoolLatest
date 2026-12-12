<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class StudentFeeLedger extends Model
{
    use HasFactory, HasUuids, BelongsToTenant, SoftDeletes;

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
        'parent_ledger_id',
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

    public function parentLedger(): BelongsTo
    {
        return $this->belongsTo(StudentFeeLedger::class, 'parent_ledger_id');
    }

    public function childFines(): HasMany
    {
        return $this->hasMany(StudentFeeLedger::class, 'parent_ledger_id');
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
        } elseif ($fineRule->fine_type === 'tiered') {
            $slabs = collect($fineRule->slabs ?? [])->sortBy('from_day')->values();

            // Find matching slab for current days late
            $matchedSlab = null;
            foreach ($slabs as $slab) {
                $from = (int) ($slab['from_day'] ?? 1);
                $to = !empty($slab['to_day']) ? (int) $slab['to_day'] : null;

                if ($daysLate >= $from && (is_null($to) || $daysLate <= $to)) {
                    $matchedSlab = $slab;
                    break;
                }
            }

            // If beyond highest slab, use the final slab
            if (!$matchedSlab && $slabs->isNotEmpty()) {
                $matchedSlab = $slabs->last();
            }

            if ($matchedSlab) {
                $sType = $matchedSlab['fine_type'] ?? 'fixed';
                $sVal = (int) ($matchedSlab['fine_value'] ?? 0);

                if ($sType === 'fixed') {
                    $fineAmount = $sVal;
                } elseif ($sType === 'per_day') {
                    $fineAmount = (int) ($sVal * $daysLate);
                } elseif ($sType === 'percentage') {
                    $fineAmount = (int) round(($this->base_amount * $sVal) / 10000);
                }
            }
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
        $childFinesSum = $this->relationLoaded('childFines')
            ? $this->childFines->where('status', '!=', 'cancelled')->sum('base_amount')
            : $this->childFines()->where('status', '!=', 'cancelled')->sum('base_amount');
        $alreadyHandled = $this->fine_amount + $childFinesSum;
        $unapplied = max(0, $accruedAmount - $alreadyHandled);

        $activeTierDescription = null;
        if ($daysLate > 0 && $daysLate <= $graceDays) {
            $activeTierDescription = "Within {$graceDays}-day grace period (No fine)";
        } elseif ($fineRule && $fineRule->fine_type === 'tiered') {
            $slabs = collect($fineRule->slabs ?? [])->sortBy('from_day')->values();
            foreach ($slabs as $slab) {
                $from = (int) ($slab['from_day'] ?? 1);
                $to = !empty($slab['to_day']) ? (int) $slab['to_day'] : null;

                if ($daysLate >= $from && (is_null($to) || $daysLate <= $to)) {
                    $sType = $slab['fine_type'] ?? 'fixed';
                    $sVal = (int) ($slab['fine_value'] ?? 0);
                    $tenant = $this->tenant ?? app('currentTenant');
                    $formattedVal = $sType === 'percentage'
                        ? number_format($sVal / 100, 2) . '%'
                        : ($tenant ? \App\Support\MoneyFormatter::format($sVal, $tenant) : (string) $sVal);

                    if ($sType === 'per_day') {
                        $activeTierDescription = "Tier {$from}–" . ($to ? "{$to}d" : '+') . " ({$daysLate}d @ {$formattedVal}/day)";
                    } elseif ($sType === 'fixed') {
                        $activeTierDescription = "Tier {$from}d+ (Fixed penalty {$formattedVal})";
                    } else {
                        $activeTierDescription = "Tier {$from}–" . ($to ? "{$to}d" : '+') . " ({$formattedVal})";
                    }
                    break;
                }
            }
        }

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
            'tier_description' => $activeTierDescription,
        ];
    }

    /**
     * Total due balance including any dynamic accrued late fee not yet posted
     */
    public function totalDueWithAccruedFine(?\Carbon\Carbon $asOfDate = null): int
    {
        return $this->remainingDue() + $this->unappliedAccruedFine($asOfDate);
    }

    public function unappliedAccruedFine(?\Carbon\Carbon $asOfDate = null): int
    {
        if ($this->feeHead?->type === 'fine' || $this->parent_ledger_id) {
            return 0;
        }

        $childFinesSum = $this->relationLoaded('childFines')
            ? $this->childFines->where('status', '!=', 'cancelled')->sum('base_amount')
            : $this->childFines()->where('status', '!=', 'cancelled')->sum('base_amount');

        $alreadyHandled = $this->fine_amount + $childFinesSum;

        return max(0, $this->calculateAccruedFine($asOfDate) - $alreadyHandled);
    }
}
