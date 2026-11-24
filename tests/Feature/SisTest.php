<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Guardian;
use App\Models\Plan;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SisTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PlanSeeder::class);
    }

    public function test_only_one_academic_year_can_have_is_current_true_per_tenant(): void
    {
        $plan = Plan::first();

        $tenantA = Tenant::create([
            'plan_id' => $plan->id,
            'school_name' => 'School A',
            'subdomain' => 'school-a',
            'status' => 'trial',
            'trial_ends_at' => now()->addDays(30),
        ]);

        $tenantB = Tenant::create([
            'plan_id' => $plan->id,
            'school_name' => 'School B',
            'subdomain' => 'school-b',
            'status' => 'trial',
            'trial_ends_at' => now()->addDays(30),
        ]);

        // Tenant A: Year 1
        $year1 = AcademicYear::create([
            'tenant_id' => $tenantA->id,
            'name' => '2024-2025',
            'start_date' => '2024-04-01',
            'end_date' => '2025-03-31',
            'is_current' => true,
        ]);

        $this->assertTrue($year1->fresh()->is_current);

        // Tenant A: Year 2 marked as current
        $year2 = AcademicYear::create([
            'tenant_id' => $tenantA->id,
            'name' => '2025-2026',
            'start_date' => '2025-04-01',
            'end_date' => '2026-03-31',
            'is_current' => true,
        ]);

        // Year 1 must automatically become false, and Year 2 true
        $this->assertFalse($year1->fresh()->is_current);
        $this->assertTrue($year2->fresh()->is_current);

        // Tenant B: Year B marked as current
        $yearB = AcademicYear::create([
            'tenant_id' => $tenantB->id,
            'name' => '2025-2026 B',
            'start_date' => '2025-04-01',
            'end_date' => '2026-03-31',
            'is_current' => true,
        ]);

        // Tenant B's current year must not alter Tenant A's Year 2
        $this->assertTrue($yearB->fresh()->is_current);
        $this->assertTrue($year2->fresh()->is_current);
    }

    public function test_admitting_two_students_with_the_same_guardian_phone_links_both_to_the_same_guardian_record(): void
    {
        $plan = Plan::first();

        $tenant = Tenant::create([
            'plan_id' => $plan->id,
            'school_name' => 'St. Xavier Academy',
            'subdomain' => 'stxavier',
            'status' => 'trial',
            'trial_ends_at' => now()->addDays(30),
        ]);

        $admin = User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Fr. Francis',
            'email' => 'admin@stxavier.test',
            'password' => Hash::make('Password123!'),
            'role' => 'school_admin',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);

        $year = AcademicYear::create([
            'tenant_id' => $tenant->id,
            'name' => '2026-2027',
            'start_date' => '2026-04-01',
            'end_date' => '2027-03-31',
            'is_current' => true,
        ]);

        $class = SchoolClass::create([
            'tenant_id' => $tenant->id,
            'name' => 'Grade 5',
            'numeric_order' => 5,
        ]);

        $section = Section::create([
            'tenant_id' => $tenant->id,
            'school_class_id' => $class->id,
            'name' => 'A',
            'capacity' => 40,
        ]);

        // 1. Admit Student 1 (Aarav Sharma)
        $response1 = $this->actingAs($admin)->post('http://stxavier.schoolsaas.test/students', [
            'admission_number' => 'ADM-001',
            'first_name' => 'Aarav',
            'last_name' => 'Sharma',
            'dob' => '2015-05-12',
            'gender' => 'male',
            'blood_group' => 'B+',
            'admission_date' => '2026-04-10',
            'school_class_id' => $class->id,
            'section_id' => $section->id,
            'roll_number' => '01',
            'guardian_phone' => '+919876543210',
            'guardian_name' => 'Ramesh Sharma',
            'guardian_relationship' => 'father',
            'guardian_email' => 'ramesh.sharma@test.com',
        ]);

        $response1->assertRedirect();
        $student1 = Student::where('admission_number', 'ADM-001')->first();
        $this->assertNotNull($student1);

        // 2. Admit Student 2 (Ananya Sharma — Sibling with same phone number)
        $response2 = $this->actingAs($admin)->post('http://stxavier.schoolsaas.test/students', [
            'admission_number' => 'ADM-002',
            'first_name' => 'Ananya',
            'last_name' => 'Sharma',
            'dob' => '2017-08-20',
            'gender' => 'female',
            'blood_group' => 'B+',
            'admission_date' => '2026-04-10',
            'school_class_id' => $class->id,
            'section_id' => $section->id,
            'roll_number' => '02',
            'guardian_phone' => '+919876543210', // Same phone number!
            'guardian_name' => 'Ramesh Sharma',
            'guardian_relationship' => 'father',
        ]);

        $response2->assertRedirect();
        $student2 = Student::where('admission_number', 'ADM-002')->first();
        $this->assertNotNull($student2);

        // Verify deduplication: exactly 1 guardian record exists
        $guardians = Guardian::where('phone', '+919876543210')->get();
        $this->assertCount(1, $guardians);
        $guardian = $guardians->first();

        // Verify both students are linked to this single guardian
        $this->assertTrue($student1->guardians->contains($guardian));
        $this->assertTrue($student2->guardians->contains($guardian));

        // Verify sibling helper detects them
        $this->assertTrue($student1->siblings()->contains('id', $student2->id));
        $this->assertTrue($student2->siblings()->contains('id', $student1->id));
    }

    public function test_duplicate_admission_number_is_blocked_within_same_tenant_but_allowed_across_different_tenants(): void
    {
        $plan = Plan::first();

        $tenantA = Tenant::create([
            'plan_id' => $plan->id,
            'school_name' => 'School A',
            'subdomain' => 'school-a',
            'status' => 'trial',
            'trial_ends_at' => now()->addDays(30),
        ]);

        $tenantB = Tenant::create([
            'plan_id' => $plan->id,
            'school_name' => 'School B',
            'subdomain' => 'school-b',
            'status' => 'trial',
            'trial_ends_at' => now()->addDays(30),
        ]);

        $adminA = User::create([
            'tenant_id' => $tenantA->id,
            'name' => 'Admin A',
            'email' => 'admin@school-a.test',
            'password' => Hash::make('Password123!'),
            'role' => 'school_admin',
            'email_verified_at' => now(),
        ]);

        $adminB = User::create([
            'tenant_id' => $tenantB->id,
            'name' => 'Admin B',
            'email' => 'admin@school-b.test',
            'password' => Hash::make('Password123!'),
            'role' => 'school_admin',
            'email_verified_at' => now(),
        ]);

        // Helper setup for A
        $yearA = AcademicYear::create([
            'tenant_id' => $tenantA->id,
            'name' => '2026-2027',
            'start_date' => '2026-04-01',
            'end_date' => '2027-03-31',
            'is_current' => true,
        ]);
        $classA = SchoolClass::create(['tenant_id' => $tenantA->id, 'name' => 'Class 1']);
        $secA = Section::create(['tenant_id' => $tenantA->id, 'school_class_id' => $classA->id, 'name' => 'A']);

        // Helper setup for B
        $yearB = AcademicYear::create([
            'tenant_id' => $tenantB->id,
            'name' => '2026-2027',
            'start_date' => '2026-04-01',
            'end_date' => '2027-03-31',
            'is_current' => true,
        ]);
        $classB = SchoolClass::create(['tenant_id' => $tenantB->id, 'name' => 'Class 1']);
        $secB = Section::create(['tenant_id' => $tenantB->id, 'school_class_id' => $classB->id, 'name' => 'A']);

        // 1. Admit student with admission_number ADM-100 in Tenant A
        $resA1 = $this->actingAs($adminA)->post('http://school-a.schoolsaas.test/students', [
            'admission_number' => 'ADM-100',
            'first_name' => 'Student',
            'last_name' => 'One',
            'dob' => '2016-01-01',
            'gender' => 'male',
            'admission_date' => '2026-04-01',
            'school_class_id' => $classA->id,
            'section_id' => $secA->id,
            'guardian_phone' => '1111111111',
            'guardian_name' => 'Guardian One',
            'guardian_relationship' => 'father',
        ]);
        $resA1->assertRedirect();

        // 2. Duplicate admission_number ADM-100 in Tenant A is blocked
        $resA2 = $this->actingAs($adminA)->post('http://school-a.schoolsaas.test/students', [
            'admission_number' => 'ADM-100', // DUPLICATE IN TENANT A
            'first_name' => 'Student',
            'last_name' => 'Two',
            'dob' => '2016-02-02',
            'gender' => 'female',
            'admission_date' => '2026-04-01',
            'school_class_id' => $classA->id,
            'section_id' => $secA->id,
            'guardian_phone' => '2222222222',
            'guardian_name' => 'Guardian Two',
            'guardian_relationship' => 'mother',
        ]);
        $resA2->assertSessionHasErrors(['admission_number']);

        // 3. Same admission_number ADM-100 in Tenant B is ALLOWED
        $resB = $this->actingAs($adminB)->post('http://school-b.schoolsaas.test/students', [
            'admission_number' => 'ADM-100', // ALLOWED IN TENANT B
            'first_name' => 'Tenant B',
            'last_name' => 'Student',
            'dob' => '2016-03-03',
            'gender' => 'male',
            'admission_date' => '2026-04-01',
            'school_class_id' => $classB->id,
            'section_id' => $secB->id,
            'guardian_phone' => '3333333333',
            'guardian_name' => 'Guardian B',
            'guardian_relationship' => 'guardian',
        ]);
        $resB->assertRedirect();

        // Both tenants have 1 student with ADM-100
        $this->assertEquals(1, Student::withoutGlobalScopes()->where('tenant_id', $tenantA->id)->where('admission_number', 'ADM-100')->count());
        $this->assertEquals(1, Student::withoutGlobalScopes()->where('tenant_id', $tenantB->id)->where('admission_number', 'ADM-100')->count());
    }

    public function test_plan_max_students_limit_blocks_creating_students_beyond_plan_cap(): void
    {
        // Create plan with limit of 2 students
        $limitedPlan = Plan::create([
            'name' => 'Micro Tier',
            'slug' => 'micro-tier',
            'price_monthly' => 99900,
            'price_yearly' => 999000,
            'trial_days' => 30,
            'max_students' => 2,
            'features' => ['attendance' => true, 'fees' => true],
            'is_active' => true,
        ]);

        $tenant = Tenant::create([
            'plan_id' => $limitedPlan->id,
            'school_name' => 'Micro School',
            'subdomain' => 'micro',
            'status' => 'trial',
            'trial_ends_at' => now()->addDays(30),
        ]);

        $admin = User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Admin',
            'email' => 'admin@micro.test',
            'password' => Hash::make('Password123!'),
            'role' => 'school_admin',
            'email_verified_at' => now(),
        ]);

        $year = AcademicYear::create([
            'tenant_id' => $tenant->id,
            'name' => '2026-2027',
            'start_date' => '2026-04-01',
            'end_date' => '2027-03-31',
            'is_current' => true,
        ]);
        $class = SchoolClass::create(['tenant_id' => $tenant->id, 'name' => 'Class 1']);
        $section = Section::create(['tenant_id' => $tenant->id, 'school_class_id' => $class->id, 'name' => 'A']);

        // Admit Student 1 (Passes)
        $this->actingAs($admin)->post('http://micro.schoolsaas.test/students', [
            'admission_number' => 'S1',
            'first_name' => 'Student',
            'last_name' => 'One',
            'dob' => '2016-01-01',
            'gender' => 'male',
            'admission_date' => '2026-04-01',
            'school_class_id' => $class->id,
            'section_id' => $section->id,
            'guardian_phone' => '1000000001',
            'guardian_name' => 'Guardian 1',
            'guardian_relationship' => 'father',
        ])->assertRedirect();

        // Admit Student 2 (Passes - reaches cap of 2)
        $this->actingAs($admin)->post('http://micro.schoolsaas.test/students', [
            'admission_number' => 'S2',
            'first_name' => 'Student',
            'last_name' => 'Two',
            'dob' => '2016-01-01',
            'gender' => 'female',
            'admission_date' => '2026-04-01',
            'school_class_id' => $class->id,
            'section_id' => $section->id,
            'guardian_phone' => '1000000002',
            'guardian_name' => 'Guardian 2',
            'guardian_relationship' => 'mother',
        ])->assertRedirect();

        // Admit Student 3 (BLOCKED - exceeds plan limit)
        $res3 = $this->actingAs($admin)->post('http://micro.schoolsaas.test/students', [
            'admission_number' => 'S3',
            'first_name' => 'Student',
            'last_name' => 'Three',
            'dob' => '2016-01-01',
            'gender' => 'male',
            'admission_date' => '2026-04-01',
            'school_class_id' => $class->id,
            'section_id' => $section->id,
            'guardian_phone' => '1000000003',
            'guardian_name' => 'Guardian 3',
            'guardian_relationship' => 'father',
        ]);

        $res3->assertSessionHasErrors(['plan']);
        $this->assertEquals(2, $tenant->students()->where('status', 'active')->count());
        $this->assertNull(Student::where('admission_number', 'S3')->first());
    }

    public function test_tenant_a_cannot_view_or_query_tenant_b_students_classes_or_guardians(): void
    {
        $plan = Plan::first();

        $tenantA = Tenant::create([
            'plan_id' => $plan->id,
            'school_name' => 'Alpha School',
            'subdomain' => 'alpha',
            'status' => 'trial',
            'trial_ends_at' => now()->addDays(30),
        ]);

        $tenantB = Tenant::create([
            'plan_id' => $plan->id,
            'school_name' => 'Beta School',
            'subdomain' => 'beta',
            'status' => 'trial',
            'trial_ends_at' => now()->addDays(30),
        ]);

        $adminA = User::create([
            'tenant_id' => $tenantA->id,
            'name' => 'Alpha Admin',
            'email' => 'admin@alpha.test',
            'password' => Hash::make('Password123!'),
            'role' => 'school_admin',
            'email_verified_at' => now(),
        ]);

        // Tenant A Data
        $teacherA = User::create([
            'tenant_id' => $tenantA->id,
            'name' => 'Alpha Teacher',
            'email' => 'teacher@alpha.test',
            'password' => Hash::make('Password123!'),
            'role' => 'teacher',
            'email_verified_at' => now(),
        ]);
        $classA = SchoolClass::create(['tenant_id' => $tenantA->id, 'name' => 'Alpha Grade 1']);
        $guardianA = Guardian::create([
            'tenant_id' => $tenantA->id,
            'full_name' => 'Alpha Parent',
            'phone' => '9999999991',
            'relationship' => 'father',
        ]);
        $studentA = Student::create([
            'tenant_id' => $tenantA->id,
            'admission_number' => 'ALPHA-01',
            'first_name' => 'Alpha',
            'last_name' => 'Kid',
            'dob' => '2016-01-01',
            'admission_date' => '2026-04-01',
        ]);
        $studentA->guardians()->attach($guardianA->id);

        // Tenant B Data
        $teacherB = User::create([
            'tenant_id' => $tenantB->id,
            'name' => 'Beta Teacher',
            'email' => 'teacher@beta.test',
            'password' => Hash::make('Password123!'),
            'role' => 'teacher',
            'email_verified_at' => now(),
        ]);
        $classB = SchoolClass::create(['tenant_id' => $tenantB->id, 'name' => 'Beta Grade 10']);
        $guardianB = Guardian::create([
            'tenant_id' => $tenantB->id,
            'full_name' => 'Beta Parent',
            'phone' => '9999999992',
            'relationship' => 'mother',
        ]);
        $studentB = Student::create([
            'tenant_id' => $tenantB->id,
            'admission_number' => 'BETA-01',
            'first_name' => 'Beta',
            'last_name' => 'Kid',
            'dob' => '2016-01-01',
            'admission_date' => '2026-04-01',
        ]);
        $studentB->guardians()->attach($guardianB->id);

        // 1. HTTP Isolation: Admin A accesses /students on Alpha domain
        $resStudents = $this->actingAs($adminA)->get('http://alpha.schoolsaas.test/students');
        $resStudents->assertStatus(200);
        $resStudents->assertSee('ALPHA-01');
        $resStudents->assertDontSee('BETA-01');

        // 2. HTTP Isolation: Admin A accesses /classes on Alpha domain
        $resClasses = $this->actingAs($adminA)->get('http://alpha.schoolsaas.test/classes');
        $resClasses->assertStatus(200);
        $resClasses->assertSee('Alpha Grade 1');
        $resClasses->assertDontSee('Beta Grade 10');
        $resClasses->assertSee('Alpha Teacher');
        $resClasses->assertDontSee('Beta Teacher');

        // 3. HTTP Isolation: Admin A accesses /staff on Alpha domain
        $resStaff = $this->actingAs($adminA)->get('http://alpha.schoolsaas.test/staff');
        $resStaff->assertStatus(200);
        $resStaff->assertSee('Alpha Teacher');
        $resStaff->assertDontSee('Beta Teacher');

        // 4. IDOR Protection: Admin A cannot view Student B's profile page directly
        $resDetail = $this->actingAs($adminA)->get("http://alpha.schoolsaas.test/students/{$studentB->id}");
        $resDetail->assertStatus(404);

        // 5. Eloquent Scoping Isolation: Queries under Tenant A context only return Tenant A records
        app()->instance('currentTenant', $tenantA);

        $this->assertEquals(1, Student::count());
        $this->assertEquals('ALPHA-01', Student::first()->admission_number);

        $this->assertEquals(1, SchoolClass::count());
        $this->assertEquals('Alpha Grade 1', SchoolClass::first()->name);

        $this->assertEquals(1, Guardian::count());
        $this->assertEquals('Alpha Parent', Guardian::first()->full_name);

        // User count under Tenant A includes adminA + teacherA (2 users), but NOT teacherB
        $this->assertEquals(2, User::count());
        $this->assertTrue(User::pluck('id')->contains($teacherA->id));
        $this->assertFalse(User::pluck('id')->contains($teacherB->id));

        app()->forgetInstance('currentTenant');
    }
}
