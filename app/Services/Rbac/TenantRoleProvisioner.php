<?php

namespace App\Services\Rbac;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use Database\Seeders\PermissionCatalogSeeder;

class TenantRoleProvisioner
{
    /**
     * Provision the 5 default system roles and attach their permission sets for a tenant.
     *
     * @return array<string, Role>
     */
    public static function provisionDefaultRoles(Tenant $tenant): array
    {
        // Ensure permissions catalog exists
        if (Permission::count() === 0) {
            (new PermissionCatalogSeeder())->run();
        }

        $allPermissions = Permission::all()->keyBy('name');

        $roleDefinitions = [
            'school_admin' => [
                'name' => 'School Admin',
                'description' => 'Full campus administrator with access to all school features.',
                'is_system' => true,
                'data_scope' => 'all_school',
                'permissions' => $allPermissions->keys()->toArray(),
            ],
            'accountant' => [
                'name' => 'Accountant',
                'description' => 'School bursar/finance officer handling fee collection, adjustments, and receipts.',
                'is_system' => true,
                'data_scope' => 'all_school',
                'permissions' => [
                    'students.view',
                    'fees.view',
                    'fees.collect',
                    'fees.adjust',
                    'fees.void_payment',
                    'fees.refund',
                    'fees.manage_structures',
                    'fees.view_reports',
                    'notices.manage',
                ],
            ],
            'teacher' => [
                'name' => 'Teacher',
                'description' => 'Faculty member managing classroom attendance, evaluations, and student records.',
                'is_system' => true,
                'data_scope' => 'assigned_sections',
                'permissions' => [
                    'students.view',
                    'attendance.mark',
                    'attendance.view_reports',
                    'classroom.manage_notes',
                    'classroom.view_notes',
                    'tests.manage',
                    'tests.grade',
                    'exams.enter_marks',
                    'notices.manage',
                ],
            ],
            'parent' => [
                'name' => 'Parent',
                'description' => 'Guardian portal user viewing academic progress and paying fees for linked children.',
                'is_system' => true,
                'data_scope' => 'linked_children',
                'permissions' => [
                    'students.view',
                    'fees.view',
                    'attendance.view_reports',
                    'classroom.view_notes',
                ],
            ],
            'student' => [
                'name' => 'Student',
                'description' => 'Student portal user viewing own academic progress and notices.',
                'is_system' => true,
                'data_scope' => 'self',
                'permissions' => [
                    'attendance.view_reports',
                    'classroom.view_notes',
                    'tests.take',
                ],
            ],
        ];

        $createdRoles = [];

        foreach ($roleDefinitions as $slug => $def) {
            $role = Role::updateOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'slug' => $slug,
                ],
                [
                    'name' => $def['name'],
                    'description' => $def['description'],
                    'is_system' => $def['is_system'],
                    'data_scope' => $def['data_scope'],
                ]
            );

            // Resolve permission UUIDs
            $permIds = [];
            foreach ($def['permissions'] as $permName) {
                if (isset($allPermissions[$permName])) {
                    $permIds[] = $allPermissions[$permName]->id;
                }
            }

            $role->permissions()->sync($permIds);
            $createdRoles[$slug] = $role;
        }

        return $createdRoles;
    }
}
