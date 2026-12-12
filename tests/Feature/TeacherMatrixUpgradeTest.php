<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Plan;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Subject;
use App\Models\TeacherLeave;
use App\Models\TeacherSubstitution;
use App\Models\TeacherWorkload;
use App\Models\Tenant;
use App\Models\TimetablePeriod;
use App\Models\TimetableSlot;
use App\Models\User;
use App\Services\Academics\TimetableSubstitutionService;
use App\Services\Rbac\TenantRoleProvisioner;
use Database\Seeders\PermissionCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TeacherMatrixUpgradeTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenantA;
    protected Tenant $tenantB;
    protected User $adminA;
    protected User $adminB;
    protected User $teacher1;
    protected User $teacher2;
    protected User $teacherUnassigned;
    protected AcademicYear $yearA;
    protected SchoolClass $classA;
    protected Section $sectionA;
    protected Section $sectionB;
    protected Subject $math;
    protected Subject $physics;
    protected TimetablePeriod $p1;
    protected TimetablePeriod $p2;
    protected TimetablePeriod $p3;
    protected TimetablePeriod $p4;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionCatalogSeeder::class);
        $provisioner = app(TenantRoleProvisioner::class);

        $plan = Plan::firstOrCreate(
            ['slug' => 'enterprise'],
            [
                'name' => 'Enterprise',
                'price_monthly' => 10000,
                'price_yearly' => 100000,
                'max_students' => 500,
                'features' => ['digital_classroom' => true, 'notices' => true],
                'is_active' => true,
            ]
        );

        $this->tenantA = Tenant::create([
            'school_name' => 'Matrix High',
            'subdomain' => 'matrix',
            'plan_id' => $plan->id,
            'status' => 'active',
            'trial_ends_at' => now()->addYear(),
        ]);

        $this->tenantB = Tenant::create([
            'school_name' => 'Other High',
            'subdomain' => 'other',
            'plan_id' => $plan->id,
            'status' => 'active',
            'trial_ends_at' => now()->addYear(),
        ]);

        $provisioner->provisionDefaultRoles($this->tenantA);
        $provisioner->provisionDefaultRoles($this->tenantB);

        $adminRoleA = Role::where('tenant_id', $this->tenantA->id)->where('slug', 'school_admin')->firstOrFail();
        $teacherRoleA = Role::where('tenant_id', $this->tenantA->id)->where('slug', 'teacher')->firstOrFail();
        $adminRoleB = Role::where('tenant_id', $this->tenantB->id)->where('slug', 'school_admin')->firstOrFail();

        $this->adminA = $this->makeUser($this->tenantA, 'Admin A', 'admin@matrix.test', 'school_admin', $adminRoleA);
        $this->adminB = $this->makeUser($this->tenantB, 'Admin B', 'admin@other.test', 'school_admin', $adminRoleB);
        $this->teacher1 = $this->makeUser($this->tenantA, 'Teacher One', 't1@matrix.test', 'teacher', $teacherRoleA);
        $this->teacher2 = $this->makeUser($this->tenantA, 'Teacher Two', 't2@matrix.test', 'teacher', $teacherRoleA);
        $this->teacherUnassigned = $this->makeUser($this->tenantA, 'Teacher Idle', 'idle@matrix.test', 'teacher', $teacherRoleA);

        $this->yearA = AcademicYear::create([
            'tenant_id' => $this->tenantA->id,
            'name' => '2026-2027',
            'start_date' => '2026-04-01',
            'end_date' => '2027-03-31',
            'is_current' => true,
        ]);

        $this->classA = SchoolClass::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Grade 10',
            'numeric_order' => 10,
        ]);

        $this->sectionA = Section::create([
            'tenant_id' => $this->tenantA->id,
            'school_class_id' => $this->classA->id,
            'name' => 'A',
            'capacity' => 40,
        ]);

        $this->sectionB = Section::create([
            'tenant_id' => $this->tenantA->id,
            'school_class_id' => $this->classA->id,
            'name' => 'B',
            'capacity' => 40,
        ]);

        $this->math = Subject::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Mathematics',
            'code' => 'M-10',
            'type' => 'core',
        ]);

        $this->physics = Subject::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Physics',
            'code' => 'P-10',
            'type' => 'core',
        ]);

        $this->p1 = TimetablePeriod::create(['tenant_id' => $this->tenantA->id, 'name' => 'Period 1', 'period_number' => 1, 'start_time' => '08:00:00', 'end_time' => '08:45:00']);
        $this->p2 = TimetablePeriod::create(['tenant_id' => $this->tenantA->id, 'name' => 'Period 2', 'period_number' => 2, 'start_time' => '08:45:00', 'end_time' => '09:30:00']);
        $this->p3 = TimetablePeriod::create(['tenant_id' => $this->tenantA->id, 'name' => 'Period 3', 'period_number' => 3, 'start_time' => '09:45:00', 'end_time' => '10:30:00']);
        $this->p4 = TimetablePeriod::create(['tenant_id' => $this->tenantA->id, 'name' => 'Period 4', 'period_number' => 4, 'start_time' => '10:30:00', 'end_time' => '11:15:00']);
    }

    protected function makeUser(Tenant $tenant, string $name, string $email, string $roleSlug, Role $role): User
    {
        $user = User::create([
            'tenant_id' => $tenant->id,
            'name' => $name,
            'email' => $email,
            'password' => Hash::make('password'),
            'role' => $roleSlug,
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $user->roles()->attach($role->id);

        return $user;
    }

    protected function tenantUrl(Tenant $tenant, string $path): string
    {
        return "http://{$tenant->subdomain}.schoolsaas.test{$path}";
    }

    public function test_unassigned_null_teacher_slots_succeed_while_non_null_double_booking_fails_validation(): void
    {
        // Two different sections on Monday Period 1 both saved with teacher_id = null (vacant slots)
        $this->actingAs($this->adminA)
            ->post($this->tenantUrl($this->tenantA, '/academics/timetable/slots'), [
                'academic_year_id' => $this->yearA->id,
                'section_id' => $this->sectionA->id,
                'day_of_week' => 1,
                'timetable_period_id' => $this->p1->id,
                'subject_id' => $this->math->id,
                'teacher_id' => '',
            ])->assertRedirect();

        $this->actingAs($this->adminA)
            ->post($this->tenantUrl($this->tenantA, '/academics/timetable/slots'), [
                'academic_year_id' => $this->yearA->id,
                'section_id' => $this->sectionB->id,
                'day_of_week' => 1,
                'timetable_period_id' => $this->p1->id,
                'subject_id' => $this->physics->id,
                'teacher_id' => null,
            ])->assertRedirect();

        /** @var TimetableSubstitutionService $service */
        $service = app(TimetableSubstitutionService::class);
        $matrix = $service->getTeacherDailyMatrix($this->tenantA->id, now()->next('Monday'), $this->yearA->id);

        $this->assertCount(2, $matrix['unassigned_slots']);
        $this->assertEquals(2, $matrix['kpis']['unassigned_slots_count']);

        // Non-null double-booking on Period 2 must fail validation (422 for JSON / validation errors for form)
        $this->actingAs($this->adminA)
            ->postJson($this->tenantUrl($this->tenantA, '/academics/timetable/slots'), [
                'academic_year_id' => $this->yearA->id,
                'section_id' => $this->sectionA->id,
                'day_of_week' => 1,
                'timetable_period_id' => $this->p2->id,
                'subject_id' => $this->math->id,
                'teacher_id' => $this->teacher1->id,
            ])->assertRedirect();

        $this->actingAs($this->adminA)
            ->postJson($this->tenantUrl($this->tenantA, '/academics/timetable/slots'), [
                'academic_year_id' => $this->yearA->id,
                'section_id' => $this->sectionB->id,
                'day_of_week' => 1,
                'timetable_period_id' => $this->p2->id,
                'subject_id' => $this->math->id,
                'teacher_id' => $this->teacher1->id,
            ])->assertStatus(422)
            ->assertJsonValidationErrors('teacher_id');
    }

    public function test_teacher_daily_matrix_classifies_assigned_free_proxy_on_leave_and_unassigned_teachers(): void
    {
        $monday = now()->next('Monday');

        // teacher1 teaches Section A Period 1, and is on full-day leave (so slot is uncovered, and teacher1 is on_leave)
        $slotP1 = TimetableSlot::create([
            'tenant_id' => $this->tenantA->id,
            'academic_year_id' => $this->yearA->id,
            'school_class_id' => $this->classA->id,
            'section_id' => $this->sectionA->id,
            'day_of_week' => 1,
            'timetable_period_id' => $this->p1->id,
            'subject_id' => $this->math->id,
            'teacher_id' => $this->teacher1->id,
        ]);

        // teacher2 teaches Section A Period 2, and is proxy_covering teacher1's Period 1
        TimetableSlot::create([
            'tenant_id' => $this->tenantA->id,
            'academic_year_id' => $this->yearA->id,
            'school_class_id' => $this->classA->id,
            'section_id' => $this->sectionA->id,
            'day_of_week' => 1,
            'timetable_period_id' => $this->p2->id,
            'subject_id' => $this->physics->id,
            'teacher_id' => $this->teacher2->id,
        ]);

        TeacherLeave::create([
            'tenant_id' => $this->tenantA->id,
            'teacher_id' => $this->teacher1->id,
            'leave_date' => $monday->toDateString(),
            'leave_type' => 'full_day',
            'status' => 'approved',
        ]);

        TeacherSubstitution::create([
            'tenant_id' => $this->tenantA->id,
            'timetable_slot_id' => $slotP1->id,
            'substitution_date' => $monday->toDateString(),
            'absent_teacher_id' => $this->teacher1->id,
            'substitute_teacher_id' => $this->teacher2->id,
            'assigned_by' => $this->adminA->id,
        ]);

        /** @var TimetableSubstitutionService $service */
        $service = app(TimetableSubstitutionService::class);
        $matrix = $service->getTeacherDailyMatrix($this->tenantA->id, $monday, $this->yearA->id);

        $rowsById = collect($matrix['rows'])->keyBy(fn ($r) => $r['teacher']->id);

        // teacher1 is on_leave across all periods
        $this->assertEquals('on_leave', $rowsById[$this->teacher1->id]['cells'][$this->p1->id]['status']);
        $this->assertEquals('on_leave', $rowsById[$this->teacher1->id]['cells'][$this->p4->id]['status']);

        // teacher2: P1 = proxy_covering, P2 = assigned, P3 = free
        $this->assertEquals('proxy_covering', $rowsById[$this->teacher2->id]['cells'][$this->p1->id]['status']);
        $this->assertEquals('assigned', $rowsById[$this->teacher2->id]['cells'][$this->p2->id]['status']);
        $this->assertEquals('free', $rowsById[$this->teacher2->id]['cells'][$this->p3->id]['status']);
        $this->assertEquals(2, $rowsById[$this->teacher2->id]['assigned_periods_today']);
        $this->assertEquals(2, $rowsById[$this->teacher2->id]['free_periods_today']);

        // teacherUnassigned has 0 weekly periods
        $this->assertTrue($rowsById[$this->teacherUnassigned->id]['is_unassigned_teacher']);
        $this->assertEquals(1, $matrix['kpis']['unassigned_teachers_count']);
    }

    public function test_half_day_leave_only_marks_affected_half_on_leave(): void
    {
        $monday = now()->next('Monday');

        // teacher1 has a slot in P3 (second half)
        TimetableSlot::create([
            'tenant_id' => $this->tenantA->id,
            'academic_year_id' => $this->yearA->id,
            'school_class_id' => $this->classA->id,
            'section_id' => $this->sectionA->id,
            'day_of_week' => 1,
            'timetable_period_id' => $this->p3->id,
            'subject_id' => $this->math->id,
            'teacher_id' => $this->teacher1->id,
        ]);

        // teacher1 takes first_half leave (P1 & P2)
        TeacherLeave::create([
            'tenant_id' => $this->tenantA->id,
            'teacher_id' => $this->teacher1->id,
            'leave_date' => $monday->toDateString(),
            'leave_type' => 'first_half',
            'status' => 'approved',
        ]);

        /** @var TimetableSubstitutionService $service */
        $service = app(TimetableSubstitutionService::class);
        $matrix = $service->getTeacherDailyMatrix($this->tenantA->id, $monday, $this->yearA->id);

        $row1 = collect($matrix['rows'])->firstWhere(fn ($r) => $r['teacher']->id === $this->teacher1->id);

        $this->assertEquals('on_leave', $row1['cells'][$this->p1->id]['status']);
        $this->assertEquals('on_leave', $row1['cells'][$this->p2->id]['status']);
        $this->assertEquals('assigned', $row1['cells'][$this->p3->id]['status']);
        $this->assertEquals('free', $row1['cells'][$this->p4->id]['status']);
    }

    public function test_tenant_isolation_across_teacher_workloads_and_matrix(): void
    {
        TeacherWorkload::create([
            'tenant_id' => $this->tenantA->id,
            'teacher_id' => $this->teacher1->id,
            'employee_code' => 'MAT-01',
            'designation' => 'PGT Math',
            'max_periods_per_day' => 5,
            'max_periods_per_week' => 25,
            'qualified_subject_ids' => [$this->math->id],
        ]);

        // Tenant B matrix must not include any Tenant A teachers or workloads
        /** @var TimetableSubstitutionService $service */
        $service = app(TimetableSubstitutionService::class);
        $matrixB = $service->getTeacherDailyMatrix($this->tenantB->id, now());

        $this->assertEquals(0, $matrixB['kpis']['total_teachers']);
        $this->assertEmpty($matrixB['rows']);

        // Tenant B admin cannot save workload for Tenant A's teacher
        $this->actingAs($this->adminB)
            ->post($this->tenantUrl($this->tenantB, '/academics/timetable/workloads'), [
                'workloads' => [
                    [
                        'teacher_id' => $this->teacher1->id,
                        'max_periods_per_day' => 4,
                        'max_periods_per_week' => 20,
                    ],
                ],
            ])->assertSessionHasErrors('workloads.0.teacher_id');
    }
}
