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
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ProductWorkflowGuideTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;
    protected User $admin;
    protected User $teacher;
    protected User $parent;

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
                    'ai_tutor' => true,
                    'sms_alerts' => true,
                ],
                'is_active' => true,
            ]
        );

        $this->tenant = Tenant::create([
            'school_name' => 'Guide Academy',
            'subdomain' => 'guideacad',
            'plan_id' => $plan->id,
            'status' => 'active',
            'trial_ends_at' => now()->addYear(),
        ]);

        $provisioner->provisionDefaultRoles($this->tenant);

        $adminRole = Role::where('tenant_id', $this->tenant->id)->where('slug', 'school_admin')->firstOrFail();
        $teacherRole = Role::where('tenant_id', $this->tenant->id)->where('slug', 'teacher')->firstOrFail();
        $parentRole = Role::where('tenant_id', $this->tenant->id)->where('slug', 'parent')->firstOrFail();

        $this->admin = $this->makeUser('Admin', 'admin@guide.test', 'school_admin', $adminRole);
        $this->teacher = $this->makeUser('Teacher', 'teacher@guide.test', 'teacher', $teacherRole);
        $this->parent = $this->makeUser('Parent', 'parent@guide.test', 'parent', $parentRole);
    }

    protected function makeUser(string $name, string $email, string $roleSlug, Role $role): User
    {
        $u = User::create([
            'tenant_id' => $this->tenant->id,
            'name' => $name,
            'email' => $email,
            'password' => Hash::make('password'),
            'role' => $roleSlug,
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $u->roles()->attach($role->id);

        return $u;
    }

    protected function tenantUrl(string $path): string
    {
        return "http://{$this->tenant->subdomain}.schoolsaas.test{$path}";
    }

    public function test_every_route_name_in_product_workflows_config_exists(): void
    {
        $workflows = config('product_workflows', []);
        $this->assertCount(9, $workflows);

        foreach ($workflows as $wf) {
            foreach ($wf['steps'] as $step) {
                if (! empty($step['route_name'])) {
                    $this->assertTrue(
                        Route::has($step['route_name']),
                        "Missing route '{$step['route_name']}' in workflow '{$wf['slug']}'."
                    );
                }
            }
        }
    }

    public function test_authenticated_admin_teacher_and_parent_can_access_platform_guide(): void
    {
        foreach ([$this->admin, $this->teacher, $this->parent] as $user) {
            $this->actingAs($user)
                ->get($this->tenantUrl('/platform-guide'))
                ->assertOk()
                ->assertSee('Platform Guide &amp; Visual Workflows', false);
        }

        $this->actingAs($this->admin)
            ->get($this->tenantUrl('/platform-guide/universal-fees-and-online-pay'))
            ->assertOk()
            ->assertSee('Visual End-to-End Pipeline')
            ->assertSee('Open Fee Structures');
    }

    public function test_public_visitor_can_access_how_it_works_without_logging_in(): void
    {
        $centralDomain = config('app.central_domain', 'schoolsaas.test');

        $this->get("http://{$centralDomain}/how-it-works")
            ->assertOk()
            ->assertSee('Platform Guide &amp; Visual Workflows', false);

        $this->get("http://{$centralDomain}/how-it-works/smart-timetable-and-proxy")
            ->assertOk()
            ->assertSee('Smart Timetable, Quotas &amp; 1-Click Proxy Substitutions', false);
    }
}
