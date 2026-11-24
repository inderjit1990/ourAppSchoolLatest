<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = [
        'tenant_id',
        'user_id',
        'event',
        'auditable_type',
        'auditable_id',
        'old_values',
        'new_values',
        'ip_address',
        'created_at',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
        'created_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function log(
        string $event,
        Model|string $auditable,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $tenantId = null,
        ?string $userId = null
    ): self {
        $auditableType = is_object($auditable) ? get_class($auditable) : (string) $auditable;
        $auditableId = is_object($auditable) ? (string) ($auditable->id ?? '') : '';

        if (!$tenantId && app()->bound('currentTenant') && app('currentTenant')) {
            $tenantId = app('currentTenant')->id;
        }

        if (!$userId && auth()->check()) {
            $userId = auth()->id();
        }

        return self::create([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'event' => $event,
            'auditable_type' => $auditableType,
            'auditable_id' => $auditableId,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => request()?->ip(),
            'created_at' => now(),
        ]);
    }
}
