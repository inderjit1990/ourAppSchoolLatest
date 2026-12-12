<?php

namespace App\Traits;

use App\Models\AuditLog;
use App\Models\Role;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Cache;

trait HasRolesAndPermissions
{
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_user');
    }

    public function getPermissionsCacheKey(): string
    {
        return "tenant:{$this->tenant_id}:user:{$this->id}:permissions";
    }

    public function flushPermissionCache(): void
    {
        $this->unsetRelation('roles');
        Cache::forget($this->getPermissionsCacheKey());
    }

    /**
     * Check if user has permission taking role assignment and subscription plan into account
     */
    public function hasPermission(string $permissionName): bool
    {
        // Super Admin bypass on central platform (no tenant)
        if ($this->isSuperAdmin()) {
            return true;
        }

        if (empty($this->tenant_id)) {
            return false;
        }

        // Cross-tenant guard: User has no permission in context of a different tenant
        $currentTenant = app()->bound('currentTenant') ? app('currentTenant') : null;
        if ($currentTenant && $this->tenant_id !== $currentTenant->id) {
            return false;
        }

        $effectivePermissions = $this->getCachedEffectivePermissions();

        // Check if permission exists in user's assigned roles
        if (!isset($effectivePermissions[$permissionName])) {
            // Backward compatibility fallback: If user has no dynamic roles attached yet but has role === 'school_admin'
            if ($this->roles->isEmpty() && $this->role === 'school_admin') {
                $perm = \App\Models\Permission::where('name', $permissionName)->first();
                if ($perm && $perm->required_plan_feature) {
                    $tenant = app()->bound('currentTenant') && app('currentTenant') ? app('currentTenant') : $this->tenant;
                    if ($tenant) {
                        $plan = $tenant->plan ? ($tenant->plan->fresh() ?? $tenant->plan) : \App\Models\Plan::find($tenant->plan_id);
                        if (!$plan || !$plan->hasFeature($perm->required_plan_feature)) {
                            return false;
                        }
                    }
                }
                return true;
            }

            return false;
        }

        $requiredFeature = $effectivePermissions[$permissionName]['required_plan_feature'] ?? null;

        // If permission requires a plan feature, check tenant's active plan
        if ($requiredFeature) {
            $tenant = app()->bound('currentTenant') && app('currentTenant') ? app('currentTenant') : $this->tenant;
            if (!$tenant) {
                return false;
            }

            // Verify tenant plan feature
            $plan = $tenant->plan;
            if ($plan) {
                $plan = $plan->fresh() ?? $plan;
            } else {
                $plan = \App\Models\Plan::find($tenant->plan_id);
            }

            if (!$plan || !$plan->hasFeature($requiredFeature)) {
                return false;
            }
        }

        return true;
    }

    public function hasAnyPermission(array $permissions): bool
    {
        foreach ($permissions as $p) {
            if ($this->hasPermission($p)) {
                return true;
            }
        }
        return false;
    }

    public function hasAllPermissions(array $permissions): bool
    {
        foreach ($permissions as $p) {
            if (!$this->hasPermission($p)) {
                return false;
            }
        }
        return true;
    }

    public function hasRole(string $roleSlugOrName): bool
    {
        if ($this->isSuperAdmin() && $roleSlugOrName === 'super_admin') {
            return true;
        }

        return $this->roles->contains(function ($role) use ($roleSlugOrName) {
            return $role->slug === $roleSlugOrName || $role->name === $roleSlugOrName;
        });
    }

    public function hasAnyRole(array $roles): bool
    {
        foreach ($roles as $r) {
            if ($this->hasRole($r)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Determine if user's effective data_scope is restricted to assigned sections only.
     */
    public function isRestrictedToAssignedSections(): bool
    {
        if ($this->isSuperAdmin() || $this->role === 'school_admin') {
            return false;
        }

        $roles = $this->roles;
        if ($roles->isEmpty()) {
            return $this->role === 'teacher';
        }

        if ($roles->contains('data_scope', 'all_school')) {
            return false;
        }

        return $roles->contains('data_scope', 'assigned_sections');
    }

    /**
     * Get effective permissions array: [ 'permission.name' => ['name' => ..., 'required_plan_feature' => ...] ]
     * Cached in Redis / default cache store for 30 minutes.
     */
    public function getCachedEffectivePermissions(): array
    {
        return Cache::remember($this->getPermissionsCacheKey(), now()->addMinutes(30), function () {
            $permissions = [];

            // Load roles with permissions freshly
            $this->load('roles.permissions');

            foreach ($this->roles as $role) {
                foreach ($role->permissions as $perm) {
                    $permissions[$perm->name] = [
                        'name' => $perm->name,
                        'required_plan_feature' => $perm->required_plan_feature,
                    ];
                }
            }

            return $permissions;
        });
    }

    /**
     * Assign / sync roles with immediate cache flush and audit logging
     */
    public function syncRolesWithCacheFlush(array $roleIds): void
    {
        $oldRoleIds = $this->roles()->pluck('roles.id')->toArray();
        $this->roles()->sync($roleIds);
        $newRoleIds = $this->roles()->pluck('roles.id')->toArray();

        $this->flushPermissionCache();

        AuditLog::log(
            event: 'user.roles_assigned',
            auditable: $this,
            oldValues: ['roles' => $oldRoleIds],
            newValues: ['roles' => $newRoleIds],
            tenantId: $this->tenant_id,
            userId: auth()->id()
        );
    }
}
