<?php

use App\Models\AuditLog;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\PlanSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    $this->seed(PlanSeeder::class);
});

test('email verification activates 30-day free trial and redirects to tenant subdomain login', function () {
    Carbon::setTestNow('2025-01-01 10:00:00');

    $plan = Plan::where('slug', 'starter-trial')->first();

    $tenant = Tenant::create([
        'plan_id' => $plan->id,
        'school_name' => 'Delhi Public School',
        'subdomain' => 'dps',
        'status' => 'pending_verification',
        'trial_ends_at' => null,
    ]);

    $user = User::create([
        'tenant_id' => $tenant->id,
        'name' => 'DPS Admin',
        'email' => 'admin@dps.test',
        'password' => Hash::make('SecretPass123!'),
        'role' => 'school_admin',
        'email_verified_at' => null,
        'is_active' => true,
    ]);

    // Generate signed verification URL on central domain
    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        [
            'id' => $user->id,
            'hash' => sha1($user->getEmailForVerification()),
        ]
    );

    $response = $this->get($verificationUrl);

    // Assert redirect to tenant subdomain with ?verified=1
    $response->assertRedirect('http://dps.schoolsaas.test/login?verified=1');

    // Refresh models
    $user->refresh();
    $tenant->refresh();

    // Verify email verified
    expect($user->hasVerifiedEmail())->toBeTrue();

    // Verify tenant activated to trial with 30 days
    expect($tenant->status)->toBe('trial');
    expect($tenant->trial_ends_at)->not->toBeNull();
    expect($tenant->trial_ends_at->format('Y-m-d'))->toBe('2025-01-31');

    // Verify audit log
    $log = AuditLog::where('event', 'tenant.trial_activated')->where('tenant_id', $tenant->id)->first();
    expect($log)->not->toBeNull();
    expect($log->new_values['status'])->toBe('trial');

    // Now test tenant subdomain login
    $loginResponse = $this->post('http://dps.schoolsaas.test/login', [
        'email' => 'admin@dps.test',
        'password' => 'SecretPass123!',
    ]);

    $loginResponse->assertRedirect('http://dps.schoolsaas.test/dashboard');
    $this->assertAuthenticatedAs($user);
});

test('tampered email verification signature returns 403', function () {
    $plan = Plan::first();
    $tenant = Tenant::create([
        'plan_id' => $plan->id,
        'school_name' => 'Tamper School',
        'subdomain' => 'tamper',
        'status' => 'pending_verification',
    ]);

    $user = User::create([
        'tenant_id' => $tenant->id,
        'name' => 'Tamper Admin',
        'email' => 'tamper@school.test',
        'password' => Hash::make('SecretPass123!'),
        'role' => 'school_admin',
    ]);

    $badUrl = 'http://schoolsaas.test/email/verify/' . $user->id . '/' . sha1('wrong') . '?signature=invalid';

    $response = $this->get($badUrl);
    $response->assertStatus(403);
});
