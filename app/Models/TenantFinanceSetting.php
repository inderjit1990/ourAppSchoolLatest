<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantFinanceSetting extends Model
{
    use HasFactory, HasUuids, BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'currency_code',
        'currency_symbol',
        'currency_minor_units',
        'tax_label',
        'tax_registration_number',
        'invoice_prefix',
        'receipt_prefix',
        'credit_note_prefix',
        'auto_apply_advance_credit',
    ];

    protected $casts = [
        'currency_minor_units' => 'integer',
        'auto_apply_advance_credit' => 'boolean',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
