<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\ExamTerm;
use App\Models\GradingScale;
use App\Models\GradingScaleBand;
use App\Models\Guardian;
use App\Models\Plan;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentTermResult;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Academics\ReportCardService;
use App\Services\Rbac\TenantRoleProvisioner;
use Database\Seeders\PermissionCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ReportCardTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;
    protected User $admin;
    protected User $teacher;
    protected User $parentA;
    protected User $parentB;
    protected User $studentUser1;
    protected Student $student1;
    protected Student $student2;
    protected Student $student3;
    protected AcademicYear $year;
    protected SchoolClass $classA;
    protected Section $sectionA;
    protected Subject $math;
    protected GradingScale $scale;
    protected ExamTerm $term;
    protected Exam $unitExam;
    protected Exam $finalExam;
    protected ExamSubjectConfig $unitConfig;
    protected ExamSubjectConfig $finalConfig;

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
                'features' => ['digital_classroom' => true, 'attendance' => true, 'notices' => true],
                'is_active' => true,
            ]
        );

        $this->tenant = Tenant::create([
            'school_name' => 'Cambridge International',
            'subdomain' => 'cambridge',
            'plan_id' => $plan->id,
            'status' => 'active',
            'trial_ends_at' => now()->addYear(),
        ]);

        $provisioner->provisionDefaultRoles($this->tenant);

        $adminRole = Role::where('tenant_id', $this->tenant->id)->where('slug', 'school_admin')->firstOrFail();
        $teacherRole = Role::where('tenant_id', $this->tenant->id)->where('slug', 'teacher')->firstOrFail();
        $parentRole = Role::where('tenant_id', $this->tenant->id)->where('slug', 'parent')->firstOrFail();
        $studentRole = Role::where('tenant_id', $this->tenant->id)->where('slug', 'student')->firstOrFail();

        $this->admin = $this->makeUser('Admin', 'admin@camb.test', 'school_admin', $adminRole);
        $this->teacher = $this->makeUser('Teacher', 'teacher@camb.test', 'teacher', $teacherRole);
        $this->parentA = $this->makeUser('Parent A', 'parenta@camb.test', 'parent', $parentRole);
        $this->parentB = $this->makeUser('Parent B', 'parentb@camb.test', 'parent', $parentRole);
        $this->studentUser1 = $this->makeUser('Student 1', 'stu1@camb.test', 'student', $studentRole);

        $this->year = AcademicYear::create([
            'tenant_id' => $this->tenant->id,
            'name' => '2026-2027',
            'start_date' => '2026-04-01',
            'end_date' => '2027-03-31',
            'is_current' => true,
        ]);

        $this->classA = SchoolClass::create(['tenant_id' => $this->tenant->id, 'name' => 'Grade 9', 'numeric_order' => 9]);
        $this->sectionA = Section::create(['tenant_id' => $this->tenant->id, 'school_class_id' => $this->classA->id, 'name' => 'A', 'capacity' => 40]);
        $this->math = Subject::create(['tenant_id' => $this->tenant->id, 'name' => 'Mathematics', 'code' => 'MATH-9', 'type' => 'core']);

        $this->student1 = $this->makeStudent('CAMB-01', 'Alice', 'Smith', $this->studentUser1->id);
        $this->student2 = $this->makeStudent('CAMB-02', 'Bob', 'Jones');
        $this->student3 = $this->makeStudent('CAMB-03', 'Charlie', 'Brown');

        $gA = Guardian::create(['tenant_id' => $this->tenant->id, 'user_id' => $this->parentA->id, 'full_name' => 'Parent A', 'email' => 'parenta@camb.test', 'phone' => '9990001111']);
        $gA->students()->attach($this->student1->id);

        $gB = Guardian::create(['tenant_id' => $this->tenant->id, 'user_id' => $this->parentB->id, 'full_name' => 'Parent B', 'email' => 'parentb@camb.test', 'phone' => '9990002222']);
        $gB->students()->attach($this->student2->id);

        $this->scale = GradingScale::create(['tenant_id' => $this->tenant->id, 'name' => 'CBSE Scale', 'is_default' => true]);
        GradingScaleBand::create(['tenant_id' => $this->tenant->id, 'grading_scale_id' => $this->scale->id, 'min_percentage' => 90, 'max_percentage' => 100, 'grade_label' => 'A1', 'grade_point' => 10.0, 'remark' => 'Outstanding']);
        GradingScaleBand::create(['tenant_id' => $this->tenant->id, 'grading_scale_id' => $this->scale->id, 'min_percentage' => 75, 'max_percentage' => 89.99, 'grade_label' => 'A2', 'grade_point' => 9.0, 'remark' => 'Excellent']);
        GradingScaleBand::create(['tenant_id' => $this->tenant->id, 'grading_scale_id' => $this->scale->id, 'min_percentage' => 33, 'max_percentage' => 74.99, 'grade_label' => 'B1', 'grade_point' => 7.0, 'remark' => 'Good']);
        GradingScaleBand::create(['tenant_id' => $this->tenant->id, 'grading_scale_id' => $this->scale->id, 'min_percentage' => 0, 'max_percentage' => 32.99, 'grade_label' => 'E', 'grade_point' => 0.0, 'remark' => 'Needs Improvement']);

        $this->term = ExamTerm::create([
            'tenant_id' => $this->tenant->id,
            'academic_year_id' => $this->year->id,
            'grading_scale_id' => $this->scale->id,
            'name' => 'Annual Term 2026',
            'is_published' => false,
        ]);

        $this->unitExam = Exam::create([
            'tenant_id' => $this->tenant->id,
            'exam_term_id' => $this->term->id,
            'name' => 'Unit Test 1',
            'exam_type' => 'written',
            'weightage_percentage' => 20.00,
            'start_date' => '2026-07-01',
            'end_date' => '2026-07-05',
        ]);

        $this->finalExam = Exam::create([
            'tenant_id' => $this->tenant->id,
            'exam_term_id' => $this->term->id,
            'name' => 'Final Exam',
            'exam_type' => 'written',
            'weightage_percentage' => 80.00,
            'start_date' => '2026-10-01',
            'end_date' => '2026-10-10',
        ]);

        $this->unitConfig = ExamSubjectConfig::create([
            'tenant_id' => $this->tenant->id,
            'exam_id' => $this->unitExam->id,
            'school_class_id' => $this->classA->id,
            'subject_id' => $this->math->id,
            'max_theory_marks' => 50,
            'max_practical_marks' => 0,
            'total_max_marks' => 50,
            'passing_marks' => 17,
        ]);

        $this->finalConfig = ExamSubjectConfig::create([
            'tenant_id' => $this->tenant->id,
            'exam_id' => $this->finalExam->id,
            'school_class_id' => $this->classA->id,
            'subject_id' => $this->math->id,
            'max_theory_marks' => 80,
            'max_practical_marks' => 20,
            'total_max_marks' => 100,
            'passing_marks' => 33,
        ]);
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

    protected function makeStudent(string $adm, string $first, string $last, ?string $userId = null): Student
    {
        $student = Student::create([
            'tenant_id' => $this->tenant->id,
            'user_id' => $userId,
            'admission_number' => $adm,
            'first_name' => $first,
            'last_name' => $last,
            'gender' => 'female',
            'dob' => '2012-01-01',
            'admission_date' => '2026-04-01',
            'status' => 'active',
        ]);

        Enrollment::create([
            'tenant_id' => $this->tenant->id,
            'student_id' => $student->id,
            'academic_year_id' => $this->year->id,
            'school_class_id' => $this->classA->id,
            'section_id' => $this->sectionA->id,
            'roll_number' => $adm,
            'status' => 'active',
        ]);

        return $student;
    }

    protected function urlFor(string $path): string
    {
        return "http://{$this->tenant->subdomain}.schoolsaas.test{$path}";
    }

    public function test_marks_exceeding_max_theory_or_practical_are_rejected_422(): void
    {
        $this->actingAs($this->teacher)
            ->postJson($this->urlFor("/academics/exams/{$this->finalExam->id}/marks"), [
                'exam_subject_config_id' => $this->finalConfig->id,
                'marks' => [
                    [
                        'student_id' => $this->student1->id,
                        'attendance_status' => 'present',
                        'theory_marks_obtained' => 85, // exceeds max 80
                        'practical_marks_obtained' => 25, // exceeds max 20
                    ],
                ],
            ])->assertStatus(422)
            ->assertJsonValidationErrors([
                'marks.0.theory_marks_obtained',
                'marks.0.practical_marks_obtained',
            ]);
    }

    public function test_compile_term_results_applies_weightages_grades_dense_ranks_and_attendance(): void
    {
        /** @var ReportCardService $service */
        $service = app(ReportCardService::class);

        // Attendance: 2 sessions, student1 present in both
        $s1 = AttendanceSession::create(['tenant_id' => $this->tenant->id, 'academic_year_id' => $this->year->id, 'school_class_id' => $this->classA->id, 'section_id' => $this->sectionA->id, 'attendance_date' => '2026-08-01', 'taken_by' => $this->teacher->id, 'submitted_at' => now()]);
        $s2 = AttendanceSession::create(['tenant_id' => $this->tenant->id, 'academic_year_id' => $this->year->id, 'school_class_id' => $this->classA->id, 'section_id' => $this->sectionA->id, 'attendance_date' => '2026-08-02', 'taken_by' => $this->teacher->id, 'submitted_at' => now()]);
        AttendanceRecord::create(['tenant_id' => $this->tenant->id, 'attendance_session_id' => $s1->id, 'student_id' => $this->student1->id, 'status' => 'present']);
        AttendanceRecord::create(['tenant_id' => $this->tenant->id, 'attendance_session_id' => $s2->id, 'student_id' => $this->student1->id, 'status' => 'present']);

        // Unit Exam (20% of 50): Student1=50 (20), Student2=40 (16), Student3=40 (16)
        $service->saveBulkMarks($this->unitConfig, [
            ['student_id' => $this->student1->id, 'attendance_status' => 'present', 'theory_marks_obtained' => 50, 'practical_marks_obtained' => 0],
            ['student_id' => $this->student2->id, 'attendance_status' => 'present', 'theory_marks_obtained' => 40, 'practical_marks_obtained' => 0],
            ['student_id' => $this->student3->id, 'attendance_status' => 'present', 'theory_marks_obtained' => 40, 'practical_marks_obtained' => 0],
        ], $this->teacher);

        // Final Exam (80% of 100): Student1=95 (76 => total 96% A1), Student2=80 (64 => total 80% A2), Student3=80 (64 => total 80% A2, tied rank #2)
        $service->saveBulkMarks($this->finalConfig, [
            ['student_id' => $this->student1->id, 'attendance_status' => 'present', 'theory_marks_obtained' => 75, 'practical_marks_obtained' => 20],
            ['student_id' => $this->student2->id, 'attendance_status' => 'present', 'theory_marks_obtained' => 65, 'practical_marks_obtained' => 15],
            ['student_id' => $this->student3->id, 'attendance_status' => 'present', 'theory_marks_obtained' => 65, 'practical_marks_obtained' => 15],
        ], $this->teacher);

        $results = $service->compileTermResults($this->term, $this->sectionA->id)->keyBy('student_id');

        $r1 = $results[$this->student1->id];
        $r2 = $results[$this->student2->id];
        $r3 = $results[$this->student3->id];

        $this->assertEquals('96.00', $r1->overall_percentage);
        $this->assertEquals('A1', $r1->overall_grade);
        $this->assertEquals(1, $r1->class_rank);
        $this->assertEquals(2, $r1->attendance_days_present);
        $this->assertEquals(2, $r1->attendance_total_days);

        $this->assertEquals('80.00', $r2->overall_percentage);
        $this->assertEquals('A2', $r2->overall_grade);
        $this->assertEquals(2, $r2->class_rank);
        $this->assertEquals(2, $r3->class_rank);
    }

    public function test_unpublished_results_are_blocked_and_parent_idor_is_enforced_and_pdf_downloads(): void
    {
        /** @var ReportCardService $service */
        $service = app(ReportCardService::class);
        $service->saveBulkMarks($this->finalConfig, [
            ['student_id' => $this->student1->id, 'attendance_status' => 'present', 'theory_marks_obtained' => 70, 'practical_marks_obtained' => 18],
            ['student_id' => $this->student2->id, 'attendance_status' => 'present', 'theory_marks_obtained' => 60, 'practical_marks_obtained' => 15],
        ], $this->teacher);

        $results = $service->compileTermResults($this->term, $this->sectionA->id)->keyBy('student_id');
        $result1 = $results[$this->student1->id];
        $result2 = $results[$this->student2->id];

        // Unpublished: student & parent cannot download PDF (403)
        $this->actingAs($this->studentUser1)
            ->get($this->urlFor("/portal/results/{$result1->id}/pdf"))
            ->assertStatus(403);

        $this->actingAs($this->parentA)
            ->get($this->urlFor("/portal/results/{$result1->id}/pdf"))
            ->assertStatus(403);

        // Publish term
        $this->actingAs($this->admin)
            ->post($this->urlFor("/academics/exams/terms/{$this->term->id}/publish"))
            ->assertRedirect();

        // Parent A cannot download Student 2's report card (IDOR -> 403)
        $this->actingAs($this->parentA)
            ->get($this->urlFor("/portal/results/{$result2->id}/pdf"))
            ->assertStatus(403);

        // Student 1 & Parent A can download Student 1's PDF -> application/pdf
        $pdfResp = $this->actingAs($this->studentUser1)
            ->get($this->urlFor("/portal/results/{$result1->id}/pdf"));

        $pdfResp->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfResp->headers->get('content-type'));
    }
}
