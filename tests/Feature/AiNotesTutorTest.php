<?php

namespace Tests\Feature;

use App\Jobs\IndexLectureNoteJob;
use App\Models\AcademicYear;
use App\Models\AiTutorConversation;
use App\Models\AiTutorMessage;
use App\Models\Enrollment;
use App\Models\LectureNote;
use App\Models\NoteChunk;
use App\Models\Plan;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AI\ClassNotesRagService;
use App\Services\Rbac\TenantRoleProvisioner;
use Database\Seeders\PermissionCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AiNotesTutorTest extends TestCase
{
    use RefreshDatabase;

    protected Plan $enterprisePlan;
    protected Plan $starterPlan;
    protected Tenant $tenantA;
    protected Tenant $tenantB;
    protected User $teacherA;
    protected User $studentUserGrade5A;
    protected User $studentUserStarterB;
    protected Student $studentGrade5A;
    protected Student $studentStarterB;
    protected AcademicYear $yearA;
    protected SchoolClass $grade5A;
    protected SchoolClass $grade10A;
    protected Section $sec5A;
    protected Subject $scienceA;
    protected Subject $scienceB;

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
                    'digital_classroom' => true,
                    'ai_tutor' => true,
                    'notices' => true,
                ],
                'is_active' => true,
            ]
        );
        // Ensure ai_tutor is enabled if enterprise plan already existed
        $features = $this->enterprisePlan->features ?? [];
        $features['ai_tutor'] = true;
        $this->enterprisePlan->update(['features' => $features]);

        $this->starterPlan = Plan::firstOrCreate(
            ['slug' => 'starter'],
            [
                'name' => 'Starter',
                'price_monthly' => 1000,
                'price_yearly' => 10000,
                'max_students' => 100,
                'features' => [
                    'digital_classroom' => true,
                    'ai_tutor' => false,
                    'notices' => true,
                ],
                'is_active' => true,
            ]
        );

        $this->tenantA = Tenant::create([
            'school_name' => 'AI Academy',
            'subdomain' => 'aiacademy',
            'plan_id' => $this->enterprisePlan->id,
            'status' => 'active',
            'trial_ends_at' => now()->addYear(),
        ]);

        $this->tenantB = Tenant::create([
            'school_name' => 'Starter Academy',
            'subdomain' => 'starter',
            'plan_id' => $this->starterPlan->id,
            'status' => 'active',
            'trial_ends_at' => now()->addYear(),
        ]);

        $provisioner->provisionDefaultRoles($this->tenantA);
        $provisioner->provisionDefaultRoles($this->tenantB);

        $teacherRoleA = Role::where('tenant_id', $this->tenantA->id)->where('slug', 'teacher')->firstOrFail();
        $studentRoleA = Role::where('tenant_id', $this->tenantA->id)->where('slug', 'student')->firstOrFail();
        $studentRoleB = Role::where('tenant_id', $this->tenantB->id)->where('slug', 'student')->firstOrFail();

        $this->teacherA = $this->makeUser($this->tenantA, 'Teacher AI', 'teacher@ai.test', 'teacher', $teacherRoleA);
        $this->studentUserGrade5A = $this->makeUser($this->tenantA, 'Grade 5 Student', 'g5@ai.test', 'student', $studentRoleA);
        $this->studentUserStarterB = $this->makeUser($this->tenantB, 'Starter Student', 'stu@starter.test', 'student', $studentRoleB);

        $this->yearA = AcademicYear::create([
            'tenant_id' => $this->tenantA->id,
            'name' => '2026-2027',
            'start_date' => '2026-04-01',
            'end_date' => '2027-03-31',
            'is_current' => true,
        ]);

        $this->grade5A = SchoolClass::create(['tenant_id' => $this->tenantA->id, 'name' => 'Grade 5', 'numeric_order' => 5]);
        $this->grade10A = SchoolClass::create(['tenant_id' => $this->tenantA->id, 'name' => 'Grade 10', 'numeric_order' => 10]);
        $this->sec5A = Section::create(['tenant_id' => $this->tenantA->id, 'school_class_id' => $this->grade5A->id, 'name' => 'A', 'capacity' => 40]);

        $this->scienceA = Subject::create(['tenant_id' => $this->tenantA->id, 'name' => 'Science', 'code' => 'SCI-5', 'type' => 'core']);
        $this->scienceB = Subject::create(['tenant_id' => $this->tenantB->id, 'name' => 'Science', 'code' => 'SCI-B', 'type' => 'core']);

        $this->studentGrade5A = Student::create([
            'tenant_id' => $this->tenantA->id,
            'user_id' => $this->studentUserGrade5A->id,
            'admission_number' => 'AI-001',
            'first_name' => 'Maya',
            'last_name' => 'Rao',
            'gender' => 'female',
            'dob' => '2015-05-01',
            'admission_date' => '2026-04-01',
            'status' => 'active',
        ]);

        Enrollment::create([
            'tenant_id' => $this->tenantA->id,
            'student_id' => $this->studentGrade5A->id,
            'academic_year_id' => $this->yearA->id,
            'school_class_id' => $this->grade5A->id,
            'section_id' => $this->sec5A->id,
            'roll_number' => '1',
            'status' => 'active',
        ]);

        $this->studentStarterB = Student::create([
            'tenant_id' => $this->tenantB->id,
            'user_id' => $this->studentUserStarterB->id,
            'admission_number' => 'ST-001',
            'first_name' => 'Sam',
            'last_name' => 'Lee',
            'gender' => 'male',
            'dob' => '2015-05-01',
            'admission_date' => '2026-04-01',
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

    protected function urlFor(Tenant $tenant, string $path): string
    {
        return "http://{$tenant->subdomain}.schoolsaas.test{$path}";
    }

    public function test_publishing_lecture_note_indexes_tenant_scoped_note_chunks(): void
    {
        $this->actingAs($this->teacherA)
            ->post($this->urlFor($this->tenantA, '/classroom/notes'), [
                'academic_year_id' => $this->yearA->id,
                'school_class_id' => $this->grade5A->id,
                'section_id' => $this->sec5A->id,
                'subject_id' => $this->scienceA->id,
                'lecture_date' => '2026-10-12',
                'topic_title' => 'Photosynthesis Basics',
                'summary_markdown' => 'Chlorophyll absorbs sunlight to convert carbon dioxide and water into glucose and oxygen.',
                'is_published' => '1',
            ])->assertRedirect();

        $note = LectureNote::where('tenant_id', $this->tenantA->id)->firstOrFail();

        $this->assertDatabaseHas('note_chunks', [
            'tenant_id' => $this->tenantA->id,
            'lecture_note_id' => $note->id,
            'school_class_id' => $this->grade5A->id,
            'subject_id' => $this->scienceA->id,
        ]);

        $chunk = NoteChunk::where('lecture_note_id', $note->id)->firstOrFail();
        $this->assertNotEmpty($chunk->embedding_json);
    }

    public function test_rag_service_retrieves_matching_chunks_returns_citations_and_saves_history(): void
    {
        $note = LectureNote::create([
            'tenant_id' => $this->tenantA->id,
            'academic_year_id' => $this->yearA->id,
            'school_class_id' => $this->grade5A->id,
            'section_id' => $this->sec5A->id,
            'subject_id' => $this->scienceA->id,
            'teacher_id' => $this->teacherA->id,
            'lecture_date' => '2026-10-12',
            'topic_title' => 'Photosynthesis Basics',
            'summary_markdown' => 'Chlorophyll inside chloroplasts captures solar energy for photosynthesis.',
            'is_published' => true,
        ]);

        IndexLectureNoteJob::dispatchSync($note);

        /** @var ClassNotesRagService $rag */
        $rag = app(ClassNotesRagService::class);
        $reply = $rag->ask($this->studentGrade5A, $this->scienceA->id, 'How does chlorophyll help in photosynthesis?');

        $this->assertNotEmpty($reply['citations']);
        $this->assertEquals($note->id, $reply['citations'][0]['lecture_note_id']);
        $this->assertStringContainsString('Photosynthesis Basics', $reply['message']->content);

        $this->assertEquals(1, AiTutorConversation::where('student_id', $this->studentGrade5A->id)->count());
        $this->assertEquals(2, AiTutorMessage::where('conversation_id', $reply['conversation']->id)->count());
    }

    public function test_strict_tenant_and_class_isolation_prevents_cross_grade_or_cross_tenant_retrieval(): void
    {
        $sec10A = Section::create(['tenant_id' => $this->tenantA->id, 'school_class_id' => $this->grade10A->id, 'name' => 'A', 'capacity' => 40]);

        // Grade 10 note in Tenant A
        $grade10Note = LectureNote::create([
            'tenant_id' => $this->tenantA->id,
            'academic_year_id' => $this->yearA->id,
            'school_class_id' => $this->grade10A->id,
            'section_id' => $sec10A->id,
            'subject_id' => $this->scienceA->id,
            'teacher_id' => $this->teacherA->id,
            'lecture_date' => '2026-10-14',
            'topic_title' => 'Quantum Mechanics Grade 10',
            'summary_markdown' => 'Schrodinger wave equation describes quantum states.',
            'is_published' => true,
        ]);
        IndexLectureNoteJob::dispatchSync($grade10Note);

        // Tenant B note
        $yearB = AcademicYear::create([
            'tenant_id' => $this->tenantB->id,
            'name' => '2026-2027',
            'start_date' => '2026-04-01',
            'end_date' => '2027-03-31',
            'is_current' => true,
        ]);
        $classB = SchoolClass::create(['tenant_id' => $this->tenantB->id, 'name' => 'Grade 5', 'numeric_order' => 5]);
        $secB = Section::create(['tenant_id' => $this->tenantB->id, 'school_class_id' => $classB->id, 'name' => 'A', 'capacity' => 40]);
        $teacherB = $this->makeUser($this->tenantB, 'Teacher B', 'tb@starter.test', 'teacher', Role::where('tenant_id', $this->tenantB->id)->where('slug', 'teacher')->firstOrFail());

        $tenantBNote = LectureNote::create([
            'tenant_id' => $this->tenantB->id,
            'academic_year_id' => $yearB->id,
            'school_class_id' => $classB->id,
            'section_id' => $secB->id,
            'subject_id' => $this->scienceB->id,
            'teacher_id' => $teacherB->id,
            'lecture_date' => '2026-10-14',
            'topic_title' => 'Tenant B Secret Topic',
            'summary_markdown' => 'Secret Tenant B curriculum.',
            'is_published' => true,
        ]);
        IndexLectureNoteJob::dispatchSync($tenantBNote);

        // Grade 5 Student in Tenant A asks about Quantum Mechanics -> 0 citations (cannot see Grade 10 or Tenant B)
        /** @var ClassNotesRagService $rag */
        $rag = app(ClassNotesRagService::class);
        $reply = $rag->ask($this->studentGrade5A, $this->scienceA->id, 'Explain Schrodinger wave equation');

        $this->assertEmpty($reply['citations']);
        $this->assertStringNotContainsString('Schrodinger', $reply['message']->content);
        $this->assertStringNotContainsString('Secret Tenant B', $reply['message']->content);
    }

    public function test_schools_without_ai_tutor_feature_receive_403_forbidden(): void
    {
        $this->actingAs($this->studentUserStarterB)
            ->get($this->urlFor($this->tenantB, '/portal/student/ai-tutor'))
            ->assertStatus(403);
    }
}
