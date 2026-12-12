<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\Plan;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\SectionSubjectTeacher;
use App\Models\Student;
use App\Models\Subject;
use App\Models\TeacherLeave;
use App\Models\Tenant;
use App\Models\TimetablePeriod;
use App\Models\TimetableSlot;
use App\Models\User;
use App\Notifications\TeacherSubstitutionAssignedNotification;
use App\Services\Academics\TimetableSubstitutionService;
use App\Services\Rbac\TenantRoleProvisioner;
use Database\Seeders\PermissionCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class TimetableAndProxyTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenantA;
    protected Tenant $tenantB;
    protected User $adminA;
    protected User $adminB;
    protected User $teacherAbsent;
    protected User $teacherBusy;
    protected User $teacherLeave;
    protected User $teacherMathQualified;
    protected User $teacherEnglishOnly;
    protected User $studentUserA;
    protected AcademicYear $yearA;
    protected SchoolClass $classA;
    protected Section $sectionA;
    protected Section $sectionB;
    protected Subject $math;
    protected Subject $english;
    protected TimetablePeriod $period1;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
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
            'school_name' => 'Oakridge High',
            'subdomain' => 'oakridge',
            'plan_id' => $plan->id,
            'status' => 'active',
            'trial_ends_at' => now()->addYear(),
        ]);

        $this->tenantB = Tenant::create([
            'school_name' => 'Pinewood High',
            'subdomain' => 'pinewood',
            'plan_id' => $plan->id,
            'status' => 'active',
            'trial_ends_at' => now()->addYear(),
        ]);

        $provisioner->provisionDefaultRoles($this->tenantA);
        $provisioner->provisionDefaultRoles($this->tenantB);

        $adminRoleA = Role::where('tenant_id', $this->tenantA->id)->where('slug', 'school_admin')->firstOrFail();
        $teacherRoleA = Role::where('tenant_id', $this->tenantA->id)->where('slug', 'teacher')->firstOrFail();
        $studentRoleA = Role::where('tenant_id', $this->tenantA->id)->where('slug', 'student')->firstOrFail();
        $adminRoleB = Role::where('tenant_id', $this->tenantB->id)->where('slug', 'school_admin')->firstOrFail();

        $this->adminA = $this->makeUser($this->tenantA, 'Admin A', 'admin@oak.test', 'school_admin', $adminRoleA);
        $this->adminB = $this->makeUser($this->tenantB, 'Admin B', 'admin@pine.test', 'school_admin', $adminRoleB);

        $this->teacherAbsent = $this->makeUser($this->tenantA, 'Absent Teacher', 'absent@oak.test', 'teacher', $teacherRoleA);
        $this->teacherBusy = $this->makeUser($this->tenantA, 'Busy Teacher', 'busy@oak.test', 'teacher', $teacherRoleA);
        $this->teacherLeave = $this->makeUser($this->tenantA, 'OnLeave Teacher', 'leave@oak.test', 'teacher', $teacherRoleA);
        $this->teacherMathQualified = $this->makeUser($this->tenantA, 'Math Qualified', 'math@oak.test', 'teacher', $teacherRoleA);
        $this->teacherEnglishOnly = $this->makeUser($this->tenantA, 'English Only', 'eng@oak.test', 'teacher', $teacherRoleA);

        $this->yearA = AcademicYear::create([
            'tenant_id' => $this->tenantA->id,
            'name' => '2026-2027',
            'start_date' => '2026-04-01',
            'end_date' => '2027-03-31',
            'is_current' => true,
        ]);

        $this->classA = SchoolClass::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Grade 8',
            'numeric_order' => 8,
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
            'code' => 'MATH-8',
            'type' => 'core',
        ]);

        $this->english = Subject::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'English',
            'code' => 'ENG-8',
            'type' => 'core',
        ]);

        $this->period1 = TimetablePeriod::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Period 1',
            'period_number' => 1,
            'start_time' => '08:30:00',
            'end_time' => '09:15:00',
            'is_break' => false,
        ]);

        $this->studentUserA = $this->makeUser($this->tenantA, 'Student A', 'student@oak.test', 'student', $studentRoleA);
        $student = Student::create([
            'tenant_id' => $this->tenantA->id,
            'user_id' => $this->studentUserA->id,
            'admission_number' => 'OAK-101',
            'first_name' => 'Student',
            'last_name' => 'A',
            'gender' => 'male',
            'dob' => '2013-01-01',
            'admission_date' => '2026-04-01',
            'status' => 'active',
        ]);

        Enrollment::create([
            'tenant_id' => $this->tenantA->id,
            'student_id' => $student->id,
            'academic_year_id' => $this->yearA->id,
            'school_class_id' => $this->classA->id,
            'section_id' => $this->sectionA->id,
            'roll_number' => '1',
            'status' => 'active',
        ]);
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

    public function test_teacher_double_booking_across_sections_is_blocked_by_validation(): void
    {
        // Assign teacherAbsent to Section A, Monday, Period 1
        $this->actingAs($this->adminA)
            ->post($this->tenantUrl($this->tenantA, '/academics/timetable/slots'), [
                'academic_year_id' => $this->yearA->id,
                'section_id' => $this->sectionA->id,
                'day_of_week' => 1,
                'timetable_period_id' => $this->period1->id,
                'subject_id' => $this->math->id,
                'teacher_id' => $this->teacherAbsent->id,
            ])->assertRedirect();

        // Attempt to assign the exact same teacher to Section B, Monday, Period 1
        $this->actingAs($this->adminA)
            ->post($this->tenantUrl($this->tenantA, '/academics/timetable/slots'), [
                'academic_year_id' => $this->yearA->id,
                'section_id' => $this->sectionB->id,
                'day_of_week' => 1,
                'timetable_period_id' => $this->period1->id,
                'subject_id' => $this->math->id,
                'teacher_id' => $this->teacherAbsent->id,
            ])->assertSessionHasErrors('teacher_id');

        $this->assertEquals(1, TimetableSlot::where('tenant_id', $this->tenantA->id)->count());
    }

    public function test_find_available_teachers_excludes_busy_and_on_leave_and_prioritizes_same_subject(): void
    {
        $monday = now()->next('Monday');

        // teacherAbsent teaches Section A on Monday Period 1
        TimetableSlot::create([
            'tenant_id' => $this->tenantA->id,
            'academic_year_id' => $this->yearA->id,
            'school_class_id' => $this->classA->id,
            'section_id' => $this->sectionA->id,
            'day_of_week' => 1,
            'timetable_period_id' => $this->period1->id,
            'subject_id' => $this->math->id,
            'teacher_id' => $this->teacherAbsent->id,
        ]);

        // teacherBusy teaches Section B on Monday Period 1
        TimetableSlot::create([
            'tenant_id' => $this->tenantA->id,
            'academic_year_id' => $this->yearA->id,
            'school_class_id' => $this->classA->id,
            'section_id' => $this->sectionB->id,
            'day_of_week' => 1,
            'timetable_period_id' => $this->period1->id,
            'subject_id' => $this->english->id,
            'teacher_id' => $this->teacherBusy->id,
        ]);

        // Mark teacherAbsent and teacherLeave on approved leave on Monday
        TeacherLeave::create([
            'tenant_id' => $this->tenantA->id,
            'teacher_id' => $this->teacherAbsent->id,
            'leave_date' => $monday->toDateString(),
            'status' => 'approved',
        ]);
        TeacherLeave::create([
            'tenant_id' => $this->tenantA->id,
            'teacher_id' => $this->teacherLeave->id,
            'leave_date' => $monday->toDateString(),
            'status' => 'approved',
        ]);

        // Qualify teacherMathQualified for Math in Section B
        SectionSubjectTeacher::create([
            'tenant_id' => $this->tenantA->id,
            'academic_year_id' => $this->yearA->id,
            'school_class_id' => $this->classA->id,
            'section_id' => $this->sectionB->id,
            'subject_id' => $this->math->id,
            'teacher_id' => $this->teacherMathQualified->id,
        ]);

        /** @var TimetableSubstitutionService $service */
        $service = app(TimetableSubstitutionService::class);
        $available = $service->findAvailableTeachers(
            $this->tenantA->id,
            $monday,
            $this->period1->id,
            $this->math->id,
            $this->classA->id,
            $this->yearA->id
        );

        $availableIds = $available->pluck('id')->all();

        $this->assertNotContains($this->teacherAbsent->id, $availableIds);
        $this->assertNotContains($this->teacherLeave->id, $availableIds);
        $this->assertNotContains($this->teacherBusy->id, $availableIds);
        $this->assertContains($this->teacherMathQualified->id, $availableIds);
        $this->assertContains($this->teacherEnglishOnly->id, $availableIds);

        // Math-qualified teacher must be ranked #1 ahead of English-only teacher
        $this->assertEquals($this->teacherMathQualified->id, $available->first()->id);
    }

    public function test_publishing_substitution_updates_daily_schedules_without_altering_master_slot(): void
    {
        $today = now();
        $dayOfWeek = $today->dayOfWeekIso;

        $slot = TimetableSlot::create([
            'tenant_id' => $this->tenantA->id,
            'academic_year_id' => $this->yearA->id,
            'school_class_id' => $this->classA->id,
            'section_id' => $this->sectionA->id,
            'day_of_week' => $dayOfWeek,
            'timetable_period_id' => $this->period1->id,
            'subject_id' => $this->math->id,
            'teacher_id' => $this->teacherAbsent->id,
        ]);

        TeacherLeave::create([
            'tenant_id' => $this->tenantA->id,
            'teacher_id' => $this->teacherAbsent->id,
            'leave_date' => $today->toDateString(),
            'status' => 'approved',
        ]);

        $this->actingAs($this->adminA)
            ->post($this->tenantUrl($this->tenantA, '/academics/substitutions/publish'), [
                'substitution_date' => $today->toDateString(),
                'assignments' => [
                    [
                        'timetable_slot_id' => $slot->id,
                        'substitute_teacher_id' => $this->teacherMathQualified->id,
                        'notes' => 'Cover algebra lesson',
                    ],
                ],
            ])->assertRedirect();

        // Master weekly slot teacher_id must remain unchanged
        $slot->refresh();
        $this->assertEquals($this->teacherAbsent->id, $slot->teacher_id);

        // Substitute teacher notified
        Notification::assertSentTo($this->teacherMathQualified, TeacherSubstitutionAssignedNotification::class);

        // Substitute teacher's daily schedule shows the proxy class
        /** @var TimetableSubstitutionService $service */
        $service = app(TimetableSubstitutionService::class);
        $subSchedule = $service->getDailyScheduleForTeacher($this->tenantA->id, $this->teacherMathQualified, $today);
        $this->assertCount(1, $subSchedule);
        $this->assertTrue($subSchedule->first()->is_proxy);

        // Student's Today's Schedule widget renders the proxy teacher
        $this->actingAs($this->studentUserA)
            ->get($this->tenantUrl($this->tenantA, '/portal/student'))
            ->assertOk()
            ->assertSee('Math Qualified')
            ->assertSee('Proxy Teacher');
    }

    public function test_strict_tenant_isolation_across_timetable_leaves_and_substitutions(): void
    {
        $slot = TimetableSlot::create([
            'tenant_id' => $this->tenantA->id,
            'academic_year_id' => $this->yearA->id,
            'school_class_id' => $this->classA->id,
            'section_id' => $this->sectionA->id,
            'day_of_week' => 1,
            'timetable_period_id' => $this->period1->id,
            'subject_id' => $this->math->id,
            'teacher_id' => $this->teacherAbsent->id,
        ]);

        $leave = TeacherLeave::create([
            'tenant_id' => $this->tenantA->id,
            'teacher_id' => $this->teacherAbsent->id,
            'leave_date' => now()->toDateString(),
            'status' => 'approved',
        ]);

        // Tenant B admin cannot delete Tenant A's slot or cancel Tenant A's leave (BelongsToTenant scopes -> 404)
        $this->actingAs($this->adminB)
            ->delete($this->tenantUrl($this->tenantB, "/academics/timetable/slots/{$slot->id}"))
            ->assertNotFound();

        $this->actingAs($this->adminB)
            ->delete($this->tenantUrl($this->tenantB, "/academics/substitutions/leave/{$leave->id}"))
            ->assertNotFound();

        // Tenant B admin cannot publish a substitution referencing Tenant A's slot
        $this->actingAs($this->adminB)
            ->post($this->tenantUrl($this->tenantB, '/academics/substitutions/publish'), [
                'substitution_date' => now()->toDateString(),
                'assignments' => [
                    [
                        'timetable_slot_id' => $slot->id,
                        'substitute_teacher_id' => $this->adminB->id,
                    ],
                ],
            ])->assertSessionHasErrors('assignments.0.timetable_slot_id');
    }
}
