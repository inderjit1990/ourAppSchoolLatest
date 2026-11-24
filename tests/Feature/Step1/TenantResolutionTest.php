<?php

use App\Models\Plan;
use App\Models\Tenant;
use Database\Seeders\PlanSeeder;

beforeEach(function () {
    $this->seed(PlanSeeder::class);
});

test('subdomain and custom domain resolve to the right tenant; unknown domain returns 404', function () {
    $plan = Plan::first();

    // Tenant 1 with subdomain
    $tenant1 = Tenant::create([
        'plan_id' => $plan->id,
        'school_name' => 'Oakridge International School',
        'subdomain' => 'oakridge',
        'status' => 'trial',
        'trial_ends_at' => now()->addDays(30),
    ]);

    // Tenant 2 with verified custom domain
    $tenant2 = Tenant::create([
        'plan_id' => $plan->id,
        'school_name' => 'St. Xavier School',
        'subdomain' => 'stxavier',
        'custom_domain' => 'portal.stxavier.edu.in',
        'custom_domain_verified' => true,
        'status' => 'trial',
        'trial_ends_at' => now()->addDays(30),
    ]);

    // Tenant 3 with unverified custom domain
    $tenant3 = Tenant::create([
        'plan_id' => $plan->id,
        'school_name' => 'Green Valley Academy',
        'subdomain' => 'greenvalley',
        'custom_domain' => 'portal.greenvalley.edu',
        'custom_domain_verified' => false,
        'status' => 'trial',
        'trial_ends_at' => now()->addDays(30),
    ]);

    // 1. Resolve Tenant 1 via subdomain
    $res1 = $this->get('http://oakridge.schoolsaas.test/login');
    $res1->assertStatus(200);
    $res1->assertSee('Oakridge International School');

    // 2. Resolve Tenant 2 via verified custom domain
    $res2 = $this->get('http://portal.stxavier.edu.in/login');
    $res2->assertStatus(200);
    $res2->assertSee('St. Xavier School');

    // 3. Unknown subdomain returns 404
    $resUnknown = $this->get('http://unknown-school.schoolsaas.test/login');
    $resUnknown->assertStatus(404);

    // 4. Unverified custom domain returns 404
    $resUnverified = $this->get('http://portal.greenvalley.edu/login');
    $resUnverified->assertStatus(404);
});

test('tenant in pending_verification state displays verification required notice with 403', function () {
    $plan = Plan::first();

    $tenant = Tenant::create([
        'plan_id' => $plan->id,
        'school_name' => 'Pending High School',
        'subdomain' => 'pending-school',
        'status' => 'pending_verification',
    ]);

    $response = $this->get('http://pending-school.schoolsaas.test/login');

    $response->assertStatus(403);
    $response->assertSee('Email Verification Required');
    $response->assertSee('Resend Verification Email');
});

test('suspended tenant displays account suspended page with 403', function () {
    $plan = Plan::first();

    $tenant = Tenant::create([
        'plan_id' => $plan->id,
        'school_name' => 'Suspended Academy',
        'subdomain' => 'suspended-academy',
        'status' => 'suspended',
    ]);

    $response = $this->get('http://suspended-academy.schoolsaas.test/login');

    $response->assertStatus(403);
    $response->assertSee('Account Suspended');
});
