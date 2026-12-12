<?php

namespace Tests\Feature;

use App\Models\AbsenteeCatchupItem;
use App\Models\AbsenteeCatchupPack;
use App\Models\AcademicYear;
use App\Models\CatchupDoubt;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\LectureNote;
use App\Models\Plan;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Rbac\TenantRoleProvisioner;
use Database\Seeders\PermissionCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AbsenteeCatchupTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenantA;
    protected Tenant $tenantB;
    protected User $teacherA;
    protected User $studentUser;
    protected User $parent1User;
    protected User $parent2User;
    protected AcademicYear $yearA;
    protected SchoolClass $classA;
    protected Section $sectionA;
    protected Subject $math;
    protected Subject $science;
    protected Student $student1;
    protected Student $student2;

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
                'features' => ['attendance' => true, 'digital_classroom' => true, 'fees' => true],
                'is_active' => true,
            ]
        );

        $this->tenantA = Tenant::create([
            'school_name' => 'Catchup Academy',
            'subdomain' => 'catchup',
            'plan_id' => $plan->id,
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

        $teacherRole = Role::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->where('slug', 'teacher')->firstOrFail();
        $studentRole = Role::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->where('slug', 'student')->firstOrFail();
        $parentRole = Role::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->where('slug', 'parent')->firstOrFail();

        $this->teacherA = User::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Teacher Catchup',
            'email' => 'teacher@catchup.test',
            'password' => Hash::make('Password@123'),
            'role' => 'teacher',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $this->teacherA->roles()->attach($teacherRole->id);

        $this->studentUser = User::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Student One',
            'email' => 's1@catchup.test',
            'password' => Hash::make('Password@123'),
            'role' => 'student',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $this->studentUser->roles()->attach($studentRole->id);

        $this->parent1User = User::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Parent One',
            'email' => 'p1@catchup.test',
            'password' => Hash::make('Password@123'),
            'role' => 'parent',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $this->parent1User->roles()->attach($parentRole->id);

        $this->parent2User = User::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Parent Two',
            'email' => 'p2@catchup.test',
            'password' => Hash::make('Password@123'),
            'role' => 'parent',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $this->parent2User->roles()->attach($parentRole->id);

        $this->classA = SchoolClass::create(['tenant_id' => $this->tenantA->id, 'name' => 'Grade 8', 'numeric_order' => 8]);
        $this->sectionA = Section::create(['tenant_id' => $this->tenantA->id, 'school_class_id' => $this->classA->id, 'class_teacher_id' => $this->teacherA->id, 'name' => 'A']);

        $this->math = Subject::create(['tenant_id' => $this->tenantA->id, 'name' => 'Mathematics', 'code' => 'MATH', 'type' => 'core']);
        $this->science = Subject::create(['tenant_id' => $this->tenantA->id, 'name' => 'Science', 'code' => 'SCI', 'type' => 'core']);

        $this->student1 = Student::create([
            'tenant_id' => $this->tenantA->id,
            'user_id' => $this->studentUser->id,
            'admission_number' => 'CAT-001',
            'first_name' => 'Student',
            'last_name' => 'One',
            'dob' => '2012-01-01',
            'gender' => 'male',
            'admission_date' => '2026-04-01',
            'status' => 'active',
        ]);
        $g1 = Guardian::create(['tenant_id' => $this->tenantA->id, 'user_id' => $this->parent1User->id, 'full_name' => 'Parent One', 'relationship' => 'father', 'phone' => '+919900000001']);
        $this->student1->guardians()->attach($g1->id, ['is_primary_payer' => true]);
        Enrollment::create(['tenant_id' => $this->tenantA->id, 'student_id' => $this->student1->id, 'academic_year_id' => $this->yearA->id, 'school_class_id' => $this->classA->id, 'section_id' => $this->sectionA->id, 'status' => 'active']);

        $this->student2 = Student::create([
            'tenant_id' => $this->tenantA->id,
            'admission_number' => 'CAT-002',
            'first_name' => 'Student',
            'last_name' => 'Two',
            'dob' => '2012-02-02',
            'gender' => 'female',
            'admission_date' => '2026-04-01',
            'status' => 'active',
        ]);
        $g2 = Guardian::create(['tenant_id' => $this->tenantA->id, 'user_id' => $this->parent2User->id, 'full_name' => 'Parent Two', 'relationship' => 'mother', 'phone' => '+919900000002']);
        $this->student2->guardians()->attach($g2->id, ['is_primary_payer' => true]);
        Enrollment::create(['tenant_id' => $this->tenantA->id, 'student_id' => $this->student2->id, 'academic_year_id' => $this->yearA->id, 'school_class_id' => $this->classA->id, 'section_id' => $this->sectionA->id, 'status' => 'active']);
    }

    /**
     * 1. Marking absent auto-creates pack + items for published notes; correcting to present cleans up unread pack
     */
    public function test_marking_absent_creates_pack_with_items_and_correcting_to_present_cleans_up(): void
    {
        $domain = "http://{$this->tenantA->subdomain}.schoolsaas.test";
        $today = now()->toDateString();

        // Publish Math note before attendance
        $mathNote = LectureNote::create([
            'tenant_id' => $this->tenantA->id,
            'academic_year_id' => $this->yearA->id,
            'school_class_id' => $this->classA->id,
            'section_id' => $this->sectionA->id,
            'subject_id' => $this->math->id,
            'teacher_id' => $this->teacherA->id,
            'lecture_date' => $today,
            'topic_title' => 'Linear Equations',
            'summary_markdown' => 'ax + b = 0',
            'is_published' => true,
        ]);

        // Mark student1 absent, student2 present
        $this->actingAs($this->teacherA)->post("{$domain}/attendance/mark", [
            'section_id' => $this->sectionA->id,
            'attendance_date' => $today,
            'attendance' => [
                $this->student1->id => ['status' => 'absent'],
                $this->student2->id => ['status' => 'present'],
            ],
        ])->assertStatus(302);

        $pack = AbsenteeCatchupPack::where('student_id', $this->student1->id)->whereDate('catchup_date', $today)->firstOrFail();
        $this->assertEquals('unread', $pack->status);
        $this->assertCount(1, $pack->items);
        $this->assertEquals($mathNote->id, $pack->items->first()->reference_id);
        $this->assertEquals(0, AbsenteeCatchupPack::where('student_id', $this->student2->id)->count());

        // Correct student1 from absent -> present -> unread pack should be cleaned up
        $this->actingAs($this->teacherA)->post("{$domain}/attendance/mark", [
            'section_id' => $this->sectionA->id,
            'attendance_date' => $today,
            'attendance' => [
                $this->student1->id => ['status' => 'present'],
                $this->student2->id => ['status' => 'present'],
            ],
        ])->assertStatus(302);

        $this->assertEquals(0, AbsenteeCatchupPack::where('student_id', $this->student1->id)->count());
    }

    /**
     * 2. Publishing a second note later that day appends to existing pack without duplicating the pack
     */
    public function test_publishing_additional_note_appends_item_without_duplicating_pack(): void
    {
        $domain = "http://{$this->tenantA->subdomain}.schoolsaas.test";
        $today = now()->toDateString();

        // Mark student1 absent
        $this->actingAs($this->teacherA)->post("{$domain}/attendance/mark", [
            'section_id' => $this->sectionA->id,
            'attendance_date' => $today,
            'attendance' => [
                $this->student1->id => ['status' => 'absent'],
                $this->student2->id => ['status' => 'present'],
            ],
        ])->assertStatus(302);

        // Publish Note 1 (Math)
        $this->actingAs($this->teacherA)->post("{$domain}/classroom/notes", [
            'section_id' => $this->sectionA->id,
            'subject_id' => $this->math->id,
            'lecture_date' => $today,
            'topic_title' => 'Quadratic Intro',
            'summary_markdown' => 'Summary 1',
        ])->assertStatus(302);

        // Publish Note 2 (Science) later same day
        $this->actingAs($this->teacherA)->post("{$domain}/classroom/notes", [
            'section_id' => $this->sectionA->id,
            'subject_id' => $this->science->id,
            'lecture_date' => $today,
            'topic_title' => 'Atomic Structure',
            'summary_markdown' => 'Summary 2',
        ])->assertStatus(302);

        $packs = AbsenteeCatchupPack::where('student_id', $this->student1->id)->whereDate('catchup_date', $today)->get();
        $this->assertCount(1, $packs);
        $this->assertCount(2, $packs->first()->items);
    }

    /**
     * 3. Acknowledging all items transitions pack to completed & records completed_at, plus Doubt Q&A
     */
    public function test_acknowledging_all_items_completes_pack_and_supports_doubt_qa(): void
    {
        $domain = "http://{$this->tenantA->subdomain}.schoolsaas.test";
        $today = now()->toDateString();

        $this->actingAs($this->teacherA)->post("{$domain}/attendance/mark", [
            'section_id' => $this->sectionA->id,
            'attendance_date' => $today,
            'attendance' => [
                $this->student1->id => ['status' => 'half_day'],
                $this->student2->id => ['status' => 'present'],
            ],
        ])->assertStatus(302);

        $this->actingAs($this->teacherA)->post("{$domain}/classroom/notes", [
            'section_id' => $this->sectionA->id,
            'subject_id' => $this->math->id,
            'lecture_date' => $today,
            'topic_title' => 'Geometry',
            'summary_markdown' => 'Triangles',
        ])->assertStatus(302);

        $this->actingAs($this->teacherA)->post("{$domain}/classroom/notes", [
            'section_id' => $this->sectionA->id,
            'subject_id' => $this->science->id,
            'lecture_date' => $today,
            'topic_title' => 'Optics',
            'summary_markdown' => 'Light refraction',
        ])->assertStatus(302);

        $pack = AbsenteeCatchupPack::where('student_id', $this->student1->id)->firstOrFail();
        $items = $pack->items;
        $this->assertCount(2, $items);

        // Acknowledge Item 1 -> pack becomes in_progress
        $this->actingAs($this->studentUser)
            ->post("{$domain}/portal/catchup/items/{$items[0]->id}/acknowledge")
            ->assertStatus(302);
        $pack->refresh();
        $this->assertEquals('in_progress', $pack->status);
        $this->assertNull($pack->completed_at);

        // Ask doubt on Item 1 & Teacher replies
        $this->actingAs($this->studentUser)
            ->post("{$domain}/portal/catchup/items/{$items[0]->id}/doubts", [
                'question' => 'Can you explain Pythagoras theorem again?',
            ])
            ->assertStatus(302);

        $doubt = CatchupDoubt::where('catchup_item_id', $items[0]->id)->firstOrFail();
        $this->actingAs($this->teacherA)
            ->post("{$domain}/classroom/catchup-doubts/{$doubt->id}/reply", [
                'teacher_reply' => 'Sure! a^2 + b^2 = c^2 for right triangles.',
            ])
            ->assertStatus(302);
        $this->assertNotNull($doubt->fresh()->replied_at);

        // Acknowledge Item 2 -> pack auto-transitions to completed with completed_at
        $this->actingAs($this->studentUser)
            ->post("{$domain}/portal/catchup/items/{$items[1]->id}/acknowledge")
            ->assertStatus(302);
        $pack->refresh();
        $this->assertEquals('completed', $pack->status);
        $this->assertNotNull($pack->completed_at);
    }

    /**
     * 4. Strict IDOR & Tenant Isolation
     */
    public function test_parent_idor_is_blocked_on_catchup_portal(): void
    {
        $domain = "http://{$this->tenantA->subdomain}.schoolsaas.test";
        $today = now()->toDateString();

        $this->actingAs($this->teacherA)->post("{$domain}/attendance/mark", [
            'section_id' => $this->sectionA->id,
            'attendance_date' => $today,
            'attendance' => [
                $this->student1->id => ['status' => 'present'],
                $this->student2->id => ['status' => 'absent'],
            ],
        ])->assertStatus(302);

        $this->actingAs($this->teacherA)->post("{$domain}/classroom/notes", [
            'section_id' => $this->sectionA->id,
            'subject_id' => $this->math->id,
            'lecture_date' => $today,
            'topic_title' => 'Private Note',
            'summary_markdown' => 'Content',
        ])->assertStatus(302);

        $student2Item = AbsenteeCatchupItem::whereHas('pack', fn ($q) => $q->where('student_id', $this->student2->id))->firstOrFail();

        // Parent 1 cannot view Parent 2's child catchup portal or acknowledge their item
        $this->actingAs($this->parent1User)
            ->get("{$domain}/portal/parent/catchup?student_id={$this->student2->id}")
            ->assertStatus(403);

        $this->actingAs($this->parent1User)
            ->post("{$domain}/portal/catchup/items/{$student2Item->id}/acknowledge")
            ->assertStatus(403);

        // Parent 2 CAN view their own child's catchup portal
        $this->actingAs($this->parent2User)
            ->get("{$domain}/portal/parent/catchup?student_id={$this->student2->id}")
            ->assertStatus(200)
            ->assertSee('Private Note');
    }
}
