<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\OnlineTest;
use App\Models\OnlineTestQuestion;
use App\Models\Plan;
use App\Models\QuestionBank;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\TestAttempt;
use App\Models\User;
use App\Services\Rbac\TenantRoleProvisioner;
use Database\Seeders\PermissionCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OnlineTestEngineTest extends TestCase
{
    use RefreshDatabase;

    protected Plan $enterprisePlan;
    protected Tenant $tenantA;
    protected Tenant $tenantB;
    protected User $teacherA;
    protected User $teacherB;
    protected User $studentUserA;
    protected User $studentUserB;
    protected Student $studentA;
    protected Student $studentB;
    protected AcademicYear $yearA;
    protected SchoolClass $classA;
    protected Section $sectionA;
    protected Subject $subjectA;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake();
        $this->seed(PermissionCatalogSeeder::class);
        $provisioner = app(TenantRoleProvisioner::class);

        $this->enterprisePlan = Plan::firstOrCreate(
            ['slug' => 'enterprise'],
            [
                'name' => 'Enterprise',
                'price_monthly' => 10000,
                'price_yearly' => 100000,
                'max_students' => 500,
                'features' => [
                    'attendance' => true,
                    'fees' => true,
                    'bulk_import' => true,
                    'notices' => true,
                    'digital_classroom' => true,
                ],
                'is_active' => true,
            ]
        );

        $this->tenantA = Tenant::create([
            'school_name' => 'Alpha High',
            'subdomain' => 'alpha',
            'plan_id' => $this->enterprisePlan->id,
            'status' => 'active',
            'trial_ends_at' => now()->addYear(),
        ]);

        $this->tenantB = Tenant::create([
            'school_name' => 'Beta High',
            'subdomain' => 'beta',
            'plan_id' => $this->enterprisePlan->id,
            'status' => 'active',
            'trial_ends_at' => now()->addYear(),
        ]);

        $provisioner->provisionDefaultRoles($this->tenantA);
        $provisioner->provisionDefaultRoles($this->tenantB);

        $teacherRoleA = Role::where('tenant_id', $this->tenantA->id)->where('slug', 'teacher')->firstOrFail();
        $studentRoleA = Role::where('tenant_id', $this->tenantA->id)->where('slug', 'student')->firstOrFail();
        $teacherRoleB = Role::where('tenant_id', $this->tenantB->id)->where('slug', 'teacher')->firstOrFail();

        $this->teacherA = User::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Teacher Alpha',
            'email' => 'teacher@alpha.test',
            'password' => Hash::make('password'),
            'role' => 'teacher',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $this->teacherA->roles()->attach($teacherRoleA->id);

        $this->teacherB = User::create([
            'tenant_id' => $this->tenantB->id,
            'name' => 'Teacher Beta',
            'email' => 'teacher@beta.test',
            'password' => Hash::make('password'),
            'role' => 'teacher',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $this->teacherB->roles()->attach($teacherRoleB->id);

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

        $this->subjectA = Subject::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Physics',
            'code' => 'PHY-101',
            'type' => 'core',
        ]);

        $this->studentUserA = User::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Student One',
            'email' => 'student1@alpha.test',
            'password' => Hash::make('password'),
            'role' => 'student',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $this->studentUserA->roles()->attach($studentRoleA->id);

        $this->studentA = Student::create([
            'tenant_id' => $this->tenantA->id,
            'user_id' => $this->studentUserA->id,
            'admission_number' => 'ADM-001',
            'first_name' => 'Student',
            'last_name' => 'One',
            'gender' => 'male',
            'dob' => '2011-05-10',
            'admission_date' => '2026-04-01',
            'status' => 'active',
        ]);

        Enrollment::create([
            'tenant_id' => $this->tenantA->id,
            'student_id' => $this->studentA->id,
            'academic_year_id' => $this->yearA->id,
            'school_class_id' => $this->classA->id,
            'section_id' => $this->sectionA->id,
            'roll_number' => '1',
            'status' => 'active',
        ]);

        $this->studentUserB = User::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Student Two',
            'email' => 'student2@alpha.test',
            'password' => Hash::make('password'),
            'role' => 'student',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $this->studentUserB->roles()->attach($studentRoleA->id);

        $this->studentB = Student::create([
            'tenant_id' => $this->tenantA->id,
            'user_id' => $this->studentUserB->id,
            'admission_number' => 'ADM-002',
            'first_name' => 'Student',
            'last_name' => 'Two',
            'gender' => 'female',
            'dob' => '2011-06-15',
            'admission_date' => '2026-04-01',
            'status' => 'active',
        ]);

        Enrollment::create([
            'tenant_id' => $this->tenantA->id,
            'student_id' => $this->studentB->id,
            'academic_year_id' => $this->yearA->id,
            'school_class_id' => $this->classA->id,
            'section_id' => $this->sectionA->id,
            'roll_number' => '2',
            'status' => 'active',
        ]);
    }

    protected function tenantUrl(Tenant $tenant, string $path): string
    {
        return "http://{$tenant->subdomain}.schoolsaas.test{$path}";
    }

    protected function createTestWithQuestions(array $questionsConfig, array $testOverrides = []): array
    {
        $test = OnlineTest::create(array_merge([
            'tenant_id' => $this->tenantA->id,
            'academic_year_id' => $this->yearA->id,
            'school_class_id' => $this->classA->id,
            'section_id' => $this->sectionA->id,
            'subject_id' => $this->subjectA->id,
            'created_by' => $this->teacherA->id,
            'title' => 'Physics Assessment',
            'test_category' => 'class_test',
            'total_marks' => 0,
            'passing_marks' => 4,
            'duration_minutes' => 30,
            'starts_at' => now()->subMinutes(10),
            'ends_at' => now()->addHour(),
            'max_attempts' => 1,
            'show_results_immediately' => true,
            'proctoring_enabled' => false,
            'max_tab_switches' => 3,
            'status' => 'published',
        ], $testOverrides));

        $questions = [];
        $total = 0.0;
        foreach ($questionsConfig as $idx => $cfg) {
            $q = QuestionBank::create(array_merge([
                'tenant_id' => $this->tenantA->id,
                'school_class_id' => $this->classA->id,
                'subject_id' => $this->subjectA->id,
                'created_by' => $this->teacherA->id,
                'difficulty' => 'medium',
                'default_marks' => 1.00,
                'negative_marks' => 0.00,
            ], $cfg));

            OnlineTestQuestion::create([
                'tenant_id' => $this->tenantA->id,
                'online_test_id' => $test->id,
                'question_bank_id' => $q->id,
                'order_index' => $idx + 1,
                'marks' => $q->default_marks,
                'negative_marks' => $q->negative_marks,
            ]);

            $total += (float) $q->default_marks;
            $questions[] = $q;
        }

        $test->update(['total_marks' => $total]);

        return [$test, $questions];
    }

    public function test_objective_auto_grading_with_negative_marking_and_skipped(): void
    {
        [$test, $questions] = $this->createTestWithQuestions([
            [
                'question_type' => 'single_mcq',
                'question_text' => 'Unit of Force?',
                'options' => ['Newton', 'Joule', 'Watt', 'Pascal'],
                'correct_answers' => ['Newton'],
                'default_marks' => 4.00,
                'negative_marks' => 1.00,
            ],
            [
                'question_type' => 'multiple_mcq',
                'question_text' => 'Vector quantities?',
                'options' => ['Velocity', 'Mass', 'Acceleration', 'Time'],
                'correct_answers' => ['Velocity', 'Acceleration'],
                'default_marks' => 4.00,
                'negative_marks' => 1.00,
            ],
            [
                'question_type' => 'true_false',
                'question_text' => 'Speed is scalar.',
                'options' => ['True', 'False'],
                'correct_answers' => ['True'],
                'default_marks' => 2.00,
                'negative_marks' => 0.00,
            ],
            [
                'question_type' => 'fill_blank',
                'question_text' => 'SI unit of energy is ____.',
                'correct_answers' => ['Joule'],
                'default_marks' => 2.00,
                'negative_marks' => 0.00,
            ],
        ]);

        // Start test
        $this->actingAs($this->studentUserA)
            ->post($this->tenantUrl($this->tenantA, "/portal/student/tests/{$test->id}/start"))
            ->assertRedirect();

        $attempt = TestAttempt::where('online_test_id', $test->id)->where('student_id', $this->studentA->id)->firstOrFail();

        // Q1: right (+4)
        $this->actingAs($this->studentUserA)
            ->postJson($this->tenantUrl($this->tenantA, "/portal/student/tests/attempts/{$attempt->id}/save"), [
                'question_bank_id' => $questions[0]->id,
                'selected_options' => ['Newton'],
            ])->assertOk();

        // Q2: wrong/partial (-1)
        $this->actingAs($this->studentUserA)
            ->postJson($this->tenantUrl($this->tenantA, "/portal/student/tests/attempts/{$attempt->id}/save"), [
                'question_bank_id' => $questions[1]->id,
                'selected_options' => ['Velocity'],
            ])->assertOk();

        // Q3: skipped (0)

        // Q4: case-insensitive trimmed match (+2)
        $this->actingAs($this->studentUserA)
            ->postJson($this->tenantUrl($this->tenantA, "/portal/student/tests/attempts/{$attempt->id}/save"), [
                'question_bank_id' => $questions[3]->id,
                'text_answer' => '  joule ',
            ])->assertOk();

        // Submit -> expected score = 4 - 1 + 0 + 2 = 5.00
        $this->actingAs($this->studentUserA)
            ->post($this->tenantUrl($this->tenantA, "/portal/student/tests/attempts/{$attempt->id}/submit"))
            ->assertRedirect();

        $attempt->refresh();
        $this->assertEquals('evaluated', $attempt->status);
        $this->assertEquals('5.00', $attempt->total_score);
        $this->assertTrue($attempt->is_passed);
    }

    public function test_subjective_grading_workflow_transitions_to_evaluated(): void
    {
        [$test, $questions] = $this->createTestWithQuestions([
            [
                'question_type' => 'true_false',
                'question_text' => 'Gravity pulls downward.',
                'options' => ['True', 'False'],
                'correct_answers' => ['True'],
                'default_marks' => 2.00,
            ],
            [
                'question_type' => 'short_answer',
                'question_text' => 'State Newton\'s second law.',
                'default_marks' => 5.00,
            ],
        ]);

        $attempt = TestAttempt::create([
            'tenant_id' => $this->tenantA->id,
            'online_test_id' => $test->id,
            'student_id' => $this->studentA->id,
            'attempt_number' => 1,
            'started_at' => now()->subMinutes(5),
            'expires_at' => now()->addMinutes(25),
            'status' => 'in_progress',
        ]);

        $this->actingAs($this->studentUserA)
            ->postJson($this->tenantUrl($this->tenantA, "/portal/student/tests/attempts/{$attempt->id}/save"), [
                'question_bank_id' => $questions[0]->id,
                'selected_options' => ['True'],
            ])->assertOk();

        $this->actingAs($this->studentUserA)
            ->postJson($this->tenantUrl($this->tenantA, "/portal/student/tests/attempts/{$attempt->id}/save"), [
                'question_bank_id' => $questions[1]->id,
                'text_answer' => 'F = ma',
            ])->assertOk();

        $this->actingAs($this->studentUserA)
            ->post($this->tenantUrl($this->tenantA, "/portal/student/tests/attempts/{$attempt->id}/submit"))
            ->assertRedirect();

        $attempt->refresh();
        $this->assertEquals('submitted', $attempt->status);
        $this->assertEquals('2.00', $attempt->total_score);

        // Teacher grades subjective question
        $this->actingAs($this->teacherA)
            ->post($this->tenantUrl($this->tenantA, "/classroom/tests/{$test->id}/attempts/{$attempt->id}/grade"), [
                'grades' => [
                    $questions[1]->id => [
                        'marks_awarded' => 4.00,
                        'teacher_remarks' => 'Good concise answer.',
                    ],
                ],
            ])->assertRedirect();

        $attempt->refresh();
        $this->assertEquals('evaluated', $attempt->status);
        $this->assertEquals('6.00', $attempt->total_score);
        $this->assertEquals($this->teacherA->id, $attempt->evaluated_by);
    }

    public function test_server_side_timer_enforces_auto_submit_timeout(): void
    {
        [$test, $questions] = $this->createTestWithQuestions([
            [
                'question_type' => 'true_false',
                'question_text' => 'Light travels faster than sound.',
                'options' => ['True', 'False'],
                'correct_answers' => ['True'],
                'default_marks' => 2.00,
            ],
        ]);

        $attempt = TestAttempt::create([
            'tenant_id' => $this->tenantA->id,
            'online_test_id' => $test->id,
            'student_id' => $this->studentA->id,
            'attempt_number' => 1,
            'started_at' => now()->subMinutes(40),
            'expires_at' => now()->subSeconds(30), // past 15s grace
            'status' => 'in_progress',
        ]);

        $this->actingAs($this->studentUserA)
            ->postJson($this->tenantUrl($this->tenantA, "/portal/student/tests/attempts/{$attempt->id}/save"), [
                'question_bank_id' => $questions[0]->id,
                'selected_options' => ['True'],
            ])->assertStatus(409)
            ->assertJson(['status' => 'auto_submitted_timeout']);

        $attempt->refresh();
        $this->assertEquals('auto_submitted_timeout', $attempt->status);
    }

    public function test_proctoring_tab_switch_violations_auto_submit_attempt(): void
    {
        [$test, $questions] = $this->createTestWithQuestions([
            [
                'question_type' => 'true_false',
                'question_text' => 'Water boils at 100C.',
                'options' => ['True', 'False'],
                'correct_answers' => ['True'],
                'default_marks' => 2.00,
            ],
        ], [
            'proctoring_enabled' => true,
            'max_tab_switches' => 2,
        ]);

        $attempt = TestAttempt::create([
            'tenant_id' => $this->tenantA->id,
            'online_test_id' => $test->id,
            'student_id' => $this->studentA->id,
            'attempt_number' => 1,
            'started_at' => now(),
            'expires_at' => now()->addMinutes(30),
            'status' => 'in_progress',
        ]);

        $this->actingAs($this->studentUserA)
            ->postJson($this->tenantUrl($this->tenantA, "/portal/student/tests/attempts/{$attempt->id}/violation"))
            ->assertOk()
            ->assertJson([
                'tab_switch_count' => 1,
                'auto_submitted' => false,
            ]);

        $this->actingAs($this->studentUserA)
            ->postJson($this->tenantUrl($this->tenantA, "/portal/student/tests/attempts/{$attempt->id}/violation"))
            ->assertOk()
            ->assertJson([
                'tab_switch_count' => 2,
                'status' => 'auto_submitted_violation',
                'auto_submitted' => true,
            ]);

        $attempt->refresh();
        $this->assertEquals('auto_submitted_violation', $attempt->status);
    }

    public function test_idor_and_cross_tenant_isolation_on_tests_and_attempts(): void
    {
        [$test, $questions] = $this->createTestWithQuestions([
            [
                'question_type' => 'true_false',
                'question_text' => 'Earth orbits Sun.',
                'options' => ['True', 'False'],
                'correct_answers' => ['True'],
                'default_marks' => 2.00,
            ],
        ]);

        $attemptB = TestAttempt::create([
            'tenant_id' => $this->tenantA->id,
            'online_test_id' => $test->id,
            'student_id' => $this->studentB->id,
            'attempt_number' => 1,
            'started_at' => now(),
            'expires_at' => now()->addMinutes(30),
            'status' => 'in_progress',
        ]);

        // Student A cannot access, save, or submit Student B's attempt
        $this->actingAs($this->studentUserA)
            ->postJson($this->tenantUrl($this->tenantA, "/portal/student/tests/attempts/{$attemptB->id}/save"), [
                'question_bank_id' => $questions[0]->id,
                'selected_options' => ['True'],
            ])->assertStatus(403);

        $this->actingAs($this->studentUserA)
            ->post($this->tenantUrl($this->tenantA, "/portal/student/tests/attempts/{$attemptB->id}/submit"))
            ->assertStatus(403);

        $this->actingAs($this->studentUserA)
            ->get($this->tenantUrl($this->tenantA, "/portal/student/tests/attempts/{$attemptB->id}/result"))
            ->assertStatus(403);

        // Tenant B teacher cannot access or grade Tenant A's test (BelongsToTenant scopes route binding -> 404)
        $this->actingAs($this->teacherB)
            ->get($this->tenantUrl($this->tenantB, "/classroom/tests/{$test->id}/grade"))
            ->assertNotFound();
    }
}
