<?php

use App\Models\AuditLog;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\PlanSeeder;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $this->seed(PlanSeeder::class);
    $this->seed(SuperAdminSeeder::class);
});

test('super admin authentication is restricted strictly to platform super admins', function () {
    $plan = Plan::first();

    $tenant = Tenant::create([
        'plan_id' => $plan->id,
        'school_name' => 'Regular School',
        'subdomain' => 'regular-school',
        'status' => 'trial',
        'trial_ends_at' => now()->addDays(30),
    ]);

    $schoolAdmin = User::create([
        'tenant_id' => $tenant->id,
        'name' => 'School Admin',
        'email' => 'schooladmin@test.com',
        'password' => Hash::make('Password123!'),
        'role' => 'school_admin',
        'email_verified_at' => now(),
    ]);

    // 1. School Admin cannot log into Super-Admin
    $schoolAdminLogin = $this->post('http://schoolsaas.test/super-admin/login', [
        'email' => 'schooladmin@test.com',
        'password' => 'Password123!',
    ]);
    $schoolAdminLogin->assertSessionHasErrors('email');
    $this->assertGuest();

    // 2. Platform Super-Admin logs in successfully
    $superAdminLogin = $this->post('http://schoolsaas.test/super-admin/login', [
        'email' => 'admin@schoolsaas.test',
        'password' => 'Password123!',
    ]);
    $superAdminLogin->assertRedirect(route('super-admin.dashboard'));

    $superAdmin = User::where('email', 'admin@schoolsaas.test')->first();
    $this->assertAuthenticatedAs($superAdmin);
});

test('super admin can view school details, switch plans, extend trial, and verify custom domain', function () {
    $superAdmin = User::where('email', 'admin@schoolsaas.test')->first();
    $starterPlan = Plan::where('slug', 'starter-trial')->first();
    $growthPlan = Plan::where('slug', 'growth')->first();

    $tenant = Tenant::create([
        'plan_id' => $starterPlan->id,
        'school_name' => 'Cambridge School',
        'subdomain' => 'cambridge',
        'custom_domain' => 'portal.cambridge.edu',
        'custom_domain_verified' => false,
        'status' => 'trial',
        'trial_ends_at' => now()->addDays(10),
    ]);

    User::create([
        'tenant_id' => $tenant->id,
        'name' => 'Cambridge Admin',
        'email' => 'admin@cambridge.test',
        'password' => Hash::make('Password123!'),
        'role' => 'school_admin',
        'email_verified_at' => now(),
    ]);

    // 1. View School Details
    $viewRes = $this->actingAs($superAdmin)->get("http://schoolsaas.test/super-admin/tenants/{$tenant->id}");
    $viewRes->assertStatus(200);
    $viewRes->assertSee('Cambridge School');
    $viewRes->assertSee('portal.cambridge.edu');

    // 2. Extend trial, switch plan to Growth, verify custom domain
    $updateRes = $this->actingAs($superAdmin)->post("http://schoolsaas.test/super-admin/tenants/{$tenant->id}/update-subscription", [
        'plan_id' => $growthPlan->id,
        'extend_trial_days' => 15,
        'custom_domain_verified' => 1,
    ]);

    $updateRes->assertRedirect();
    $tenant->refresh();

    expect($tenant->plan_id)->toBe($growthPlan->id);
    expect($tenant->daysRemaining())->toBeGreaterThanOrEqual(24);
    expect($tenant->custom_domain_verified)->toBeTrue();

    // Verify audit log
    $log = AuditLog::where('event', 'tenant.subscription_updated')->where('tenant_id', $tenant->id)->first();
    expect($log)->not->toBeNull();
});

test('super admin can suspend tenant immediately blocking tenant login, and restore access', function () {
    $superAdmin = User::where('email', 'admin@schoolsaas.test')->first();
    $plan = Plan::first();

    $tenant = Tenant::create([
        'plan_id' => $plan->id,
        'school_name' => 'Beacon High',
        'subdomain' => 'beacon',
        'status' => 'trial',
        'trial_ends_at' => now()->addDays(30),
    ]);

    $admin = User::create([
        'tenant_id' => $tenant->id,
        'name' => 'Beacon Admin',
        'email' => 'admin@beacon.test',
        'password' => Hash::make('Password123!'),
        'role' => 'school_admin',
        'email_verified_at' => now(),
    ]);

    // 1. Suspend tenant
    $suspendRes = $this->actingAs($superAdmin)->post("http://schoolsaas.test/super-admin/tenants/{$tenant->id}/suspend", [
        'reason' => 'Violation of acceptable use policy',
    ]);
    $suspendRes->assertRedirect();

    $tenant->refresh();
    expect($tenant->status)->toBe('suspended');

    // Verify suspension audit log
    $suspendLog = AuditLog::where('event', 'tenant.suspended')->where('tenant_id', $tenant->id)->first();
    expect($suspendLog)->not->toBeNull();
    expect($suspendLog->new_values['reason'])->toBe('Violation of acceptable use policy');

    // 2. Immediate block on tenant portal: visiting returns 403
    $portalRes = $this->get('http://beacon.schoolsaas.test/login');
    $portalRes->assertStatus(403);
    $portalRes->assertSee('Account Suspended');

    // 3. Restore access
    $restoreRes = $this->actingAs($superAdmin)->post("http://schoolsaas.test/super-admin/tenants/{$tenant->id}/restore");
    $restoreRes->assertRedirect();

    $tenant->refresh();
    expect($tenant->status)->toBe('trial');

    // 4. Portal is unblocked
    $portalRestoredRes = $this->get('http://beacon.schoolsaas.test/login');
    $portalRestoredRes->assertStatus(200);
});

