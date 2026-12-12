<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\FeeHead;
use App\Models\Guardian;
use App\Models\ImportBatch;
use App\Models\ImportRowError;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentFeeLedger;
use App\Models\Tenant;
use App\Models\TenantFinanceSetting;
use App\Models\User;
use App\Services\DataTransfer\BulkImportService;
use App\Services\Rbac\TenantRoleProvisioner;
use Database\Seeders\PermissionCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Tests\TestCase;

class BulkImportExportTest extends TestCase
{
    use RefreshDatabase;

    protected Plan $plan;
    protected Tenant $tenantA;
    protected Tenant $tenantB;
    protected User $adminA;
    protected User $teacherNoReports;
    protected AcademicYear $yearA;
    protected BulkImportService $importService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionCatalogSeeder::class);
        $this->importService = app(BulkImportService::class);
        $provisioner = app(TenantRoleProvisioner::class);

        $this->plan = Plan::firstOrCreate(
            ['slug' => 'enterprise'],
            [
                'name' => 'Enterprise',
                'price_monthly' => 10000,
                'price_yearly' => 100000,
                'max_students' => 100,
                'features' => ['fees' => true, 'bulk_import' => true, 'attendance' => true],
                'is_active' => true,
            ]
        );

        $this->tenantA = Tenant::create([
            'school_name' => 'Alpha International School',
            'subdomain' => 'alpha',
            'plan_id' => $this->plan->id,
            'status' => 'active',
            'trial_ends_at' => now()->addYear(),
        ]);

        TenantFinanceSetting::create([
            'tenant_id' => $this->tenantA->id,
            'currency_code' => 'INR',
            'currency_symbol' => '₹',
            'currency_minor_units' => 2,
            'invoice_prefix' => 'ALP-INV',
            'receipt_prefix' => 'ALP-RCPT',
            'credit_note_prefix' => 'ALP-CN',
        ]);

        $provisioner->provisionDefaultRoles($this->tenantA);

        $this->yearA = AcademicYear::create([
            'tenant_id' => $this->tenantA->id,
            'name' => '2026-2027',
            'start_date' => '2026-04-01',
            'end_date' => '2027-03-31',
            'is_current' => true,
        ]);

        $adminRole = Role::where('tenant_id', $this->tenantA->id)->where('slug', 'school_admin')->firstOrFail();
        $teacherRole = Role::where('tenant_id', $this->tenantA->id)->where('slug', 'teacher')->firstOrFail();

        $this->adminA = User::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Alpha Admin',
            'email' => 'admin@alpha.test',
            'password' => Hash::make('Password@123'),
            'role' => 'school_admin',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $this->adminA->roles()->attach($adminRole->id);

        $this->teacherNoReports = User::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Alpha Teacher',
            'email' => 'teacher@alpha.test',
            'password' => Hash::make('Password@123'),
            'role' => 'teacher',
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        $this->teacherNoReports->roles()->attach($teacherRole->id);

        // Tenant B for isolation tests
        $this->tenantB = Tenant::create([
            'school_name' => 'Beta Academy',
            'subdomain' => 'beta',
            'plan_id' => $this->plan->id,
            'status' => 'active',
            'trial_ends_at' => now()->addYear(),
        ]);

        TenantFinanceSetting::create([
            'tenant_id' => $this->tenantB->id,
            'currency_code' => 'USD',
            'currency_symbol' => '$',
            'currency_minor_units' => 2,
            'invoice_prefix' => 'BET-INV',
            'receipt_prefix' => 'BET-RCPT',
            'credit_note_prefix' => 'BET-CN',
        ]);
    }

    protected function createXlsxUploadedFile(string $filename, array $headers, array $rows): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'test_xlsx_') . '.xlsx';
        $writer = new XlsxWriter();
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues($headers));
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row));
        }
        $writer->close();

        return new UploadedFile($path, $filename, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    protected function readXlsxRowsFromContent(string $binaryContent): array
    {
        $path = tempnam(sys_get_temp_dir(), 'read_xlsx_') . '.xlsx';
        file_put_contents($path, $binaryContent);

        $reader = new XlsxReader();
        $reader->open($path);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
            break;
        }
        $reader->close();
        @unlink($path);

        return $rows;
    }

    /**
     * 1. Sample Template Download: .xlsx and .csv for all 4 import types
     */
    public function test_sample_template_download_succeeds_for_all_four_types(): void
    {
        $domain = "http://{$this->tenantA->subdomain}.schoolsaas.test";

        foreach (BulkImportService::TYPES as $type) {
            $expectedHeaders = $this->importService->getTemplateHeaders($type);

            // CSV check
            $csvRes = $this->actingAs($this->adminA)
                ->get("{$domain}/data-center/imports/templates/{$type}?format=csv");
            $csvRes->assertStatus(200);
            $csvContent = $csvRes->streamedContent();
            $this->assertStringContainsString(implode(',', $expectedHeaders), $csvContent);

            // XLSX check
            $xlsxRes = $this->actingAs($this->adminA)
                ->get("{$domain}/data-center/imports/templates/{$type}?format=xlsx");
            $xlsxRes->assertStatus(200);
            $parsedRows = $this->readXlsxRowsFromContent($xlsxRes->streamedContent());
            $this->assertGreaterThanOrEqual(2, count($parsedRows));
            $this->assertEquals($expectedHeaders, $parsedRows[0]);
        }
    }

    /**
     * 2. Dry-Run Validation & Error Reporting
     */
    public function test_dry_run_validation_flags_exact_errors_without_partial_inserts(): void
    {
        $domain = "http://{$this->tenantA->subdomain}.schoolsaas.test";

        // Existing student with ADM-001
        Student::create([
            'tenant_id' => $this->tenantA->id,
            'admission_number' => 'ADM-001',
            'first_name' => 'Existing',
            'last_name' => 'Student',
            'dob' => '2015-01-01',
            'gender' => 'male',
            'admission_date' => '2026-04-01',
            'status' => 'active',
        ]);

        $headers = $this->importService->getTemplateHeaders('students_and_parents');
        $file = $this->createXlsxUploadedFile('students_errors.xlsx', $headers, [
            // Row 2: Duplicate admission number against DB
            ['ADM-001', 'John', 'Doe', '2015-05-10', 'male', 'O+', '2026-04-01', 'Grade 1', 'A', '01', 'Jane Doe', 'mother', '+919900112201', 'jane@test.com', 'Doctor', 'Addr 1'],
            // Row 3: Invalid DOB date format
            ['ADM-002', 'Alice', 'Smith', '10-05-2015', 'female', 'A+', '2026-04-01', 'Grade 1', 'A', '02', 'Bob Smith', 'father', '+919900112202', 'bob@test.com', 'Engineer', 'Addr 2'],
            // Row 4: Valid row
            ['ADM-003', 'Charlie', 'Brown', '2015-06-15', 'male', 'B+', '2026-04-01', 'Grade 1', 'A', '03', 'Mary Brown', 'mother', '+919900112203', 'mary@test.com', 'Teacher', 'Addr 3'],
        ]);

        $res = $this->actingAs($this->adminA)
            ->post("{$domain}/data-center/imports/preview", [
                'import_type' => 'students_and_parents',
                'file' => $file,
                'auto_create_classes' => 1,
                'create_parent_logins' => 1,
            ]);

        $res->assertStatus(302);

        $batch = ImportBatch::where('tenant_id', $this->tenantA->id)->firstOrFail();
        $this->assertEquals('validated', $batch->status);
        $this->assertEquals(3, $batch->total_rows);
        $this->assertEquals(1, $batch->valid_rows);
        $this->assertEquals(2, $batch->error_rows);

        $errors = ImportRowError::where('import_batch_id', $batch->id)->orderBy('row_number')->get();
        $this->assertCount(2, $errors);
        $this->assertEquals(2, $errors[0]->row_number);
        $this->assertEquals('ADM-001', $errors[0]->identifier);
        $this->assertEquals(3, $errors[1]->row_number);
        $this->assertEquals('ADM-002', $errors[1]->identifier);

        // No new students inserted before commit!
        $this->assertEquals(1, Student::where('tenant_id', $this->tenantA->id)->count());

        // Downloadable error report works
        $errRes = $this->actingAs($this->adminA)
            ->get("{$domain}/data-center/imports/{$batch->id}/errors");
        $errRes->assertStatus(200);
        $errRows = $this->readXlsxRowsFromContent($errRes->streamedContent());
        $this->assertCount(3, $errRows); // 1 header + 2 error rows
    }

    /**
     * 3. Sibling Deduplication & Atomic Student/Parent Import
     */
    public function test_sibling_deduplication_and_atomic_student_parent_import(): void
    {
        $domain = "http://{$this->tenantA->subdomain}.schoolsaas.test";
        $headers = $this->importService->getTemplateHeaders('students_and_parents');

        // 5 students, where S1 & S2 share guardian_phone +919876500001
        $file = $this->createXlsxUploadedFile('students_5.xlsx', $headers, [
            ['ADM-101', 'Aarav', 'Singh', '2016-01-10', 'male', 'O+', '2026-04-01', 'Grade 1', 'A', '01', 'Gurpreet Singh', 'father', '+919876500001', 'gurpreet@alpha.test', 'Business', 'Road 1'],
            ['ADM-102', 'Simran', 'Singh', '2014-03-22', 'female', 'O+', '2026-04-01', 'Grade 3', 'A', '01', 'Gurpreet Singh', 'father', '+919876500001', 'gurpreet@alpha.test', 'Business', 'Road 1'],
            ['ADM-103', 'Kabir', 'Kapoor', '2016-05-12', 'male', 'A+', '2026-04-01', 'Grade 1', 'A', '02', 'Meena Kapoor', 'mother', '+919876500002', 'meena@alpha.test', 'Doctor', 'Road 2'],
            ['ADM-104', 'Diya', 'Nair', '2015-08-19', 'female', 'B+', '2026-04-01', 'Grade 2', 'B', '01', 'Suresh Nair', 'father', '+919876500003', 'suresh@alpha.test', 'Engineer', 'Road 3'],
            ['ADM-105', 'Rohan', 'Gill', '2015-11-04', 'male', 'AB+', '2026-04-01', 'Grade 2', 'B', '02', 'Harpreet Kaur', 'mother', '+919876500004', 'harpreet@alpha.test', 'Teacher', 'Road 4'],
        ]);

        $this->actingAs($this->adminA)
            ->post("{$domain}/data-center/imports/preview", [
                'import_type' => 'students_and_parents',
                'file' => $file,
                'auto_create_classes' => 1,
                'create_parent_logins' => 1,
            ])
            ->assertStatus(302);

        $batch = ImportBatch::where('tenant_id', $this->tenantA->id)->firstOrFail();
        $this->assertEquals(5, $batch->valid_rows);
        $this->assertEquals(0, $batch->error_rows);

        $this->actingAs($this->adminA)
            ->post("{$domain}/data-center/imports/{$batch->id}/commit")
            ->assertStatus(302)
            ->assertSessionHasNoErrors();

        $batch->refresh();
        $this->assertEquals('completed', $batch->status);
        $this->assertEquals(5, $batch->imported_count);

        // 5 students created & enrolled in current academic year
        $this->assertEquals(5, Student::where('tenant_id', $this->tenantA->id)->count());
        $this->assertEquals(5, Enrollment::where('tenant_id', $this->tenantA->id)->where('academic_year_id', $this->yearA->id)->count());

        // 4 guardians created (siblings deduplicated by phone)
        $this->assertEquals(4, Guardian::where('tenant_id', $this->tenantA->id)->count());
        $sharedGuardian = Guardian::where('tenant_id', $this->tenantA->id)->where('phone', '+919876500001')->firstOrFail();
        $this->assertEquals(2, $sharedGuardian->students()->count());
        $this->assertNotNull($sharedGuardian->user_id);
        $this->assertTrue($sharedGuardian->user->isParent());
    }

    /**
     * 4. Plan max_students Enforcement
     */
    public function test_plan_max_students_blocks_commit_when_exceeded(): void
    {
        $domain = "http://{$this->tenantA->subdomain}.schoolsaas.test";

        // Limit plan to 2 students
        $this->plan->update(['max_students' => 2]);

        $headers = $this->importService->getTemplateHeaders('students_and_parents');
        $file = $this->createXlsxUploadedFile('students_3.xlsx', $headers, [
            ['ADM-201', 'S1', 'One', '2016-01-01', 'male', 'O+', '2026-04-01', 'Grade 1', 'A', '01', 'P1', 'father', '+919800000001', 'p1@test.com', '', ''],
            ['ADM-202', 'S2', 'Two', '2016-01-02', 'female', 'O+', '2026-04-01', 'Grade 1', 'A', '02', 'P2', 'mother', '+919800000002', 'p2@test.com', '', ''],
            ['ADM-203', 'S3', 'Three', '2016-01-03', 'male', 'O+', '2026-04-01', 'Grade 1', 'A', '03', 'P3', 'father', '+919800000003', 'p3@test.com', '', ''],
        ]);

        $this->actingAs($this->adminA)
            ->post("{$domain}/data-center/imports/preview", [
                'import_type' => 'students_and_parents',
                'file' => $file,
            ])
            ->assertStatus(302);

        $batch = ImportBatch::where('tenant_id', $this->tenantA->id)->firstOrFail();

        $commitRes = $this->actingAs($this->adminA)
            ->post("{$domain}/data-center/imports/{$batch->id}/commit");

        $commitRes->assertStatus(302);
        $commitRes->assertSessionHasErrors('plan_limit');
        $this->assertEquals(0, Student::where('tenant_id', $this->tenantA->id)->count());
    }

    /**
     * 5. Staff & Opening Fee Dues Import
     */
    public function test_staff_and_opening_fee_dues_import(): void
    {
        $domain = "http://{$this->tenantA->subdomain}.schoolsaas.test";

        // A. Staff import
        $staffHeaders = $this->importService->getTemplateHeaders('staff');
        $staffFile = $this->createXlsxUploadedFile('staff.xlsx', $staffHeaders, [
            ['Priya Accountant', 'priya.acc@alpha.test', '+919811111111', 'accountant', 'Secret@123'],
            ['Vikram Teacher', 'vikram.t@alpha.test', '+919822222222', 'teacher', ''],
        ]);

        $this->actingAs($this->adminA)
            ->post("{$domain}/data-center/imports/preview", [
                'import_type' => 'staff',
                'file' => $staffFile,
            ])
            ->assertStatus(302);

        $staffBatch = ImportBatch::where('tenant_id', $this->tenantA->id)->where('import_type', 'staff')->firstOrFail();
        $this->actingAs($this->adminA)
            ->post("{$domain}/data-center/imports/{$staffBatch->id}/commit")
            ->assertStatus(302)
            ->assertSessionHasNoErrors();

        $priya = User::where('tenant_id', $this->tenantA->id)->where('email', 'priya.acc@alpha.test')->firstOrFail();
        $this->assertTrue($priya->hasRole('accountant'));
        $this->assertTrue($priya->hasPermission('fees.collect'));

        // B. Opening Fee Dues import
        $student = Student::create([
            'tenant_id' => $this->tenantA->id,
            'admission_number' => 'ADM-501',
            'first_name' => 'Dev',
            'last_name' => 'Patel',
            'dob' => '2015-02-02',
            'gender' => 'male',
            'admission_date' => '2026-04-01',
            'status' => 'active',
        ]);

        $tuitionHead = FeeHead::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'Tuition Fee',
            'type' => 'fee',
            'code' => 'TUIT',
            'category' => 'tuition',
        ]);

        $duesHeaders = $this->importService->getTemplateHeaders('opening_fee_dues');
        $duesFile = $this->createXlsxUploadedFile('opening_dues.xlsx', $duesHeaders, [
            ['ADM-501', 'TUIT', 'Opening Balance 2025-26', '12500.50', '2500.00', '2026-03-31'],
        ]);

        $this->actingAs($this->adminA)
            ->post("{$domain}/data-center/imports/preview", [
                'import_type' => 'opening_fee_dues',
                'file' => $duesFile,
            ])
            ->assertStatus(302);

        $duesBatch = ImportBatch::where('tenant_id', $this->tenantA->id)->where('import_type', 'opening_fee_dues')->firstOrFail();
        $this->actingAs($this->adminA)
            ->post("{$domain}/data-center/imports/{$duesBatch->id}/commit")
            ->assertStatus(302)
            ->assertSessionHasNoErrors();

        $ledger = StudentFeeLedger::where('tenant_id', $this->tenantA->id)
            ->where('student_id', $student->id)
            ->firstOrFail();

        $this->assertEquals(1250050, $ledger->net_payable_amount);
        $this->assertEquals(250000, $ledger->paid_amount);
        $this->assertEquals('partial', $ledger->status);
    }

    /**
     * 6. Report Exports & RBAC / Tenant Isolation
     */
    public function test_report_exports_enforce_rbac_currency_and_tenant_isolation(): void
    {
        $domainA = "http://{$this->tenantA->subdomain}.schoolsaas.test";

        // Setup Tenant A student + overdue ledger + payment
        $classA = SchoolClass::create(['tenant_id' => $this->tenantA->id, 'name' => 'Grade 5', 'numeric_order' => 5]);
        $secA = Section::create(['tenant_id' => $this->tenantA->id, 'school_class_id' => $classA->id, 'name' => 'A']);
        $studentA = Student::create([
            'tenant_id' => $this->tenantA->id,
            'admission_number' => 'ALP-901',
            'first_name' => 'Riya',
            'last_name' => 'Verma',
            'dob' => '2015-05-05',
            'gender' => 'female',
            'admission_date' => '2026-04-01',
            'status' => 'active',
        ]);
        Enrollment::create([
            'tenant_id' => $this->tenantA->id,
            'student_id' => $studentA->id,
            'academic_year_id' => $this->yearA->id,
            'school_class_id' => $classA->id,
            'section_id' => $secA->id,
            'status' => 'active',
        ]);
        $headA = FeeHead::create(['tenant_id' => $this->tenantA->id, 'name' => 'Tuition Fee', 'type' => 'fee', 'code' => 'TUIT', 'category' => 'tuition']);
        StudentFeeLedger::create([
            'tenant_id' => $this->tenantA->id,
            'invoice_number' => 'ALP-INV-0001',
            'student_id' => $studentA->id,
            'academic_year_id' => $this->yearA->id,
            'fee_head_id' => $headA->id,
            'base_amount' => 150000,
            'net_payable_amount' => 150000,
            'paid_amount' => 50000,
            'due_date' => now()->subDays(10)->toDateString(),
            'status' => 'partial',
        ]);
        Payment::create([
            'tenant_id' => $this->tenantA->id,
            'receipt_number' => 'ALP-RCPT-0001',
            'student_id' => $studentA->id,
            'collected_by' => $this->adminA->id,
            'payment_mode' => 'upi',
            'total_amount' => 50000,
            'paid_at' => now(),
            'status' => 'completed',
        ]);

        // Setup Tenant B student + ledger (must NEVER leak into Tenant A export)
        $yearB = AcademicYear::create(['tenant_id' => $this->tenantB->id, 'name' => '2026-2027', 'start_date' => '2026-04-01', 'end_date' => '2027-03-31', 'is_current' => true]);
        $studentB = Student::create([
            'tenant_id' => $this->tenantB->id,
            'admission_number' => 'BET-999',
            'first_name' => 'Secret',
            'last_name' => 'BetaStudent',
            'dob' => '2015-05-05',
            'gender' => 'male',
            'admission_date' => '2026-04-01',
            'status' => 'active',
        ]);
        $headB = FeeHead::create(['tenant_id' => $this->tenantB->id, 'name' => 'Tuition', 'type' => 'fee', 'code' => 'TUIT', 'category' => 'tuition']);
        StudentFeeLedger::create([
            'tenant_id' => $this->tenantB->id,
            'invoice_number' => 'BET-INV-9999',
            'student_id' => $studentB->id,
            'academic_year_id' => $yearB->id,
            'fee_head_id' => $headB->id,
            'base_amount' => 999900,
            'net_payable_amount' => 999900,
            'paid_amount' => 0,
            'due_date' => now()->subDays(5)->toDateString(),
            'status' => 'unpaid',
        ]);

        // 1. RBAC Check: Teacher without fees.view_reports gets 403
        $this->actingAs($this->teacherNoReports)
            ->get("{$domainA}/exports/fee-defaulters")
            ->assertStatus(403);

        $this->actingAs($this->teacherNoReports)
            ->get("{$domainA}/exports/fee-collections")
            ->assertStatus(403);

        // 2. Fee Defaulters Export for Admin A
        $defRes = $this->actingAs($this->adminA)
            ->get("{$domainA}/exports/fee-defaulters?format=csv");
        $defRes->assertStatus(200);
        $defCsv = $defRes->streamedContent();

        $this->assertStringContainsString('ALP-901', $defCsv);
        $this->assertStringContainsString('ALP-INV-0001', $defCsv);
        $this->assertStringContainsString('₹1,000.00', $defCsv); // Balance Due formatted in INR
        $this->assertStringNotContainsString('BET-999', $defCsv);
        $this->assertStringNotContainsString('BET-INV-9999', $defCsv);

        // 3. Fee Collection Register Export for Admin A
        $colRes = $this->actingAs($this->adminA)
            ->get("{$domainA}/exports/fee-collections?format=xlsx");
        $colRes->assertStatus(200);
        $colRows = $this->readXlsxRowsFromContent($colRes->streamedContent());
        $flat = json_encode($colRows, JSON_UNESCAPED_UNICODE);

        $this->assertStringContainsString('ALP-RCPT-0001', $flat);
        $this->assertStringContainsString('₹500.00', $flat);
        $this->assertStringNotContainsString('BET-999', $flat);
    }
}
