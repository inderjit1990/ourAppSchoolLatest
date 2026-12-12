<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Rbac\TenantRoleProvisioner;
use Database\Seeders\PermissionCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SidebarNavigationTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;
    protected User $admin;
    protected User $accountant;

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
                'features' => [
                    'attendance' => true,
                    'fees' => true,
                    'bulk_import' => true,
                    'notices' => true,
                    'digital_classroom' => true,
                    'sms_alerts' => true,
                ],
                'is_active' => true,
            ]
        );

        $this->tenant = Tenant::create([
            'school_name' => 'Accordion High',
            'subdomain' => 'accordion',
            'plan_id' => $plan->id,
            'status' => 'active',
            'trial_ends_at' => now()->addYear(),
        ]);

        $provisioner->provisionDefaultRoles($this->tenant);

        $adminRole = Role::where('tenant_id', $this->tenant->id)->where('slug', 'school_admin')->firstOrFail();
        $accountantRole = Role::where('tenant_id', $this->tenant->id)->where('slug', 'accountant')->firstOrFail();

        $this->admin = User::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'School Admin',
            'email' => 'admin@accordion.test',
            'password' => Hash::make('password'),
            'role' => 'school_admin',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $this->admin->roles()->attach($adminRole->id);

        $this->accountant = User::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Accountant User',
            'email' => 'accounts@accordion.test',
            'password' => Hash::make('password'),
            'role' => 'accountant',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $this->accountant->roles()->attach($accountantRole->id);
    }

    protected function urlFor(string $path): string
    {
        return "http://{$this->tenant->subdomain}.schoolsaas.test{$path}";
    }

    public function test_fee_page_auto_expands_fees_accordion_and_renders_fee_sublinks(): void
    {
        $response = $this->actingAs($this->admin)
            ->get($this->urlFor('/finance/structures'));

        $response->assertOk()
            ->assertSee('Fees &amp; Finance', false)
            ->assertSee('Student Fee Ledgers &amp; Collection', false)
            ->assertSee('Fee Structures &amp; Bulk Billing', false)
            ->assertSee('Finance &amp; Currency Settings', false)
            ->assertSee('x-data="{ open: true }"', false);
    }

    public function test_attendance_page_expands_attendance_and_collapses_fees(): void
    {
        $response = $this->actingAs($this->admin)
            ->get($this->urlFor('/attendance/mark'));

        $response->assertOk()
            ->assertSee('Mark Daily Attendance')
            ->assertSee('Monthly Attendance Register')
            ->assertSee('x-data="{ open: true }"', false)
            ->assertSee('x-data="{ open: false }"', false);
    }

    public function test_restricted_accountant_does_not_see_unauthorized_sidebar_links(): void
    {
        $response = $this->actingAs($this->accountant)
            ->get($this->urlFor('/finance/class-fees'));

        $response->assertOk()
            ->assertSee('Fees &amp; Finance', false)
            ->assertDontSee('Roles &amp; Permissions Matrix', false)
            ->assertDontSee('Mark Daily Attendance')
            ->assertDontSee('Staff Directory');
    }
}
