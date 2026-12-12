<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Role extends Model
{
    use HasFactory, HasUuids, BelongsToTenant, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'name',
        'slug',
        'description',
        'is_system',
        'data_scope',
    ];

    protected $casts = [
        'is_system' => 'boolean',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'permission_role');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'role_user');
    }

    public function isSystem(): bool
    {
        return (bool) $this->is_system;
    }

    public function hasPermission(string $permissionName): bool
    {
        return $this->permissions->contains('name', $permissionName);
    }

    /**
     * Sync permissions and immediately flush cache for all users assigned to this role
     */
    public function syncPermissionsWithCacheFlush(array $permissionIds): void
    {
        $oldPermissionNames = $this->permissions()->pluck('name')->toArray();
        $this->permissions()->sync($permissionIds);
        $newPermissionNames = $this->permissions()->pluck('name')->toArray();

        // Flush permission cache for all users having this role
        foreach ($this->users()->cursor() as $user) {
            $user->flushPermissionCache();
        }

        AuditLog::log(
            event: 'role.updated',
            auditable: $this,
            oldValues: ['permissions' => $oldPermissionNames],
            newValues: ['permissions' => $newPermissionNames],
            tenantId: $this->tenant_id,
            userId: auth()->id()
        );
    }
}
