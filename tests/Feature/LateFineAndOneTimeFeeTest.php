<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\FeeHead;
use App\Models\FeeStructure;
use App\Models\FineRule;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentFeeLedger;
use App\Models\Tenant;
use App\Models\TenantFinanceSetting;
use App\Models\User;
use App\Services\UniversalFeeService;
use Carbon\Carbon;
use Database\Seeders\PermissionCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LateFineAndOneTimeFeeTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;
    protected User $admin;
    protected AcademicYear $academicYear;
    protected SchoolClass $class;
    protected Section $section;
    protected Student $student;
    protected UniversalFeeService $feeService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionCatalogSeeder::class);
        $this->feeService = app(UniversalFeeService::class);

        $plan = Plan::firstOrCreate(
            ['slug' => 'enterprise'],
            [
                'name' => 'Enterprise',
                'price_monthly' => 10000,
                'price_yearly' => 100000,
                'features' => ['fees' => true],
                'is_active' => true,
            ]
        );

        $this->tenant = Tenant::create([
            'school_name' => 'Cambridge High School',
            'subdomain' => 'cambridge',
            'plan_id' => $plan->id,
            'status' => 'active',
            'trial_ends_at' => now()->addYear(),
        ]);

        TenantFinanceSetting::create([
            'tenant_id' => $this->tenant->id,
            'currency_code' => 'USD',
            'currency_symbol' => '$',
            'currency_minor_units' => 2,
            'invoice_prefix' => 'CAM-INV',
            'receipt_prefix' => 'CAM-RCPT',
            'credit_note_prefix' => 'CAM-CN',
        ]);

        $this->admin = User::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Finance Director',
            'email' => 'admin@cambridge.test',
            'role' => 'school_admin',
            'password' => Hash::make('Password@123'),
            'is_active' => true,
        ]);

        $this->academicYear = AcademicYear::create([
            'tenant_id' => $this->tenant->id,
            'name' => '2026-2027',
            'start_date' => '2026-08-01',
            'end_date' => '2027-06-30',
            'is_current' => true,
        ]);

        $this->class = SchoolClass::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Grade 8',
            'numeric_order' => 8,
        ]);

        $this->section = Section::create([
            'tenant_id' => $this->tenant->id,
            'school_class_id' => $this->class->id,
            'name' => 'A',
        ]);

        $this->student = Student::create([
            'tenant_id' => $this->tenant->id,
            'admission_number' => 'CAM-801',
            'first_name' => 'Lucas',
            'last_name' => 'Scott',
            'gender' => 'male',
            'dob' => '2012-05-10',
            'admission_date' => '2026-08-15',
            'status' => 'active',
        ]);
    }

    /**
     * Test 1: Register New Fee Head with Type (Fee vs Fine)
     */
    public function test_register_fee_head_with_type_fee_and_fine(): void
    {
        $domain = "http://{$this->tenant->subdomain}.schoolsaas.test";

        // 1. Register a standard fee head
        $resFee = $this->actingAs($this->admin)
            ->post("{$domain}/finance/fee-heads", [
                'name' => 'Science Lab Fee',
                'type' => 'fee',
                'code' => 'SCI-LAB',
                'category' => 'other',
            ]);
        $resFee->assertSessionHasNoErrors();
        $resFee->assertStatus(302);

        $feeHead = FeeHead::where('tenant_id', $this->tenant->id)->where('code', 'SCI-LAB')->firstOrFail();
        $this->assertTrue($feeHead->isFee());
        $this->assertFalse($feeHead->isFine());

        // 2. Register a fine penalty fee head
        $resFine = $this->actingAs($this->admin)
            ->post("{$domain}/finance/fee-heads", [
                'name' => 'Library Overdue Fine',
                'type' => 'fine',
                'code' => 'LIB-FINE',
                'category' => 'other',
            ]);
        $resFine->assertSessionHasNoErrors();
        $resFine->assertStatus(302);

        $fineHead = FeeHead::where('tenant_id', $this->tenant->id)->where('code', 'LIB-FINE')->firstOrFail();
        $this->assertTrue($fineHead->isFine());
        $this->assertFalse($fineHead->isFee());

        // 3. Verify scope helpers
        $this->assertEquals(1, FeeHead::where('tenant_id', $this->tenant->id)->fees()->count());
        $this->assertEquals(1, FeeHead::where('tenant_id', $this->tenant->id)->fines()->count());
    }

    /**
     * Test 2: Multiple one-time fees can be applicable to the same student,
     * but the same one-time fee cannot be assigned again to the same student.
     */
    public function test_one_time_fee_checkbox_prevents_duplicate_billing_on_selected_fee_head(): void
    {
        $domain = "http://{$this->tenant->subdomain}.schoolsaas.test";

        // 1. Create Fee Head 1: Caution / Security Deposit
        $depositHead = FeeHead::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Caution Security Deposit',
            'type' => 'fee',
            'code' => 'SEC-DEP',
            'category' => 'deposit',
            'is_refundable' => true,
        ]);

        // Create Fee Structure 1 with is_one_time = true
        $resStructure1 = $this->actingAs($this->admin)
            ->post("{$domain}/finance/fee-structures", [
                'academic_year_id' => $this->academicYear->id,
                'school_class_id' => $this->class->id,
                'fee_head_id' => $depositHead->id,
                'name' => 'Caution Deposit (One-Time)',
                'amount_decimal' => '500.00',
                'due_date' => now()->addDays(15)->toDateString(),
                'is_one_time' => 1,
            ]);
        $resStructure1->assertSessionHasNoErrors();
        $resStructure1->assertStatus(302);

        $structureDeposit = FeeStructure::where('tenant_id', $this->tenant->id)->where('fee_head_id', $depositHead->id)->firstOrFail();
        $this->assertTrue($structureDeposit->is_one_time);
        $this->assertFalse($structureDeposit->is_admission_fee);
        $this->assertEquals('one_time', $structureDeposit->billing_cycle);

        // 2. Create Fee Head 2: Term Exam Fee (Another one-time fee)
        $examHead = FeeHead::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Term Exam Fee',
            'type' => 'fee',
            'code' => 'EXAM-FEE',
            'category' => 'activity',
            'is_refundable' => false,
        ]);

        $resStructure2 = $this->actingAs($this->admin)
            ->post("{$domain}/finance/fee-structures", [
                'academic_year_id' => $this->academicYear->id,
                'school_class_id' => $this->class->id,
                'fee_head_id' => $examHead->id,
                'name' => 'Exam fee',
                'amount_decimal' => '150.00',
                'due_date' => now()->addDays(20)->toDateString(),
                'is_one_time' => 1,
            ]);
        $resStructure2->assertSessionHasNoErrors();
        $resStructure2->assertStatus(302);

        $structureExam = FeeStructure::where('tenant_id', $this->tenant->id)->where('fee_head_id', $examHead->id)->firstOrFail();
        $this->assertTrue($structureExam->is_one_time);
        $this->assertFalse($structureExam->is_admission_fee);

        // 3. Create Fee Head 3: Admission Fee
        $admissionHead = FeeHead::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Admission Fee',
            'type' => 'fee',
            'code' => 'ADM-FEE',
            'category' => 'tuition',
            'is_refundable' => false,
        ]);

        $resStructure3 = $this->actingAs($this->admin)
            ->post("{$domain}/finance/fee-structures", [
                'academic_year_id' => $this->academicYear->id,
                'school_class_id' => $this->class->id,
                'fee_head_id' => $admissionHead->id,
                'name' => 'One-Time Admission Fee',
                'amount_decimal' => '1000.00',
                'due_date' => now()->addDays(5)->toDateString(),
                'is_one_time' => 1,
            ]);
        $resStructure3->assertSessionHasNoErrors();
        $resStructure3->assertStatus(302);

        $structureAdmission = FeeStructure::where('tenant_id', $this->tenant->id)->where('fee_head_id', $admissionHead->id)->firstOrFail();
        $this->assertTrue($structureAdmission->is_one_time);
        $this->assertTrue($structureAdmission->is_admission_fee);

        // --- VERIFY MULTIPLE ONE-TIME FEES CAN BE ASSIGNED TO THE SAME STUDENT ---
        // A. Assign One-Time Admission Fee to Lucas -> Allowed
        $canAssignAdmission = $this->feeService->canAssignToStudent($this->student, $structureAdmission);
        $this->assertTrue($canAssignAdmission['allowed']);
        $this->feeService->generateStudentFeeLedger($this->student, $structureAdmission);

        // B. Assign Caution Deposit to Lucas -> Allowed (Must not be blocked by Admission Fee!)
        $canAssignDeposit = $this->feeService->canAssignToStudent($this->student, $structureDeposit);
        $this->assertTrue($canAssignDeposit['allowed']);
        $this->feeService->generateStudentFeeLedger($this->student, $structureDeposit);

        // C. Assign Exam Fee to Lucas -> Allowed (Must not be blocked by prior one-time fees!)
        $canAssignExam = $this->feeService->canAssignToStudent($this->student, $structureExam);
        $this->assertTrue($canAssignExam['allowed']);
        $this->feeService->generateStudentFeeLedger($this->student, $structureExam);

        // Student now has all 3 one-time fee ledgers
        $totalOneTimeLedgers = StudentFeeLedger::where('tenant_id', $this->tenant->id)
            ->where('student_id', $this->student->id)
            ->count();
        $this->assertEquals(3, $totalOneTimeLedgers);

        // --- VERIFY THE SAME ONE-TIME FEE CANNOT BE ASSIGNED AGAIN ---
        // Attempting to assign Caution Deposit again -> Rejected
        $canAssignDepositAgain = $this->feeService->canAssignToStudent($this->student, $structureDeposit);
        $this->assertFalse($canAssignDepositAgain['allowed']);
        $this->assertStringContainsString('already been charged', $canAssignDepositAgain['reason']);

        // Attempting to assign Exam Fee again -> Rejected
        $canAssignExamAgain = $this->feeService->canAssignToStudent($this->student, $structureExam);
        $this->assertFalse($canAssignExamAgain['allowed']);
        $this->assertStringContainsString('already been charged', $canAssignExamAgain['reason']);

        // Attempting to assign Admission Fee again -> Rejected
        $canAssignAdmissionAgain = $this->feeService->canAssignToStudent($this->student, $structureAdmission);
        $this->assertFalse($canAssignAdmissionAgain['allowed']);
        $this->assertStringContainsString('already been charged', $canAssignAdmissionAgain['reason']);
    }

    /**
     * Test 3: Late Fine Collection as a SEPARATE fee line item and ledger
     */
    public function test_late_fine_collection_creates_separate_fee_ledger_and_receipt_line(): void
    {
        $domain = "http://{$this->tenant->subdomain}.schoolsaas.test";

        // 1. Create Tuition Fee Head and Fine Rule
        $tuitionHead = FeeHead::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Grade 8 Tuition',
            'type' => 'fee',
            'code' => 'TUIT-G8',
            'category' => 'tuition',
        ]);

        $fineRule = FineRule::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Daily Late Penalty',
            'grace_days' => 2,
            'fine_type' => 'per_day',
            'fine_value' => 1000, // $10.00 / day
            'max_fine_cap' => 10000, // $100.00 max
        ]);

        // Fee structure due 10 days ago (8 effective days late * $10 = $80 late fine)
        $pastDueDate = Carbon::today()->subDays(10)->toDateString();

        $tuitionStructure = FeeStructure::create([
            'tenant_id' => $this->tenant->id,
            'academic_year_id' => $this->academicYear->id,
            'school_class_id' => $this->class->id,
            'fee_head_id' => $tuitionHead->id,
            'fine_rule_id' => $fineRule->id,
            'name' => 'Grade 8 Tuition Q1',
            'billing_cycle' => 'quarterly',
            'amount' => 100000, // $1,000.00
            'due_date' => $pastDueDate,
        ]);

        $ledgers = $this->feeService->generateStudentFeeLedger($this->student, $tuitionStructure);
        $tuitionLedger = $ledgers[0];
        $this->assertEquals(100000, $tuitionLedger->base_amount);

        // Accrued fine calculation: 10 days late - 2 grace days = 8 days * $10 = $80.00 (8000 minor units)
        $accruedFine = $tuitionLedger->unappliedAccruedFine();
        $this->assertEquals(8000, $accruedFine);

        // 2. Perform Payment Collection with Base Tuition and Separate Late Fine checked
        $collectResponse = $this->actingAs($this->admin)
            ->post("{$domain}/students/{$this->student->id}/fees/collect", [
                'amount_decimal' => '1080.00', // $1,000 tuition + $80 late fine
                'payment_mode' => 'cash',
                'allocations' => [
                    $tuitionLedger->id => '1000.00',
                ],
                'fine_allocations' => [
                    $tuitionLedger->id => '80.00',
                ],
                'notes' => 'Tuition with separate late fine collection',
            ]);

        $collectResponse->assertSessionHasNoErrors();
        $collectResponse->assertStatus(302);

        // 3. Verify Payment and Allocations
        $payment = Payment::where('tenant_id', $this->tenant->id)
            ->where('student_id', $this->student->id)
            ->with('allocations.ledger.feeHead')
            ->firstOrFail();

        $this->assertEquals(108000, $payment->total_amount); // $1,080.00
        $this->assertCount(2, $payment->allocations); // TWO separate allocations!

        // Find the separate late fine ledger
        $fineLedger = StudentFeeLedger::where('tenant_id', $this->tenant->id)
            ->where('student_id', $this->student->id)
            ->where('parent_ledger_id', $tuitionLedger->id)
            ->firstOrFail();

        $this->assertEquals(8000, $fineLedger->base_amount);
        $this->assertEquals('paid', $fineLedger->status);
        $this->assertTrue($fineLedger->feeHead->isFine());
        $this->assertEquals('Late Fee Fine', $fineLedger->feeHead->name);

        // Tuition ledger is now fully paid
        $tuitionLedger->refresh();
        $this->assertEquals('paid', $tuitionLedger->status);
        $this->assertEquals(100000, $tuitionLedger->paid_amount);

        // Verified: The unapplied fine on the tuition ledger is now 0 because the child fine ledger handled it!
        $this->assertEquals(0, $tuitionLedger->unappliedAccruedFine());

        // 4. Verify Receipt View separates base tuition and late fine
        $receiptResponse = $this->actingAs($this->admin)
            ->get("{$domain}/students/{$this->student->id}/fees/payments/{$payment->id}/receipt");

        $receiptResponse->assertStatus(200);
        $receiptResponse->assertSee('Grade 8 Tuition');
        $receiptResponse->assertSee('Late Fee Fine');
        $receiptResponse->assertSee('FINE');
        $receiptResponse->assertSee('$1,000.00');
        $receiptResponse->assertSee('$80.00');
        $receiptResponse->assertSee('$1,080.00');
    }
}
