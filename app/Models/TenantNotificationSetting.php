<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantNotificationSetting extends Model
{
    use HasFactory, HasUuids, BelongsToTenant;

    public const DEFAULT_ABSENCE_TEMPLATE = 'Dear {guardian_name}, your ward {student_name} ({class_section}) was marked ABSENT on {date} at {school_name}.';

    protected $fillable = [
        'tenant_id',
        'enable_absence_email',
        'enable_absence_sms_webhook',
        'sms_webhook_url',
        'sms_webhook_secret',
        'absence_template',
    ];

    protected $attributes = [
        'enable_absence_email' => true,
        'enable_absence_sms_webhook' => false,
        'absence_template' => self::DEFAULT_ABSENCE_TEMPLATE,
    ];

    protected $casts = [
        'enable_absence_email' => 'boolean',
        'enable_absence_sms_webhook' => 'boolean',
    ];

    protected $hidden = [
        'sms_webhook_secret',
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
                'enable_absence_email' => true,
                'enable_absence_sms_webhook' => false,
                'absence_template' => self::DEFAULT_ABSENCE_TEMPLATE,
            ]
        );
    }
}
