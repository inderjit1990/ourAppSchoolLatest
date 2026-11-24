<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TaxRate extends Model
{
    use HasFactory, HasUuids, BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'name',
        'rate_bps',
        'is_inclusive',
        'is_active',
    ];

    protected $attributes = [
        'is_inclusive' => false,
        'is_active' => true,
    ];

    protected $casts = [
        'rate_bps' => 'integer',
        'is_inclusive' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function feeHeads(): HasMany
    {
        return $this->hasMany(FeeHead::class);
    }

    public function percentage(): float
    {
        return $this->rate_bps / 100;
    }
}
