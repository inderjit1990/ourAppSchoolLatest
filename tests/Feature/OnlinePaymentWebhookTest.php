<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\Enrollment;
use App\Models\FeeHead;
use App\Models\FeeStructure;
use App\Models\Guardian;
use App\Models\OnlinePaymentOrder;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentFeeLedger;
use App\Models\Tenant;
use App\Models\TenantFinanceSetting;
use App\Models\TenantPaymentGateway;
use App\Models\User;
use App\Services\Rbac\TenantRoleProvisioner;
use Database\Seeders\PermissionCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class OnlinePaymentWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;
    protected User $parent1;
    protected User $parent2;
    protected Guardian $guardian1;
    protected Guardian $guardian2;
    protected Student $student1;
    protected Student $student2;
    protected StudentFeeLedger $ledger1;
    protected StudentFeeLedger $ledger2;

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
                'features' => ['fees' => true, 'notices' => true],
                'is_active' => true,
            ]
        );

        $this->tenant = Tenant::create([
            'school_name' => 'Gateway High',
            'subdomain' => 'gatewayhigh',
            'plan_id' => $plan->id,
            'status' => 'active',
            'trial_ends_at' => now()->addYear(),
        ]);

        TenantFinanceSetting::create([
            'tenant_id' => $this->tenant->id,
            'currency_code' => 'INR',
            'currency_symbol' => '₹',
            'currency_minor_units' => 2,
            'invoice_prefix' => 'GWH-INV',
            'receipt_prefix' => 'GWH-RCPT',
            'credit_note_prefix' => 'GWH-CN',
        ]);

        $provisioner->provisionDefaultRoles($this->tenant);
        $parentRole = Role::where('tenant_id', $this->tenant->id)->where('slug', 'parent')->firstOrFail();

        $this->parent1 = $this->makeParent('Parent 1', 'p1@gwh.test', $parentRole);
        $this->parent2 = $this->makeParent('Parent 2', 'p2@gwh.test', $parentRole);

        $year = AcademicYear::create([
            'tenant_id' => $this->tenant->id,
            'name' => '2026-2027',
            'start_date' => '2026-04-01',
            'end_date' => '2027-03-31',
            'is_current' => true,
        ]);

        $class = SchoolClass::create(['tenant_id' => $this->tenant->id, 'name' => 'Grade 6', 'numeric_order' => 6]);
        $section = Section::create(['tenant_id' => $this->tenant->id, 'school_class_id' => $class->id, 'name' => 'A', 'capacity' => 40]);

        $head = FeeHead::create(['tenant_id' => $this->tenant->id, 'name' => 'Tuition Fee', 'code' => 'TUI-6', 'category' => 'tuition']);
        $structure = FeeStructure::create([
            'tenant_id' => $this->tenant->id,
            'academic_year_id' => $year->id,
            'school_class_id' => $class->id,
            'fee_head_id' => $head->id,
            'name' => 'Q1 Tuition',
            'amount' => 500000,
            'billing_cycle' => 'quarterly',
        ]);

        $this->student1 = $this->makeStudent('GWH-01', 'Aarav', 'Sharma', $year, $class, $section);
        $this->student2 = $this->makeStudent('GWH-02', 'Vihaan', 'Verma', $year, $class, $section);

        $this->guardian1 = Guardian::create(['tenant_id' => $this->tenant->id, 'user_id' => $this->parent1->id, 'full_name' => 'Parent 1', 'email' => 'p1@gwh.test', 'phone' => '9990001111']);
        $this->guardian1->students()->attach($this->student1->id);

        $this->guardian2 = Guardian::create(['tenant_id' => $this->tenant->id, 'user_id' => $this->parent2->id, 'full_name' => 'Parent 2', 'email' => 'p2@gwh.test', 'phone' => '9990002222']);
        $this->guardian2->students()->attach($this->student2->id);

        $this->ledger1 = $this->makeLedger($this->student1, $structure, 500000);
        $this->ledger2 = $this->makeLedger($this->student2, $structure, 500000);
    }

    protected function makeParent(string $name, string $email, Role $role): User
    {
        $u = User::create([
            'tenant_id' => $this->tenant->id,
            'name' => $name,
            'email' => $email,
            'password' => Hash::make('password'),
            'role' => 'parent',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $u->roles()->attach($role->id);

        return $u;
    }

    protected function makeStudent(string $adm, string $first, string $last, AcademicYear $year, SchoolClass $class, Section $section): Student
    {
        $s = Student::create([
            'tenant_id' => $this->tenant->id,
            'admission_number' => $adm,
            'first_name' => $first,
            'last_name' => $last,
            'gender' => 'male',
            'dob' => '2014-01-01',
            'admission_date' => '2026-04-01',
            'status' => 'active',
        ]);

        Enrollment::create([
            'tenant_id' => $this->tenant->id,
            'student_id' => $s->id,
            'academic_year_id' => $year->id,
            'school_class_id' => $class->id,
            'section_id' => $section->id,
            'roll_number' => $adm,
            'status' => 'active',
        ]);

        return $s;
    }

    protected function makeLedger(Student $student, FeeStructure $structure, int $amount): StudentFeeLedger
    {
        return StudentFeeLedger::create([
            'tenant_id' => $this->tenant->id,
            'academic_year_id' => $structure->academic_year_id,
            'fee_head_id' => $structure->fee_head_id,
            'student_id' => $student->id,
            'fee_structure_id' => $structure->id,
            'invoice_number' => 'GWH-INV-' . $student->admission_number,
            'billing_month' => '2026-04',
            'due_date' => '2026-04-15',
            'base_amount' => $amount,
            'net_payable_amount' => $amount,
            'paid_amount' => 0,
            'status' => 'pending',
        ]);
    }

    protected function urlFor(string $path): string
    {
        return "http://{$this->tenant->subdomain}.schoolsaas.test{$path}";
    }

    public function test_valid_razorpay_webhook_settles_order_and_marks_ledger_paid(): void
    {
        TenantPaymentGateway::create([
            'tenant_id' => $this->tenant->id,
            'provider' => 'razorpay',
            'is_active' => true,
            'is_test_mode' => true,
            'public_key' => 'rzp_test_123',
            'secret_key' => 'rzp_sec_123',
            'webhook_secret' => 'whsec_rzp_secret',
        ]);

        $order = OnlinePaymentOrder::create([
            'tenant_id' => $this->tenant->id,
            'order_reference' => 'ORD-2026-00001',
            'student_id' => $this->student1->id,
            'guardian_id' => $this->guardian1->id,
            'provider' => 'razorpay',
            'gateway_order_id' => 'order_rzp_999',
            'currency' => 'INR',
            'amount' => 500000,
            'ledger_allocations' => [['ledger_id' => $this->ledger1->id, 'amount' => 500000]],
            'status' => 'pending',
        ]);

        $rawPayload = json_encode([
            'event' => 'payment.captured',
            'payload' => [
                'payment' => [
                    'entity' => [
                        'id' => 'pay_rzp_abc123',
                        'order_id' => 'order_rzp_999',
                        'amount' => 500000,
                    ],
                ],
            ],
        ]);
        $sig = hash_hmac('sha256', (string) $rawPayload, 'whsec_rzp_secret');

        $this->call(
            'POST',
            $this->urlFor("/webhooks/payments/razorpay/{$this->tenant->id}"),
            [],
            [],
            [],
            ['HTTP_X_RAZORPAY_SIGNATURE' => $sig, 'CONTENT_TYPE' => 'application/json'],
            (string) $rawPayload
        )->assertOk();

        $order->refresh();
        $this->ledger1->refresh();

        $this->assertEquals('paid', $order->status);
        $this->assertNotNull($order->payment_id);
        $this->assertEquals('paid', $this->ledger1->status);
        $this->assertEquals(500000, $this->ledger1->paid_amount);

        $payment = Payment::findOrFail($order->payment_id);
        $this->assertStringStartsWith('GWH-RCPT', $payment->receipt_number);
        $this->assertEquals('online_gateway', $payment->payment_mode);

        $this->assertDatabaseHas('audit_logs', [
            'tenant_id' => $this->tenant->id,
            'event' => 'payment.online_settled',
            'auditable_id' => $order->id,
        ]);
    }

    public function test_tampered_stripe_webhook_signature_returns_401_and_leaves_ledger_unpaid(): void
    {
        TenantPaymentGateway::create([
            'tenant_id' => $this->tenant->id,
            'provider' => 'stripe',
            'is_active' => true,
            'is_test_mode' => true,
            'webhook_secret' => 'whsec_stripe_secret',
        ]);

        OnlinePaymentOrder::create([
            'tenant_id' => $this->tenant->id,
            'order_reference' => 'ORD-2026-00002',
            'student_id' => $this->student1->id,
            'guardian_id' => $this->guardian1->id,
            'provider' => 'stripe',
            'gateway_order_id' => 'cs_test_999',
            'currency' => 'INR',
            'amount' => 500000,
            'ledger_allocations' => [['ledger_id' => $this->ledger1->id, 'amount' => 500000]],
            'status' => 'pending',
        ]);

        $originalPayload = json_encode([
            'type' => 'checkout.session.completed',
            'data' => ['object' => ['id' => 'cs_test_999', 'payment_intent' => 'pi_123']],
        ]);
        $ts = time();
        $validSig = hash_hmac('sha256', "{$ts}.{$originalPayload}", 'whsec_stripe_secret');

        // Tamper 1 character in payload
        $tamperedPayload = str_replace('pi_123', 'pi_124', (string) $originalPayload);

        $this->call(
            'POST',
            $this->urlFor("/webhooks/payments/stripe/{$this->tenant->id}"),
            [],
            [],
            [],
            ['HTTP_STRIPE_SIGNATURE' => "t={$ts},v1={$validSig}", 'CONTENT_TYPE' => 'application/json'],
            $tamperedPayload
        )->assertStatus(401);

        $this->ledger1->refresh();
        $this->assertEquals('pending', $this->ledger1->status);
        $this->assertEquals(0, $this->ledger1->paid_amount);
    }

    public function test_webhook_replay_is_strictly_idempotent_and_never_double_credits(): void
    {
        TenantPaymentGateway::create([
            'tenant_id' => $this->tenant->id,
            'provider' => 'razorpay',
            'is_active' => true,
            'is_test_mode' => true,
            'webhook_secret' => 'whsec_rzp_replay',
        ]);

        OnlinePaymentOrder::create([
            'tenant_id' => $this->tenant->id,
            'order_reference' => 'ORD-2026-00003',
            'student_id' => $this->student1->id,
            'guardian_id' => $this->guardian1->id,
            'provider' => 'razorpay',
            'gateway_order_id' => 'order_rzp_replay',
            'currency' => 'INR',
            'amount' => 500000,
            'ledger_allocations' => [['ledger_id' => $this->ledger1->id, 'amount' => 500000]],
            'status' => 'pending',
        ]);

        $rawPayload = json_encode([
            'event' => 'payment.captured',
            'payload' => ['payment' => ['entity' => ['id' => 'pay_rzp_replay1', 'order_id' => 'order_rzp_replay']]],
        ]);
        $sig = hash_hmac('sha256', (string) $rawPayload, 'whsec_rzp_replay');

        // Send twice
        for ($i = 0; $i < 2; $i++) {
            $this->call(
                'POST',
                $this->urlFor("/webhooks/payments/razorpay/{$this->tenant->id}"),
                [],
                [],
                [],
                ['HTTP_X_RAZORPAY_SIGNATURE' => $sig, 'CONTENT_TYPE' => 'application/json'],
                (string) $rawPayload
            )->assertOk();
        }

        $this->assertEquals(1, Payment::where('tenant_id', $this->tenant->id)->count());
        $this->ledger1->refresh();
        $this->assertEquals(500000, $this->ledger1->paid_amount);
    }

    public function test_parent_checkout_enforces_strict_idor_protection(): void
    {
        TenantPaymentGateway::create([
            'tenant_id' => $this->tenant->id,
            'provider' => 'mock',
            'is_active' => true,
            'is_test_mode' => true,
            'webhook_secret' => 'whsec_mock',
        ]);

        // Parent 1 tries to initiate checkout for Parent 2's child (student2) -> 403 Forbidden
        $this->actingAs($this->parent1)
            ->post($this->urlFor('/portal/parent/fees/checkout'), [
                'student_id' => $this->student2->id,
                'provider' => 'mock',
                'ledger_ids' => [$this->ledger2->id],
            ])->assertStatus(403);

        $this->assertEquals(0, OnlinePaymentOrder::where('tenant_id', $this->tenant->id)->count());
    }
}
