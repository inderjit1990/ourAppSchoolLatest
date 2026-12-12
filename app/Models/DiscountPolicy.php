<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class DiscountPolicy extends Model
{
    use HasFactory, HasUuids, BelongsToTenant, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'name',
        'discount_type',
        'value',
        'max_discount_cap',
        'applicable_fee_head_id',
        'requires_approval',
        'is_active',
    ];

    protected $attributes = [
        'is_active' => true,
        'requires_approval' => false,
    ];

    protected $casts = [
        'value' => 'integer',
        'max_discount_cap' => 'integer',
        'requires_approval' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function applicableFeeHead(): BelongsTo
    {
        return $this->belongsTo(FeeHead::class, 'applicable_fee_head_id');
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(FeeAdjustment::class);
    }
}
