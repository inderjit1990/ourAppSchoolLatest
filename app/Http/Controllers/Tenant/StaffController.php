<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use App\Support\CountryHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StaffController extends Controller
{
    protected function authorizeStaffManagement(): void
    {
        if (!auth()->user()?->hasPermission('settings.manage')) {
            abort(403, 'Missing permission: settings.manage');
        }
    }

    public function index(): View
    {
        $this->authorizeStaffManagement();
        $tenant = app('currentTenant');
        $staffMembers = $tenant->users()
            ->whereNotIn('role', ['parent', 'student'])
            ->with('roles')
            ->latest()
            ->paginate(15);
            
        $roles = Role::where('tenant_id', $tenant->id)->orderBy('name')->get();
        $dialCodes = CountryHelper::dialCodes();

        return view('tenant.staff.index', compact('staffMembers', 'tenant', 'dialCodes', 'roles'));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeStaffManagement();
        $tenant = app('currentTenant');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->where('tenant_id', $tenant->id),
            ],
            'phone_dial_code' => ['nullable', 'string', 'max:10'],
            'phone' => ['nullable', 'string', 'max:30'],
            'role' => ['nullable', 'string', 'max:50'],
            'role_ids' => ['nullable', 'array'],
            'role_ids.*' => [Rule::exists('roles', 'id')->where('tenant_id', $tenant->id)],
            'password' => ['required', 'string', 'min:8'],
        ]);

        $normalizedPhone = CountryHelper::normalizePhone(
            $validated['phone_dial_code'] ?? null,
            $validated['phone'] ?? null
        );

        $primaryRole = $validated['role'] ?? 'teacher';

        $user = User::create([
            'tenant_id' => $tenant->id,
            'name' => $validated['name'],
            'email' => strtolower($validated['email']),
            'phone' => $normalizedPhone,
            'role' => $primaryRole,
            'password' => Hash::make($validated['password']),
            'email_verified_at' => now(),
            'is_active' => true,
        ]);

        if (!empty($validated['role_ids'])) {
            $user->syncRolesWithCacheFlush($validated['role_ids']);
        } else {
            // Assign default role matching primaryRole slug if available
            $matchedRole = Role::where('tenant_id', $tenant->id)
                ->where('slug', $primaryRole)
                ->first();
            if ($matchedRole) {
                $user->syncRolesWithCacheFlush([$matchedRole->id]);
            }
        }

        AuditLog::log(
            event: 'user.roles_assigned',
            auditable: $user,
            oldValues: null,
            newValues: [
                'assigned_roles' => $user->roles()->pluck('name')->toArray(),
            ],
            tenantId: $tenant->id,
            userId: auth()->id()
        );

        return back()->with('status', "Staff member {$validated['name']} registered successfully.");
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->authorizeStaffManagement();
        $tenant = app('currentTenant');
        if ($user->tenant_id !== $tenant->id) {
            abort(404);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user->id)->where('tenant_id', $tenant->id),
            ],
            'phone_dial_code' => ['nullable', 'string', 'max:10'],
            'phone' => ['nullable', 'string', 'max:30'],
            'role' => ['nullable', 'string', 'max:50'],
            'role_ids' => ['nullable', 'array'],
            'role_ids.*' => [Rule::exists('roles', 'id')->where('tenant_id', $tenant->id)],
            'password' => ['nullable', 'string', 'min:8'],
        ]);

        // Prevent removing school_admin role if user is the sole school admin
        $adminRole = Role::where('tenant_id', $tenant->id)->where('slug', 'school_admin')->first();
        if ($adminRole && $user->roles->contains('id', $adminRole->id)) {
            $submittedRoleIds = $validated['role_ids'] ?? [];
            if (!in_array($adminRole->id, $submittedRoleIds)) {
                $otherAdminCount = User::where('tenant_id', $tenant->id)
                    ->where('id', '!=', $user->id)
                    ->whereHas('roles', fn ($q) => $q->where('roles.id', $adminRole->id))
                    ->count();

                if ($otherAdminCount === 0) {
                    return back()->withErrors(['role_ids' => 'Cannot remove School Admin role from the sole administrator.']);
                }
            }
        }

        $normalizedPhone = CountryHelper::normalizePhone(
            $validated['phone_dial_code'] ?? null,
            $validated['phone'] ?? null
        );

        $updateData = [
            'name' => $validated['name'],
            'email' => strtolower($validated['email']),
            'phone' => $normalizedPhone,
        ];
        if (!empty($validated['role'])) {
            $updateData['role'] = $validated['role'];
        }
        if (!empty($validated['password'])) {
            $updateData['password'] = Hash::make($validated['password']);
        }

        $oldRoles = $user->roles()->pluck('name')->toArray();
        $user->update($updateData);

        if (isset($validated['role_ids'])) {
            $user->syncRolesWithCacheFlush($validated['role_ids']);
        }

        $newRoles = $user->fresh()->roles()->pluck('name')->toArray();

        AuditLog::log(
            event: 'user.roles_assigned',
            auditable: $user,
            oldValues: ['roles' => $oldRoles],
            newValues: ['roles' => $newRoles],
            tenantId: $tenant->id,
            userId: auth()->id()
        );

        return back()->with('status', "Staff member {$user->name} updated successfully.");
    }
}
