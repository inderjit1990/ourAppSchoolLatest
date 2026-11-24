<?php

namespace Tests\Feature;

use App\Models\Guardian;
use App\Models\Plan;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Support\CountryHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class InternationalizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_country_helper_normalizes_international_phones_correctly(): void
    {
        // 1. US number with dial code
        $phone1 = CountryHelper::normalizePhone('+1', '415 555 2671');
        $this->assertEquals('+14155552671', $phone1);

        // 2. UAE number with leading zero stripped
        $phone2 = CountryHelper::normalizePhone('+971', '050 123 4567');
        $this->assertEquals('+971501234567', $phone2);

        // 3. UK number with leading zero stripped
        $phone3 = CountryHelper::normalizePhone('+44', '07911 123456');
        $this->assertEquals('+447911123456', $phone3);

        // 4. Pre-formatted E.164 number preserves + and digits
        $phone4 = CountryHelper::normalizePhone(null, '+91 98765-43210');
        $this->assertEquals('+919876543210', $phone4);
    }

    public function test_school_registration_with_international_country_sets_localized_settings(): void
    {
        $response = $this->post('http://schoolsaas.test/register', [
            'school_name' => 'Dubai Modern Academy',
            'country_code' => 'AE',
            'domain_type' => 'subdomain',
            'subdomain' => 'dubai-modern',
            'admin_name' => 'Tariq Al-Mansoor',
            'email' => 'tariq@dubaimodern.ae',
            'phone_dial_code' => '+971',
            'phone' => '0501234567',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ]);

        $response->assertRedirect('http://schoolsaas.test/register/success');

        $tenant = Tenant::where('subdomain', 'dubai-modern')->first();
        $this->assertNotNull($tenant);
        $this->assertEquals('United Arab Emirates', $tenant->country());
        $this->assertEquals('AED', $tenant->currency());
        $this->assertEquals('AED', $tenant->currencySymbol());
        $this->assertEquals('Asia/Dubai', $tenant->timezone());

        $admin = User::withoutGlobalScopes()->where('email', 'tariq@dubaimodern.ae')->first();
        $this->assertNotNull($admin);
        $this->assertEquals('+971501234567', $admin->phone);
    }

    public function test_student_admission_stores_normalized_international_guardian_phone(): void
    {
        $plan = Plan::first();
        $tenant = Tenant::create([
            'plan_id' => $plan->id,
            'school_name' => 'London Grammar School',
            'subdomain' => 'lgs',
            'status' => 'trial',
            'trial_ends_at' => now()->addDays(30),
            'settings' => [
                'country' => 'United Kingdom',
                'country_code' => 'GB',
                'currency' => 'GBP',
                'currency_symbol' => '£',
                'timezone' => 'Europe/London',
            ],
        ]);

        $admin = User::create([
            'tenant_id' => $tenant->id,
            'name' => 'LGS Principal',
            'email' => 'principal@lgs.uk',
            'password' => Hash::make('Password123!'),
            'role' => 'school_admin',
            'email_verified_at' => now(),
        ]);

        $class = SchoolClass::create(['tenant_id' => $tenant->id, 'name' => 'Year 7']);
        $section = Section::create(['tenant_id' => $tenant->id, 'school_class_id' => $class->id, 'name' => 'A']);

        // Admit student with UK country code
        $response = $this->actingAs($admin)->post('http://lgs.schoolsaas.test/students', [
            'admission_number' => 'LGS-001',
            'first_name' => 'Oliver',
            'last_name' => 'Smith',
            'dob' => '2014-05-12',
            'gender' => 'male',
            'admission_date' => '2026-09-01',
            'school_class_id' => $class->id,
            'section_id' => $section->id,
            'guardian_phone_dial_code' => '+44',
            'guardian_phone' => '07911 123456',
            'guardian_name' => 'Arthur Smith',
            'guardian_relationship' => 'father',
            'guardian_email' => 'arthur.smith@gmail.com',
        ]);

        $response->assertRedirect();

        $guardian = Guardian::where('tenant_id', $tenant->id)->first();
        $this->assertNotNull($guardian);
        $this->assertEquals('+447911123456', $guardian->phone);

        // Verify parent user phone is also normalized
        $parentUser = User::withoutGlobalScopes()->where('email', 'arthur.smith@gmail.com')->first();
        $this->assertNotNull($parentUser);
        $this->assertEquals('+447911123456', $parentUser->phone);
    }

    public function test_guardian_lookup_api_finds_international_numbers(): void
    {
        $plan = Plan::first();
        $tenant = Tenant::create([
            'plan_id' => $plan->id,
            'school_name' => 'Sydney High School',
            'subdomain' => 'sydney-high',
            'status' => 'trial',
            'trial_ends_at' => now()->addDays(30),
        ]);

        Guardian::create([
            'tenant_id' => $tenant->id,
            'full_name' => 'Chloe Taylor',
            'phone' => '+61412345678',
            'relationship' => 'mother',
            'email' => 'chloe@sydney.com.au',
        ]);

        // 1. Lookup with full E.164 phone
        $res1 = $this->get('http://sydney-high.schoolsaas.test/api/guardians/lookup?phone=' . urlencode('+61412345678'));
        $res1->assertStatus(200);
        $res1->assertJson(['found' => true, 'guardian' => ['full_name' => 'Chloe Taylor']]);

        // 2. Lookup with local digits + dial_code parameter
        $res2 = $this->get('http://sydney-high.schoolsaas.test/api/guardians/lookup?phone=0412345678&dial_code=' . urlencode('+61'));
        $res2->assertStatus(200);
        $res2->assertJson(['found' => true, 'guardian' => ['full_name' => 'Chloe Taylor']]);
    }

    public function test_tenant_settings_can_update_overseas_localization_config(): void
    {
        $plan = Plan::first();
        $tenant = Tenant::create([
            'plan_id' => $plan->id,
            'school_name' => 'Global American Academy',
            'subdomain' => 'gaa',
            'status' => 'trial',
            'trial_ends_at' => now()->addDays(30),
            'settings' => [
                'currency' => 'INR',
                'timezone' => 'Asia/Kolkata',
                'receipt_prefix' => 'REC-',
            ],
        ]);

        $admin = User::create([
            'tenant_id' => $tenant->id,
            'name' => 'GAA Admin',
            'email' => 'admin@gaa.edu',
            'password' => Hash::make('Password123!'),
            'role' => 'school_admin',
            'email_verified_at' => now(),
        ]);

        // Update settings to US/USD/New_York
        $response = $this->actingAs($admin)->post('http://gaa.schoolsaas.test/settings/school', [
            'school_name' => 'Global American Academy - New York',
            'primary_color' => '#2563EB',
            'receipt_prefix' => 'GAA-',
            'country_code' => 'US',
            'currency' => 'USD',
            'timezone' => 'America/New_York',
            'date_format' => 'm/d/Y',
        ]);

        $response->assertRedirect();

        $tenant->refresh();
        $this->assertEquals('United States', $tenant->country());
        $this->assertEquals('USD', $tenant->currency());
        $this->assertEquals('$', $tenant->currencySymbol());
        $this->assertEquals('America/New_York', $tenant->timezone());
        $this->assertEquals('m/d/Y', $tenant->dateFormat());
    }
}
