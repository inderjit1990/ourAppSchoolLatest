<?php

namespace Database\Seeders;

use App\Models\AcademicQuarter;
use App\Models\AcademicYear;
use App\Models\DiscountPolicy;
use App\Models\Enrollment;
use App\Models\FeeHead;
use App\Models\FeeStructure;
use App\Models\FineRule;
use App\Models\Guardian;
use App\Models\Plan;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentFeeLedger;
use App\Models\StudentPayerSplit;
use App\Models\TaxRate;
use App\Models\Tenant;
use App\Models\TenantFinanceSetting;
use App\Models\User;
use App\Services\UniversalFeeService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoSchoolsSeeder extends Seeder
{
    protected UniversalFeeService $feeService;

    public function __construct(UniversalFeeService $feeService)
    {
        $this->feeService = $feeService;
    }

    /**
     * Run the comprehensive demo schools database seeder.
     */
    public function run(): void
    {
        // 1. Ensure Super-Admin and Plans exist
        $enterprisePlan = $this->seedSuperAdminAndPlans();

        $rows = [];
        $centralDomain = config('app.central_domain', 'schoolsaas.test');

        $rows[] = [
            'Portal / School' => 'Central Super-Admin',
            'Role' => 'Super Admin',
            'Name' => 'Super Administrator',
            'Email' => 'superadmin@schoolsaas.test',
            'Password' => 'Password@123',
            'Access URL' => "http://{$centralDomain}/super-admin/login",
        ];

        // 2. School 1: Greenfield Public School (India - INR ₹, GST)
        $greenfieldRows = $this->seedGreenfieldSchool($enterprisePlan, $centralDomain);
        $rows = array_merge($rows, $greenfieldRows);

        // 3. School 2: Al Noor International Academy (UAE - AED, 5% VAT)
        $alnoorRows = $this->seedAlNoorAcademy($enterprisePlan, $centralDomain);
        $rows = array_merge($rows, $alnoorRows);

        // Clear current tenant container binding
        app()->forgetInstance('currentTenant');

        // 4. Output Formatted Console Table
        if ($this->command) {
            $this->command->newLine();
            $this->command->info('========================================================================================');
            $this->command->info('                 DEMO SCHOOLS SEEDED SUCCESSFULLY (READY FOR TESTING)                  ');
            $this->command->info('========================================================================================');
            $this->command->table(
                ['Portal / School', 'Role', 'Name', 'Email', 'Password', 'Access URL'],
                $rows
            );
            $this->command->newLine();
        }
    }

    /**
     * Ensure platform Super-Admin and standard subscription plans exist.
     */
    protected function seedSuperAdminAndPlans(): Plan
    {
        User::updateOrCreate(
            ['email' => 'superadmin@schoolsaas.test', 'tenant_id' => null],
            [
                'name' => 'Super Administrator',
                'phone' => '+14155550001',
                'password' => 'Password@123',
                'role' => 'super_admin',
                'email_verified_at' => now(),
                'is_active' => true,
            ]
        );

        User::updateOrCreate(
            ['email' => 'admin@schoolsaas.test', 'tenant_id' => null],
            [
                'name' => 'Platform Super Admin',
                'phone' => '+14155550002',
                'password' => 'Password@123',
                'role' => 'super_admin',
                'email_verified_at' => now(),
                'is_active' => true,
            ]
        );

        Plan::updateOrCreate(
            ['slug' => 'starter-trial'],
            [
                'name' => 'Starter Trial',
                'price_monthly' => 299900,
                'price_yearly' => 2999000,
                'trial_days' => 30,
                'max_students' => 200,
                'features' => [
                    'attendance' => true,
                    'fees' => true,
                    'bulk_import' => true,
                    'notices' => true,
                    'sms_alerts' => false,
                    'custom_domain' => true,
                ],
                'is_active' => true,
            ]
        );

        Plan::updateOrCreate(
            ['slug' => 'growth'],
            [
                'name' => 'Growth',
                'price_monthly' => 599900,
                'price_yearly' => 5999000,
                'trial_days' => 30,
                'max_students' => 600,
                'features' => [
                    'attendance' => true,
                    'fees' => true,
                    'bulk_import' => true,
                    'notices' => true,
                    'sms_alerts' => true,
                    'custom_domain' => true,
                ],
                'is_active' => true,
            ]
        );

        return Plan::updateOrCreate(
            ['slug' => 'enterprise'],
            [
                'name' => 'Enterprise',
                'price_monthly' => 1199900,
                'price_yearly' => 11999000,
                'trial_days' => 30,
                'max_students' => 2000,
                'features' => [
                    'attendance' => true,
                    'fees' => true,
                    'bulk_import' => true,
                    'notices' => true,
                    'sms_alerts' => true,
                    'custom_domain' => true,
                ],
                'is_active' => true,
            ]
        );
    }

    /**
     * Seed School 1: Greenfield Public School (Indian School - INR ₹, GST)
     */
    protected function seedGreenfieldSchool(Plan $plan, string $centralDomain): array
    {
        // Clean reset for idempotence
        if ($existing = Tenant::where('subdomain', 'greenfield')->first()) {
            $existing->delete();
        }

        $tenant = Tenant::create([
            'plan_id' => $plan->id,
            'school_name' => 'Greenfield Public School',
            'subdomain' => 'greenfield',
            'status' => 'active',
            'subscription_ends_at' => now()->addYear(),
            'primary_color' => '#0F766E',
            'settings' => [
                'country' => 'India',
                'country_code' => 'IN',
                'currency' => 'INR',
                'currency_symbol' => '₹',
                'timezone' => 'Asia/Kolkata',
                'date_format' => 'DD/MM/YYYY',
            ],
        ]);

        app()->instance('currentTenant', $tenant);

        $roles = app(\App\Services\Rbac\TenantRoleProvisioner::class)->provisionDefaultRoles($tenant);

        TenantFinanceSetting::create([
            'tenant_id' => $tenant->id,
            'currency_code' => 'INR',
            'currency_symbol' => '₹',
            'currency_minor_units' => 2,
            'tax_label' => 'GST',
            'tax_registration_number' => '06AABCG1234F1Z5',
            'invoice_prefix' => 'GF-INV',
            'receipt_prefix' => 'GF-RCPT',
            'credit_note_prefix' => 'GF-CN',
            'auto_apply_advance_credit' => true,
        ]);

        // Staff Users
        $admin = User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Rajesh Sharma',
            'email' => 'admin@greenfield.test',
            'phone' => '+919876543201',
            'password' => 'Password@123',
            'role' => 'school_admin',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);

        $accountant = User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Priya Verma',
            'email' => 'accounts@greenfield.test',
            'phone' => '+919876543202',
            'password' => 'Password@123',
            'role' => 'accountant',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);

        $teacher1 = User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Anita Kaur',
            'email' => 'anita@greenfield.test',
            'phone' => '+919876543203',
            'password' => 'Password@123',
            'role' => 'teacher',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);

        $teacher2 = User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Vikram Gill',
            'email' => 'vikram@greenfield.test',
            'phone' => '+919876543204',
            'password' => 'Password@123',
            'role' => 'teacher',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);

        // Academic Structure
        $academicYear = AcademicYear::create([
            'tenant_id' => $tenant->id,
            'name' => '2026-2027',
            'start_date' => '2026-04-01',
            'end_date' => '2027-03-31',
            'is_current' => true,
        ]);

        $grade1 = SchoolClass::create([
            'tenant_id' => $tenant->id,
            'name' => 'Grade 1',
            'numeric_order' => 1,
        ]);
        $sec1A = Section::create([
            'tenant_id' => $tenant->id,
            'school_class_id' => $grade1->id,
            'class_teacher_id' => $teacher1->id,
            'name' => 'A',
            'capacity' => 35,
        ]);
        $sec1B = Section::create([
            'tenant_id' => $tenant->id,
            'school_class_id' => $grade1->id,
            'name' => 'B',
            'capacity' => 35,
        ]);

        $grade5 = SchoolClass::create([
            'tenant_id' => $tenant->id,
            'name' => 'Grade 5',
            'numeric_order' => 5,
        ]);
        $sec5A = Section::create([
            'tenant_id' => $tenant->id,
            'school_class_id' => $grade5->id,
            'class_teacher_id' => $teacher2->id,
            'name' => 'A',
            'capacity' => 35,
        ]);

        $grade10 = SchoolClass::create([
            'tenant_id' => $tenant->id,
            'name' => 'Grade 10',
            'numeric_order' => 10,
        ]);
        $sec10A = Section::create([
            'tenant_id' => $tenant->id,
            'school_class_id' => $grade10->id,
            'class_teacher_id' => $teacher1->id,
            'name' => 'A',
            'capacity' => 35,
        ]);

        // Parents & Students
        // Family 1 (Siblings test)
        $parentUser1 = User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Gurpreet Singh',
            'email' => 'gurpreet.parent@greenfield.test',
            'phone' => '+919876500001',
            'password' => 'Password@123',
            'role' => 'parent',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $guardian1 = Guardian::create([
            'tenant_id' => $tenant->id,
            'user_id' => $parentUser1->id,
            'full_name' => 'Gurpreet Singh',
            'relationship' => 'Father',
            'phone' => '+919876500001',
            'email' => 'gurpreet.parent@greenfield.test',
            'occupation' => 'Architect',
            'address' => 'House 42, Sector 14, Chandigarh',
        ]);

        $student1 = Student::create([
            'tenant_id' => $tenant->id,
            'admission_number' => 'ADM-GF-101',
            'first_name' => 'Aarav',
            'last_name' => 'Singh',
            'dob' => '2019-05-10',
            'gender' => 'male',
            'blood_group' => 'O+',
            'status' => 'active',
            'admission_date' => '2026-04-01',
        ]);
        $student1->guardians()->attach($guardian1->id, ['is_primary_payer' => true]);
        Enrollment::create([
            'tenant_id' => $tenant->id,
            'student_id' => $student1->id,
            'academic_year_id' => $academicYear->id,
            'school_class_id' => $grade1->id,
            'section_id' => $sec1A->id,
            'roll_number' => '01',
            'status' => 'enrolled',
        ]);

        $student2 = Student::create([
            'tenant_id' => $tenant->id,
            'admission_number' => 'ADM-GF-102',
            'first_name' => 'Simran',
            'last_name' => 'Singh',
            'dob' => '2015-08-20',
            'gender' => 'female',
            'blood_group' => 'B+',
            'status' => 'active',
            'admission_date' => '2026-04-01',
        ]);
        $student2->guardians()->attach($guardian1->id, ['is_primary_payer' => true]);
        Enrollment::create([
            'tenant_id' => $tenant->id,
            'student_id' => $student2->id,
            'academic_year_id' => $academicYear->id,
            'school_class_id' => $grade5->id,
            'section_id' => $sec5A->id,
            'roll_number' => '01',
            'status' => 'enrolled',
        ]);

        // Family 2
        $parentUser2 = User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Meena Kapoor',
            'email' => 'meena.parent@greenfield.test',
            'phone' => '+919876500002',
            'password' => 'Password@123',
            'role' => 'parent',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $guardian2 = Guardian::create([
            'tenant_id' => $tenant->id,
            'user_id' => $parentUser2->id,
            'full_name' => 'Meena Kapoor',
            'relationship' => 'Mother',
            'phone' => '+919876500002',
            'email' => 'meena.parent@greenfield.test',
            'occupation' => 'Financial Analyst',
            'address' => 'Flat 302, Green Avenue, Chandigarh',
        ]);
        $student3 = Student::create([
            'tenant_id' => $tenant->id,
            'admission_number' => 'ADM-GF-103',
            'first_name' => 'Kabir',
            'last_name' => 'Kapoor',
            'dob' => '2019-11-12',
            'gender' => 'male',
            'blood_group' => 'A+',
            'status' => 'active',
            'admission_date' => '2026-04-01',
        ]);
        $student3->guardians()->attach($guardian2->id, ['is_primary_payer' => true]);
        Enrollment::create([
            'tenant_id' => $tenant->id,
            'student_id' => $student3->id,
            'academic_year_id' => $academicYear->id,
            'school_class_id' => $grade1->id,
            'section_id' => $sec1A->id,
            'roll_number' => '02',
            'status' => 'enrolled',
        ]);

        // Family 3
        $parentUser3 = User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Suresh Nair',
            'email' => 'suresh.parent@greenfield.test',
            'phone' => '+919876500003',
            'password' => 'Password@123',
            'role' => 'parent',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $guardian3 = Guardian::create([
            'tenant_id' => $tenant->id,
            'user_id' => $parentUser3->id,
            'full_name' => 'Suresh Nair',
            'relationship' => 'Father',
            'phone' => '+919876500003',
            'email' => 'suresh.parent@greenfield.test',
            'occupation' => 'Software Engineer',
            'address' => 'Villa 18, Palm Residency, Chandigarh',
        ]);
        $student4 = Student::create([
            'tenant_id' => $tenant->id,
            'admission_number' => 'ADM-GF-104',
            'first_name' => 'Diya',
            'last_name' => 'Nair',
            'dob' => '2010-03-25',
            'gender' => 'female',
            'blood_group' => 'AB+',
            'status' => 'active',
            'admission_date' => '2026-04-01',
        ]);
        $student4->guardians()->attach($guardian3->id, ['is_primary_payer' => true]);
        Enrollment::create([
            'tenant_id' => $tenant->id,
            'student_id' => $student4->id,
            'academic_year_id' => $academicYear->id,
            'school_class_id' => $grade10->id,
            'section_id' => $sec10A->id,
            'roll_number' => '01',
            'status' => 'enrolled',
        ]);

        // Family 4
        $parentUser4 = User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Harpreet Kaur',
            'email' => 'harpreet.parent@greenfield.test',
            'phone' => '+919876500004',
            'password' => 'Password@123',
            'role' => 'parent',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $guardian4 = Guardian::create([
            'tenant_id' => $tenant->id,
            'user_id' => $parentUser4->id,
            'full_name' => 'Harpreet Kaur',
            'relationship' => 'Mother',
            'phone' => '+919876500004',
            'email' => 'harpreet.parent@greenfield.test',
            'occupation' => 'Civil Surgeon',
            'address' => '77-B, Rose Colony, Chandigarh',
        ]);
        $student5 = Student::create([
            'tenant_id' => $tenant->id,
            'admission_number' => 'ADM-GF-105',
            'first_name' => 'Rohan',
            'last_name' => 'Gill',
            'dob' => '2010-09-14',
            'gender' => 'male',
            'blood_group' => 'O-',
            'status' => 'active',
            'admission_date' => '2026-04-01',
        ]);
        $student5->guardians()->attach($guardian4->id, ['is_primary_payer' => true]);
        Enrollment::create([
            'tenant_id' => $tenant->id,
            'student_id' => $student5->id,
            'academic_year_id' => $academicYear->id,
            'school_class_id' => $grade10->id,
            'section_id' => $sec10A->id,
            'roll_number' => '02',
            'status' => 'enrolled',
        ]);

        // Universal Fee Setup
        $taxExempt = TaxRate::create([
            'tenant_id' => $tenant->id,
            'name' => 'Exempt (0%)',
            'rate_bps' => 0,
            'is_inclusive' => false,
            'is_active' => true,
        ]);

        $taxGst18 = TaxRate::create([
            'tenant_id' => $tenant->id,
            'name' => 'GST 18%',
            'rate_bps' => 1800,
            'is_inclusive' => false,
            'is_active' => true,
        ]);

        $headTuition = FeeHead::create([
            'tenant_id' => $tenant->id,
            'name' => 'Tuition Fee',
            'code' => 'TUIT',
            'category' => 'tuition',
            'tax_rate_id' => $taxExempt->id,
        ]);

        $headTransport = FeeHead::create([
            'tenant_id' => $tenant->id,
            'name' => 'Transport Fee',
            'code' => 'TRAN',
            'category' => 'transport',
            'tax_rate_id' => $taxExempt->id,
        ]);

        $headLab = FeeHead::create([
            'tenant_id' => $tenant->id,
            'name' => 'Computer & Robotics Lab',
            'type' => 'fee',
            'code' => 'LAB',
            'category' => 'other',
            'tax_rate_id' => $taxGst18->id,
        ]);

        $headLateFine = FeeHead::create([
            'tenant_id' => $tenant->id,
            'name' => 'Late Fee Fine',
            'type' => 'fine',
            'code' => 'LATE-FINE',
            'category' => 'other',
        ]);

        $fineRule = FineRule::create([
            'tenant_id' => $tenant->id,
            'name' => 'Standard Late Fine',
            'grace_days' => 5,
            'fine_type' => 'per_day',
            'fine_value' => 5000, // ₹50.00 / day
            'max_fine_cap' => 100000, // ₹1,000.00 max
        ]);

        $siblingDiscount = DiscountPolicy::create([
            'tenant_id' => $tenant->id,
            'name' => '2nd Sibling Concession 15%',
            'discount_type' => 'percentage',
            'value' => 1500, // 15.00%
            'applicable_fee_head_id' => $headTuition->id,
            'is_active' => true,
        ]);

        $q1 = AcademicQuarter::create([
            'tenant_id' => $tenant->id,
            'academic_year_id' => $academicYear->id,
            'name' => 'Quarter 1 (Apr - Jun)',
            'code' => 'Q1',
            'start_date' => Carbon::parse($academicYear->start_date)->startOfMonth()->format('Y-m-d'),
            'end_date' => Carbon::parse($academicYear->start_date)->addMonths(2)->endOfMonth()->format('Y-m-d'),
            'due_date' => Carbon::parse($academicYear->start_date)->addDays(15)->format('Y-m-d'),
            'fine_rule_id' => $fineRule->id,
            'is_active' => true,
        ]);

        $q2 = AcademicQuarter::create([
            'tenant_id' => $tenant->id,
            'academic_year_id' => $academicYear->id,
            'name' => 'Quarter 2 (Jul - Sep)',
            'code' => 'Q2',
            'start_date' => Carbon::parse($academicYear->start_date)->addMonths(3)->startOfMonth()->format('Y-m-d'),
            'end_date' => Carbon::parse($academicYear->start_date)->addMonths(5)->endOfMonth()->format('Y-m-d'),
            'due_date' => Carbon::parse($academicYear->start_date)->addMonths(3)->addDays(15)->format('Y-m-d'),
            'fine_rule_id' => $fineRule->id,
            'is_active' => true,
        ]);

        $q3 = AcademicQuarter::create([
            'tenant_id' => $tenant->id,
            'academic_year_id' => $academicYear->id,
            'name' => 'Quarter 3 (Oct - Dec)',
            'code' => 'Q3',
            'start_date' => Carbon::parse($academicYear->start_date)->addMonths(6)->startOfMonth()->format('Y-m-d'),
            'end_date' => Carbon::parse($academicYear->start_date)->addMonths(8)->endOfMonth()->format('Y-m-d'),
            'due_date' => Carbon::parse($academicYear->start_date)->addMonths(6)->addDays(15)->format('Y-m-d'),
            'fine_rule_id' => $fineRule->id,
            'is_active' => true,
        ]);

        $q4 = AcademicQuarter::create([
            'tenant_id' => $tenant->id,
            'academic_year_id' => $academicYear->id,
            'name' => 'Quarter 4 (Jan - Mar)',
            'code' => 'Q4',
            'start_date' => Carbon::parse($academicYear->start_date)->addMonths(9)->startOfMonth()->format('Y-m-d'),
            'end_date' => Carbon::parse($academicYear->end_date)->format('Y-m-d'),
            'due_date' => Carbon::parse($academicYear->start_date)->addMonths(9)->addDays(15)->format('Y-m-d'),
            'fine_rule_id' => $fineRule->id,
            'is_active' => true,
        ]);

        $structAdmission = FeeStructure::create([
            'tenant_id' => $tenant->id,
            'academic_year_id' => $academicYear->id,
            'fee_head_id' => $headTuition->id,
            'name' => 'One-Time Admission Fee',
            'billing_cycle' => 'one_time',
            'amount' => 500000, // ₹5,000.00
            'due_date' => Carbon::today()->addDays(7)->format('Y-m-d'),
            'is_admission_fee' => true,
        ]);

        $structTuition = FeeStructure::create([
            'tenant_id' => $tenant->id,
            'academic_year_id' => $academicYear->id,
            'academic_quarter_id' => $q1->id,
            'fee_head_id' => $headTuition->id,
            'fine_rule_id' => $fineRule->id,
            'name' => 'Q1 Tuition Fee',
            'billing_cycle' => 'quarterly',
            'amount' => 1500000, // ₹15,000.00
            'due_date' => Carbon::today()->addDays(15)->format('Y-m-d'),
        ]);

        $structTransport = FeeStructure::create([
            'tenant_id' => $tenant->id,
            'academic_year_id' => $academicYear->id,
            'academic_quarter_id' => $q1->id,
            'fee_head_id' => $headTransport->id,
            'name' => 'Q1 Transport Fee',
            'billing_cycle' => 'quarterly',
            'amount' => 450000, // ₹4,500.00
            'due_date' => Carbon::today()->addDays(15)->format('Y-m-d'),
        ]);

        $structLab = FeeStructure::create([
            'tenant_id' => $tenant->id,
            'academic_year_id' => $academicYear->id,
            'fee_head_id' => $headLab->id,
            'fine_rule_id' => $fineRule->id,
            'name' => 'Annual Lab Fee',
            'billing_cycle' => 'annual',
            'amount' => 300000, // ₹3,000.00 (+18% GST = ₹3,540.00)
            'due_date' => Carbon::today()->subDays(10)->format('Y-m-d'),
        ]);

        // Generate Invoices for all 5 students
        $allStudents = [$student1, $student2, $student3, $student4, $student5];
        foreach ($allStudents as $st) {
            // Apply sibling discount specifically on Simran Singh for Tuition
            $policy = ($st->id === $student2->id) ? $siblingDiscount : null;
            $this->feeService->generateStudentFeeLedger($st, $structTuition, $policy, createdBy: $accountant);
            $this->feeService->generateStudentFeeLedger($st, $structTransport, createdBy: $accountant);
            $this->feeService->generateStudentFeeLedger($st, $structLab, createdBy: $accountant);
        }

        // 1. Full Payment (UPI) for Aarav Singh (ADM-GF-101)
        // Aarav's dues: Tuition (1,500,000) + Transport (450,000) + Lab (354,000) = 2,304,000
        $this->feeService->recordPayment(
            student: $student1,
            totalAmount: 2304000,
            paymentMode: 'upi',
            options: [
                'gateway_transaction_id' => 'UPI-GF-90218821',
                'notes' => 'Q1 Full settlement via UPI',
            ],
            collector: $accountant
        );

        // 2. Partial Payment (Cash) for Kabir Kapoor (ADM-GF-103) on Q1 Tuition (₹10,000.00 paid out of ₹15,000.00)
        $kabirTuition = StudentFeeLedger::where('student_id', $student3->id)
            ->where('fee_structure_id', $structTuition->id)
            ->first();
        $this->feeService->recordPayment(
            student: $student3,
            totalAmount: 1000000,
            paymentMode: 'cash',
            ledgerAllocations: [$kabirTuition->id => 1000000],
            options: ['notes' => 'Q1 Tuition cash installment'],
            collector: $accountant
        );

        // 3. Issue Credit Note (₹2,000.00 proration) on Simran Singh's Transport Fee
        $simranTransport = StudentFeeLedger::where('student_id', $student2->id)
            ->where('fee_structure_id', $structTransport->id)
            ->first();
        $this->feeService->applyAdjustment(
            ledger: $simranTransport,
            adjustmentType: 'credit_note',
            amount: 200000,
            reason: 'Mid-term transport route adjustment concession',
            approvedBy: $admin,
            createdBy: $accountant
        );

        // 4. Issue Debit Note (₹500.00 library book replacement) on Rohan Gill
        $rohanLab = StudentFeeLedger::where('student_id', $student5->id)
            ->where('fee_structure_id', $structLab->id)
            ->first();
        $this->feeService->applyAdjustment(
            ledger: $rohanLab,
            adjustmentType: 'debit_note',
            amount: 50000,
            reason: 'Library book replacement fine',
            approvedBy: $admin,
            createdBy: $accountant
        );

        // 5. Overpayment (₹25,000.00 Bank Transfer) for Diya Nair (ADM-GF-104)
        // Diya dues = 2,304,000. Paying 2,500,000 leaves 196,000 in StudentAdvanceWallet
        $this->feeService->recordPayment(
            student: $student4,
            totalAmount: 2500000,
            paymentMode: 'bank_transfer',
            options: [
                'gateway_transaction_id' => 'NEFT-HDFC-9938210',
                'notes' => 'Full Q1 settlement with advance deposit',
            ],
            collector: $accountant
        );

        // Assign RBAC roles to all seeded Greenfield users
        foreach (User::where('tenant_id', $tenant->id)->get() as $u) {
            if ($u->role && isset($roles[$u->role])) {
                $u->roles()->syncWithoutDetaching([$roles[$u->role]->id]);
            }
        }

        $portalUrl = "http://greenfield.{$centralDomain}/login";

        return [
            ['Portal / School' => 'Greenfield Public School', 'Role' => 'School Admin', 'Name' => 'Rajesh Sharma', 'Email' => 'admin@greenfield.test', 'Password' => 'Password@123', 'Access URL' => $portalUrl],
            ['Portal / School' => 'Greenfield Public School', 'Role' => 'Accountant', 'Name' => 'Priya Verma', 'Email' => 'accounts@greenfield.test', 'Password' => 'Password@123', 'Access URL' => $portalUrl],
            ['Portal / School' => 'Greenfield Public School', 'Role' => 'Teacher', 'Name' => 'Anita Kaur', 'Email' => 'anita@greenfield.test', 'Password' => 'Password@123', 'Access URL' => $portalUrl],
            ['Portal / School' => 'Greenfield Public School', 'Role' => 'Teacher', 'Name' => 'Vikram Gill', 'Email' => 'vikram@greenfield.test', 'Password' => 'Password@123', 'Access URL' => $portalUrl],
            ['Portal / School' => 'Greenfield Public School', 'Role' => 'Parent', 'Name' => 'Gurpreet Singh', 'Email' => 'gurpreet.parent@greenfield.test', 'Password' => 'Password@123', 'Access URL' => $portalUrl],
            ['Portal / School' => 'Greenfield Public School', 'Role' => 'Parent', 'Name' => 'Meena Kapoor', 'Email' => 'meena.parent@greenfield.test', 'Password' => 'Password@123', 'Access URL' => $portalUrl],
            ['Portal / School' => 'Greenfield Public School', 'Role' => 'Parent', 'Name' => 'Suresh Nair', 'Email' => 'suresh.parent@greenfield.test', 'Password' => 'Password@123', 'Access URL' => $portalUrl],
            ['Portal / School' => 'Greenfield Public School', 'Role' => 'Parent', 'Name' => 'Harpreet Kaur', 'Email' => 'harpreet.parent@greenfield.test', 'Password' => 'Password@123', 'Access URL' => $portalUrl],
        ];
    }

    /**
     * Seed School 2: Al Noor International Academy (International School - AED, 5% VAT, Trial Status)
     */
    protected function seedAlNoorAcademy(Plan $plan, string $centralDomain): array
    {
        // Clean reset for idempotence
        if ($existing = Tenant::where('subdomain', 'alnoor')->first()) {
            $existing->delete();
        }

        $tenant = Tenant::create([
            'plan_id' => $plan->id,
            'school_name' => 'Al Noor International Academy',
            'subdomain' => 'alnoor',
            'custom_domain' => 'portal.alnooracademy.test',
            'custom_domain_verified' => true,
            'status' => 'trial',
            'trial_ends_at' => now()->addDays(25),
            'primary_color' => '#1D4ED8',
            'settings' => [
                'country' => 'United Arab Emirates',
                'country_code' => 'AE',
                'currency' => 'AED',
                'currency_symbol' => 'AED ',
                'timezone' => 'Asia/Dubai',
                'date_format' => 'DD/MM/YYYY',
            ],
        ]);

        app()->instance('currentTenant', $tenant);

        $roles = app(\App\Services\Rbac\TenantRoleProvisioner::class)->provisionDefaultRoles($tenant);

        TenantFinanceSetting::create([
            'tenant_id' => $tenant->id,
            'currency_code' => 'AED',
            'currency_symbol' => 'AED ',
            'currency_minor_units' => 2,
            'tax_label' => 'VAT',
            'tax_registration_number' => '100458923100003',
            'invoice_prefix' => 'AN-INV',
            'receipt_prefix' => 'AN-RCPT',
            'credit_note_prefix' => 'AN-CN',
            'auto_apply_advance_credit' => true,
        ]);

        // Staff Users
        $admin = User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Tariq Al-Mansoori',
            'email' => 'admin@alnoor.test',
            'phone' => '+971501234001',
            'password' => 'Password@123',
            'role' => 'school_admin',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);

        $accountant = User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Sarah Jenkins',
            'email' => 'bursar@alnoor.test',
            'phone' => '+971501234002',
            'password' => 'Password@123',
            'role' => 'accountant',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);

        $teacher1 = User::create([
            'tenant_id' => $tenant->id,
            'name' => 'David Miller',
            'email' => 'david@alnoor.test',
            'phone' => '+971501234003',
            'password' => 'Password@123',
            'role' => 'teacher',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);

        $teacher2 = User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Fatima Hassan',
            'email' => 'fatima@alnoor.test',
            'phone' => '+971501234004',
            'password' => 'Password@123',
            'role' => 'teacher',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);

        // Academic Structure
        $academicYear = AcademicYear::create([
            'tenant_id' => $tenant->id,
            'name' => '2026-2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
            'is_current' => true,
        ]);

        $year3 = SchoolClass::create([
            'tenant_id' => $tenant->id,
            'name' => 'Year 3',
            'numeric_order' => 3,
        ]);
        $secEmerald = Section::create([
            'tenant_id' => $tenant->id,
            'school_class_id' => $year3->id,
            'class_teacher_id' => $teacher1->id,
            'name' => 'Emerald',
            'capacity' => 25,
        ]);

        $year8 = SchoolClass::create([
            'tenant_id' => $tenant->id,
            'name' => 'Year 8',
            'numeric_order' => 8,
        ]);
        $secSapphire = Section::create([
            'tenant_id' => $tenant->id,
            'school_class_id' => $year8->id,
            'class_teacher_id' => $teacher2->id,
            'name' => 'Sapphire',
            'capacity' => 25,
        ]);

        // Parents & Students
        // Family 1 (Corporate Sponsor Split test)
        $parentUser1 = User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Omar Al-Farsi',
            'email' => 'omar.parent@alnoor.test',
            'phone' => '+971501234501',
            'password' => 'Password@123',
            'role' => 'parent',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $guardian1 = Guardian::create([
            'tenant_id' => $tenant->id,
            'user_id' => $parentUser1->id,
            'full_name' => 'Omar Al-Farsi',
            'relationship' => 'Father',
            'phone' => '+971501234501',
            'email' => 'omar.parent@alnoor.test',
            'occupation' => 'Airline Captain',
            'address' => 'Villa 12, Al Barsha 2, Dubai',
        ]);

        $student1 = Student::create([
            'tenant_id' => $tenant->id,
            'admission_number' => 'ADM-AN-201',
            'first_name' => 'Zayd',
            'last_name' => 'Al-Farsi',
            'dob' => '2017-06-15',
            'gender' => 'male',
            'blood_group' => 'O+',
            'status' => 'active',
            'admission_date' => '2026-09-01',
        ]);
        $student1->guardians()->attach($guardian1->id, ['is_primary_payer' => true]);
        Enrollment::create([
            'tenant_id' => $tenant->id,
            'student_id' => $student1->id,
            'academic_year_id' => $academicYear->id,
            'school_class_id' => $year3->id,
            'section_id' => $secEmerald->id,
            'roll_number' => '01',
            'status' => 'enrolled',
        ]);

        $student2 = Student::create([
            'tenant_id' => $tenant->id,
            'admission_number' => 'ADM-AN-202',
            'first_name' => 'Layla',
            'last_name' => 'Al-Farsi',
            'dob' => '2012-04-10',
            'gender' => 'female',
            'blood_group' => 'A+',
            'status' => 'active',
            'admission_date' => '2026-09-01',
        ]);
        $student2->guardians()->attach($guardian1->id, ['is_primary_payer' => true]);
        Enrollment::create([
            'tenant_id' => $tenant->id,
            'student_id' => $student2->id,
            'academic_year_id' => $academicYear->id,
            'school_class_id' => $year8->id,
            'section_id' => $secSapphire->id,
            'roll_number' => '01',
            'status' => 'enrolled',
        ]);

        // Family 2
        $parentUser2 = User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Claire Dubois',
            'email' => 'claire.parent@alnoor.test',
            'phone' => '+971501234502',
            'password' => 'Password@123',
            'role' => 'parent',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $guardian2 = Guardian::create([
            'tenant_id' => $tenant->id,
            'user_id' => $parentUser2->id,
            'full_name' => 'Claire Dubois',
            'relationship' => 'Mother',
            'phone' => '+971501234502',
            'email' => 'claire.parent@alnoor.test',
            'occupation' => 'Diplomat',
            'address' => 'Apt 1404, Marina Heights, Dubai',
        ]);
        $student3 = Student::create([
            'tenant_id' => $tenant->id,
            'admission_number' => 'ADM-AN-203',
            'first_name' => 'Lucas',
            'last_name' => 'Dubois',
            'dob' => '2017-10-22',
            'gender' => 'male',
            'blood_group' => 'B+',
            'status' => 'active',
            'admission_date' => '2026-09-01',
        ]);
        $student3->guardians()->attach($guardian2->id, ['is_primary_payer' => true]);
        Enrollment::create([
            'tenant_id' => $tenant->id,
            'student_id' => $student3->id,
            'academic_year_id' => $academicYear->id,
            'school_class_id' => $year3->id,
            'section_id' => $secEmerald->id,
            'roll_number' => '02',
            'status' => 'enrolled',
        ]);

        // Family 3
        $parentUser3 = User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Ahmed Khalid',
            'email' => 'ahmed.parent@alnoor.test',
            'phone' => '+971501234503',
            'password' => 'Password@123',
            'role' => 'parent',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $guardian3 = Guardian::create([
            'tenant_id' => $tenant->id,
            'user_id' => $parentUser3->id,
            'full_name' => 'Ahmed Khalid',
            'relationship' => 'Father',
            'phone' => '+971501234503',
            'email' => 'ahmed.parent@alnoor.test',
            'occupation' => 'Civil Engineer',
            'address' => 'Townhouse 8, Arabian Ranches, Dubai',
        ]);
        $student4 = Student::create([
            'tenant_id' => $tenant->id,
            'admission_number' => 'ADM-AN-204',
            'first_name' => 'Noor',
            'last_name' => 'Khalid',
            'dob' => '2012-12-05',
            'gender' => 'female',
            'blood_group' => 'AB+',
            'status' => 'active',
            'admission_date' => '2026-09-01',
        ]);
        $student4->guardians()->attach($guardian3->id, ['is_primary_payer' => true]);
        Enrollment::create([
            'tenant_id' => $tenant->id,
            'student_id' => $student4->id,
            'academic_year_id' => $academicYear->id,
            'school_class_id' => $year8->id,
            'section_id' => $secSapphire->id,
            'roll_number' => '02',
            'status' => 'enrolled',
        ]);

        // Universal Fee Setup
        $taxVat0 = TaxRate::create([
            'tenant_id' => $tenant->id,
            'name' => 'Zero Rated Tuition (0%)',
            'rate_bps' => 0,
            'is_inclusive' => false,
            'is_active' => true,
        ]);

        $taxVat5 = TaxRate::create([
            'tenant_id' => $tenant->id,
            'name' => 'UAE Standard VAT (5%)',
            'rate_bps' => 500,
            'is_inclusive' => false,
            'is_active' => true,
        ]);

        $headTuition = FeeHead::create([
            'tenant_id' => $tenant->id,
            'name' => 'Term Tuition',
            'code' => 'TUIT',
            'category' => 'tuition',
            'tax_rate_id' => $taxVat0->id,
        ]);

        $headBus = FeeHead::create([
            'tenant_id' => $tenant->id,
            'name' => 'School Bus Transport',
            'code' => 'BUS',
            'category' => 'transport',
            'tax_rate_id' => $taxVat5->id,
        ]);

        $headKit = FeeHead::create([
            'tenant_id' => $tenant->id,
            'name' => 'Uniform & Books Kit',
            'type' => 'fee',
            'code' => 'UNIF',
            'category' => 'other',
            'tax_rate_id' => $taxVat5->id,
        ]);

        $headLateFine = FeeHead::create([
            'tenant_id' => $tenant->id,
            'name' => 'Late Fee Fine',
            'type' => 'fine',
            'code' => 'LATE-FINE',
            'category' => 'other',
        ]);

        $fineRule = FineRule::create([
            'tenant_id' => $tenant->id,
            'name' => 'Term Overdue Penalty',
            'grace_days' => 7,
            'fine_type' => 'fixed',
            'fine_value' => 25000, // AED 250.00
        ]);

        $term1 = AcademicQuarter::create([
            'tenant_id' => $tenant->id,
            'academic_year_id' => $academicYear->id,
            'name' => 'Term 1 (Autumn)',
            'code' => 'T1',
            'start_date' => Carbon::parse($academicYear->start_date)->startOfMonth()->format('Y-m-d'),
            'end_date' => Carbon::parse($academicYear->start_date)->addMonths(3)->endOfMonth()->format('Y-m-d'),
            'due_date' => Carbon::parse($academicYear->start_date)->addDays(20)->format('Y-m-d'),
            'fine_rule_id' => $fineRule->id,
            'is_active' => true,
        ]);

        $term2 = AcademicQuarter::create([
            'tenant_id' => $tenant->id,
            'academic_year_id' => $academicYear->id,
            'name' => 'Term 2 (Winter)',
            'code' => 'T2',
            'start_date' => Carbon::parse($academicYear->start_date)->addMonths(4)->startOfMonth()->format('Y-m-d'),
            'end_date' => Carbon::parse($academicYear->start_date)->addMonths(7)->endOfMonth()->format('Y-m-d'),
            'due_date' => Carbon::parse($academicYear->start_date)->addMonths(4)->addDays(20)->format('Y-m-d'),
            'fine_rule_id' => $fineRule->id,
            'is_active' => true,
        ]);

        $term3 = AcademicQuarter::create([
            'tenant_id' => $tenant->id,
            'academic_year_id' => $academicYear->id,
            'name' => 'Term 3 (Spring)',
            'code' => 'T3',
            'start_date' => Carbon::parse($academicYear->start_date)->addMonths(8)->startOfMonth()->format('Y-m-d'),
            'end_date' => Carbon::parse($academicYear->end_date)->format('Y-m-d'),
            'due_date' => Carbon::parse($academicYear->start_date)->addMonths(8)->addDays(20)->format('Y-m-d'),
            'fine_rule_id' => $fineRule->id,
            'is_active' => true,
        ]);

        $structAdmission = FeeStructure::create([
            'tenant_id' => $tenant->id,
            'academic_year_id' => $academicYear->id,
            'fee_head_id' => $headTuition->id,
            'name' => 'New Student Registration & Admission Fee',
            'billing_cycle' => 'one_time',
            'amount' => 100000, // AED 1,000.00
            'due_date' => Carbon::today()->addDays(7)->format('Y-m-d'),
            'is_admission_fee' => true,
        ]);

        $structTuition = FeeStructure::create([
            'tenant_id' => $tenant->id,
            'academic_year_id' => $academicYear->id,
            'academic_quarter_id' => $term1->id,
            'fee_head_id' => $headTuition->id,
            'name' => 'Term 1 Tuition',
            'billing_cycle' => 'termly',
            'amount' => 850000, // AED 8,500.00
            'due_date' => Carbon::today()->addDays(20)->format('Y-m-d'),
        ]);

        $structBus = FeeStructure::create([
            'tenant_id' => $tenant->id,
            'academic_year_id' => $academicYear->id,
            'academic_quarter_id' => $term1->id,
            'fee_head_id' => $headBus->id,
            'name' => 'Term 1 Bus Transport',
            'billing_cycle' => 'termly',
            'amount' => 180000, // AED 1,800.00 (+5% VAT = AED 1,890.00)
            'due_date' => Carbon::today()->addDays(20)->format('Y-m-d'),
        ]);

        $structKit = FeeStructure::create([
            'tenant_id' => $tenant->id,
            'academic_year_id' => $academicYear->id,
            'fee_head_id' => $headKit->id,
            'fine_rule_id' => $fineRule->id,
            'name' => 'Uniform & Books Kit',
            'billing_cycle' => 'one_time',
            'amount' => 95000, // AED 950.00 (+5% VAT = AED 997.50 -> 99750 minor units)
            'due_date' => Carbon::today()->subDays(12)->format('Y-m-d'),
        ]);

        // Configure StudentPayerSplit on Zayd Al-Farsi for Term Tuition BEFORE generating invoices
        StudentPayerSplit::create([
            'tenant_id' => $tenant->id,
            'student_id' => $student1->id,
            'academic_year_id' => $academicYear->id,
            'payer_name' => 'Emirates Aviation Corp',
            'fee_head_id' => $headTuition->id,
            'split_percentage_bps' => 8000, // 80%
        ]);

        StudentPayerSplit::create([
            'tenant_id' => $tenant->id,
            'student_id' => $student1->id,
            'academic_year_id' => $academicYear->id,
            'payer_name' => 'Omar Al-Farsi',
            'guardian_id' => $guardian1->id,
            'fee_head_id' => $headTuition->id,
            'split_percentage_bps' => 2000, // 20%
        ]);

        // Generate Invoices for all 4 students
        $allStudents = [$student1, $student2, $student3, $student4];
        foreach ($allStudents as $st) {
            $this->feeService->generateStudentFeeLedger($st, $structTuition, createdBy: $accountant);
            $this->feeService->generateStudentFeeLedger($st, $structBus, createdBy: $accountant);
            $this->feeService->generateStudentFeeLedger($st, $structKit, createdBy: $accountant);
        }

        // 1. Card Payment for Lucas Dubois (ADM-AN-203) covering Term 1 Tuition (850,000) + Uniform Kit (99,750) = 949,750
        $lucasTuition = StudentFeeLedger::where('student_id', $student3->id)
            ->where('fee_structure_id', $structTuition->id)
            ->first();
        $lucasKit = StudentFeeLedger::where('student_id', $student3->id)
            ->where('fee_structure_id', $structKit->id)
            ->first();

        $this->feeService->recordPayment(
            student: $student3,
            totalAmount: 949750,
            paymentMode: 'card',
            ledgerAllocations: [
                $lucasTuition->id => 850000,
                $lucasKit->id => 99750,
            ],
            options: [
                'gateway_transaction_id' => 'POS-ALN-773190',
                'notes' => 'Paid via debit card at campus finance office',
            ],
            collector: $accountant
        );

        // 2. Overdue Late Fine on Noor Khalid's overdue Uniform Kit, then record Fine Waiver
        $noorKit = StudentFeeLedger::where('student_id', $student4->id)
            ->where('fee_structure_id', $structKit->id)
            ->first();

        $this->feeService->applyAdjustment(
            ledger: $noorKit,
            adjustmentType: 'fine_added',
            amount: 25000,
            reason: 'Term overdue late penalty',
            createdBy: $accountant
        );

        $this->feeService->applyAdjustment(
            ledger: $noorKit,
            adjustmentType: 'fine_waived',
            amount: 25000,
            reason: 'First-time late payment courtesy waiver',
            approvedBy: $admin,
            createdBy: $accountant
        );

        // 3. Record a Cheque payment for Layla Al-Farsi and then Void it (cheque_status: 'bounced')
        $laylaTuition = StudentFeeLedger::where('student_id', $student2->id)
            ->where('fee_structure_id', $structTuition->id)
            ->first();

        $chequePayment = $this->feeService->recordPayment(
            student: $student2,
            totalAmount: 850000,
            paymentMode: 'cheque',
            ledgerAllocations: [$laylaTuition->id => 850000],
            options: [
                'cheque_number' => 'CHQ-889912',
                'notes' => 'Term 1 Tuition Cheque - Omar Al-Farsi',
            ],
            collector: $accountant
        );

        $this->feeService->voidPayment(
            payment: $chequePayment,
            reason: 'Cheque bounced due to insufficient funds (Drawer: Omar Al-Farsi)',
            voidedBy: $accountant
        );

        // Assign RBAC roles to all seeded Al Noor users
        foreach (User::where('tenant_id', $tenant->id)->get() as $u) {
            if ($u->role && isset($roles[$u->role])) {
                $u->roles()->syncWithoutDetaching([$roles[$u->role]->id]);
            }
        }

        $portalSubdomainUrl = "http://alnoor.{$centralDomain}/login";
        $portalCustomUrl = "http://portal.alnooracademy.test/login";

        return [
            ['Portal / School' => 'Al Noor Academy (Subdomain)', 'Role' => 'School Admin', 'Name' => 'Tariq Al-Mansoori', 'Email' => 'admin@alnoor.test', 'Password' => 'Password@123', 'Access URL' => $portalSubdomainUrl],
            ['Portal / School' => 'Al Noor Academy (Custom Domain)', 'Role' => 'School Admin', 'Name' => 'Tariq Al-Mansoori', 'Email' => 'admin@alnoor.test', 'Password' => 'Password@123', 'Access URL' => $portalCustomUrl],
            ['Portal / School' => 'Al Noor International Academy', 'Role' => 'Accountant', 'Name' => 'Sarah Jenkins', 'Email' => 'bursar@alnoor.test', 'Password' => 'Password@123', 'Access URL' => $portalSubdomainUrl],
            ['Portal / School' => 'Al Noor International Academy', 'Role' => 'Teacher', 'Name' => 'David Miller', 'Email' => 'david@alnoor.test', 'Password' => 'Password@123', 'Access URL' => $portalSubdomainUrl],
            ['Portal / School' => 'Al Noor International Academy', 'Role' => 'Teacher', 'Name' => 'Fatima Hassan', 'Email' => 'fatima@alnoor.test', 'Password' => 'Password@123', 'Access URL' => $portalSubdomainUrl],
            ['Portal / School' => 'Al Noor International Academy', 'Role' => 'Parent', 'Name' => 'Omar Al-Farsi', 'Email' => 'omar.parent@alnoor.test', 'Password' => 'Password@123', 'Access URL' => $portalSubdomainUrl],
            ['Portal / School' => 'Al Noor International Academy', 'Role' => 'Parent', 'Name' => 'Claire Dubois', 'Email' => 'claire.parent@alnoor.test', 'Password' => 'Password@123', 'Access URL' => $portalSubdomainUrl],
            ['Portal / School' => 'Al Noor International Academy', 'Role' => 'Parent', 'Name' => 'Ahmed Khalid', 'Email' => 'ahmed.parent@alnoor.test', 'Password' => 'Password@123', 'Access URL' => $portalSubdomainUrl],
        ];
    }
}