test('super admin can impersonate school admin with audit logging', function () {
    $superAdmin = User::where('email', 'admin@schoolsaas.test')->first();
    $plan = Plan::first();

    $tenant = Tenant::create([
        'plan_id' => $plan->id,
        'school_name' => 'Stanford International',
        'subdomain' => 'stanford',
        'status' => 'trial',
        'trial_ends_at' => now()->addDays(30),
    ]);

    $schoolAdmin = User::create([
        'tenant_id' => $tenant->id,
        'name' => 'Stanford Principal',
        'email' => 'principal@stanford.test',
        'password' => Hash::make('Password123!'),
        'role' => 'school_admin',
        'email_verified_at' => now(),
    ]);

    // Super Admin clicks Impersonate
    $impersonateRes = $this->actingAs($superAdmin)->post("http://schoolsaas.test/super-admin/tenants/{$tenant->id}/impersonate");

    // Asserts redirect to signed tenant URL
    $targetUrl = $impersonateRes->headers->get('Location');
    expect($targetUrl)->toContain('http://stanford.schoolsaas.test/impersonate/' . $schoolAdmin->id);
    expect($targetUrl)->toContain('signature=');

    // Verify audit log
    $audit = AuditLog::where('event', 'super_admin.impersonated')->where('tenant_id', $tenant->id)->first();
    expect($audit)->not->toBeNull();
    expect($audit->new_values['target_admin'])->toBe('principal@stanford.test');

    // Consuming the signed impersonation link
    $consumeRes = $this->get($targetUrl);
    $consumeRes->assertRedirect(route('tenant.dashboard'));
    $this->assertAuthenticatedAs($schoolAdmin);
});

test('super admin login, logout, and subsequent direct call to /super-admin redirects cleanly without errors', function () {
    $superAdmin = User::where('email', 'admin@schoolsaas.test')->first();

    // 1. Direct call to /super-admin when guest redirects to login
    $guestRes = $this->get('http://schoolsaas.test/super-admin');
    $guestRes->assertRedirect(route('super-admin.login'));

    // 2. Super Admin logs in
    $loginRes = $this->post('http://schoolsaas.test/super-admin/login', [
        'email' => 'admin@schoolsaas.test',
        'password' => 'Password123!',
    ]);
    $loginRes->assertRedirect(route('super-admin.dashboard'));
    $this->assertAuthenticatedAs($superAdmin);

    // 3. Direct call to /super-admin while authenticated redirects to dashboard
    $authDirectRes = $this->get('http://schoolsaas.test/super-admin');
    $authDirectRes->assertRedirect(route('super-admin.dashboard'));

    // 4. Super Admin logs out via POST
    $logoutRes = $this->post('http://schoolsaas.test/super-admin/logout');
    $logoutRes->assertRedirect(route('super-admin.login'));
    $this->assertGuest();

    // 5. Directly calling /super-admin AFTER logout redirects cleanly to /super-admin/login
    $afterLogoutRes = $this->get('http://schoolsaas.test/super-admin');
    $afterLogoutRes->assertRedirect(route('super-admin.login'));

    // 6. Directly calling /super-admin/dashboard AFTER logout redirects cleanly without throwing Route [login] not defined
    $afterLogoutDashboard = $this->get('http://schoolsaas.test/super-admin/dashboard');
    $afterLogoutDashboard->assertRedirect(route('super-admin.login'));
});

test('guest accessing central /login or tenant protected route redirects without missing route errors', function () {
    // 1. Central /login redirects to super-admin.login
    $res = $this->get('http://schoolsaas.test/login');
    $res->assertRedirect(route('super-admin.login'));

    // 2. Tenant guest accessing /dashboard redirects to tenant.login
    $plan = Plan::first();
    Tenant::create([
        'plan_id' => $plan->id,
        'school_name' => 'Redirect High',
        'subdomain' => 'redirect-school',
        'status' => 'trial',
        'trial_ends_at' => now()->addDays(30),
    ]);

    $tenantGuestRes = $this->get('http://redirect-school.schoolsaas.test/dashboard');
    $tenantGuestRes->assertRedirect('http://redirect-school.schoolsaas.test/login');

    // 3. GET /logout on tenant domain works gracefully without 405 MethodNotAllowed
    $tenantLogoutGet = $this->get('http://redirect-school.schoolsaas.test/logout');
    $tenantLogoutGet->assertRedirect('http://redirect-school.schoolsaas.test/login');

    // 4. GET /super-admin/logout works gracefully without 405 MethodNotAllowed
    $superAdminLogoutGet = $this->get('http://schoolsaas.test/super-admin/logout');
    $superAdminLogoutGet->assertRedirect(route('super-admin.login'));
});
