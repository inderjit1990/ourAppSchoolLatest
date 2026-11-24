<?php

use App\Models\AuditLog;
use App\Models\Notice;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\PlanSeeder;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $this->seed(PlanSeeder::class);
});

test('tenant A admin cannot log in to tenant B portal', function () {
    $plan = Plan::first();

    $tenantA = Tenant::create([
        'plan_id' => $plan->id,
        'school_name' => 'School A',
        'subdomain' => 'school-a',
        'status' => 'trial',
        'trial_ends_at' => now()->addDays(30),
    ]);

    $tenantB = Tenant::create([
        'plan_id' => $plan->id,
        'school_name' => 'School B',
        'subdomain' => 'school-b',
        'status' => 'trial',
        'trial_ends_at' => now()->addDays(30),
    ]);

    $adminA = User::create([
        'tenant_id' => $tenantA->id,
        'name' => 'Admin A',
        'email' => 'admin@school-a.test',
        'password' => Hash::make('PasswordA123!'),
        'role' => 'school_admin',
        'email_verified_at' => now(),
        'is_active' => true,
    ]);

    // Admin A tries to log into Tenant B
    $response = $this->post('http://school-b.schoolsaas.test/login', [
        'email' => 'admin@school-a.test',
        'password' => 'PasswordA123!',
    ]);

    $response->assertSessionHasErrors('email');
    $this->assertGuest();
});

test('tenant A cannot access tenant B data via Eloquent TenantScope and BelongsToTenant', function () {
    $plan = Plan::first();

    $tenantA = Tenant::create([
        'plan_id' => $plan->id,
        'school_name' => 'Alpha School',
        'subdomain' => 'alpha',
        'status' => 'trial',
        'trial_ends_at' => now()->addDays(30),
    ]);

    $tenantB = Tenant::create([
        'plan_id' => $plan->id,
        'school_name' => 'Beta School',
        'subdomain' => 'beta',
        'status' => 'trial',
        'trial_ends_at' => now()->addDays(30),
    ]);

    // 1. Set currentTenant to Tenant A
    app()->instance('currentTenant', $tenantA);

    $noticeA = Notice::create([
        'title' => 'Annual Sports Day for Alpha',
        'content' => 'Alpha school sports schedule.',
    ]);

    // Automatically assigned tenant_id
    expect($noticeA->tenant_id)->toBe($tenantA->id);
    expect(Notice::count())->toBe(1);
    expect(Notice::first()->title)->toBe('Annual Sports Day for Alpha');

    // 2. Switch context to Tenant B
    app()->instance('currentTenant', $tenantB);

    $noticeB = Notice::create([
        'title' => 'Science Exhibition for Beta',
        'content' => 'Beta school science project details.',
    ]);

    expect($noticeB->tenant_id)->toBe($tenantB->id);

    // Tenant B queries Notice table — Tenant A's record MUST be excluded by TenantScope!
    $betaNotices = Notice::all();
    expect($betaNotices)->toHaveCount(1);
    expect($betaNotices->first()->title)->toBe('Science Exhibition for Beta');
    expect(Notice::where('title', 'Annual Sports Day for Alpha')->exists())->toBeFalse();

    // 3. Clear tenant context (e.g. platform level)
    app()->forgetInstance('currentTenant');
    expect(Notice::count())->toBe(2);
});

test('tenant workspace dashboard displays trial banner and onboarding checklist', function () {
    $plan = Plan::where('slug', 'growth')->first();

    $tenant = Tenant::create([
        'plan_id' => $plan->id,
        'school_name' => 'Greenwood High',
        'subdomain' => 'greenwood',
        'status' => 'trial',
        'trial_ends_at' => now()->addDays(29),
    ]);

    $admin = User::create([
        'tenant_id' => $tenant->id,
        'name' => 'Principal Vance',
        'email' => 'vance@greenwood.test',
        'password' => Hash::make('Password123!'),
        'role' => 'school_admin',
        'email_verified_at' => now(),
        'is_active' => true,
    ]);

    $response = $this->actingAs($admin)->get('http://greenwood.schoolsaas.test/dashboard');

    $response->assertStatus(200);
    $response->assertSee('Free Trial: 29 days remaining — Plan: Growth');
    $response->assertSee('Quick Onboarding Checklist');
    $response->assertSee('Configure Profile &amp; Logo', false);
    $response->assertSee('Set Academic Year');
    $response->assertSee('Create Classes & Sections');
    $response->assertSee('Import Students');
});

test('school admin can customize school settings, logo, and request custom domain', function () {
    $plan = Plan::first();

    $tenant = Tenant::create([
        'plan_id' => $plan->id,
        'school_name' => 'Original Name',
        'subdomain' => 'original',
        'status' => 'trial',
        'trial_ends_at' => now()->addDays(30),
        'primary_color' => '#1E40AF',
        'settings' => ['receipt_prefix' => 'OLD-'],
    ]);

    $admin = User::create([
        'tenant_id' => $tenant->id,
        'name' => 'School Admin',
        'email' => 'admin@original.test',
        'password' => Hash::make('Password123!'),
        'role' => 'school_admin',
        'email_verified_at' => now(),
    ]);

    $response = $this->actingAs($admin)->post('http://original.schoolsaas.test/settings/school', [
        'school_name' => 'Updated Horizon Academy',
        'primary_color' => '#059669',
        'receipt_prefix' => 'HORIZON-2025/',
        'custom_domain' => 'portal.horizonacademy.edu',
    ]);

    $response->assertRedirect();
    $tenant->refresh();

    expect($tenant->school_name)->toBe('Updated Horizon Academy');
    expect($tenant->primary_color)->toBe('#059669');
    expect($tenant->settings['receipt_prefix'])->toBe('HORIZON-2025/');
    expect($tenant->custom_domain)->toBe('portal.horizonacademy.edu');
    expect($tenant->custom_domain_verified)->toBeFalse(); // Must be false until Super-Admin verifies

    $log = AuditLog::where('event', 'tenant.settings_updated')->where('tenant_id', $tenant->id)->first();
    expect($log)->not->toBeNull();
});
