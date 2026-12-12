<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\ClassSubjectAllocation;
use App\Models\Plan;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\SectionSubjectTeacher;
use App\Models\Subject;
use App\Models\TeacherWorkload;
use App\Models\Tenant;
use App\Models\TimetablePeriod;
use App\Models\TimetableSlot;
use App\Models\User;
use App\Services\Academics\AutoTimetableGeneratorService;
use App\Services\Rbac\TenantRoleProvisioner;
use Database\Seeders\PermissionCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AutoTimetableAndNavTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;
    protected User $admin;
    protected User $mathTeacher;
    protected User $englishTeacher;
    protected AcademicYear $year;
    protected SchoolClass $grade1;
    protected Section $sec1A;
    protected Section $sec1B;
    protected Subject $math;
    protected Subject $english;
    protected TimetablePeriod $p1;
    protected TimetablePeriod $breakPeriod;
    protected TimetablePeriod $p2;
    protected TimetablePeriod $p3;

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
                'features' => ['digital_classroom' => true, 'notices' => true, 'attendance' => true, 'fees' => true, 'sms_alerts' => true],
                'is_active' => true,
            ]
        );

        $this->tenant = Tenant::create([
            'school_name' => 'Sunrise Public School',
            'subdomain' => 'sunrise',
            'plan_id' => $plan->id,
            'status' => 'active',
            'trial_ends_at' => now()->addYear(),
        ]);

        $provisioner->provisionDefaultRoles($this->tenant);

        $adminRole = Role::where('tenant_id', $this->tenant->id)->where('slug', 'school_admin')->firstOrFail();
        $teacherRole = Role::where('tenant_id', $this->tenant->id)->where('slug', 'teacher')->firstOrFail();

        $this->admin = $this->makeUser('Admin', 'admin@sunrise.test', 'school_admin', $adminRole);
        $this->mathTeacher = $this->makeUser('Math Teacher', 'math@sunrise.test', 'teacher', $teacherRole);
        $this->englishTeacher = $this->makeUser('English Teacher', 'eng@sunrise.test', 'teacher', $teacherRole);

        $this->year = AcademicYear::create([
            'tenant_id' => $this->tenant->id,
            'name' => '2026-2027',
            'start_date' => '2026-04-01',
            'end_date' => '2027-03-31',
            'is_current' => true,
        ]);

        $this->grade1 = SchoolClass::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Grade 1',
            'numeric_order' => 1,
        ]);

        $this->sec1A = Section::create([
            'tenant_id' => $this->tenant->id,
            'school_class_id' => $this->grade1->id,
            'name' => 'A',
            'capacity' => 35,
        ]);

        $this->sec1B = Section::create([
            'tenant_id' => $this->tenant->id,
            'school_class_id' => $this->grade1->id,
            'name' => 'B',
            'capacity' => 35,
        ]);

        $this->math = Subject::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Mathematics',
            'code' => 'MATH-1',
            'type' => 'core',
            'color_hex' => '#2563EB',
        ]);

        $this->english = Subject::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'English',
            'code' => 'ENG-1',
            'type' => 'core',
            'color_hex' => '#059669',
        ]);

        $this->p1 = TimetablePeriod::create(['tenant_id' => $this->tenant->id, 'name' => 'Period 1', 'period_number' => 1, 'start_time' => '08:00:00', 'end_time' => '08:45:00', 'is_break' => false]);
        $this->breakPeriod = TimetablePeriod::create(['tenant_id' => $this->tenant->id, 'name' => 'Lunch Break', 'period_number' => 2, 'start_time' => '08:45:00', 'end_time' => '09:15:00', 'is_break' => true]);
        $this->p2 = TimetablePeriod::create(['tenant_id' => $this->tenant->id, 'name' => 'Period 2', 'period_number' => 3, 'start_time' => '09:15:00', 'end_time' => '10:00:00', 'is_break' => false]);
        $this->p3 = TimetablePeriod::create(['tenant_id' => $this->tenant->id, 'name' => 'Period 3', 'period_number' => 4, 'start_time' => '10:00:00', 'end_time' => '10:45:00', 'is_break' => false]);
    }

    protected function makeUser(string $name, string $email, string $roleSlug, Role $role): User
    {
        $user = User::create([
            'tenant_id' => $this->tenant->id,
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

    protected function urlFor(string $path): string
    {
        return "http://{$this->tenant->subdomain}.schoolsaas.test{$path}";
    }

    public function test_navigation_and_sub_tabs_render_cleanly_for_academics_pages(): void
    {
        $this->actingAs($this->admin)
            ->get($this->urlFor('/academics/subjects'))
            ->assertOk()
            ->assertSee('Subjects &amp; Teacher Mapping', false)
            ->assertSee('Class Timetable')
            ->assertSee('Teacher Live Status Matrix');

        $this->actingAs($this->admin)
            ->get($this->urlFor('/academics/timetable/classes'))
            ->assertOk()
            ->assertSee('Auto-Generate Timetable')
            ->assertSee('Teacher Workload Quotas');

        $this->actingAs($this->admin)
            ->get($this->urlFor('/academics/timetable/teachers-matrix'))
            ->assertOk()
            ->assertSee('Master Teacher Status Board');
    }

    public function test_subject_curriculum_and_section_teacher_mapping_persists(): void
    {
        $this->actingAs($this->admin)
            ->post($this->urlFor('/academics/subjects/curriculum'), [
                'academic_year_id' => $this->year->id,
                'school_class_id' => $this->grade1->id,
                'subjects' => [
                    $this->math->id => [
                        'enabled' => '1',
                        'periods_per_week' => 4,
                        'requires_double_period' => '0',
                        'teachers' => [
                            $this->sec1A->id => $this->mathTeacher->id,
                            $this->sec1B->id => $this->mathTeacher->id,
                        ],
                    ],
                ],
            ])->assertRedirect();

        $this->assertDatabaseHas('class_subject_allocations', [
            'tenant_id' => $this->tenant->id,
            'school_class_id' => $this->grade1->id,
            'subject_id' => $this->math->id,
            'periods_per_week' => 4,
        ]);

        $this->assertDatabaseHas('section_subject_teachers', [
            'tenant_id' => $this->tenant->id,
            'section_id' => $this->sec1A->id,
            'subject_id' => $this->math->id,
            'teacher_id' => $this->mathTeacher->id,
        ]);
    }

    public function test_auto_timetable_generator_avoids_double_booking_breaks_and_respects_daily_quota(): void
    {
        ClassSubjectAllocation::create([
            'tenant_id' => $this->tenant->id,
            'academic_year_id' => $this->year->id,
            'school_class_id' => $this->grade1->id,
            'subject_id' => $this->math->id,
            'periods_per_week' => 5,
        ]);

        SectionSubjectTeacher::create([
            'tenant_id' => $this->tenant->id,
            'academic_year_id' => $this->year->id,
            'school_class_id' => $this->grade1->id,
            'section_id' => $this->sec1A->id,
            'subject_id' => $this->math->id,
            'teacher_id' => $this->mathTeacher->id,
        ]);

        SectionSubjectTeacher::create([
            'tenant_id' => $this->tenant->id,
            'academic_year_id' => $this->year->id,
            'school_class_id' => $this->grade1->id,
            'section_id' => $this->sec1B->id,
            'subject_id' => $this->math->id,
            'teacher_id' => $this->mathTeacher->id,
        ]);

        TeacherWorkload::create([
            'tenant_id' => $this->tenant->id,
            'teacher_id' => $this->mathTeacher->id,
            'max_periods_per_day' => 2,
            'max_periods_per_week' => 15,
        ]);

        /** @var AutoTimetableGeneratorService $generator */
        $generator = app(AutoTimetableGeneratorService::class);
        $result = $generator->generateForScope($this->tenant, $this->year->id, null, [1, 2, 3, 4, 5], true, $this->grade1->id);

        $this->assertEquals(10, $result['created_count']);
        $this->assertEquals(10, $result['assigned_count']);
        $this->assertEquals(0, $result['unassigned_count']);

        // Zero break-period placements
        $this->assertEquals(0, TimetableSlot::where('tenant_id', $this->tenant->id)->where('timetable_period_id', $this->breakPeriod->id)->count());

        // Zero teacher double-bookings & max_periods_per_day <= 2
        $slots = TimetableSlot::where('tenant_id', $this->tenant->id)->where('teacher_id', $this->mathTeacher->id)->get();
        $byDayPeriod = $slots->groupBy(fn ($s) => $s->day_of_week . ':' . $s->timetable_period_id);
        $this->assertTrue($byDayPeriod->every(fn ($group) => $group->count() === 1));

        $byDay = $slots->groupBy('day_of_week');
        $this->assertTrue($byDay->every(fn ($group) => $group->count() <= 2));
    }

    public function test_quota_overflow_creates_unassigned_slots_and_reports_conflicts(): void
    {
        ClassSubjectAllocation::create([
            'tenant_id' => $this->tenant->id,
            'academic_year_id' => $this->year->id,
            'school_class_id' => $this->grade1->id,
            'subject_id' => $this->math->id,
            'periods_per_week' => 5,
        ]);

        SectionSubjectTeacher::create([
            'tenant_id' => $this->tenant->id,
            'academic_year_id' => $this->year->id,
            'school_class_id' => $this->grade1->id,
            'section_id' => $this->sec1A->id,
            'subject_id' => $this->math->id,
            'teacher_id' => $this->mathTeacher->id,
        ]);

        TeacherWorkload::create([
            'tenant_id' => $this->tenant->id,
            'teacher_id' => $this->mathTeacher->id,
            'max_periods_per_day' => 3,
            'max_periods_per_week' => 3,
        ]);

        /** @var AutoTimetableGeneratorService $generator */
        $generator = app(AutoTimetableGeneratorService::class);
        $result = $generator->generateForScope($this->tenant, $this->year->id, $this->sec1A->id, [1, 2, 3, 4, 5], true);

        $this->assertEquals(5, $result['created_count']);
        $this->assertEquals(3, $result['assigned_count']);
        $this->assertEquals(2, $result['unassigned_count']);
        $this->assertCount(2, $result['conflicts']);
        $this->assertEquals(2, TimetableSlot::where('tenant_id', $this->tenant->id)->whereNull('teacher_id')->count());
    }

    public function test_inline_slot_edit_enforces_conflict_check_and_allows_free_teacher(): void
    {
        $slotA = TimetableSlot::create([
            'tenant_id' => $this->tenant->id,
            'academic_year_id' => $this->year->id,
            'school_class_id' => $this->grade1->id,
            'section_id' => $this->sec1A->id,
            'day_of_week' => 1,
            'timetable_period_id' => $this->p1->id,
            'subject_id' => $this->math->id,
            'teacher_id' => $this->mathTeacher->id,
        ]);

        $slotB = TimetableSlot::create([
            'tenant_id' => $this->tenant->id,
            'academic_year_id' => $this->year->id,
            'school_class_id' => $this->grade1->id,
            'section_id' => $this->sec1B->id,
            'day_of_week' => 1,
            'timetable_period_id' => $this->p1->id,
            'subject_id' => $this->english->id,
            'teacher_id' => null,
        ]);

        // Assigning mathTeacher (already busy in slotA) to slotB returns 422
        $this->actingAs($this->admin)
            ->putJson($this->urlFor("/academics/timetable/slots/{$slotB->id}"), [
                'subject_id' => $this->math->id,
                'teacher_id' => $this->mathTeacher->id,
                'room_number' => '101',
            ])->assertStatus(422)
            ->assertJsonValidationErrors('teacher_id');

        // Assigning free englishTeacher succeeds
        $this->actingAs($this->admin)
            ->put($this->urlFor("/academics/timetable/slots/{$slotB->id}"), [
                'subject_id' => $this->english->id,
                'teacher_id' => $this->englishTeacher->id,
                'room_number' => '102',
            ])->assertRedirect();

        $slotB->refresh();
        $this->assertEquals($this->englishTeacher->id, $slotB->teacher_id);
        $this->assertEquals('102', $slotB->room_number);
    }
}
