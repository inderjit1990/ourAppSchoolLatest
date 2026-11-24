<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\DiscountPolicy;
use App\Models\FeeAdjustment;
use App\Models\FeeHead;
use App\Models\FeeStructure;
use App\Models\FineRule;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentAdvanceWallet;
use App\Models\StudentFeeLedger;
use App\Models\StudentPayerSplit;
use App\Models\TaxRate;
use App\Models\Tenant;
use App\Models\TenantFinanceSetting;
use App\Models\User;
use App\Services\UniversalFeeService;
use App\Support\MoneyFormatter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UniversalFeeTest extends TestCase
{
    use RefreshDatabase;

    protected UniversalFeeService $feeService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->feeService = app(UniversalFeeService::class);
    }

    /**
     * Test 1: School Currency Formatting & Settings without exchange conversion
     */
    public function test_school_currency_formatting_and_settings_without_conversion(): void
    {
        $plan = Plan::first();

        // School in India (INR ₹)
        $tenantINR = Tenant::create([
            'plan_id' => $plan->id,
            'school_name' => 'Delhi Public Academy',
            'subdomain' => 'delhi-fees',
            'status' => 'trial',
            'trial_ends_at' => now()->addDays(30),
        ]);
        TenantFinanceSetting::create([
            'tenant_id' => $tenantINR->id,
            'currency_code' => 'INR',
            'currency_symbol' => '₹',
            'currency_minor_units' => 2,
        ]);

        // School in Dubai (AED)
        $tenantAED = Tenant::create([
            'plan_id' => $plan->id,
            'school_name' => 'Dubai Modern Academy',
            'subdomain' => 'dubai-fees',
            'status' => 'trial',
            'trial_ends_at' => now()->addDays(30),
        ]);
        TenantFinanceSetting::create([
            'tenant_id' => $tenantAED->id,
            'currency_code' => 'AED',
            'currency_symbol' => 'AED',
            'currency_minor_units' => 2,
        ]);

        // School in New York (USD $)
        $tenantUSD = Tenant::create([
            'plan_id' => $plan->id,
            'school_name' => 'New York Prep',
            'subdomain' => 'ny-fees',
            'status' => 'trial',
            'trial_ends_at' => now()->addDays(30),
        ]);
        TenantFinanceSetting::create([
            'tenant_id' => $tenantUSD->id,
            'currency_code' => 'USD',
            'currency_symbol' => '$',
            'currency_minor_units' => 2,
        ]);

        // Format 125,000 minor units (1,250.00) in each school's currency
        $amountMinor = 125000;

        $formattedINR = MoneyFormatter::format($amountMinor, $tenantINR);
        $this->assertEquals('₹1,250.00', $formattedINR);

        $formattedAED = MoneyFormatter::format($amountMinor, $tenantAED);
        $this->assertEquals('AED 1,250.00', $formattedAED);

        $formattedUSD = MoneyFormatter::format($amountMinor, $tenantUSD);
        $this->assertEquals('$1,250.00', $formattedUSD);
    }

    /**
     * Test 2: Tax & Discount Precision (Inclusive vs Exclusive tax, and capped percentage discount)
     */
    public function test_tax_and_discount_precision_calculation_in_minor_units(): void
    {
        $plan = Plan::first();
        $tenant = Tenant::create([
            'plan_id' => $plan->id,
            'school_name' => 'Tax Test Academy',
            'subdomain' => 'tax-test',
            'status' => 'trial',
            'trial_ends_at' => now()->addDays(30),
        ]);
        TenantFinanceSetting::create([
            'tenant_id' => $tenant->id,
            'currency_code' => 'INR',
            'currency_symbol' => '₹',
            'currency_minor_units' => 2,
        ]);

        $ay = AcademicYear::create([
            'tenant_id' => $tenant->id,
            'name' => '2026-2027',
            'start_date' => '2026-04-01',
            'end_date' => '2027-03-31',
            'is_current' => true,
        ]);

        $student = Student::create([
            'tenant_id' => $tenant->id,
            'admission_number' => 'STU-TAX-01',
            'first_name' => 'Sara',
            'last_name' => 'Khan',
            'dob' => '2015-05-05',
            'gender' => 'female',
            'admission_date' => '2026-04-01',
        ]);

        // Scenario A: Exclusive Tax (18.00% GST on 10,000.00 = 1,000,000 minor units) with 15% Sibling Discount
        $taxExclusive = TaxRate::create([
            'tenant_id' => $tenant->id,
            'name' => 'GST 18%',
            'rate_bps' => 1800, // 18.00%
            'is_inclusive' => false,
        ]);

        $headExclusive = FeeHead::create([
            'tenant_id' => $tenant->id,
            'name' => 'Tuition Exclusive',
            'code' => 'TUIT-EXC',
            'category' => 'tuition',
            'tax_rate_id' => $taxExclusive->id,
        ]);

        $structureExc = FeeStructure::create([
            'tenant_id' => $tenant->id,
            'academic_year_id' => $ay->id,
            'fee_head_id' => $headExclusive->id,
            'name' => 'Term 1 Tuition Exclusive',
            'billing_cycle' => 'termly',
            'amount' => 1000000, // 10,000.00
            'due_date' => '2026-05-15',
        ]);

        // Discount: 15% capped at 1,000.00 (100,000 minor units)
        // 15% of 10,000.00 = 1,500.00 (150,000), capped to 100,000
        $cappedPolicy = DiscountPolicy::create([
            'tenant_id' => $tenant->id,
            'name' => 'Capped Sibling Discount 15%',
            'discount_type' => 'percentage',
            'value' => 1500, // 15.00%
            'max_discount_cap' => 100000, // Max 1,000.00
        ]);

        $ledgersExc = $this->feeService->generateStudentFeeLedger($student, $structureExc, $cappedPolicy);
        $ledgerExc = $ledgersExc->first();

        // Base = 1,000,000
        // Discount = 100,000 (capped)
        // Base after discount = 900,000
        // Tax 18% of 900,000 = 162,000
        // Net payable = 900,000 + 162,000 = 1,062,000
        $this->assertEquals(1000000, $ledgerExc->base_amount);
        $this->assertEquals(100000, $ledgerExc->discount_amount);
        $this->assertEquals(162000, $ledgerExc->tax_amount);
        $this->assertEquals(1062000, $ledgerExc->net_payable_amount);

        // Scenario B: Inclusive Tax (5.00% VAT built-in on 10,500.00 = 1,050,000 minor units) without discount
        $taxInclusive = TaxRate::create([
            'tenant_id' => $tenant->id,
            'name' => 'VAT 5% Inclusive',
            'rate_bps' => 500, // 5.00%
            'is_inclusive' => true,
        ]);

        $headInclusive = FeeHead::create([
            'tenant_id' => $tenant->id,
            'name' => 'Transport Inclusive',
            'code' => 'TRAN-INC',
            'category' => 'transport',
            'tax_rate_id' => $taxInclusive->id,
        ]);

        $structureInc = FeeStructure::create([
            'tenant_id' => $tenant->id,
            'academic_year_id' => $ay->id,
            'fee_head_id' => $headInclusive->id,
            'name' => 'Q1 Transport Inclusive',
            'billing_cycle' => 'quarterly',
            'amount' => 1050000, // 10,500.00
            'due_date' => '2026-05-15',
        ]);

        $ledgersInc = $this->feeService->generateStudentFeeLedger($student, $structureInc);
        $ledgerInc = $ledgersInc->first();

        // Inclusive tax math: 1,050,000 * 500 / 10500 = 50,000
        // Net payable stays 1,050,000
        $this->assertEquals(1050000, $ledgerInc->base_amount);
        $this->assertEquals(50000, $ledgerInc->tax_amount);
        $this->assertEquals(1050000, $ledgerInc->net_payable_amount);
    }

    /**
     * Test 3: Credit Note & Advance Wallet Flow (excess credits to wallet and pays next invoice)
     */
    public function test_credit_note_excess_auto_deposits_to_wallet_and_pays_future_invoice(): void
    {
        $plan = Plan::first();
        $tenant = Tenant::create([
            'plan_id' => $plan->id,
            'school_name' => 'Wallet Academy',
            'subdomain' => 'wallet-test',
            'status' => 'trial',
            'trial_ends_at' => now()->addDays(30),
        ]);
        TenantFinanceSetting::create([
            'tenant_id' => $tenant->id,
            'currency_code' => 'USD',
            'currency_symbol' => '$',
            'currency_minor_units' => 2,
        ]);

        $ay = AcademicYear::create([
            'tenant_id' => $tenant->id,
            'name' => '2026-2027',
            'start_date' => '2026-04-01',
            'end_date' => '2027-03-31',
            'is_current' => true,
        ]);

        $student = Student::create([
            'tenant_id' => $tenant->id,
            'admission_number' => 'STU-WALLET-01',
            'first_name' => 'Liam',
            'last_name' => 'Johnson',
            'dob' => '2016-01-01',
            'gender' => 'male',
            'admission_date' => '2026-04-01',
        ]);

        $feeHead = FeeHead::create([
            'tenant_id' => $tenant->id,
            'name' => 'Tuition',
            'code' => 'TUIT',
            'category' => 'tuition',
        ]);

        // Invoice 1: $1,000.00 (100,000 minor units)
        $structure1 = FeeStructure::create([
            'tenant_id' => $tenant->id,
            'academic_year_id' => $ay->id,
            'fee_head_id' => $feeHead->id,
            'name' => 'Month 1 Tuition',
            'billing_cycle' => 'monthly',
            'amount' => 100000,
            'due_date' => '2026-04-10',
        ]);

        $ledgers1 = $this->feeService->generateStudentFeeLedger($student, $structure1);
        $ledger1 = $ledgers1->first();

        // 1. Fully pay Invoice 1 ($1,000.00)
        $payment1 = $this->feeService->recordPayment(
            student: $student,
            totalAmount: 100000,
            paymentMode: 'card'
        );

        $ledger1->refresh();
        $this->assertEquals(100000, $ledger1->paid_amount);
        $this->assertEquals('paid', $ledger1->status);
        $this->assertEquals(0, $student->advanceBalance());

        // 2. Issue a $300.00 (30,000 minor units) Credit Note concession
        // Net payable drops from $1,000 to $700. Since $1,000 was paid, $300 excess auto-deposits to wallet!
        $this->feeService->applyAdjustment(
            ledger: $ledger1,
            adjustmentType: 'credit_note',
            amount: 30000,
            reason: 'Mid-term transport route adjustment concession'
        );

        $ledger1->refresh();
        $this->assertEquals(70000, $ledger1->net_payable_amount);
        $this->assertEquals(70000, $ledger1->paid_amount);
        $this->assertEquals('paid', $ledger1->status);

        // Advance wallet balance must now be exactly $300.00 (30,000 minor units)
        $this->assertEquals(30000, $student->advanceBalance());

        // 3. Generate Invoice 2 ($250.00 = 25,000 minor units)
        $structure2 = FeeStructure::create([
            'tenant_id' => $tenant->id,
            'academic_year_id' => $ay->id,
            'fee_head_id' => $feeHead->id,
            'name' => 'Month 2 Tuition',
            'billing_cycle' => 'monthly',
            'amount' => 25000,
            'due_date' => '2026-05-10',
        ]);

        $ledgers2 = $this->feeService->generateStudentFeeLedger($student, $structure2);
        $ledger2 = $ledgers2->first();
        $this->assertEquals(25000, $ledger2->remainingDue());

        // 4. Pay Invoice 2 using advance_wallet
        $payment2 = $this->feeService->recordPayment(
            student: $student,
            totalAmount: 25000,
            paymentMode: 'advance_wallet'
        );

        $ledger2->refresh();
        $this->assertEquals(25000, $ledger2->paid_amount);
        $this->assertEquals('paid', $ledger2->status);

        // Remaining wallet balance = 30,000 - 25,000 = 5,000 ($50.00)
        $this->assertEquals(5000, $student->advanceBalance());
    }

    /**
     * Test 4: Debit Note & Late Fine Waiver Flow
     */
    public function test_debit_note_increases_payable_and_fine_waiver_reduces_fine_with_audit_log(): void
    {
        $plan = Plan::first();
        $tenant = Tenant::create([
            'plan_id' => $plan->id,
            'school_name' => 'Debit Fine Academy',
            'subdomain' => 'debit-fine',
            'status' => 'trial',
            'trial_ends_at' => now()->addDays(30),
        ]);
        TenantFinanceSetting::create([
            'tenant_id' => $tenant->id,
            'currency_code' => 'INR',
            'currency_symbol' => '₹',
            'currency_minor_units' => 2,
        ]);

        $ay = AcademicYear::create([
            'tenant_id' => $tenant->id,
            'name' => '2026-2027',
            'start_date' => '2026-04-01',
            'end_date' => '2027-03-31',
            'is_current' => true,
        ]);

        $student = Student::create([
            'tenant_id' => $tenant->id,
            'admission_number' => 'STU-DEBIT-01',
            'first_name' => 'Rohan',
            'last_name' => 'Mehra',
            'dob' => '2015-08-15',
            'gender' => 'male',
            'admission_date' => '2026-04-01',
        ]);

        $feeHead = FeeHead::create([
            'tenant_id' => $tenant->id,
            'name' => 'Library & Lab',
            'code' => 'LIB',
            'category' => 'other',
        ]);

        $structure = FeeStructure::create([
            'tenant_id' => $tenant->id,
            'academic_year_id' => $ay->id,
            'fee_head_id' => $feeHead->id,
            'name' => 'Annual Lab Fee',
            'billing_cycle' => 'annual',
            'amount' => 50000, // ₹500.00
            'due_date' => '2026-04-30',
        ]);

        $ledgers = $this->feeService->generateStudentFeeLedger($student, $structure);
        $ledger = $ledgers->first();
        $this->assertEquals(50000, $ledger->net_payable_amount);

        // 1. Add Debit Note (Damaged lab glassware penalty of ₹150.00 = 15,000 minor units)
        $debitAdj = $this->feeService->applyAdjustment(
            ledger: $ledger,
            adjustmentType: 'debit_note',
            amount: 15000,
            reason: 'Chemistry lab beaker breakage penalty'
        );

        $ledger->refresh();
        $this->assertEquals(65000, $ledger->net_payable_amount); // 50,000 + 15,000 = 65,000
        $this->assertEquals(15000, $ledger->adjustment_net_amount);

        // 2. Add Late Fine penalty (₹50.00 = 5,000 minor units)
        $fineAdj = $this->feeService->applyAdjustment(
            ledger: $ledger,
            adjustmentType: 'fine_added',
            amount: 5000,
            reason: 'Overdue library book fine'
        );

        $ledger->refresh();
        $this->assertEquals(70000, $ledger->net_payable_amount);
        $this->assertEquals(5000, $ledger->fine_amount);

        // 3. Waive the late fine (fine_waived of 5,000)
        $waiverAdj = $this->feeService->applyAdjustment(
            ledger: $ledger,
            adjustmentType: 'fine_waived',
            amount: 5000,
            reason: 'Medical certificate submitted, fine waived by Principal'
        );

        $ledger->refresh();
        $this->assertEquals(65000, $ledger->net_payable_amount);
        $this->assertEquals(0, $ledger->fine_amount);

        // Verify audit log entries
        $logs = AuditLog::where('tenant_id', $tenant->id)
            ->where('event', 'fee.adjustment_applied')
            ->get();
        $this->assertCount(3, $logs);
    }

    /**
     * Test 5: Corporate / Parent Payer Split (70% Sponsor / 30% Parent generates 2 accurate ledgers)
     */
    public function test_corporate_and_parent_payer_split_generates_two_accurate_ledgers(): void
    {
        $plan = Plan::first();
        $tenant = Tenant::create([
            'plan_id' => $plan->id,
            'school_name' => 'Corporate Sponsor Academy',
            'subdomain' => 'sponsor-test',
            'status' => 'trial',
            'trial_ends_at' => now()->addDays(30),
        ]);
        TenantFinanceSetting::create([
            'tenant_id' => $tenant->id,
            'currency_code' => 'AED',
            'currency_symbol' => 'AED',
            'currency_minor_units' => 2,
        ]);

        $ay = AcademicYear::create([
            'tenant_id' => $tenant->id,
            'name' => '2026-2027',
            'start_date' => '2026-04-01',
            'end_date' => '2027-03-31',
            'is_current' => true,
        ]);

        $student = Student::create([
            'tenant_id' => $tenant->id,
            'admission_number' => 'STU-SPONSOR-01',
            'first_name' => 'Hamdan',
            'last_name' => 'Ali',
            'dob' => '2016-02-14',
            'gender' => 'male',
            'admission_date' => '2026-04-01',
        ]);

        $feeHead = FeeHead::create([
            'tenant_id' => $tenant->id,
            'name' => 'Annual Tuition',
            'code' => 'ANN-TUIT',
            'category' => 'tuition',
        ]);

        // Configure Payer Splits:
        // Split 1: 70% (7000 bps) Company Sponsor (Emirates Airlines)
        $splitSponsor = StudentPayerSplit::create([
            'tenant_id' => $tenant->id,
            'student_id' => $student->id,
            'academic_year_id' => $ay->id,
            'payer_name' => 'Emirates Airline Education Grant',
            'fee_head_id' => $feeHead->id,
            'split_percentage_bps' => 7000,
        ]);

        // Split 2: 30% (3000 bps) Parent Co-Pay
        $splitParent = StudentPayerSplit::create([
            'tenant_id' => $tenant->id,
            'student_id' => $student->id,
            'academic_year_id' => $ay->id,
            'payer_name' => 'Ali Family Co-Pay',
            'fee_head_id' => $feeHead->id,
            'split_percentage_bps' => 3000,
        ]);

        // Total fee structure: AED 50,000.00 = 5,000,000 minor units
        $structure = FeeStructure::create([
            'tenant_id' => $tenant->id,
            'academic_year_id' => $ay->id,
            'fee_head_id' => $feeHead->id,
            'name' => 'Annual Grade 5 Tuition',
            'billing_cycle' => 'annual',
            'amount' => 5000000,
            'due_date' => '2026-06-01',
        ]);

        $ledgers = $this->feeService->generateStudentFeeLedger($student, $structure);

        $this->assertCount(2, $ledgers);

        // Ledger 1: 70% of 5,000,000 = 3,500,000 (AED 35,000.00)
        $sponsorLedger = $ledgers->firstWhere('payer_split_id', $splitSponsor->id);
        $this->assertNotNull($sponsorLedger);
        $this->assertEquals(3500000, $sponsorLedger->base_amount);
        $this->assertEquals(3500000, $sponsorLedger->net_payable_amount);

        // Ledger 2: 30% of 5,000,000 = 1,500,000 (AED 15,000.00)
        $parentLedger = $ledgers->firstWhere('payer_split_id', $splitParent->id);
        $this->assertNotNull($parentLedger);
        $this->assertEquals(1500000, $parentLedger->base_amount);
        $this->assertEquals(1500000, $parentLedger->net_payable_amount);
    }

    /**
     * Test 6: Payment Voiding / Cheque Bounce Reversal (restores ledger and writes audit log)
     */
    public function test_payment_voiding_restores_unpaid_ledger_and_records_audit_log(): void
    {
        $plan = Plan::first();
        $tenant = Tenant::create([
            'plan_id' => $plan->id,
            'school_name' => 'Cheque Bounce Academy',
            'subdomain' => 'cheque-bounce',
            'status' => 'trial',
            'trial_ends_at' => now()->addDays(30),
        ]);
        TenantFinanceSetting::create([
            'tenant_id' => $tenant->id,
            'currency_code' => 'INR',
            'currency_symbol' => '₹',
            'currency_minor_units' => 2,
        ]);

        $admin = User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Accounts Officer',
            'email' => 'accounts@cheque.test',
            'password' => Hash::make('Password123!'),
            'role' => 'accountant',
            'email_verified_at' => now(),
        ]);

        $ay = AcademicYear::create([
            'tenant_id' => $tenant->id,
            'name' => '2026-2027',
            'start_date' => '2026-04-01',
            'end_date' => '2027-03-31',
            'is_current' => true,
        ]);

        $student = Student::create([
            'tenant_id' => $tenant->id,
            'admission_number' => 'STU-CHQ-01',
            'first_name' => 'Kavita',
            'last_name' => 'Nair',
            'dob' => '2015-11-20',
            'gender' => 'female',
            'admission_date' => '2026-04-01',
        ]);

        $feeHead = FeeHead::create([
            'tenant_id' => $tenant->id,
            'name' => 'Tuition',
            'code' => 'TUIT',
            'category' => 'tuition',
        ]);

        $structure = FeeStructure::create([
            'tenant_id' => $tenant->id,
            'academic_year_id' => $ay->id,
            'fee_head_id' => $feeHead->id,
            'name' => 'Q1 Tuition',
            'billing_cycle' => 'quarterly',
            'amount' => 4500000, // ₹45,000.00
            'due_date' => '2026-04-15',
        ]);

        $ledgers = $this->feeService->generateStudentFeeLedger($student, $structure);
        $ledger = $ledgers->first();

        // 1. Pay ₹45,000.00 via cheque
        $payment = $this->feeService->recordPayment(
            student: $student,
            totalAmount: 4500000,
            paymentMode: 'cheque',
            options: [
                'cheque_number' => 'CHQ-554433',
                'cheque_status' => 'pending',
            ],
            collector: $admin
        );

        $ledger->refresh();
        $this->assertEquals(4500000, $ledger->paid_amount);
        $this->assertEquals('paid', $ledger->status);

        // 2. Void payment due to cheque bounce
        $this->feeService->voidPayment(
            payment: $payment,
            reason: 'Cheque CHQ-554433 returned unpaid: Insufficient Funds',
            voidedBy: $admin
        );

        $payment->refresh();
        $this->assertEquals('voided', $payment->status);
        $this->assertEquals('bounced', $payment->cheque_status);

        // Ledger must be completely restored to unpaid with 0 paid_amount
        $ledger->refresh();
        $this->assertEquals(0, $ledger->paid_amount);
        $this->assertEquals(4500000, $ledger->remainingDue());
        $this->assertEquals('unpaid', $ledger->status);

        // Audit log verified
        $voidAudit = AuditLog::where('tenant_id', $tenant->id)
            ->where('event', 'payment.voided')
            ->first();
        $this->assertNotNull($voidAudit);
        $this->assertStringContainsString('Insufficient Funds', $voidAudit->new_values['reason']);
    }

    /**
     * Test 7: Tenant Isolation (Tenant A cannot view, adjust, or collect payments on Tenant B's ledgers)
     */
    public function test_tenant_isolation_blocks_cross_tenant_fee_access_and_collection(): void
    {
        $plan = Plan::first();

        // Tenant A
        $tenantA = Tenant::create([
            'plan_id' => $plan->id,
            'school_name' => 'Alpha International',
            'subdomain' => 'alpha-fee',
            'status' => 'trial',
            'trial_ends_at' => now()->addDays(30),
        ]);
        TenantFinanceSetting::create([
            'tenant_id' => $tenantA->id,
            'currency_code' => 'USD',
            'currency_symbol' => '$',
        ]);
        $adminA = User::create([
            'tenant_id' => $tenantA->id,
            'name' => 'Alpha Admin',
            'email' => 'admin@alpha-fee.test',
            'password' => Hash::make('Password123!'),
            'role' => 'school_admin',
            'email_verified_at' => now(),
        ]);

        // Tenant B
        $tenantB = Tenant::create([
            'plan_id' => $plan->id,
            'school_name' => 'Beta International',
            'subdomain' => 'beta-fee',
            'status' => 'trial',
            'trial_ends_at' => now()->addDays(30),
        ]);
        TenantFinanceSetting::create([
            'tenant_id' => $tenantB->id,
            'currency_code' => 'EUR',
            'currency_symbol' => '€',
        ]);
        $adminB = User::create([
            'tenant_id' => $tenantB->id,
            'name' => 'Beta Admin',
            'email' => 'admin@beta-fee.test',
            'password' => Hash::make('Password123!'),
            'role' => 'school_admin',
            'email_verified_at' => now(),
        ]);

        $ayB = AcademicYear::create([
            'tenant_id' => $tenantB->id,
            'name' => '2026-2027',
            'start_date' => '2026-04-01',
            'end_date' => '2027-03-31',
            'is_current' => true,
        ]);

        $studentB = Student::create([
            'tenant_id' => $tenantB->id,
            'admission_number' => 'BETA-STU-01',
            'first_name' => 'Lucas',
            'last_name' => 'Muller',
            'dob' => '2016-04-10',
            'gender' => 'male',
            'admission_date' => '2026-04-01',
        ]);

        $headB = FeeHead::create([
            'tenant_id' => $tenantB->id,
            'name' => 'Beta Tuition',
            'code' => 'BETA-TUIT',
            'category' => 'tuition',
        ]);

        $structureB = FeeStructure::create([
            'tenant_id' => $tenantB->id,
            'academic_year_id' => $ayB->id,
            'fee_head_id' => $headB->id,
            'name' => 'Beta Q1 Fee',
            'billing_cycle' => 'quarterly',
            'amount' => 150000,
            'due_date' => '2026-05-01',
        ]);

        $ledgersB = $this->feeService->generateStudentFeeLedger($studentB, $structureB);
        $ledgerB = $ledgersB->first();

        // 1. Admin A attempts to view Student B's fee ledger page on Alpha domain -> Returns 404
        $resView = $this->actingAs($adminA)->get("http://alpha-fee.schoolsaas.test/students/{$studentB->id}/fees");
        $resView->assertStatus(404);

        // 2. Admin A attempts to collect payment on Student B's ledger -> Returns 404
        $resCollect = $this->actingAs($adminA)->post("http://alpha-fee.schoolsaas.test/students/{$studentB->id}/fees/collect", [
            'amount_decimal' => 1500.00,
            'payment_mode' => 'cash',
        ]);
        $resCollect->assertStatus(404);

        // 3. Admin A attempts to apply adjustment on Student B's ledger -> Returns 404
        $resAdjust = $this->actingAs($adminA)->post("http://alpha-fee.schoolsaas.test/students/{$studentB->id}/fees/{$ledgerB->id}/adjust", [
            'adjustment_type' => 'credit_note',
            'amount_decimal' => 500.00,
            'reason' => 'Unauthorized adjustment attempt',
        ]);
        $resAdjust->assertStatus(404);

        // 4. Eloquent Global Scope verification: Querying StudentFeeLedger under Tenant A returns 0 records
        app()->instance('currentTenant', $tenantA);
        $this->assertEquals(0, StudentFeeLedger::count());
        $this->assertEquals(0, FeeStructure::count());
        $this->assertEquals(0, FeeHead::count());

        app()->forgetInstance('currentTenant');
    }
}
