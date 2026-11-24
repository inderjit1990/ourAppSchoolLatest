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
        return $this->remainingDue() > 0 && $this->due_date->isPast();
    }
}
