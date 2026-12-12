<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantSmsWallet extends Model
{
    use HasFactory, HasUuids, BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'sms_balance',
        'whatsapp_balance',
        'sender_id',
        'dlt_entity_id',
        'active_provider',
        'provider_credentials',
        'low_balance_threshold',
    ];

    protected $casts = [
        'sms_balance' => 'integer',
        'whatsapp_balance' => 'integer',
        'low_balance_threshold' => 'integer',
        'provider_credentials' => 'encrypted:array',
    ];

    protected $hidden = [
        'provider_credentials',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public static function forTenant(Tenant $tenant): self
    {
        return self::firstOrCreate(
            ['tenant_id' => $tenant->id],
            [
                'sms_balance' => 0,
                'whatsapp_balance' => 0,
                'active_provider' => 'log',
                'low_balance_threshold' => 100,
            ]
        );
    }
}
