<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class TenantPaymentGateway extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = [
        'tenant_id',
        'provider',
        'is_active',
        'is_test_mode',
        'public_key',
        'secret_key',
        'webhook_secret',
        'convenience_fee_bps',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_test_mode' => 'boolean',
        'secret_key' => 'encrypted',
        'webhook_secret' => 'encrypted',
        'convenience_fee_bps' => 'integer',
    ];

    protected $hidden = [
        'secret_key',
        'webhook_secret',
    ];
}
