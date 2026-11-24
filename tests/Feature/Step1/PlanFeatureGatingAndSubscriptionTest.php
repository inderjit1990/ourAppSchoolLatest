<?php

use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\PlanSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $this->seed(PlanSeeder::class);
});

test('plan feature flags allow enabled modules and block disabled modules with 403', function () {
    // Starter Trial has attendance: true, fees: true, bulk_import: true, sms_alerts: false
    $plan = Plan::where('slug', 'starter-trial')->first();

    $tenant = Tenant::create([
        'plan_id' => $plan->id,
        'school_name' => 'Starter School',
        'subdomain' => 'starter-school',
        'status' => 'trial',
        'trial_ends_at' => now()->addDays(30),
    ]);

    $admin = User::create([
        'tenant_id' => $tenant->id,
        'name' => 'Starter Admin',
        'email' => 'admin@starter.test',
        'password' => Hash::make('Password123!'),
        'role' => 'school_admin',
        'email_verified_at' => now(),
    ]);

    // 1. Allowed feature: fees
    $feesRes = $this->actingAs($admin)->get('http://starter-school.schoolsaas.test/fees');
    $feesRes->assertStatus(200);

    // 2. Allowed feature: attendance
    $attRes = $this->actingAs($admin)->get('http://starter-school.schoolsaas.test/attendance');
    $attRes->assertStatus(200);

    // 3. Blocked feature: sms_alerts (disabled on Starter Trial)
    $smsRes = $this->actingAs($admin)->get('http://starter-school.schoolsaas.test/sms-alerts');
    $smsRes->assertStatus(403);
});

test('expired trial redirects to subscription expired screen', function () {
    $plan = Plan::first();

    $tenant = Tenant::create([
        'plan_id' => $plan->id,
        'school_name' => 'Expired School',
        'subdomain' => 'expired-school',
        'status' => 'trial',
        'trial_ends_at' => Carbon::now()->subDay(), // Expired yesterday
    ]);

    $admin = User::create([
        'tenant_id' => $tenant->id,
        'name' => 'Expired Admin',
        'email' => 'admin@expired.test',
        'password' => Hash::make('Password123!'),
        'role' => 'school_admin',
        'email_verified_at' => now(),
    ]);

    $response = $this->actingAs($admin)->get('http://expired-school.schoolsaas.test/dashboard');

    $response->assertRedirect(route('tenant.subscription-expired'));

    $expiredScreen = $this->actingAs($admin)->get('http://expired-school.schoolsaas.test/subscription-expired');
    $expiredScreen->assertStatus(200);
    $expiredScreen->assertSee('Subscription Notice');
    $expiredScreen->assertSee('Expired School');
});
