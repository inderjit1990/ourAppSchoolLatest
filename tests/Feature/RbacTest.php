<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\FeeHead;
use App\Models\FeeStructure;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentFeeLedger;
use App\Models\Tenant;
use App\Models\TenantFinanceSetting;
use App\Models\User;
use App\Services\Rbac\TenantRoleProvisioner;
use App\Services\UniversalFeeService;
use Database\Seeders\PermissionCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RbacTest extends TestCase
{
    use RefreshDatabase;

    protected Plan $plan;
    protected Tenant $tenant;
    protected TenantFinanceSetting $financeSettings;
    protected UniversalFeeService $feeService;

    protected function setUp(): void
    {
        parent::setUp();

        // Seed global permissions catalog
        $this->seed(PermissionCatalogSeeder::class);
        $this->feeService = app(UniversalFeeService::class);

        // Ensure enterprise plan exists with all features
        $this->plan = Plan::firstOrCreate(
            ['slug' => 'enterprise'],
            [
                'name' => 'Enterprise Plan',
                'price_monthly' => 9900,
                'price_yearly' => 99900,
                'trial_days' => 14,
                'max_students' => 1000,
                'features' => [
                    'attendance' => true,
                    'fees' => true,
                    'bulk_import' => true,
                    'notices' => true,
                    'sms_alerts' => true,
                    'custom_domain' => true,
                ],
                'is_active' => true,
            ]
        );

        // Setup Tenant
        $this->tenant = Tenant::create([
            'school_name' => 'Apex International School',
            'subdomain' => 'apex',
            'contact_email' => 'admin@apex.test',
            'contact_phone' => '+14155550199',
            'plan_id' => $this->plan->id,
            'status' => 'active',
            'trial_ends_at' => now()->addYear(),
        ]);

        $this->financeSettings = TenantFinanceSetting::create([
            'tenant_id' => $this->tenant->id,
            'currency_code' => 'USD',
            'currency_symbol' => '$',
            'currency_minor_units' => 2,
            'invoice_prefix' => 'APEX-INV',
            'receipt_prefix' => 'APEX-RCPT',
            'credit_note_prefix' => 'APEX-CN',
        ]);
    }

    /**
     * Scenario 1: Default Role Provisioning on Tenant Creation
     */
    public function test_default_role_provisioning_on_tenant_creation(): void
    {
        // Provision default roles
        TenantRoleProvisioner::provisionDefaultRoles($this->tenant);

        // Assert 5 system roles exist
        $roles = Role::where('tenant_id', $this->tenant->id)->get();
        $this->assertCount(5, $roles);

        $adminRole = $roles->firstWhere('slug', 'school_admin');
        $accountantRole = $roles->firstWhere('slug', 'accountant');
        $teacherRole = $roles->firstWhere('slug', 'teacher');
        $parentRole = $roles->firstWhere('slug', 'parent');
        $studentRole = $roles->firstWhere('slug', 'student');

        $this->assertNotNull($adminRole);
        $this->assertNotNull($accountantRole);
        $this->assertNotNull($teacherRole);
        $this->assertNotNull($parentRole);
        $this->assertNotNull($studentRole);

        // All 5 must have is_system = true
        $this->assertTrue($adminRole->isSystem());
        $this->assertTrue($accountantRole->isSystem());
        $this->assertTrue($teacherRole->isSystem());
        $this->assertTrue($parentRole->isSystem());
        $this->assertTrue($studentRole->isSystem());

        // Assert data scopes
        $this->assertEquals('all_school', $adminRole->data_scope);
        $this->assertEquals('all_school', $accountantRole->data_scope);
        $this->assertEquals('assigned_sections', $teacherRole->data_scope);
        $this->assertEquals('linked_children', $parentRole->data_scope);
        $this->assertEquals('self', $studentRole->data_scope);

        // Check School Admin permissions (has roles.manage, settings.manage, fees.collect, etc.)
        $adminPermNames = $adminRole->permissions()->pluck('name')->toArray();
        $this->assertContains('roles.manage', $adminPermNames);
        $this->assertContains('settings.manage', $adminPermNames);
        $this->assertContains('fees.collect', $adminPermNames);
        $this->assertContains('fees.manage_structures', $adminPermNames);

        // Check Accountant permissions (has fees.view, fees.collect, fees.adjust, but NOT roles.manage)
        $accountantPermNames = $accountantRole->permissions()->pluck('name')->toArray();
        $this->assertContains('fees.view', $accountantPermNames);
        $this->assertContains('fees.collect', $accountantPermNames);
        $this->assertContains('fees.adjust', $accountantPermNames);
        $this->assertNotContains('roles.manage', $accountantPermNames);

        // Check Teacher permissions (has attendance.mark, students.view, but NOT fees.collect)
        $teacherPermNames = $teacherRole->permissions()->pluck('name')->toArray();
        $this->assertContains('attendance.mark', $teacherPermNames);
        $this->assertContains('students.view', $teacherPermNames);
        $this->assertNotContains('fees.collect', $teacherPermNames);

        // Idempotency: Re-running provisionDefaultRoles does not create duplicates
        TenantRoleProvisioner::provisionDefaultRoles($this->tenant);
        $this->assertCount(5, Role::where('tenant_id', $this->tenant->id)->get());
    }

    /**
     * Scenario 2: Custom Role Creation & Permission Enforcement
     */
    public function test_custom_role_creation_and_permission_enforcement(): void
    {
        TenantRoleProvisioner::provisionDefaultRoles($this->tenant);

        // Create Custom Role: "Cashier" with ONLY fees.collect and fees.view
        $cashierRole = Role::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Cashier',
            'slug' => 'cashier',
            'is_system' => false,
            'data_scope' => 'all_school',
        ]);

        $collectPerm = Permission::where('name', 'fees.collect')->firstOrFail();
        $viewPerm = Permission::where('name', 'fees.view')->firstOrFail();
        $cashierRole->syncPermissionsWithCacheFlush([$collectPerm->id, $viewPerm->id]);

        // Create Staff User and assign Cashier role
        $cashierUser = User::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'John Cashier',
            'email' => 'cashier@apex.test',
            'role' => 'accountant', // staff account
            'password' => Hash::make('Password@123'),
            'is_active' => true,
        ]);
        $cashierUser->syncRolesWithCacheFlush([$cashierRole->id]);

        $this->assertTrue($cashierUser->can('fees.collect'));
        $this->assertTrue($cashierUser->can('fees.view'));
        $this->assertFalse($cashierUser->can('fees.void_payment'));
        $this->assertFalse($cashierUser->can('fees.adjust'));
        $this->assertFalse($cashierUser->can('roles.manage'));

        // Setup academic year, class, and student with fee ledger
        $ay = AcademicYear::create([
            'tenant_id' => $this->tenant->id,
            'name' => '2026-2027',
            'start_date' => '2026-08-01',
            'end_date' => '2027-06-30',
            'is_current' => true,
        ]);
        $class = SchoolClass::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Grade 5',
            'numeric_order' => 5,
        ]);
        $section = Section::create([
            'tenant_id' => $this->tenant->id,
            'school_class_id' => $class->id,
            'name' => 'A',
        ]);
        $student = Student::create([
            'tenant_id' => $this->tenant->id,
            'admission_number' => 'APEX-501',
            'first_name' => 'David',
            'last_name' => 'Miller',
            'gender' => 'male',
            'dob' => '2016-04-12',
            'admission_date' => '2026-08-10',
            'status' => 'active',
        ]);
        $feeHead = FeeHead::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Tuition Fee',
            'code' => 'TUIT',
            'category' => 'tuition',
        ]);
        $structure = FeeStructure::create([
            'tenant_id' => $this->tenant->id,
            'academic_year_id' => $ay->id,
            'school_class_id' => $class->id,
            'fee_head_id' => $feeHead->id,
            'name' => 'Grade 5 Tuition',
            'amount' => 100000, // $1,000.00
            'billing_cycle' => 'term',
            'due_date' => now()->addDays(30)->toDateString(),
        ]);

        $ledgers = $this->feeService->generateStudentFeeLedger($student, $structure);
        $ledger = $ledgers[0];

        $domain = "http://{$this->tenant->subdomain}.schoolsaas.test";

        // 1. Cashier CAN collect fee
        $collectResponse = $this->actingAs($cashierUser)
            ->post("{$domain}/students/{$student->id}/fees/collect", [
                'amount_decimal' => '200.00',
                'payment_mode' => 'cash',
                'notes' => 'Partial cash collection by cashier',
            ]);
        $collectResponse->assertSessionHasNoErrors();
        $collectResponse->assertStatus(302);

        // 2. Cashier CANNOT adjust fees (403 Forbidden)
        $adjustResponse = $this->actingAs($cashierUser)
            ->post("{$domain}/students/{$student->id}/fees/{$ledger->id}/adjust", [
                'adjustment_type' => 'discount',
                'amount_decimal' => '50.00',
                'reason' => 'Unauthorized discount attempt',
            ]);
        $adjustResponse->assertStatus(403);

        // 3. Cashier CANNOT void payments (403 Forbidden)
        $payment = \App\Models\Payment::where('tenant_id', $this->tenant->id)->first();
        $this->assertNotNull($payment);

        $voidResponse = $this->actingAs($cashierUser)
            ->post("{$domain}/students/{$student->id}/fees/payments/{$payment->id}/void", [
                'reason' => 'Unauthorized void attempt',
            ]);
        $voidResponse->assertStatus(403);

        // 4. Cashier CANNOT access roles management (403 Forbidden)
        $rolesResponse = $this->actingAs($cashierUser)
            ->get("{$domain}/settings/roles");
        $rolesResponse->assertStatus(403);
    }

    /**
     * Scenario 3: Subscription Plan Feature Override
     */
    public function test_subscription_plan_feature_override(): void
    {
        TenantRoleProvisioner::provisionDefaultRoles($this->tenant);

        // Create Accountant user
        $accountantUser = User::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Alice Accountant',
            'email' => 'alice@apex.test',
            'role' => 'accountant',
            'password' => Hash::make('Password@123'),
            'is_active' => true,
        ]);
        $accountantRole = Role::where('tenant_id', $this->tenant->id)->where('slug', 'accountant')->firstOrFail();
        $accountantUser->syncRolesWithCacheFlush([$accountantRole->id]);

        // When 'fees' feature is enabled on plan, user has fees.collect permission
        $this->assertTrue($this->plan->hasFeature('fees'));
        $this->assertTrue($accountantUser->can('fees.collect'));

        // Disable 'fees' feature on the tenant's plan
        $features = $this->plan->features;
        $features['fees'] = false;
        $this->plan->update(['features' => $features]);

        // Even though user's role has fees.collect, plan override denies it
        $this->assertFalse($accountantUser->can('fees.collect'));

        // Re-enable 'fees' feature
        $features['fees'] = true;
        $this->plan->update(['features' => $features]);

        $this->assertTrue($accountantUser->can('fees.collect'));
    }

    /**
     * Scenario 4: Immediate Cache Invalidation When Role Permissions Modified
     */
    public function test_immediate_cache_invalidation_when_role_permissions_modified(): void
    {
        TenantRoleProvisioner::provisionDefaultRoles($this->tenant);

        $user = User::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Audit Officer',
            'email' => 'auditor@apex.test',
            'role' => 'accountant',
            'password' => Hash::make('Password@123'),
            'is_active' => true,
        ]);
        $accountantRole = Role::where('tenant_id', $this->tenant->id)->where('slug', 'accountant')->firstOrFail();
        $user->syncRolesWithCacheFlush([$accountantRole->id]);

        $cacheKey = "tenant:{$this->tenant->id}:user:{$user->id}:permissions";

        // Initial check populates cache
        $this->assertTrue($user->can('fees.adjust'));
        $this->assertTrue(Cache::has($cacheKey));

        // Strip fees.adjust from accountant role via syncPermissionsWithCacheFlush
        $remainingPermIds = $accountantRole->permissions()
            ->where('name', '!=', 'fees.adjust')
            ->pluck('permissions.id')
            ->toArray();

        $accountantRole->syncPermissionsWithCacheFlush($remainingPermIds);

        // Immediate check without re-login returns false
        $this->assertFalse($user->can('fees.adjust'));

        // Check that other permissions (e.g. fees.collect) are still preserved
        $this->assertTrue($user->can('fees.collect'));
    }

    /**
     * Scenario 5: Lockout and System Role Protection
     */
    public function test_lockout_and_system_role_protection(): void
    {
        TenantRoleProvisioner::provisionDefaultRoles($this->tenant);

        $adminUser = User::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Apex Admin',
            'email' => 'admin@apex.test',
            'role' => 'school_admin',
            'password' => Hash::make('Password@123'),
            'is_active' => true,
        ]);
        $adminRole = Role::where('tenant_id', $this->tenant->id)->where('slug', 'school_admin')->firstOrFail();
        $adminUser->syncRolesWithCacheFlush([$adminRole->id]);

        $domain = "http://{$this->tenant->subdomain}.schoolsaas.test";

        // 1. Attempting to DELETE a system role returns 403 Forbidden
        $deleteResponse = $this->actingAs($adminUser)
            ->delete("{$domain}/settings/roles/{$adminRole->id}");
        $deleteResponse->assertStatus(403);
        $this->assertDatabaseHas('roles', ['id' => $adminRole->id]);

        // 2. Attempting to strip roles.manage from school_admin role fails validation
        $allPermsExceptRolesManage = Permission::where('name', '!=', 'roles.manage')->pluck('id')->toArray();

        $updateResponse = $this->actingAs($adminUser)
            ->put("{$domain}/settings/roles/{$adminRole->id}", [
                'name' => 'School Admin',
                'data_scope' => 'all_school',
                'permission_ids' => $allPermsExceptRolesManage,
            ]);

        $updateResponse->assertSessionHasErrors('permission_ids');
        $this->assertTrue($adminRole->fresh()->hasPermission('roles.manage'));

        // 3. Creating and deleting a custom role succeeds cleanly
        $customRole = Role::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Temp Role',
            'slug' => 'temp_role',
            'is_system' => false,
            'data_scope' => 'all_school',
        ]);

        $deleteCustomResponse = $this->actingAs($adminUser)
            ->delete("{$domain}/settings/roles/{$customRole->id}");
        $deleteCustomResponse->assertStatus(302);
        $this->assertDatabaseMissing('roles', ['id' => $customRole->id]);
    }

    /**
     * Scenario 6: Multi-Tenant Isolation Prevents Cross-Tenant Role Access
     */
    public function test_tenant_isolation_prevents_cross_tenant_role_access(): void
    {
        TenantRoleProvisioner::provisionDefaultRoles($this->tenant);

        // Setup Tenant B
        $tenantB = Tenant::create([
            'school_name' => 'Beacon Academy',
            'subdomain' => 'beacon',
            'contact_email' => 'admin@beacon.test',
            'contact_phone' => '+14155550299',
            'plan_id' => $this->plan->id,
            'status' => 'active',
            'trial_ends_at' => now()->addYear(),
        ]);
        TenantRoleProvisioner::provisionDefaultRoles($tenantB);

        // Admin in Tenant A
        $adminA = User::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Admin A',
            'email' => 'adminA@apex.test',
            'role' => 'school_admin',
            'password' => Hash::make('Password@123'),
            'is_active' => true,
        ]);
        $adminRoleA = Role::where('tenant_id', $this->tenant->id)->where('slug', 'school_admin')->firstOrFail();
        $adminA->syncRolesWithCacheFlush([$adminRoleA->id]);

        // Role in Tenant B
        $roleB = Role::where('tenant_id', $tenantB->id)->where('slug', 'school_admin')->firstOrFail();

        $domainA = "http://{$this->tenant->subdomain}.schoolsaas.test";
        $domainB = "http://{$tenantB->subdomain}.schoolsaas.test";

        // 1. Admin A accessing Tenant B domain is forbidden (403)
        $crossDomainResponse = $this->actingAs($adminA)
            ->get("{$domainB}/settings/roles");
        $crossDomainResponse->assertStatus(403);

        // 2. Admin A trying to edit Tenant B's role via Tenant A domain returns 404
        $crossUpdateResponse = $this->actingAs($adminA)
            ->put("{$domainA}/settings/roles/{$roleB->id}", [
                'name' => 'Hacked Role',
                'data_scope' => 'all_school',
                'permission_ids' => [],
            ]);
        $crossUpdateResponse->assertStatus(404);

        // 3. Admin A trying to delete Tenant B's role via Tenant A domain returns 404
        $crossDeleteResponse = $this->actingAs($adminA)
            ->delete("{$domainA}/settings/roles/{$roleB->id}");
        $crossDeleteResponse->assertStatus(404);

        // 4. Role B remains untouched in Tenant B
        $this->assertEquals('School Admin', $roleB->fresh()->name);
    }

    /**
     * Scenario 7: Super-Admin Bypasses All Permission Checks
     */
    public function test_super_admin_bypasses_all_permission_checks(): void
    {
        $superAdmin = User::create([
            'tenant_id' => null,
            'name' => 'Platform Super Admin',
            'email' => 'superadmin@schoolsaas.test',
            'role' => 'super_admin',
            'password' => Hash::make('Password@123'),
            'is_active' => true,
        ]);

        $this->assertTrue($superAdmin->isSuperAdmin());
        $this->assertTrue($superAdmin->can('roles.manage'));
        $this->assertTrue($superAdmin->can('fees.collect'));
        $this->assertTrue($superAdmin->can('attendance.mark'));
        $this->assertTrue($superAdmin->can('nonexistent.permission'));
    }

    /**
     * Scenario 8: User with Multiple Roles Inherits Union of Permissions
     */
    public function test_user_with_multiple_roles_inherits_union_of_permissions(): void
    {
        TenantRoleProvisioner::provisionDefaultRoles($this->tenant);

        $teacherRole = Role::where('tenant_id', $this->tenant->id)->where('slug', 'teacher')->firstOrFail();
        $accountantRole = Role::where('tenant_id', $this->tenant->id)->where('slug', 'accountant')->firstOrFail();

        $dualUser = User::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Multi-Duty Staff',
            'email' => 'multiduty@apex.test',
            'role' => 'teacher',
            'password' => Hash::make('Password@123'),
            'is_active' => true,
        ]);

        $dualUser->syncRolesWithCacheFlush([$teacherRole->id, $accountantRole->id]);

        // Has teacher permissions
        $this->assertTrue($dualUser->can('attendance.mark'));
        // Has accountant permissions
        $this->assertTrue($dualUser->can('fees.collect'));
        // Does not have admin-only permissions
        $this->assertFalse($dualUser->can('roles.manage'));
    }

    /**
     * Scenario 9: Staff Controller Assigns and Updates Dynamic Roles with Lockout Protection
     */
    public function test_staff_controller_assigns_and_updates_dynamic_roles(): void
    {
        TenantRoleProvisioner::provisionDefaultRoles($this->tenant);

        $admin = User::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Campus Admin',
            'email' => 'campusadmin@apex.test',
            'role' => 'school_admin',
            'password' => Hash::make('Password@123'),
            'is_active' => true,
        ]);
        $adminRole = Role::where('tenant_id', $this->tenant->id)->where('slug', 'school_admin')->firstOrFail();
        $teacherRole = Role::where('tenant_id', $this->tenant->id)->where('slug', 'teacher')->firstOrFail();
        $accountantRole = Role::where('tenant_id', $this->tenant->id)->where('slug', 'accountant')->firstOrFail();

        $admin->syncRolesWithCacheFlush([$adminRole->id]);

        $domain = "http://{$this->tenant->subdomain}.schoolsaas.test";

        // 1. Create a staff member with Accountant role
        $createStaffResponse = $this->actingAs($admin)
            ->post("{$domain}/staff", [
                'name' => 'Robert Accounts',
                'email' => 'robert.accounts@apex.test',
                'phone' => '+14155550301',
                'role' => 'accountant',
                'role_ids' => [$accountantRole->id],
                'password' => 'Password@123',
            ]);
        $createStaffResponse->assertSessionHasNoErrors();
        $createStaffResponse->assertStatus(302);

        $newStaff = User::where('email', 'robert.accounts@apex.test')->firstOrFail();
        $this->assertTrue($newStaff->hasRole('accountant'));
        $this->assertTrue($newStaff->can('fees.collect'));

        // 2. Update staff member to also have Teacher role
        $updateStaffResponse = $this->actingAs($admin)
            ->put("{$domain}/staff/{$newStaff->id}", [
                'name' => 'Robert Accounts & Teacher',
                'email' => 'robert.accounts@apex.test',
                'phone' => '+14155550301',
                'role' => 'teacher',
                'role_ids' => [$accountantRole->id, $teacherRole->id],
            ]);
        $updateStaffResponse->assertSessionHasNoErrors();
        $updateStaffResponse->assertStatus(302);

        $newStaff->refresh();
        $this->assertTrue($newStaff->hasRole('accountant'));
        $this->assertTrue($newStaff->hasRole('teacher'));
        $this->assertTrue($newStaff->can('attendance.mark'));

        // 3. Lockout Protection: Sole admin cannot strip their own School Admin role
        $attemptStripAdminResponse = $this->actingAs($admin)
            ->put("{$domain}/staff/{$admin->id}", [
                'name' => 'Campus Admin',
                'email' => 'campusadmin@apex.test',
                'role' => 'teacher',
                'role_ids' => [$teacherRole->id], // removing school_admin role
            ]);
        $attemptStripAdminResponse->assertSessionHasErrors('role_ids');
        $this->assertTrue($admin->fresh()->hasRole('school_admin'));
    }
}
