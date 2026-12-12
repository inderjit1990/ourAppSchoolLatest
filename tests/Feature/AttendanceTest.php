<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\Plan;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\TenantNotificationSetting;
use App\Models\User;
use App\Notifications\StudentAbsentNotification;
use App\Services\Rbac\TenantRoleProvisioner;
use Carbon\Carbon;
use Database\Seeders\PermissionCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    protected Plan $enterprisePlan;
    protected Tenant $tenantA;
    protected Tenant $tenantB;
    protected User $adminA;
    protected User $teacher1;
    protected User $teacher2;
    protected AcademicYear $yearA;
    protected SchoolClass $classA;
    protected Section $sectionA;
    protected Section $sectionB;
    protected array $students = [];
    protected array $guardians = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionCatalogSeeder::class);
        $provisioner = app(TenantRoleProvisioner::class);

        $this->enterprisePlan = Plan::firstOrCreate(
            ['slug' => 'enterprise'],
            [
                'name' => 'Enterprise',
                'price_monthly' => 10000,
                'price_yearly' => 100000,
                'max_students' => 500,
                'features' => ['attendance' => true, 'fees' => true, 'bulk_import' => true],
                'is_active' => true,
            ]
        );

        $this->tenantA = Tenant::create([
            'school_name' => 'Oakridge Public School',
            'subdomain' => 'oakridge',
            'plan_id' => $this->enterprisePlan->id,
            'status' => 'active',
            'trial_ends_at' => now()->addYear(),
        ]);

        $provisioner->provisionDefaultRoles($this->tenantA);

        $this->yearA = AcademicYear::create([
            'tenant_id' => $this->tenantA->id,
            'name' => '2026-2027',
            'start_date' => '2026-04-01',
            'end_date' => '2027-03-31',
            'is_current' => true,
        ]);

        $adminRole = Role::where('tenant_id', $this->tenantA->id)->where('slug', 'school_admin')->firstOrFail();
        $teacherRole = Role::where('tenant_id', $this->tenantA->id)->where('slug', 'teacher')->firstOrFail();

        $this->adminA = User::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Admin Oakridge',
            'email' => 'admin@oakridge.test',
            'password' => Hash::make('Password@123'),
            'role' => 'school_admin',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $this->adminA->roles()->attach($adminRole->id);

        $this->teacher1 = User::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Teacher One',
            'email' => 't1@oakridge.test',
            'password' => Hash::make('Password@123'),
            'role' => 'teacher',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $this->teacher1->roles()->attach($teacherRole->id);

        $this->teacher2 = User::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Teacher Two',
            'email' => 't2@oakridge.test',
            'password' => Hash::make('Password@123'),
            'role' => 'teacher',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $this->teacher2->roles()->attach($teacherRole->id);

        $this->classA = SchoolClass::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Grade 5',
            'numeric_order' => 5,
        ]);

        $this->sectionA = Section::create([
            'tenant_id' => $this->tenantA->id,
            'school_class_id' => $this->classA->id,
            'class_teacher_id' => $this->teacher1->id,
            'name' => 'A',
        ]);

        $this->sectionB = Section::create([
            'tenant_id' => $this->tenantA->id,
            'school_class_id' => $this->classA->id,
            'class_teacher_id' => $this->teacher2->id,
            'name' => 'B',
        ]);

        // Create 5 students in Section A with guardians
        for ($i = 1; $i <= 5; $i++) {
            $student = Student::create([
                'tenant_id' => $this->tenantA->id,
                'admission_number' => "OAK-00{$i}",
                'first_name' => "Student{$i}",
                'last_name' => 'Test',
                'dob' => '2015-05-01',
                'gender' => 'male',
                'admission_date' => '2026-04-01',
                'status' => 'active',
            ]);

            $guardian = Guardian::create([
                'tenant_id' => $this->tenantA->id,
                'full_name' => "Guardian {$i}",
                'relationship' => 'father',
                'phone' => "+91980000000{$i}",
                'email' => "guardian{$i}@oakridge.test",
            ]);

            $student->guardians()->attach($guardian->id, ['is_primary_payer' => true]);

            Enrollment::create([
                'tenant_id' => $this->tenantA->id,
                'student_id' => $student->id,
                'academic_year_id' => $this->yearA->id,
                'school_class_id' => $this->classA->id,
                'section_id' => $this->sectionA->id,
                'roll_number' => "0{$i}",
                'status' => 'active',
            ]);

            $this->students[] = $student;
            $this->guardians[] = $guardian;
        }

        // Tenant B for isolation
        $this->tenantB = Tenant::create([
            'school_name' => 'Maple School',
            'subdomain' => 'maple',
            'plan_id' => $this->enterprisePlan->id,
            'status' => 'active',
            'trial_ends_at' => now()->addYear(),
        ]);
    }

    /**
     * 1. Unique Session & Atomic Save (Re-submitting updates without duplicating)
     */
    public function test_unique_session_and_atomic_save_updates_without_duplicating(): void
    {
        Notification::fake();
        $domain = "http://{$this->tenantA->subdomain}.schoolsaas.test";
        $today = Carbon::today()->toDateString();

        $payload = [];
        foreach ($this->students as $s) {
            $payload[$s->id] = ['status' => 'present', 'remarks' => 'On time'];
        }

        // First submission
        $this->actingAs($this->adminA)
            ->post("{$domain}/attendance/mark", [
                'section_id' => $this->sectionA->id,
                'attendance_date' => $today,
                'attendance' => $payload,
            ])
            ->assertStatus(302)
            ->assertSessionHasNoErrors();

        $this->assertEquals(1, AttendanceSession::where('tenant_id', $this->tenantA->id)->count());
        $this->assertEquals(5, AttendanceRecord::where('tenant_id', $this->tenantA->id)->count());

        // Re-submit same date & section with updated remark
        $payload[$this->students[0]->id]['remarks'] = 'Updated remark';
        $this->actingAs($this->adminA)
            ->post("{$domain}/attendance/mark", [
                'section_id' => $this->sectionA->id,
                'attendance_date' => $today,
                'attendance' => $payload,
            ])
            ->assertStatus(302)
            ->assertSessionHasNoErrors();

        $this->assertEquals(1, AttendanceSession::where('tenant_id', $this->tenantA->id)->count());
        $this->assertEquals(5, AttendanceRecord::where('tenant_id', $this->tenantA->id)->count());

        $rec0 = AttendanceRecord::where('student_id', $this->students[0]->id)->firstOrFail();
        $this->assertEquals('Updated remark', $rec0->remarks);
    }

    /**
     * 2. Queued Notifications & Idempotency (Email + Signed SMS Webhook)
     */
    public function test_queued_absence_notifications_and_idempotency_lock(): void
    {
        Notification::fake();
        Http::fake(['https://sms.gateway.test/*' => Http::response(['ok' => true], 200)]);

        TenantNotificationSetting::create([
            'tenant_id' => $this->tenantA->id,
            'enable_absence_email' => true,
            'enable_absence_sms_webhook' => true,
            'sms_webhook_url' => 'https://sms.gateway.test/send',
            'sms_webhook_secret' => 'super-secret-key',
            'absence_template' => TenantNotificationSetting::DEFAULT_ABSENCE_TEMPLATE,
        ]);

        $domain = "http://{$this->tenantA->subdomain}.schoolsaas.test";
        $today = Carbon::today()->toDateString();

        // Mark students 0 & 1 absent, students 2, 3, 4 present
        $payload = [];
        foreach ($this->students as $idx => $s) {
            $payload[$s->id] = [
                'status' => $idx < 2 ? 'absent' : 'present',
                'remarks' => $idx < 2 ? 'Uninformed' : null,
            ];
        }

        $this->actingAs($this->adminA)
            ->post("{$domain}/attendance/mark", [
                'section_id' => $this->sectionA->id,
                'attendance_date' => $today,
                'attendance' => $payload,
            ])
            ->assertStatus(302);

        // Notifications dispatched ONLY to guardians 0 & 1
        Notification::assertSentTo($this->guardians[0], StudentAbsentNotification::class);
        Notification::assertSentTo($this->guardians[1], StudentAbsentNotification::class);
        Notification::assertNotSentTo($this->guardians[2], StudentAbsentNotification::class);
        Notification::assertNotSentTo($this->guardians[3], StudentAbsentNotification::class);
        Notification::assertNotSentTo($this->guardians[4], StudentAbsentNotification::class);

        Http::assertSentCount(2);
        Http::assertSent(function ($request) {
            return $request->url() === 'https://sms.gateway.test/send'
                && $request->hasHeader('X-Webhook-Signature');
        });

        // Verify notified_at & notification_status stamped
        $rec0 = AttendanceRecord::where('student_id', $this->students[0]->id)->firstOrFail();
        $this->assertNotNull($rec0->notified_at);
        $this->assertEquals('sent', $rec0->notification_status);

        // Edit session remarks later -> MUST NOT re-send notifications to already notified students!
        Notification::fake();
        Http::fake();

        $payload[$this->students[0]->id]['remarks'] = 'Parent called later';
        $this->actingAs($this->adminA)
            ->post("{$domain}/attendance/mark", [
                'section_id' => $this->sectionA->id,
                'attendance_date' => $today,
                'attendance' => $payload,
            ])
            ->assertStatus(302);

        Notification::assertNothingSent();
        Http::assertNothingSent();
    }

    /**
     * 3. Teacher Section Scope Enforcement
     */
    public function test_teacher_section_scope_enforced(): void
    {
        Notification::fake();
        $domain = "http://{$this->tenantA->subdomain}.schoolsaas.test";
        $today = Carbon::today()->toDateString();

        // Teacher 1 is assigned to Section A -> Allowed
        $this->actingAs($this->teacher1)
            ->get("{$domain}/attendance/mark?section_id={$this->sectionA->id}")
            ->assertStatus(200);

        $this->actingAs($this->teacher1)
            ->post("{$domain}/attendance/mark", [
                'section_id' => $this->sectionA->id,
                'attendance_date' => $today,
                'attendance' => [
                    $this->students[0]->id => ['status' => 'present'],
                ],
            ])
            ->assertStatus(302);

        // Teacher 1 attempting to view or submit for Section B (Teacher 2's section) -> 403 Forbidden
        $this->actingAs($this->teacher1)
            ->get("{$domain}/attendance/mark?section_id={$this->sectionB->id}")
            ->assertStatus(403);

        $this->actingAs($this->teacher1)
            ->post("{$domain}/attendance/mark", [
                'section_id' => $this->sectionB->id,
                'attendance_date' => $today,
                'attendance' => [
                    $this->students[0]->id => ['status' => 'present'],
                ],
            ])
            ->assertStatus(403);
    }

    /**
     * 4. Plan Feature & Permission Gate
     */
    public function test_plan_feature_gate_blocks_attendance_when_disabled(): void
    {
        $starterPlan = Plan::create([
            'name' => 'No Attendance Plan',
            'slug' => 'no-attendance',
            'price_monthly' => 0,
            'price_yearly' => 0,
            'max_students' => 50,
            'features' => ['attendance' => false, 'fees' => true],
            'is_active' => true,
        ]);

        $this->tenantA->update(['plan_id' => $starterPlan->id]);
        $this->adminA->flushPermissionCache();

        $domain = "http://{$this->tenantA->subdomain}.schoolsaas.test";

        $this->actingAs($this->adminA)
            ->get("{$domain}/attendance/mark")
            ->assertStatus(403);

        $this->actingAs($this->adminA)
            ->get("{$domain}/attendance/reports")
            ->assertStatus(403);
    }

    /**
     * 5. Monthly Register & Tenant Isolation
     */
    public function test_monthly_register_percentage_and_tenant_isolation(): void
    {
        $domainA = "http://{$this->tenantA->subdomain}.schoolsaas.test";
        $domainB = "http://{$this->tenantB->subdomain}.schoolsaas.test";

        $month = Carbon::today()->format('Y-m');
        $d1 = Carbon::today()->startOfMonth()->toDateString();
        $d2 = Carbon::today()->startOfMonth()->addDay()->toDateString();

        // Create 2 sessions in Tenant A: Student 0 is present 1 day, absent 1 day -> 50.0%
        $s1 = AttendanceSession::create([
            'tenant_id' => $this->tenantA->id,
            'academic_year_id' => $this->yearA->id,
            'school_class_id' => $this->classA->id,
            'section_id' => $this->sectionA->id,
            'attendance_date' => $d1,
            'taken_by' => $this->adminA->id,
            'submitted_at' => now(),
        ]);
        AttendanceRecord::create([
            'tenant_id' => $this->tenantA->id,
            'attendance_session_id' => $s1->id,
            'student_id' => $this->students[0]->id,
            'status' => 'present',
        ]);

        $s2 = AttendanceSession::create([
            'tenant_id' => $this->tenantA->id,
            'academic_year_id' => $this->yearA->id,
            'school_class_id' => $this->classA->id,
            'section_id' => $this->sectionA->id,
            'attendance_date' => $d2,
            'taken_by' => $this->adminA->id,
            'submitted_at' => now(),
        ]);
        AttendanceRecord::create([
            'tenant_id' => $this->tenantA->id,
            'attendance_session_id' => $s2->id,
            'student_id' => $this->students[0]->id,
            'status' => 'absent',
        ]);

        $res = $this->actingAs($this->adminA)
            ->get("{$domainA}/attendance/reports?section_id={$this->sectionA->id}&month={$month}");
        $res->assertStatus(200);
        $res->assertSee('50%');

        // Export CSV works
        $expRes = $this->actingAs($this->adminA)
            ->get("{$domainA}/attendance/reports/export?section_id={$this->sectionA->id}&month={$month}&format=csv");
        $expRes->assertStatus(200);
        $this->assertStringContainsString('50%', $expRes->streamedContent());

        // Tenant B admin cannot view Tenant A's section
        app()->forgetInstance('currentTenant');
        $provisioner = app(TenantRoleProvisioner::class);
        $provisioner->provisionDefaultRoles($this->tenantB);
        $adminBRole = Role::withoutGlobalScopes()->where('tenant_id', $this->tenantB->id)->where('slug', 'school_admin')->firstOrFail();
        $adminB = User::create([
            'tenant_id' => $this->tenantB->id,
            'name' => 'Maple Admin',
            'email' => 'admin@maple.test',
            'password' => Hash::make('Password@123'),
            'role' => 'school_admin',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $adminB->roles()->attach($adminBRole->id);

        $this->actingAs($adminB)
            ->get("{$domainB}/attendance/reports?section_id={$this->sectionA->id}&month={$month}")
            ->assertStatus(403);
    }
}
