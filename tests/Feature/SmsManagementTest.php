<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\Enrollment;
use App\Models\FeeHead;
use App\Models\Guardian;
use App\Models\Plan;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\SmsCampaign;
use App\Models\SmsLog;
use App\Models\Student;
use App\Models\StudentFeeLedger;
use App\Models\Tenant;
use App\Models\TenantFinanceSetting;
use App\Models\TenantSmsWallet;
use App\Models\User;
use App\Services\Rbac\TenantRoleProvisioner;
use App\Services\Sms\MessagingService;
use Database\Seeders\PermissionCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SmsManagementTest extends TestCase
{
    use RefreshDatabase;

    protected Plan $plan;
    protected Tenant $tenantA;
    protected Tenant $tenantB;
    protected User $superAdmin;
    protected User $adminA;
    protected User $adminB;
    protected AcademicYear $yearA;
    protected SchoolClass $classA;
    protected Section $sectionA;
    protected MessagingService $messaging;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionCatalogSeeder::class);
        $this->messaging = app(MessagingService::class);
        $provisioner = app(TenantRoleProvisioner::class);

        $this->plan = Plan::firstOrCreate(
            ['slug' => 'enterprise'],
            [
                'name' => 'Enterprise',
                'price_monthly' => 10000,
                'price_yearly' => 100000,
                'max_students' => 500,
                'features' => ['fees' => true, 'attendance' => true, 'sms_alerts' => true],
                'is_active' => true,
            ]
        );

        $this->superAdmin = User::create([
            'tenant_id' => null,
            'name' => 'Super Admin',
            'email' => 'superadmin@schoolsaas.test',
            'password' => Hash::make('Password@123'),
            'role' => 'super_admin',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);

        $this->tenantA = Tenant::create([
            'school_name' => 'Alpha SMS School',
            'subdomain' => 'alphasms',
            'plan_id' => $this->plan->id,
            'status' => 'active',
            'trial_ends_at' => now()->addYear(),
        ]);
        TenantFinanceSetting::create([
            'tenant_id' => $this->tenantA->id,
            'currency_code' => 'INR',
            'currency_symbol' => '₹',
            'currency_minor_units' => 2,
            'invoice_prefix' => 'ALP-INV',
            'receipt_prefix' => 'ALP-RCPT',
            'credit_note_prefix' => 'ALP-CN',
        ]);
        $provisioner->provisionDefaultRoles($this->tenantA);
        $this->yearA = AcademicYear::create([
            'tenant_id' => $this->tenantA->id,
            'name' => '2026-2027',
            'start_date' => '2026-04-01',
            'end_date' => '2027-03-31',
            'is_current' => true,
        ]);
        $this->classA = SchoolClass::create(['tenant_id' => $this->tenantA->id, 'name' => 'Grade 5', 'numeric_order' => 5]);
        $this->sectionA = Section::create(['tenant_id' => $this->tenantA->id, 'school_class_id' => $this->classA->id, 'name' => 'A']);

        $adminRoleA = Role::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->where('slug', 'school_admin')->firstOrFail();
        $this->adminA = User::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Admin A',
            'email' => 'admin@alphasms.test',
            'password' => Hash::make('Password@123'),
            'role' => 'school_admin',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $this->adminA->roles()->attach($adminRoleA->id);

        // Tenant B
        $this->tenantB = Tenant::create([
            'school_name' => 'Beta SMS School',
            'subdomain' => 'betasms',
            'plan_id' => $this->plan->id,
            'status' => 'active',
            'trial_ends_at' => now()->addYear(),
        ]);
        $provisioner->provisionDefaultRoles($this->tenantB);
        $adminRoleB = Role::withoutGlobalScopes()->where('tenant_id', $this->tenantB->id)->where('slug', 'school_admin')->firstOrFail();
        $this->adminB = User::create([
            'tenant_id' => $this->tenantB->id,
            'name' => 'Admin B',
            'email' => 'admin@betasms.test',
            'password' => Hash::make('Password@123'),
            'role' => 'school_admin',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $this->adminB->roles()->attach($adminRoleB->id);
    }

    protected function seedParents(int $count): array
    {
        $students = [];
        for ($i = 1; $i <= $count; $i++) {
            $student = Student::create([
                'tenant_id' => $this->tenantA->id,
                'admission_number' => "SMS-00{$i}",
                'first_name' => "Student{$i}",
                'last_name' => 'Test',
                'dob' => '2015-01-01',
                'gender' => 'male',
                'admission_date' => '2026-04-01',
                'status' => 'active',
            ]);
            $guardian = Guardian::create([
                'tenant_id' => $this->tenantA->id,
                'full_name' => "Guardian {$i}",
                'relationship' => 'father',
                'phone' => "+91987650000{$i}",
            ]);
            $student->guardians()->attach($guardian->id, ['is_primary_payer' => true]);
            Enrollment::create([
                'tenant_id' => $this->tenantA->id,
                'student_id' => $student->id,
                'academic_year_id' => $this->yearA->id,
                'school_class_id' => $this->classA->id,
                'section_id' => $this->sectionA->id,
                'status' => 'active',
            ]);
            $students[] = $student;
        }
        return $students;
    }

    /**
     * 1. Segment calculation math (GSM ASCII & Unicode & WhatsApp)
     */
    public function test_segment_calculation_math(): void
    {
        $ascii150 = str_repeat('A', 150);
        $ascii200 = str_repeat('B', 200);
        $unicode80 = str_repeat('अ', 80);

        $this->assertEquals(1, $this->messaging->calculateSegments($ascii150, 'sms'));
        $this->assertEquals(2, $this->messaging->calculateSegments($ascii200, 'sms'));
        $this->assertEquals(2, $this->messaging->calculateSegments($unicode80, 'sms'));
        $this->assertEquals(1, $this->messaging->calculateSegments($ascii200, 'whatsapp'));
    }

    /**
     * 2. Sending campaign to 5 parents deducts exact credits atomically and writes 5 sms_logs
     */
    public function test_campaign_to_five_parents_deducts_exact_credits_and_writes_logs(): void
    {
        $domain = "http://{$this->tenantA->subdomain}.schoolsaas.test";
        $this->seedParents(5);

        TenantSmsWallet::create([
            'tenant_id' => $this->tenantA->id,
            'sms_balance' => 20,
            'whatsapp_balance' => 0,
            'active_provider' => 'log',
        ]);

        $res = $this->actingAs($this->adminA)
            ->post("{$domain}/communications/sms/campaigns", [
                'channel' => 'sms',
                'audience_type' => 'all_parents',
                'message_body' => 'Hello {guardian_name}, school is closed tomorrow. - {school_name}',
            ]);

        $res->assertStatus(302)->assertSessionHasNoErrors();

        $wallet = TenantSmsWallet::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->firstOrFail();
        $this->assertEquals(15, $wallet->sms_balance); // 20 - 5 = 15

        $campaign = SmsCampaign::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->firstOrFail();
        $this->assertEquals(5, $campaign->total_recipients);
        $this->assertEquals(5, $campaign->sent_count);
        $this->assertEquals(5, $campaign->credits_deducted);
        $this->assertEquals('completed', $campaign->status);

        $this->assertEquals(5, SmsLog::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->where('sms_campaign_id', $campaign->id)->count());
    }

    /**
     * 3. Campaign is blocked when sms_balance is lower than required credits
     */
    public function test_campaign_blocked_when_insufficient_credits(): void
    {
        $domain = "http://{$this->tenantA->subdomain}.schoolsaas.test";
        $this->seedParents(5);

        TenantSmsWallet::create([
            'tenant_id' => $this->tenantA->id,
            'sms_balance' => 3, // Only 3 credits for 5 parents!
            'whatsapp_balance' => 0,
            'active_provider' => 'log',
        ]);

        $res = $this->actingAs($this->adminA)
            ->post("{$domain}/communications/sms/campaigns", [
                'channel' => 'sms',
                'audience_type' => 'all_parents',
                'message_body' => 'Short test message',
            ]);

        $res->assertStatus(302);
        $res->assertSessionHasErrors('credits');

        $wallet = TenantSmsWallet::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->firstOrFail();
        $this->assertEquals(3, $wallet->sms_balance);
        $this->assertEquals(0, SmsLog::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->count());
    }

    /**
     * 4. Fee Defaulters campaign merges each student's actual overdue balance into {amount}
     */
    public function test_fee_defaulters_campaign_merges_actual_overdue_balance(): void
    {
        $domain = "http://{$this->tenantA->subdomain}.schoolsaas.test";
        $students = $this->seedParents(2);

        $head = FeeHead::create(['tenant_id' => $this->tenantA->id, 'name' => 'Tuition', 'type' => 'fee', 'code' => 'TUIT', 'category' => 'tuition']);
        StudentFeeLedger::create([
            'tenant_id' => $this->tenantA->id,
            'invoice_number' => 'ALP-INV-1',
            'student_id' => $students[0]->id,
            'academic_year_id' => $this->yearA->id,
            'fee_head_id' => $head->id,
            'base_amount' => 150000, // ₹1,500.00
            'net_payable_amount' => 150000,
            'paid_amount' => 50000, // ₹500.00 paid -> ₹1,000.00 due
            'due_date' => '2026-05-15',
            'status' => 'partial',
        ]);

        TenantSmsWallet::create([
            'tenant_id' => $this->tenantA->id,
            'sms_balance' => 10,
            'whatsapp_balance' => 0,
            'active_provider' => 'log',
        ]);

        $this->actingAs($this->adminA)
            ->post("{$domain}/communications/sms/campaigns", [
                'channel' => 'sms',
                'audience_type' => 'fee_defaulters',
                'message_body' => 'Dear {guardian_name}, fee due for {student_name} is {amount} by {due_date}.',
            ])
            ->assertStatus(302)
            ->assertSessionHasNoErrors();

        $logs = SmsLog::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->get();
        $this->assertCount(1, $logs); // Only student 0 is a defaulter
        $this->assertStringContainsString('₹1,000.00', $logs[0]->message_body);
        $this->assertStringContainsString('2026-05-15', $logs[0]->message_body);
    }

    /**
     * 5. Super-Admin credit top-up updates wallet + audit_logs & Tenant A cannot access Tenant B logs
     */
    public function test_super_admin_topup_and_tenant_isolation(): void
    {
        $central = config('app.central_domain', 'schoolsaas.test');

        $this->actingAs($this->superAdmin)
            ->post("http://{$central}/super-admin/tenants/{$this->tenantA->id}/sms-topup", [
                'sms_credits' => 500,
                'whatsapp_credits' => 250,
                'reason' => 'Enterprise bundle',
            ])
            ->assertStatus(302)
            ->assertSessionHasNoErrors();

        $walletA = TenantSmsWallet::withoutGlobalScopes()->where('tenant_id', $this->tenantA->id)->firstOrFail();
        $this->assertEquals(500, $walletA->sms_balance);
        $this->assertEquals(250, $walletA->whatsapp_balance);

        $this->assertTrue(AuditLog::where('tenant_id', $this->tenantA->id)->where('event', 'tenant.sms_credits_topped_up')->exists());

        // Tenant B log must never appear in Tenant A's logs page
        SmsLog::create([
            'tenant_id' => $this->tenantB->id,
            'recipient_phone' => '+919999888877',
            'recipient_name' => 'Beta Secret Parent',
            'channel' => 'sms',
            'message_body' => 'Secret Beta SMS',
            'status' => 'sent',
        ]);

        $domainA = "http://{$this->tenantA->subdomain}.schoolsaas.test";
        $this->actingAs($this->adminA)
            ->get("{$domainA}/communications/sms/logs")
            ->assertStatus(200)
            ->assertDontSee('+919999888877');
    }
}
