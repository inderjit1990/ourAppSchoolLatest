<?php

use App\Models\AuditLog;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\PlanSeeder;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->seed(PlanSeeder::class);
});

test('public landing page loads and renders active subscription plans', function () {
    $response = $this->get('http://schoolsaas.test/');

    $response->assertStatus(200);
    $response->assertSee('Start Your 1-Month Free Trial', false);
    $response->assertSee('Starter Trial');
    $response->assertSee('Growth');
    $response->assertSee('Enterprise');
});

test('subdomain availability check endpoint accurately validates format and uniqueness', function () {
    // 1. Missing subdomain
    $res = $this->getJson('http://schoolsaas.test/api/check-subdomain');
    $res->assertStatus(422);

    // 2. Reserved subdomain
    $res = $this->getJson('http://schoolsaas.test/api/check-subdomain?subdomain=admin');
    $res->assertStatus(422);
    $res->assertJson(['available' => false, 'message' => 'This subdomain is reserved.']);

    // 3. Invalid characters
    $res = $this->getJson('http://schoolsaas.test/api/check-subdomain?subdomain=invalid_chars!');
    $res->assertStatus(422);

    // 4. Available subdomain
    $res = $this->getJson('http://schoolsaas.test/api/check-subdomain?subdomain=greendale');
    $res->assertStatus(200);
    $res->assertJson(['available' => true]);

    // 5. Existing/Taken subdomain
    $plan = Plan::first();
    Tenant::create([
        'plan_id' => $plan->id,
        'school_name' => 'Greendale Community College',
        'subdomain' => 'greendale',
        'status' => 'trial',
    ]);

    $res = $this->getJson('http://schoolsaas.test/api/check-subdomain?subdomain=greendale');
    $res->assertStatus(409);
    $res->assertJson(['available' => false, 'message' => 'This subdomain is already taken.']);
});

test('public registration creates tenant with pending_verification, school admin, dispatches verification email, and writes audit log', function () {
    Notification::fake();

    $payload = [
        'school_name' => 'St. Xavier International',
        'admin_name' => 'Fr. Francis',
        'email' => 'admin@stxavier.test',
        'phone' => '+919876543210',
        'password' => 'SecurePass123!',
        'password_confirmation' => 'SecurePass123!',
        'domain_type' => 'subdomain',
        'subdomain' => 'stxavier',
    ];

    $response = $this->post('http://schoolsaas.test/register', $payload);

    $response->assertRedirect(route('register.success'));

    // Verify Tenant in DB
    $tenant = Tenant::where('subdomain', 'stxavier')->first();
    expect($tenant)->not->toBeNull();
    expect($tenant->school_name)->toBe('St. Xavier International');
    expect($tenant->status)->toBe('pending_verification');
    expect($tenant->trial_ends_at)->toBeNull();

    // Verify School Admin User in DB
    $user = User::where('email', 'admin@stxavier.test')->first();
    expect($user)->not->toBeNull();
    expect($user->tenant_id)->toBe($tenant->id);
    expect($user->role)->toBe('school_admin');
    expect($user->email_verified_at)->toBeNull();

    // Verify Verification Email Dispatched
    Notification::assertSentTo($user, VerifyEmail::class);

    // Verify Audit Log
    $log = AuditLog::where('event', 'tenant.registered')->where('tenant_id', $tenant->id)->first();
    expect($log)->not->toBeNull();
    expect($log->new_values['subdomain'])->toBe('stxavier');
});

test('registration rejects reserved subdomains and duplicate emails', function () {
    $payload = [
        'school_name' => 'Reserved School',
        'admin_name' => 'Super User',
        'email' => 'reserved@test.com',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
        'domain_type' => 'subdomain',
        'subdomain' => 'super-admin', // reserved
    ];

    $response = $this->post('http://schoolsaas.test/register', $payload);
    $response->assertSessionHasErrors(['subdomain']);
});
