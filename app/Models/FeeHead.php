<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class FeeHead extends Model
{
    use HasFactory, HasUuids, BelongsToTenant, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'name',
        'type', // 'fee', 'fine', 'other'
        'code',
        'category',
        'tax_rate_id',
        'is_refundable',
    ];

    protected $casts = [
        'is_refundable' => 'boolean',
    ];

    public function isFee(): bool
    {
        return ($this->type ?? 'fee') === 'fee';
    }

    public function isFine(): bool
    {
        return ($this->type ?? 'fee') === 'fine';
    }

    public function isOther(): bool
    {
        return ($this->type ?? 'fee') === 'other';
    }

    public function scopeFees($query)
    {
        return $query->where(function ($q) {
            $q->where('type', 'fee')->orWhereNull('type');
        });
    }

    public function scopeFines($query)
    {
        return $query->where('type', 'fine');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function taxRate(): BelongsTo
    {
        return $this->belongsTo(TaxRate::class);
    }

    public function feeStructures(): HasMany
    {
        return $this->hasMany(FeeStructure::class);
    }

    public function ledgers(): HasMany
    {
        return $this->hasMany(StudentFeeLedger::class);
    }
}
