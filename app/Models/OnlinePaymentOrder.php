<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OnlinePaymentOrder extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = [
        'tenant_id',
        'order_reference',
        'student_id',
        'guardian_id',
        'provider',
        'gateway_order_id',
        'gateway_payment_id',
        'currency',
        'amount',
        'ledger_allocations',
        'status',
        'payment_id',
        'gateway_payload',
        'paid_at',
    ];

    protected $casts = [
        'amount' => 'integer',
        'ledger_allocations' => 'array',
        'gateway_payload' => 'array',
        'paid_at' => 'datetime',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class, 'guardian_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'payment_id');
    }
}
