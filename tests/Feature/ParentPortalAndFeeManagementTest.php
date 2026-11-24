<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\DiscountPolicy;
use App\Models\FeeHead;
use App\Models\FeeStructure;
use App\Models\Guardian;
use App\Models\Plan;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\Enrollment;
use App\Models\StudentFeeLedger;
use App\Models\Tenant;
use App\Models\TenantFinanceSetting;
use App\Models\User;
use App\Services\UniversalFeeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class ParentPortalAndFeeManagementTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;
    protected User $schoolAdmin;
    protected User $parentUser;
    protected Guardian $guardian;
    protected Student $child1;
    protected Student $child2;
    protected SchoolClass $class1;
    protected SchoolClass $class2;
    protected AcademicYear $academicYear;
    protected FeeStructure $feeStructure;
    protected UniversalFeeService $feeService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->feeService = app(UniversalFeeService::class);

        $plan = Plan::where('slug', 'enterprise')->first() ?? Plan::first();

        // 1. Setup Tenant
        $this->tenant = Tenant::create([
            'school_name' => 'Oakridge International School',
            'subdomain' => 'oakridge',
            'contact_email' => 'admin@oakridge.test',
            'contact_phone' => '+14155552671',
            'plan_id' => $plan->id,
            'status' => 'active',
            'trial_ends_at' => now()->addYear(),
        ]);

        TenantFinanceSetting::create([
            'tenant_id' => $this->tenant->id,
            'currency_code' => 'USD',
            'currency_symbol' => '$',
            'currency_minor_units' => 2,
            'tax_label' => 'Sales Tax',
            'invoice_prefix' => 'OAK-INV',
            'receipt_prefix' => 'OAK-RCPT',
            'credit_note_prefix' => 'OAK-CN',
        ]);

        // 2. Setup Academic Year & Classes
        $this->academicYear = AcademicYear::create([
            'tenant_id' => $this->tenant->id,
            'name' => '2026-2027',
            'start_date' => '2026-08-01',
            'end_date' => '2027-06-30',
            'is_current' => true,
        ]);

        $this->class1 = SchoolClass::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Grade 1',
            'numeric_order' => 1,
        ]);
        $sec1 = Section::create([
            'tenant_id' => $this->tenant->id,
            'school_class_id' => $this->class1->id,
            'name' => 'A',
        ]);

        $this->class2 = SchoolClass::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Grade 2',
            'numeric_order' => 2,
        ]);
        $sec2 = Section::create([
            'tenant_id' => $this->tenant->id,
            'school_class_id' => $this->class2->id,
            'name' => 'A',
        ]);

        // 3. Setup Staff User
        $this->schoolAdmin = User::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Principal Skinner',
            'email' => 'principal@oakridge.test',
            'role' => 'school_admin',
            'password' => Hash::make('Password@123'),
            'is_active' => true,
        ]);

        // 4. Setup Parent User & Guardian with 2 Children
        $this->parentUser = User::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Homer Simpson',
            'email' => 'homer.simpson@springfield.test',
            'role' => 'parent',
            'password' => Hash::make('Password@123'),
            'is_active' => true,
        ]);

        $this->guardian = Guardian::create([
            'tenant_id' => $this->tenant->id,
            'user_id' => $this->parentUser->id,
            'full_name' => 'Homer Simpson',
            'relationship' => 'Father',
            'phone' => '+14155550199',
            'email' => 'homer.simpson@springfield.test',
        ]);

        // Child 1: Bart (Grade 1)
        $this->child1 = Student::create([
            'tenant_id' => $this->tenant->id,
            'admission_number' => 'OAK-101',
            'first_name' => 'Bart',
            'last_name' => 'Simpson',
            'gender' => 'male',
            'dob' => '2019-04-01',
            'admission_date' => '2026-08-15',
            'status' => 'active',
        ]);
        $this->child1->guardians()->attach($this->guardian->id);
        Enrollment::create([
            'tenant_id' => $this->tenant->id,
            'student_id' => $this->child1->id,
            'academic_year_id' => $this->academicYear->id,
            'school_class_id' => $this->class1->id,
            'section_id' => $sec1->id,
            'status' => 'enrolled',
        ]);

        // Child 2: Lisa (Grade 2)
        $this->child2 = Student::create([
            'tenant_id' => $this->tenant->id,
            'admission_number' => 'OAK-102',
            'first_name' => 'Lisa',
            'last_name' => 'Simpson',
            'gender' => 'female',
            'dob' => '2020-05-09',
            'admission_date' => '2026-08-15',
            'status' => 'active',
        ]);
        $this->child2->guardians()->attach($this->guardian->id);
        Enrollment::create([
            'tenant_id' => $this->tenant->id,
            'student_id' => $this->child2->id,
            'academic_year_id' => $this->academicYear->id,
            'school_class_id' => $this->class2->id,
            'section_id' => $sec2->id,
            'status' => 'enrolled',
        ]);

        // 5. Setup Fee Head & Structure
        $feeHead = FeeHead::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Tuition Fee',
            'code' => 'TUIT',
            'category' => 'tuition',
        ]);

        $this->feeStructure = FeeStructure::create([
            'tenant_id' => $this->tenant->id,
            'academic_year_id' => $this->academicYear->id,
            'school_class_id' => null, // applies to all classes
            'fee_head_id' => $feeHead->id,
            'name' => 'Term 1 Tuition',
            'billing_cycle' => 'termly',
            'amount' => 100000, // $1,000.00
            'due_date' => now()->addDays(30),
        ]);
    }

    /**
     * Test Parent Portal renders only linked children and switches child context cleanly.
     */
    public function test_parent_dashboard_renders_child_details_and_handles_child_switcher(): void
    {
        $domain = "http://{$this->tenant->subdomain}.schoolsaas.test";

        // Assign fee to Bart
        $this->feeService->generateStudentFeeLedger($this->child1, $this->feeStructure);

        // 1. Access dashboard as parent
        $response = $this->actingAs($this->parentUser)
            ->get("{$domain}/dashboard");

        $response->assertStatus(200);
        $response->assertSee('Parent Portal');
        $response->assertSee('Bart Simpson');
        $response->assertSee('OAK-101');
        $response->assertSee('$1,000.00'); // Bart's invoice

        // 2. Switch child context to Lisa
        $response2 = $this->actingAs($this->parentUser)
            ->get("{$domain}/dashboard?child_id={$this->child2->id}");

        $response2->assertStatus(200);
        $response2->assertSee('Lisa Simpson');
        $response2->assertSee('OAK-102');
    }

    /**
     * Test Parent cannot access administrative routes (returns 403).
     */
    public function test_parent_cannot_access_administrative_routes(): void
    {
        $domain = "http://{$this->tenant->subdomain}.schoolsaas.test";

        // Try accessing staff directory
        $response = $this->actingAs($this->parentUser)
            ->get("{$domain}/staff");
        $response->assertStatus(403);

        // Try accessing classes
        $response = $this->actingAs($this->parentUser)
            ->get("{$domain}/classes");
        $response->assertStatus(403);

        // Try accessing academic years
        $response = $this->actingAs($this->parentUser)
            ->get("{$domain}/academic-years");
        $response->assertStatus(403);

        // Try accessing finance settings
        $response = $this->actingAs($this->parentUser)
            ->get("{$domain}/finance/settings");
        $response->assertStatus(403);

        // Try accessing fee structures
        $response = $this->actingAs($this->parentUser)
            ->get("{$domain}/finance/structures");
        $response->assertStatus(403);

        // Try accessing class fees page
        $response = $this->actingAs($this->parentUser)
            ->get("{$domain}/finance/class-fees");
        $response->assertStatus(403);

        // Try accessing student admission form
        $response = $this->actingAs($this->parentUser)
            ->get("{$domain}/students/create");
        $response->assertStatus(403);
    }

    /**
     * Test bulk class fee assignment and idempotency on re-assignment.
     */
    public function test_bulk_class_fee_assignment_is_idempotent(): void
    {
        $domain = "http://{$this->tenant->subdomain}.schoolsaas.test";

        // First assignment: Grade 1 (Bart is in Grade 1)
        $response1 = $this->actingAs($this->schoolAdmin)
            ->post("{$domain}/finance/bulk-invoices", [
                'fee_structure_id' => $this->feeStructure->id,
                'school_class_id' => $this->class1->id,
            ]);

        $response1->assertRedirect();
        $response1->assertSessionHas('status');

        // Verify Bart has 1 invoice
        $this->assertDatabaseHas('student_fee_ledgers', [
            'tenant_id' => $this->tenant->id,
            'student_id' => $this->child1->id,
            'fee_structure_id' => $this->feeStructure->id,
            'base_amount' => 100000,
        ]);
        $this->assertEquals(1, StudentFeeLedger::where('student_id', $this->child1->id)->count());

        // Second assignment (re-assign same fee to Grade 1): should skip Bart and not duplicate!
        $response2 = $this->actingAs($this->schoolAdmin)
            ->post("{$domain}/finance/bulk-invoices", [
                'fee_structure_id' => $this->feeStructure->id,
                'school_class_id' => $this->class1->id,
            ]);

        $response2->assertRedirect();
        // Still exactly 1 ledger for Bart
        $this->assertEquals(1, StudentFeeLedger::where('student_id', $this->child1->id)->count());
    }

    /**
     * Test bulk assignment to 'all' classes generates for all classes, skipping existing ones.
     */
    public function test_bulk_fee_assignment_to_all_classes(): void
    {
        $domain = "http://{$this->tenant->subdomain}.schoolsaas.test";

        // Pre-bill Bart
        $this->feeService->generateStudentFeeLedger($this->child1, $this->feeStructure);
        $this->assertEquals(1, StudentFeeLedger::where('student_id', $this->child1->id)->count());
        $this->assertEquals(0, StudentFeeLedger::where('student_id', $this->child2->id)->count());

        // Assign to 'all' classes
        $response = $this->actingAs($this->schoolAdmin)
            ->post("{$domain}/finance/bulk-invoices", [
                'fee_structure_id' => $this->feeStructure->id,
                'school_class_id' => 'all',
            ]);

        $response->assertRedirect();

        // Lisa should now have the fee, while Bart was skipped and not duplicated
        $this->assertEquals(1, StudentFeeLedger::where('student_id', $this->child1->id)->count());
        $this->assertEquals(1, StudentFeeLedger::where('student_id', $this->child2->id)->count());
    }

    /**
     * Test mid-session student admission auto-assigns fees when apply_fees is toggled.
     */
    public function test_mid_session_student_admission_with_fee_auto_assignment(): void
    {
        $domain = "http://{$this->tenant->subdomain}.schoolsaas.test";

        $response = $this->actingAs($this->schoolAdmin)
            ->post("{$domain}/students", [
                'admission_number' => 'OAK-103',
                'first_name' => 'Milhouse',
                'last_name' => 'Van Houten',
                'gender' => 'male',
                'dob' => '2019-07-01',
                'admission_date' => '2026-09-01',
                'school_class_id' => $this->class1->id,
                'section_id' => $this->class1->sections->first()->id,
                'academic_year_id' => $this->academicYear->id,
                'guardian_name' => 'Kirk Van Houten',
                'guardian_relationship' => 'father',
                'guardian_phone' => '+14155550288',
                'guardian_email' => 'kirk@springfield.test',
                'apply_fees' => '1',
                'selected_fee_structures' => [$this->feeStructure->id],
            ]);

        $response->assertRedirect();

        $newStudent = Student::where('first_name', 'Milhouse')->first();
        $this->assertNotNull($newStudent);

        // Verify fee ledger was automatically created
        $this->assertDatabaseHas('student_fee_ledgers', [
            'tenant_id' => $this->tenant->id,
            'student_id' => $newStudent->id,
            'fee_structure_id' => $this->feeStructure->id,
            'base_amount' => 100000,
            'net_payable_amount' => 100000,
            'status' => 'unpaid',
        ]);
    }

    /**
     * Test Class Student Fee matrix page and individual student fee adjustment.
     */
    public function test_class_fees_page_displays_ledgers_and_permits_individual_adjustment(): void
    {
        $domain = "http://{$this->tenant->subdomain}.schoolsaas.test";

        // Generate fee for Bart
        $ledger = $this->feeService->generateStudentFeeLedger($this->child1, $this->feeStructure)->first();

        // 1. Staff can view the class student fee page
        $response = $this->actingAs($this->schoolAdmin)
            ->get("{$domain}/finance/class-fees?school_class_id={$this->class1->id}");

        $response->assertStatus(200);
        $response->assertSee('Class Student Fees');
        $response->assertSee('Bart Simpson');
        $response->assertSee('Term 1 Tuition');
        $response->assertSee('$1,000.00');

        // 2. Staff applies a discount/concession adjustment of $200.00 to Bart's fee
        $adjustResponse = $this->actingAs($this->schoolAdmin)
            ->post("{$domain}/students/{$this->child1->id}/fees/{$ledger->id}/adjust", [
                'adjustment_type' => 'discount',
                'amount_decimal' => '200.00',
                'reason' => 'Academic merit concession approved by Principal',
            ]);

        $adjustResponse->assertRedirect();

        // Fresh check on ledger
        $ledger->refresh();
        $this->assertEquals(20000, $ledger->discount_amount);
        $this->assertEquals(80000, $ledger->net_payable_amount); // $1000 - $200 = $800

        // 3. View class fees page again to see updated net payable
        $responseAfter = $this->actingAs($this->schoolAdmin)
            ->get("{$domain}/finance/class-fees?school_class_id={$this->class1->id}");

        $responseAfter->assertStatus(200);
        $responseAfter->assertSee('$800.00');
        $responseAfter->assertSee('Term 1 Total');
    }

    /**
     * Test Fee Head can be edited successfully.
     */
    public function test_fee_head_can_be_edited(): void
    {
        $domain = "http://{$this->tenant->subdomain}.schoolsaas.test";

        $feeHead = FeeHead::where('tenant_id', $this->tenant->id)->first();

        $response = $this->actingAs($this->schoolAdmin)
            ->put("{$domain}/finance/fee-heads/{$feeHead->id}", [
                'name' => 'Tuition & Academic Support',
                'code' => 'TUIT-ACAD',
                'category' => 'tuition',
                'tax_rate_id' => null,
                'is_refundable' => false,
            ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('fee_heads', [
            'id' => $feeHead->id,
            'name' => 'Tuition & Academic Support',
            'code' => 'TUIT-ACAD',
        ]);
    }

    /**
     * Test Fee Structure schedule can be edited successfully.
     */
    public function test_fee_structure_can_be_edited(): void
    {
        $domain = "http://{$this->tenant->subdomain}.schoolsaas.test";

        $response = $this->actingAs($this->schoolAdmin)
            ->put("{$domain}/finance/fee-structures/{$this->feeStructure->id}", [
                'name' => 'Q1 Revised Tuition Schedule',
                'academic_year_id' => $this->academicYear->id,
                'school_class_id' => $this->class1->id,
                'fee_head_id' => $this->feeStructure->fee_head_id,
                'billing_cycle' => 'quarterly',
                'amount_decimal' => '1200.00',
                'due_date' => now()->addDays(45)->format('Y-m-d'),
                'fine_rule_id' => null,
                'is_optional' => false,
            ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('fee_structures', [
            'id' => $this->feeStructure->id,
            'name' => 'Q1 Revised Tuition Schedule',
            'amount' => 120000,
            'billing_cycle' => 'quarterly',
        ]);
    }
}
