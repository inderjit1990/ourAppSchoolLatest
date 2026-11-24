<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FeeStructure extends Model
{
    use HasFactory, HasUuids, BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'academic_year_id',
        'academic_quarter_id',
        'school_class_id',
        'fee_head_id',
        'fine_rule_id',
        'name',
        'billing_cycle',
        'amount',
        'due_date',
        'is_optional',
    ];

    protected $casts = [
        'amount' => 'integer',
        'due_date' => 'date',
        'is_optional' => 'boolean',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function academicQuarter(): BelongsTo
    {
        return $this->belongsTo(AcademicQuarter::class, 'academic_quarter_id');
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }

    public function feeHead(): BelongsTo
    {
        return $this->belongsTo(FeeHead::class);
    }

    public function fineRule(): BelongsTo
    {
        return $this->belongsTo(FineRule::class);
    }

    public function ledgers(): HasMany
    {
        return $this->hasMany(StudentFeeLedger::class);
    }
}
