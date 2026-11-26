<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class RoleController extends Controller
{
    public function index(): View
    {
        $tenant = app('currentTenant');
        if (!auth()->user()?->can('roles.manage')) {
            abort(403, 'Unauthorized. Requires roles.manage permission.');
        }

        $roles = Role::with(['permissions', 'users'])
            ->where('tenant_id', $tenant->id)
            ->withCount(['permissions', 'users'])
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->get();

        $permissionsByModule = Permission::all()->groupBy('module');

        return view('tenant.settings.roles.index', compact('roles', 'permissionsByModule', 'tenant'));
    }

    public function store(Request $request): RedirectResponse
    {
        $tenant = app('currentTenant');
        if (!auth()->user()?->can('roles.manage')) {
            abort(403, 'Unauthorized. Requires roles.manage permission.');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'data_scope' => ['required', 'in:all_school,assigned_sections,linked_children,self'],
            'permission_ids' => ['nullable', 'array'],
            'permission_ids.*' => ['exists:permissions,id'],
        ]);

        $baseSlug = Str::slug($validated['name'], '_');
        $slug = $baseSlug;
        $counter = 1;
        while (Role::where('tenant_id', $tenant->id)->where('slug', $slug)->exists()) {
            $slug = "{$baseSlug}_{$counter}";
            $counter++;
        }

        $role = Role::create([
            'tenant_id' => $tenant->id,
            'name' => $validated['name'],
            'slug' => $slug,
            'description' => $validated['description'] ?? null,
            'is_system' => false,
            'data_scope' => $validated['data_scope'],
        ]);

        if (!empty($validated['permission_ids'])) {
            $role->syncPermissionsWithCacheFlush($validated['permission_ids']);
        }

        AuditLog::log(
            event: 'role.created',
            auditable: $role,
            oldValues: null,
            newValues: [
                'name' => $role->name,
                'slug' => $role->slug,
                'data_scope' => $role->data_scope,
            ],
            tenantId: $tenant->id,
            userId: auth()->id()
        );

        return back()->with('status', "Role '{$role->name}' created successfully.");
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        $tenant = app('currentTenant');
        if (!auth()->user()?->can('roles.manage')) {
            abort(403, 'Unauthorized. Requires roles.manage permission.');
        }

        if ($role->tenant_id !== $tenant->id) {
            abort(404);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'data_scope' => ['required', 'in:all_school,assigned_sections,linked_children,self'],
            'permission_ids' => ['nullable', 'array'],
            'permission_ids.*' => ['exists:permissions,id'],
        ]);

        $submittingPermissions = $validated['permission_ids'] ?? [];

        // Lockout Protection: Prevent removing roles.manage from School Admin or user's sole managing role
        $rolesManagePerm = Permission::where('name', 'roles.manage')->first();
        if ($rolesManagePerm) {
            $isStrippingRolesManage = !in_array($rolesManagePerm->id, $submittingPermissions);

            if ($role->slug === 'school_admin' && $isStrippingRolesManage) {
                return back()->withErrors(['permission_ids' => 'The School Admin role must retain the "roles.manage" permission to prevent system lockout.']);
            }

            // Check if current user relies solely on this role for roles.manage
            $currentUser = auth()->user();
            if ($currentUser && $isStrippingRolesManage && $currentUser->roles->contains('id', $role->id)) {
                $otherManagingRolesCount = $currentUser->roles()
                    ->where('roles.id', '!=', $role->id)
                    ->whereHas('permissions', fn ($q) => $q->where('name', 'roles.manage'))
                    ->count();

                if ($otherManagingRolesCount === 0) {
                    return back()->withErrors(['permission_ids' => 'You cannot remove "roles.manage" from your own sole administrative role.']);
                }
            }
        }

        $role->update([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'data_scope' => $validated['data_scope'],
        ]);

        $role->syncPermissionsWithCacheFlush($submittingPermissions);

        return back()->with('status', "Role '{$role->name}' updated successfully.");
    }

    public function destroy(Role $role): RedirectResponse
    {
        $tenant = app('currentTenant');
        if (!auth()->user()?->can('roles.manage')) {
            abort(403, 'Unauthorized. Requires roles.manage permission.');
        }

        if ($role->tenant_id !== $tenant->id) {
            abort(404);
        }

        if ($role->isSystem()) {
            abort(403, 'System roles cannot be deleted.');
        }

        $name = $role->name;

        // Flush cache for assigned users before deleting
        foreach ($role->users as $u) {
            $u->flushPermissionCache();
        }

        AuditLog::log(
            event: 'role.deleted',
            auditable: $role,
            oldValues: ['name' => $role->name, 'slug' => $role->slug],
            newValues: null,
            tenantId: $tenant->id,
            userId: auth()->id()
        );

        $role->delete();

        return back()->with('status', "Role '{$name}' deleted successfully.");
    }
}
