<?php

namespace Tests\Feature;

use App\Models\AbsenteeCatchupPack;
use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\LectureAttachment;
use App\Models\LectureNote;
use App\Models\Notice;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\TenantFinanceSetting;
use App\Models\User;
use App\Services\Rbac\TenantRoleProvisioner;
use Database\Seeders\PermissionCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DigitalClassroomTest extends TestCase
{
    use RefreshDatabase;

    protected Plan $enterprisePlan;
    protected Tenant $tenantA;
    protected Tenant $tenantB;
    protected User $teacherA;
    protected User $adminA;
    protected AcademicYear $year2025;
    protected AcademicYear $year2026;
    protected SchoolClass $grade9;
    protected SchoolClass $grade10;
    protected SchoolClass $grade12Other;
    protected Section $sec9A;
    protected Section $sec10A;
    protected Section $sec12A;
    protected Subject $math;
    protected Subject $science;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake();
        Notification::fake();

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
            'school_name' => 'Horizon Academy',
            'subdomain' => 'horizon',
            'plan_id' => $this->enterprisePlan->id,
            'status' => 'active',
            'trial_ends_at' => now()->addYear(),
        ]);

        TenantFinanceSetting::create([
            'tenant_id' => $this->tenantA->id,
            'currency_code' => 'INR',
            'currency_symbol' => '₹',
            'currency_minor_units' => 2,
            'invoice_prefix' => 'HOR-INV',
            'receipt_prefix' => 'HOR-RCPT',
            'credit_note_prefix' => 'HOR-CN',
        ]);

        $provisioner->provisionDefaultRoles($this->tenantA);

        $this->year2025 = AcademicYear::create([
            'tenant_id' => $this->tenantA->id,
            'name' => '2025-2026',
            'start_date' => '2025-04-01',
            'end_date' => '2026-03-31',
            'is_current' => false,
        ]);
        $this->year2026 = AcademicYear::create([
            'tenant_id' => $this->tenantA->id,
            'name' => '2026-2027',
            'start_date' => '2026-04-01',
            'end_date' => '2027-03-31',
            'is_current' => true,
        ]);

        $adminRole = Role::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->where('slug', 'school_admin')->firstOrFail();
        $teacherRole = Role::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->where('slug', 'teacher')->firstOrFail();

        $this->adminA = User::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Horizon Admin',
            'email' => 'admin@horizon.test',
            'password' => Hash::make('Password@123'),
            'role' => 'school_admin',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $this->adminA->roles()->attach($adminRole->id);

        $this->teacherA = User::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Horizon Teacher',
            'email' => 'teacher@horizon.test',
            'password' => Hash::make('Password@123'),
            'role' => 'teacher',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $this->teacherA->roles()->attach($teacherRole->id);

        $this->grade9 = SchoolClass::create(['tenant_id' => $this->tenantA->id, 'name' => 'Grade 9', 'numeric_order' => 9]);
        $this->grade10 = SchoolClass::create(['tenant_id' => $this->tenantA->id, 'name' => 'Grade 10', 'numeric_order' => 10]);
        $this->grade12Other = SchoolClass::create(['tenant_id' => $this->tenantA->id, 'name' => 'Grade 12', 'numeric_order' => 12]);

        $this->sec9A = Section::create(['tenant_id' => $this->tenantA->id, 'school_class_id' => $this->grade9->id, 'class_teacher_id' => $this->teacherA->id, 'name' => 'A']);
        $this->sec10A = Section::create(['tenant_id' => $this->tenantA->id, 'school_class_id' => $this->grade10->id, 'class_teacher_id' => $this->teacherA->id, 'name' => 'A']);
        $this->sec12A = Section::create(['tenant_id' => $this->tenantA->id, 'school_class_id' => $this->grade12Other->id, 'class_teacher_id' => $this->teacherA->id, 'name' => 'A']);

        $this->math = Subject::create(['tenant_id' => $this->tenantA->id, 'name' => 'Mathematics', 'code' => 'MATH-101', 'type' => 'core']);
        $this->science = Subject::create(['tenant_id' => $this->tenantA->id, 'name' => 'Science', 'code' => 'SCI-101', 'type' => 'core']);

        $this->tenantB = Tenant::create([
            'school_name' => 'Summit School',
            'subdomain' => 'summit',
            'plan_id' => $this->enterprisePlan->id,
            'status' => 'active',
            'trial_ends_at' => now()->addYear(),
        ]);
    }

    /**
     * 1. Lecture Note Publishing & Multi-Attachment Upload
     */
    public function test_lecture_note_publishing_and_multi_attachment_upload(): void
    {
        $domain = "http://{$this->tenantA->subdomain}.schoolsaas.test";

        $pdf = UploadedFile::fake()->create('algebra_notes.pdf', 120, 'application/pdf');
        $img = UploadedFile::fake()->create('whiteboard.jpg', 80, 'image/jpeg');

        $res = $this->actingAs($this->teacherA)
            ->post("{$domain}/classroom/notes", [
                'section_id' => $this->sec10A->id,
                'subject_id' => $this->math->id,
                'new_chapter_title' => 'Quadratic Equations',
                'lecture_date' => '2026-11-28',
                'topic_title' => 'Completing the Square',
                'summary_markdown' => 'Formula: ax^2 + bx + c = 0',
                'homework_text' => 'Solve Exercise 4.1',
                'attachments' => [$pdf, $img],
            ]);

        $res->assertStatus(302)->assertSessionHasNoErrors();

        $note = LectureNote::where('tenant_id', $this->tenantA->id)->firstOrFail();
        $this->assertEquals('Completing the Square', $note->topic_title);
        $this->assertNotNull($note->syllabus_chapter_id);

        $attachments = LectureAttachment::where('lecture_note_id', $note->id)->get();
        $this->assertCount(2, $attachments);
        foreach ($attachments as $att) {
            $this->assertStringStartsWith("tenants/{$this->tenantA->id}/notes/{$note->id}/", $att->file_path);
            Storage::assertExists($att->file_path);
        }
    }

    /**
     * 2. Absentee Auto-Catchup Pack Generation
     */
    public function test_absentee_auto_catchup_pack_generated_only_for_absent_students(): void
    {
        $domain = "http://{$this->tenantA->subdomain}.schoolsaas.test";
        $date = now()->toDateString();

        $studentAbsent = Student::create([
            'tenant_id' => $this->tenantA->id,
            'admission_number' => 'HOR-001',
            'first_name' => 'Absent',
            'last_name' => 'Kid',
            'dob' => '2011-01-01',
            'gender' => 'male',
            'admission_date' => '2026-04-01',
            'status' => 'active',
        ]);
        $studentPresent = Student::create([
            'tenant_id' => $this->tenantA->id,
            'admission_number' => 'HOR-002',
            'first_name' => 'Present',
            'last_name' => 'Kid',
            'dob' => '2011-01-02',
            'gender' => 'female',
            'admission_date' => '2026-04-01',
            'status' => 'active',
        ]);

        Enrollment::create(['tenant_id' => $this->tenantA->id, 'student_id' => $studentAbsent->id, 'academic_year_id' => $this->year2026->id, 'school_class_id' => $this->grade10->id, 'section_id' => $this->sec10A->id, 'status' => 'active']);
        Enrollment::create(['tenant_id' => $this->tenantA->id, 'student_id' => $studentPresent->id, 'academic_year_id' => $this->year2026->id, 'school_class_id' => $this->grade10->id, 'section_id' => $this->sec10A->id, 'status' => 'active']);

        // Mark Student A absent, Student B present
        $this->actingAs($this->teacherA)
            ->post("{$domain}/attendance/mark", [
                'section_id' => $this->sec10A->id,
                'attendance_date' => $date,
                'attendance' => [
                    $studentAbsent->id => ['status' => 'absent'],
                    $studentPresent->id => ['status' => 'present'],
                ],
            ])
            ->assertStatus(302);

        // Publish Math and Science notes for that date/section
        $this->actingAs($this->teacherA)
            ->post("{$domain}/classroom/notes", [
                'section_id' => $this->sec10A->id,
                'subject_id' => $this->math->id,
                'lecture_date' => $date,
                'topic_title' => 'Trigonometry Basics',
                'summary_markdown' => 'sin^2 + cos^2 = 1',
            ])
            ->assertStatus(302);

        $this->actingAs($this->teacherA)
            ->post("{$domain}/classroom/notes", [
                'section_id' => $this->sec10A->id,
                'subject_id' => $this->science->id,
                'lecture_date' => $date,
                'topic_title' => 'Newton Laws',
                'summary_markdown' => 'F = ma',
            ])
            ->assertStatus(302);

        // Absent student has 1 catchup pack for that date; Present student has 0
        $this->assertEquals(1, AbsenteeCatchupPack::where('student_id', $studentAbsent->id)->whereDate('catchup_date', $date)->count());
        $this->assertEquals(0, AbsenteeCatchupPack::where('student_id', $studentPresent->id)->count());
    }

    /**
     * 3. Time-Travel Historical Notes Access
     */
    public function test_student_time_travel_notebook_shows_enrolled_past_and_current_notes_only(): void
    {
        $domain = "http://{$this->tenantA->subdomain}.schoolsaas.test";
        $studentRole = Role::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->where('slug', 'student')->firstOrFail();

        $studentUser = User::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Senior Student',
            'email' => 'senior@horizon.test',
            'password' => Hash::make('Password@123'),
            'role' => 'student',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $studentUser->roles()->attach($studentRole->id);

        $student = Student::create([
            'tenant_id' => $this->tenantA->id,
            'user_id' => $studentUser->id,
            'admission_number' => 'HOR-SR-1',
            'first_name' => 'Senior',
            'last_name' => 'Student',
            'dob' => '2010-05-05',
            'gender' => 'male',
            'admission_date' => '2025-04-01',
            'status' => 'active',
        ]);

        // Enrolled in Grade 9 (2025-2026) and promoted to Grade 10 (2026-2027)
        Enrollment::create(['tenant_id' => $this->tenantA->id, 'student_id' => $student->id, 'academic_year_id' => $this->year2025->id, 'school_class_id' => $this->grade9->id, 'section_id' => $this->sec9A->id, 'status' => 'promoted']);
        Enrollment::create(['tenant_id' => $this->tenantA->id, 'student_id' => $student->id, 'academic_year_id' => $this->year2026->id, 'school_class_id' => $this->grade10->id, 'section_id' => $this->sec10A->id, 'status' => 'active']);

        // Notes in Grade 9 (2025), Grade 10 (2026), and Grade 12 (never enrolled!)
        LectureNote::create([
            'tenant_id' => $this->tenantA->id,
            'academic_year_id' => $this->year2025->id,
            'school_class_id' => $this->grade9->id,
            'section_id' => $this->sec9A->id,
            'subject_id' => $this->math->id,
            'teacher_id' => $this->teacherA->id,
            'lecture_date' => '2025-09-10',
            'topic_title' => 'Grade 9 Polynomials Archive',
            'summary_markdown' => 'Historical polynomial notes',
            'is_published' => true,
        ]);
        LectureNote::create([
            'tenant_id' => $this->tenantA->id,
            'academic_year_id' => $this->year2026->id,
            'school_class_id' => $this->grade10->id,
            'section_id' => $this->sec10A->id,
            'subject_id' => $this->math->id,
            'teacher_id' => $this->teacherA->id,
            'lecture_date' => '2026-09-10',
            'topic_title' => 'Grade 10 Circles Current',
            'summary_markdown' => 'Current grade 10 notes',
            'is_published' => true,
        ]);
        LectureNote::create([
            'tenant_id' => $this->tenantA->id,
            'academic_year_id' => $this->year2026->id,
            'school_class_id' => $this->grade12Other->id,
            'section_id' => $this->sec12A->id,
            'subject_id' => $this->math->id,
            'teacher_id' => $this->teacherA->id,
            'lecture_date' => '2026-09-10',
            'topic_title' => 'Grade 12 Calculus Secret',
            'summary_markdown' => 'Should not be visible',
            'is_published' => true,
        ]);

        $res = $this->actingAs($studentUser)->get("{$domain}/portal/student/notes");
        $res->assertStatus(200);
        $res->assertSee('Grade 9 Polynomials Archive');
        $res->assertSee('Grade 10 Circles Current');
        $res->assertDontSee('Grade 12 Calculus Secret');
    }

    /**
     * 4. Parent Portal IDOR Security
     */
    public function test_parent_portal_multi_child_switcher_and_idor_block(): void
    {
        $domain = "http://{$this->tenantA->subdomain}.schoolsaas.test";
        $parentRole = Role::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->where('slug', 'parent')->firstOrFail();

        $parent1User = User::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Parent One',
            'email' => 'p1@horizon.test',
            'password' => Hash::make('Password@123'),
            'role' => 'parent',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $parent1User->roles()->attach($parentRole->id);
        $guardian1 = Guardian::create(['tenant_id' => $this->tenantA->id, 'user_id' => $parent1User->id, 'full_name' => 'Parent One', 'relationship' => 'father', 'phone' => '+919911000001']);

        $child1 = Student::create(['tenant_id' => $this->tenantA->id, 'admission_number' => 'P1-C1', 'first_name' => 'ChildOne', 'last_name' => 'P1', 'dob' => '2012-01-01', 'gender' => 'male', 'admission_date' => '2026-04-01', 'status' => 'active']);
        $child2 = Student::create(['tenant_id' => $this->tenantA->id, 'admission_number' => 'P1-C2', 'first_name' => 'ChildTwo', 'last_name' => 'P1', 'dob' => '2014-01-01', 'gender' => 'female', 'admission_date' => '2026-04-01', 'status' => 'active']);
        $guardian1->students()->attach([$child1->id => ['is_primary_payer' => true], $child2->id => ['is_primary_payer' => true]]);

        $payment = Payment::create([
            'tenant_id' => $this->tenantA->id,
            'receipt_number' => 'HOR-RCPT-001',
            'student_id' => $child2->id,
            'payment_mode' => 'cash',
            'total_amount' => 50000,
            'paid_at' => now(),
            'status' => 'completed',
        ]);

        // Unlinked Parent 2 child
        $otherChild = Student::create(['tenant_id' => $this->tenantA->id, 'admission_number' => 'P2-C1', 'first_name' => 'OtherKid', 'last_name' => 'P2', 'dob' => '2013-01-01', 'gender' => 'male', 'admission_date' => '2026-04-01', 'status' => 'active']);

        // Parent 1 can switch between Child 1 and Child 2 and download receipt
        $this->actingAs($parent1User)->get("{$domain}/portal/parent?student_id={$child1->id}")->assertStatus(200)->assertSee('ChildOne P1');
        $this->actingAs($parent1User)->get("{$domain}/portal/parent?student_id={$child2->id}")->assertStatus(200)->assertSee('ChildTwo P1');
        $this->actingAs($parent1User)->get("{$domain}/students/{$child2->id}/fees/payments/{$payment->id}/receipt")->assertStatus(200);

        // Parent 1 receives 403 when passing Parent 2's child ID
        $this->actingAs($parent1User)->get("{$domain}/portal/parent?student_id={$otherChild->id}")->assertStatus(403);
    }

    /**
     * 5. Plan Feature Gate & Tenant Isolation
     */
    public function test_plan_feature_gate_and_tenant_isolation_on_digital_classroom(): void
    {
        $domainA = "http://{$this->tenantA->subdomain}.schoolsaas.test";

        // Tenant B note & notice must never leak to Tenant A
        $yearB = AcademicYear::create(['tenant_id' => $this->tenantB->id, 'name' => '2026-2027', 'start_date' => '2026-04-01', 'end_date' => '2027-03-31', 'is_current' => true]);
        $clsB = SchoolClass::create(['tenant_id' => $this->tenantB->id, 'name' => 'Grade 10', 'numeric_order' => 10]);
        $secB = Section::create(['tenant_id' => $this->tenantB->id, 'school_class_id' => $clsB->id, 'name' => 'A']);
        $subB = Subject::create(['tenant_id' => $this->tenantB->id, 'name' => 'Physics', 'code' => 'PHY-101', 'type' => 'core']);
        $teacherB = User::create(['tenant_id' => $this->tenantB->id, 'name' => 'Teacher B', 'email' => 'tb@summit.test', 'password' => Hash::make('Password@123'), 'role' => 'teacher', 'email_verified_at' => now(), 'is_active' => true]);

        LectureNote::create([
            'tenant_id' => $this->tenantB->id,
            'academic_year_id' => $yearB->id,
            'school_class_id' => $clsB->id,
            'section_id' => $secB->id,
            'subject_id' => $subB->id,
            'teacher_id' => $teacherB->id,
            'lecture_date' => '2026-11-28',
            'topic_title' => 'Tenant B Secret Note',
            'summary_markdown' => 'Secret B',
            'is_published' => true,
        ]);
        Notice::create(['tenant_id' => $this->tenantB->id, 'title' => 'Tenant B Secret Notice', 'content' => 'Secret', 'body' => 'Secret']);

        $this->actingAs($this->adminA)->get("{$domainA}/classroom/notes")->assertStatus(200)->assertDontSee('Tenant B Secret Note');
        $this->actingAs($this->adminA)->get("{$domainA}/notices")->assertStatus(200)->assertDontSee('Tenant B Secret Notice');

        // Starter plan with digital_classroom = false gets 403
        $starterPlan = Plan::create([
            'name' => 'Starter No Classroom',
            'slug' => 'starter-no-classroom',
            'price_monthly' => 0,
            'price_yearly' => 0,
            'max_students' => 50,
            'features' => ['digital_classroom' => false, 'attendance' => true, 'fees' => true],
            'is_active' => true,
        ]);
        $this->tenantA->update(['plan_id' => $starterPlan->id]);
        $this->adminA->flushPermissionCache();

        $this->actingAs($this->adminA)->get("{$domainA}/classroom/notes")->assertStatus(403);
        $this->actingAs($this->adminA)->get("{$domainA}/portal/student/notes")->assertStatus(403);
    }
}
