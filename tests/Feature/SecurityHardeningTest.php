<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\FeeHead;
use App\Models\FeeStructure;
use App\Models\Payment;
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
use Database\Seeders\PermissionCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected Plan $plan;
    protected Tenant $tenantA;
    protected Tenant $tenantB;
    protected User $adminA;
    protected User $teacherA;
    protected User $parentA;
    protected Student $studentB;
    protected StudentFeeLedger $ledgerB;
    protected Payment $paymentB;
    protected Section $sectionB;
    protected Role $roleB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionCatalogSeeder::class);
        $provisioner = app(TenantRoleProvisioner::class);

        $this->plan = Plan::firstOrCreate(
            ['slug' => 'enterprise'],
            [
                'name' => 'Enterprise',
                'price_monthly' => 10000,
                'price_yearly' => 100000,
                'max_students' => 500,
                'features' => ['fees' => true, 'attendance' => true, 'bulk_import' => true],
                'is_active' => true,
            ]
        );

        // Tenant A
        $this->tenantA = Tenant::create([
            'school_name' => 'Tenant A School',
            'subdomain' => 'tenanta',
            'plan_id' => $this->plan->id,
            'status' => 'active',
            'trial_ends_at' => now()->addYear(),
        ]);
        TenantFinanceSetting::create([
            'tenant_id' => $this->tenantA->id,
            'currency_code' => 'INR',
            'currency_symbol' => '₹',
            'currency_minor_units' => 2,
            'invoice_prefix' => 'TA-INV',
            'receipt_prefix' => 'TA-RCPT',
            'credit_note_prefix' => 'TA-CN',
        ]);
        $provisioner->provisionDefaultRoles($this->tenantA);
        AcademicYear::create([
            'tenant_id' => $this->tenantA->id,
            'name' => '2026-2027',
            'start_date' => '2026-04-01',
            'end_date' => '2027-03-31',
            'is_current' => true,
        ]);

        $adminARole = Role::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->where('slug', 'school_admin')->firstOrFail();
        $teacherARole = Role::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->where('slug', 'teacher')->firstOrFail();
        $parentARole = Role::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->where('slug', 'parent')->firstOrFail();

        $this->adminA = User::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Admin A',
            'email' => 'admin@tenanta.test',
            'password' => Hash::make('Password@123'),
            'role' => 'school_admin',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $this->adminA->roles()->attach($adminARole->id);

        $this->teacherA = User::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Teacher A',
            'email' => 'teacher@tenanta.test',
            'password' => Hash::make('Password@123'),
            'role' => 'teacher',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $this->teacherA->roles()->attach($teacherARole->id);

        $this->parentA = User::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Parent A',
            'email' => 'parent@tenanta.test',
            'password' => Hash::make('Password@123'),
            'role' => 'parent',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $this->parentA->roles()->attach($parentARole->id);

        // Tenant B
        $this->tenantB = Tenant::create([
            'school_name' => 'Tenant B School',
            'subdomain' => 'tenantb',
            'plan_id' => $this->plan->id,
            'status' => 'active',
            'trial_ends_at' => now()->addYear(),
        ]);
        TenantFinanceSetting::create([
            'tenant_id' => $this->tenantB->id,
            'currency_code' => 'USD',
            'currency_symbol' => '$',
            'currency_minor_units' => 2,
            'invoice_prefix' => 'TB-INV',
            'receipt_prefix' => 'TB-RCPT',
            'credit_note_prefix' => 'TB-CN',
        ]);
        $provisioner->provisionDefaultRoles($this->tenantB);
        $this->roleB = Role::withoutGlobalScopes()->where('tenant_id', $this->tenantB->id)->where('slug', 'school_admin')->firstOrFail();

        $yearB = AcademicYear::create([
            'tenant_id' => $this->tenantB->id,
            'name' => '2026-2027',
            'start_date' => '2026-04-01',
            'end_date' => '2027-03-31',
            'is_current' => true,
        ]);
        $classB = SchoolClass::create(['tenant_id' => $this->tenantB->id, 'name' => 'Grade 1', 'numeric_order' => 1]);
        $this->sectionB = Section::create(['tenant_id' => $this->tenantB->id, 'school_class_id' => $classB->id, 'name' => 'A']);

        $this->studentB = Student::create([
            'tenant_id' => $this->tenantB->id,
            'admission_number' => 'TB-001',
            'first_name' => 'Bob',
            'last_name' => 'Beta',
            'dob' => '2016-01-01',
            'gender' => 'male',
            'admission_date' => '2026-04-01',
            'status' => 'active',
        ]);
        $headB = FeeHead::create(['tenant_id' => $this->tenantB->id, 'name' => 'Tuition', 'type' => 'fee', 'code' => 'TUIT', 'category' => 'tuition']);
        $this->ledgerB = StudentFeeLedger::create([
            'tenant_id' => $this->tenantB->id,
            'invoice_number' => 'TB-INV-0001',
            'student_id' => $this->studentB->id,
            'academic_year_id' => $yearB->id,
            'fee_head_id' => $headB->id,
            'base_amount' => 10000,
            'net_payable_amount' => 10000,
            'paid_amount' => 5000,
            'due_date' => now()->toDateString(),
            'status' => 'partial',
        ]);
        $this->paymentB = Payment::create([
            'tenant_id' => $this->tenantB->id,
            'receipt_number' => 'TB-RCPT-0001',
            'student_id' => $this->studentB->id,
            'payment_mode' => 'cash',
            'total_amount' => 5000,
            'paid_at' => now(),
            'status' => 'completed',
        ]);
    }

    /**
     * 1. Cross-Tenant IDOR Denial (GET routes & POST foreign-key payloads)
     */
    public function test_cross_tenant_idor_is_denied(): void
    {
        $domainA = "http://{$this->tenantA->subdomain}.schoolsaas.test";

        // Admin A requesting Tenant B's student profile, fee ledger, receipt PDF, attendance report
        $this->actingAs($this->adminA)
            ->get("{$domainA}/students/{$this->studentB->id}")
            ->assertStatus(404);

        $this->actingAs($this->adminA)
            ->get("{$domainA}/students/{$this->studentB->id}/fees")
            ->assertStatus(404);

        $this->actingAs($this->adminA)
            ->get("{$domainA}/students/{$this->studentB->id}/fees/payments/{$this->paymentB->id}/receipt")
            ->assertStatus(404);

        $this->actingAs($this->adminA)
            ->get("{$domainA}/attendance/reports?section_id={$this->sectionB->id}")
            ->assertStatus(403);

        // Admin A attempting to pass Tenant B's role_id in Staff creation
        $staffRes = $this->actingAs($this->adminA)
            ->post("{$domainA}/staff", [
                'name' => 'Malicious Staff',
                'email' => 'evil@tenanta.test',
                'password' => 'Password@123',
                'role_ids' => [$this->roleB->id],
            ]);
        $staffRes->assertSessionHasErrors('role_ids.0');
    }

    /**
     * 2. Mass Assignment Protection
     */
    public function test_mass_assignment_ignores_injected_role_and_tenant_id(): void
    {
        $central = config('app.central_domain', 'schoolsaas.test');

        $res = $this->post("http://{$central}/register", [
            'school_name' => 'New Secure School',
            'domain_type' => 'subdomain',
            'subdomain' => 'secureschool',
            'admin_name' => 'Hacker',
            'email' => 'hacker@secureschool.test',
            'password' => 'Password@123',
            'password_confirmation' => 'Password@123',
            'role' => 'super_admin',
            'tenant_id' => $this->tenantA->id,
        ]);
        $res->assertStatus(302);

        $createdUser = User::withoutGlobalScopes()->where('email', 'hacker@secureschool.test')->firstOrFail();
        $this->assertEquals('school_admin', $createdUser->role);
        $this->assertNotEquals($this->tenantA->id, $createdUser->tenant_id);
        $this->assertFalse($createdUser->isSuperAdmin());
    }

    /**
     * 3. Negative / Invalid Financial Input Rejection
     */
    public function test_negative_and_invalid_financial_inputs_are_rejected(): void
    {
        $domainA = "http://{$this->tenantA->subdomain}.schoolsaas.test";
        $studentA = Student::create([
            'tenant_id' => $this->tenantA->id,
            'admission_number' => 'TA-001',
            'first_name' => 'Alice',
            'last_name' => 'Alpha',
            'dob' => '2016-01-01',
            'gender' => 'female',
            'admission_date' => '2026-04-01',
            'status' => 'active',
        ]);
        $yearA = AcademicYear::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->firstOrFail();
        $headA = FeeHead::create(['tenant_id' => $this->tenantA->id, 'name' => 'Tuition', 'type' => 'fee', 'code' => 'TUIT', 'category' => 'tuition']);
        $ledgerA = StudentFeeLedger::create([
            'tenant_id' => $this->tenantA->id,
            'invoice_number' => 'TA-INV-0001',
            'student_id' => $studentA->id,
            'academic_year_id' => $yearA->id,
            'fee_head_id' => $headA->id,
            'base_amount' => 10000,
            'net_payable_amount' => 10000,
            'paid_amount' => 0,
            'due_date' => now()->toDateString(),
            'status' => 'unpaid',
        ]);

        // Negative payment amount -> validation error
        $this->actingAs($this->adminA)
            ->postJson("{$domainA}/students/{$studentA->id}/fees/collect", [
                'amount_decimal' => -500,
                'payment_mode' => 'cash',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('amount_decimal');

        // Negative credit note amount -> validation error
        $this->actingAs($this->adminA)
            ->postJson("{$domainA}/students/{$studentA->id}/fees/{$ledgerA->id}/adjust", [
                'adjustment_type' => 'credit_note',
                'amount_decimal' => -100,
                'reason' => 'Invalid negative credit',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('amount_decimal');

        // Invalid enum -> validation error
        $this->actingAs($this->adminA)
            ->postJson("{$domainA}/students/{$studentA->id}/fees/{$ledgerA->id}/adjust", [
                'adjustment_type' => 'hacked_type',
                'amount_decimal' => 100,
                'reason' => 'Invalid enum test',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('adjustment_type');

        $ledgerA->refresh();
        $this->assertEquals(10000, $ledgerA->net_payable_amount);
        $this->assertEquals(0, $ledgerA->paid_amount);
    }

    /**
     * 4. Rate Limiting Enforcement
     */
    public function test_rate_limiting_enforces_429_on_login_and_subdomain_check(): void
    {
        $central = config('app.central_domain', 'schoolsaas.test');

        // Subdomain check limit: 30/min
        for ($i = 0; $i < 30; $i++) {
            $this->getJson("http://{$central}/api/check-subdomain?subdomain=school{$i}")
                ->assertStatus(200);
        }

        $this->getJson("http://{$central}/api/check-subdomain?subdomain=school31")
            ->assertStatus(429);

        // Login limit: 10/min
        $domainA = "http://{$this->tenantA->subdomain}.schoolsaas.test";
        for ($i = 0; $i < 10; $i++) {
            $this->post("{$domainA}/login", [
                'email' => 'brute@tenanta.test',
                'password' => 'wrong-password',
            ])->assertStatus(302);
        }

        $this->post("{$domainA}/login", [
            'email' => 'brute@tenanta.test',
            'password' => 'wrong-password',
        ])->assertStatus(429);
    }

    /**
     * 5. Unauthenticated & Unauthorized Access Control
     */
    public function test_unauthenticated_and_low_privilege_access_control(): void
    {
        $domainA = "http://{$this->tenantA->subdomain}.schoolsaas.test";
        $central = config('app.central_domain', 'schoolsaas.test');

        // Guest redirected to login
        $this->get("{$domainA}/dashboard")->assertRedirect("{$domainA}/login");
        $this->get("http://{$central}/super-admin/dashboard")->assertRedirect("http://{$central}/super-admin/login");

        // Parent receives 403 on staff/admin routes
        $this->actingAs($this->parentA)->get("{$domainA}/staff")->assertStatus(403);
        $this->actingAs($this->parentA)->get("{$domainA}/finance/settings")->assertStatus(403);

        // Teacher receives 403 on Finance/Roles/Settings/Academics/Student-Create routes
        $this->actingAs($this->teacherA)->get("{$domainA}/finance/settings")->assertStatus(403);
        $this->actingAs($this->teacherA)->get("{$domainA}/fees")->assertStatus(403);
        $this->actingAs($this->teacherA)->get("{$domainA}/finance/structures")->assertStatus(403);
        $this->actingAs($this->teacherA)->get("{$domainA}/students/create")->assertStatus(403);
        $this->actingAs($this->teacherA)->get("{$domainA}/academic-years")->assertStatus(403);
        $this->actingAs($this->teacherA)->get("{$domainA}/classes")->assertStatus(403);
        $this->actingAs($this->teacherA)->get("{$domainA}/staff")->assertStatus(403);
        $this->actingAs($this->teacherA)->get("{$domainA}/settings/school")->assertStatus(403);
        $this->actingAs($this->teacherA)->get("{$domainA}/settings/roles")->assertStatus(403);
        $this->actingAs($this->teacherA)->get("{$domainA}/exports/fee-defaulters")->assertStatus(403);

        // Same-Tenant Parent IDOR on another student's profile -> 403
        $unrelatedStudentA = Student::create([
            'tenant_id' => $this->tenantA->id,
            'admission_number' => 'TA-UNREL-1',
            'first_name' => 'Unrelated',
            'last_name' => 'Kid',
            'dob' => '2016-01-01',
            'gender' => 'male',
            'admission_date' => '2026-04-01',
            'status' => 'active',
        ]);
        $this->actingAs($this->parentA)->get("{$domainA}/students/{$unrelatedStudentA->id}")->assertStatus(403);

        // Tenant Admin cannot access Super-Admin dashboard (redirected with error)
        $this->actingAs($this->adminA)->get("http://{$central}/super-admin/dashboard")->assertStatus(302);
    }

    /**
     * 6. Security Headers Present
     */
    public function test_security_headers_are_present_on_responses(): void
    {
        $central = config('app.central_domain', 'schoolsaas.test');
        $res = $this->get("http://{$central}/");

        $res->assertStatus(200);
        $res->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $res->assertHeader('X-Content-Type-Options', 'nosniff');
        $res->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $res->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
    }

    /**
     * 7. Notice Board & SMS Alerts Views Render Cleanly
     */
    public function test_notice_board_and_sms_alerts_views_work(): void
    {
        $this->plan->update(['features' => ['fees' => true, 'attendance' => true, 'bulk_import' => true, 'notices' => true, 'sms_alerts' => true]]);
        $this->adminA->flushPermissionCache();

        $domainA = "http://{$this->tenantA->subdomain}.schoolsaas.test";

        $this->actingAs($this->adminA)->get("{$domainA}/sms-alerts")->assertStatus(200)->assertSee('SMS & Automated Alerts');
        $this->actingAs($this->adminA)->get("{$domainA}/notices")->assertStatus(200)->assertSee('School Notice Board');
        $this->actingAs($this->adminA)->post("{$domainA}/notices", [
            'title' => 'Holiday Notice',
            'content' => 'School closed tomorrow.',
        ])->assertStatus(302);
        $this->actingAs($this->adminA)->get("{$domainA}/notices")->assertSee('Holiday Notice');
    }

    /**
     * 8. Class & Section Edit and Soft Delete Protection
     */
    public function test_class_and_section_edit_and_soft_delete(): void
    {
        $domainA = "http://{$this->tenantA->subdomain}.schoolsaas.test";

        // Create Class & Section
        $this->actingAs($this->adminA)->post("{$domainA}/classes", [
            'name' => 'Grade 8',
            'numeric_order' => 8,
        ])->assertStatus(302);

        $cls = SchoolClass::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->where('name', 'Grade 8')->firstOrFail();
        $sec = Section::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->where('school_class_id', $cls->id)->firstOrFail();

        // Edit Class & Edit Section
        $this->actingAs($this->adminA)->put("{$domainA}/classes/{$cls->id}", [
            'name' => 'Grade 8 Updated',
            'numeric_order' => 18,
        ])->assertStatus(302);
        $this->assertEquals('Grade 8 Updated', $cls->fresh()->name);

        $this->actingAs($this->adminA)->put("{$domainA}/sections/{$sec->id}", [
            'name' => 'B',
            'capacity' => 55,
            'class_teacher_id' => $this->teacherA->id,
        ])->assertStatus(302);
        $this->assertEquals('B', $sec->fresh()->name);
        $this->assertEquals(55, $sec->fresh()->capacity);

        // Soft Delete Section & Class
        $this->actingAs($this->adminA)->delete("{$domainA}/sections/{$sec->id}")->assertStatus(302);
        $this->assertSoftDeleted('sections', ['id' => $sec->id]);

        $this->actingAs($this->adminA)->delete("{$domainA}/classes/{$cls->id}")->assertStatus(302);
        $this->assertSoftDeleted('school_classes', ['id' => $cls->id]);
    }
}
