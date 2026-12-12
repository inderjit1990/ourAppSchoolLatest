<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class FineRule extends Model
{
    use HasFactory, HasUuids, BelongsToTenant, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'name',
        'grace_days',
        'fine_type',
        'fine_value',
        'max_fine_cap',
        'slabs',
    ];

    protected $attributes = [
        'grace_days' => 0,
    ];

    protected $casts = [
        'grace_days' => 'integer',
        'fine_value' => 'integer',
        'max_fine_cap' => 'integer',
        'slabs' => 'array',
    ];

    public function isTiered(): bool
    {
        return $this->fine_type === 'tiered';
    }

    public function formattedSlabsSummary(?Tenant $tenant = null): string
    {
        if (!$this->isTiered() || empty($this->slabs)) {
            return '';
        }

        $tenant = $tenant ?? $this->tenant ?? app('currentTenant');
        $parts = [];

        foreach ($this->slabs as $slab) {
            $from = $slab['from_day'] ?? 1;
            $to = !empty($slab['to_day']) ? $slab['to_day'] . 'd' : 'above';
            $range = !empty($slab['to_day']) ? "{$from}–{$to}" : "{$from}d+";

            $type = $slab['fine_type'] ?? 'fixed';
            $val = (int) ($slab['fine_value'] ?? 0);

            if ($type === 'percentage') {
                $formattedVal = number_format($val / 100, 2) . '%';
            } else {
                $formattedVal = $tenant ? \App\Support\MoneyFormatter::format($val, $tenant) : (string) $val;
            }

            $typeSuffix = match($type) {
                'per_day' => '/day',
                'fixed' => ' fixed',
                'percentage' => ' of tuition',
                default => '',
            };

            $parts[] = "{$range}: {$formattedVal}{$typeSuffix}";
        }

        return implode(' → ', $parts);
    }

    public function slabsForEdit(?Tenant $tenant = null): array
    {
        if (empty($this->slabs)) {
            return [];
        }

        $tenant = $tenant ?? $this->tenant ?? app('currentTenant');
        $minorUnits = (int) ($tenant?->financeSettings?->currency_minor_units ?? 2);
        $divisor = 10 ** $minorUnits;

        $result = [];
        foreach ($this->slabs as $s) {
            $type = $s['fine_type'] ?? 'fixed';
            $val = (int) ($s['fine_value'] ?? 0);
            $valDecimal = $type === 'percentage'
                ? number_format($val / 100, 2, '.', '')
                : number_format($val / $divisor, 2, '.', '');

            $result[] = [
                'from_day' => (int) ($s['from_day'] ?? 1),
                'to_day' => !empty($s['to_day']) ? (int) $s['to_day'] : '',
                'fine_type' => $type,
                'fine_value' => $valDecimal,
            ];
        }

        return $result;
    }

    public function valueForEdit(?Tenant $tenant = null): string
    {
        if (!$this->fine_value) return '';
        if ($this->fine_type === 'percentage') {
            return number_format($this->fine_value / 100, 2, '.', '');
        }
        $tenant = $tenant ?? $this->tenant ?? app('currentTenant');
        $minorUnits = (int) ($tenant?->financeSettings?->currency_minor_units ?? 2);
        return number_format($this->fine_value / (10 ** $minorUnits), 2, '.', '');
    }

    public function maxCapForEdit(?Tenant $tenant = null): string
    {
        if (!$this->max_fine_cap) return '';
        $tenant = $tenant ?? $this->tenant ?? app('currentTenant');
        $minorUnits = (int) ($tenant?->financeSettings?->currency_minor_units ?? 2);
        return number_format($this->max_fine_cap / (10 ** $minorUnits), 2, '.', '');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function feeStructures(): HasMany
    {
        return $this->hasMany(FeeStructure::class);
    }
}
