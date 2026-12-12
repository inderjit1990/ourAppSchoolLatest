<?php

namespace App\Services\DataTransfer;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\Enrollment;
use App\Models\FeeHead;
use App\Models\FeeStructure;
use App\Models\Guardian;
use App\Models\ImportBatch;
use App\Models\ImportRowError;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentFeeLedger;
use App\Models\TaxRate;
use App\Models\Tenant;
use App\Models\User;
use App\Services\UniversalFeeService;
use App\Support\MoneyFormatter;
use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

class BulkImportService
{
    public const TYPES = [
        'students_and_parents',
        'staff',
        'fee_structures',
        'opening_fee_dues',
    ];

    public function __construct(
        protected UniversalFeeService $feeService
    ) {}

    /**
     * Expected column headers for each import type.
     */
    public function getTemplateHeaders(string $importType): array
    {
        return match ($importType) {
            'students_and_parents' => [
                'admission_number',
                'first_name',
                'last_name',
                'dob',
                'gender',
                'blood_group',
                'admission_date',
                'class_name',
                'section_name',
                'roll_number',
                'guardian_name',
                'relationship',
                'guardian_phone',
                'guardian_email',
                'guardian_occupation',
                'guardian_address',
            ],
            'staff' => [
                'name',
                'email',
                'phone',
                'role_slug',
                'initial_password',
            ],
            'fee_structures' => [
                'fee_head_code',
                'fee_head_name',
                'category',
                'tax_rate_name',
                'class_name',
                'structure_name',
                'billing_cycle',
                'amount',
                'due_date',
                'is_optional',
            ],
            'opening_fee_dues' => [
                'admission_number',
                'fee_head_code',
                'description',
                'total_amount',
                'paid_amount',
                'due_date',
            ],
            default => throw new \InvalidArgumentException("Unsupported import type: {$importType}"),
        };
    }

    /**
     * Sample example row for downloadable templates.
     */
    public function getTemplateSampleRow(string $importType): array
    {
        return match ($importType) {
            'students_and_parents' => [
                'ADM-2026-001',
                'Aarav',
                'Sharma',
                '2015-04-12',
                'male',
                'O+',
                '2026-04-01',
                'Grade 5',
                'A',
                '01',
                'Rajesh Sharma',
                'father',
                '+919876543210',
                'rajesh.sharma@example.com',
                'Engineer',
                '12 MG Road, Sector 14',
            ],
            'staff' => [
                'Anita Kaur',
                'anita.kaur@school.test',
                '+919811223344',
                'teacher',
                'Password@123',
            ],
            'fee_structures' => [
                'TUIT',
                'Tuition Fee',
                'tuition',
                'Exempt (0%)',
                'Grade 5',
                'Q1 Tuition Fee',
                'quarterly',
                '15000.00',
                '2026-04-15',
                'no',
            ],
            'opening_fee_dues' => [
                'ADM-2026-001',
                'TUIT',
                'Opening Balance 2025-26 Q4',
                '12000.00',
                '4000.00',
                '2026-03-31',
            ],
            default => [],
        };
    }

    /**
     * Generate a downloadable template (.xlsx or .csv) and return its temporary path.
     */
    public function generateTemplate(string $importType, string $format = 'xlsx'): string
    {
        $headers = $this->getTemplateHeaders($importType);
        $sample = $this->getTemplateSampleRow($importType);

        $ext = strtolower($format) === 'csv' ? 'csv' : 'xlsx';
        $tempPath = tempnam(sys_get_temp_dir(), 'tpl_') . '.' . $ext;

        $writer = $ext === 'csv' ? new CsvWriter() : new XlsxWriter();
        $writer->openToFile($tempPath);

        $headerStyle = (new Style())->withFontBold(true)->withBackgroundColor(Color::rgb(241, 245, 249));
        $writer->addRow($ext === 'xlsx' ? Row::fromValuesWithStyle($headers, $headerStyle) : Row::fromValues($headers));
        $writer->addRow(Row::fromValues($sample));
        $writer->close();

        return $tempPath;
    }

    /**
     * Generate an .xlsx error report for a validated ImportBatch.
     */
    public function generateErrorReport(ImportBatch $batch): string
    {
        $headers = array_merge(['Row Number', 'Identifier', 'Validation Errors'], $this->getTemplateHeaders($batch->import_type));
        $tempPath = tempnam(sys_get_temp_dir(), 'err_') . '.xlsx';

        $writer = new XlsxWriter();
        $writer->openToFile($tempPath);

        $headerStyle = (new Style())->withFontBold(true)->withBackgroundColor(Color::rgb(254, 226, 226));
        $writer->addRow(Row::fromValuesWithStyle($headers, $headerStyle));

        $templateCols = $this->getTemplateHeaders($batch->import_type);
        foreach ($batch->rowErrors()->orderBy('row_number')->cursor() as $rowError) {
            $raw = $rowError->raw_data ?? [];
            $rowValues = [
                $rowError->row_number,
                $rowError->identifier ?? '',
                implode(' | ', $rowError->errors ?? []),
            ];
            foreach ($templateCols as $col) {
                $rowValues[] = $raw[$col] ?? '';
            }
            $writer->addRow(Row::fromValues($rowValues));
        }

        $writer->close();

        return $tempPath;
    }

    /**
     * Step 1: Dry-Run Validate & Stage an uploaded file into ImportBatch + ImportRowError.
     *
     * @return array{batch: ImportBatch, preview_rows: array, valid_rows: array, error_rows: array, plan_limit_error: ?string}
     */
    public function validateAndStage(
        Tenant $tenant,
        User $user,
        string $importType,
        string $storedFilePath,
        string $originalFileName,
        array $options = []
    ): array {
        if (!in_array($importType, self::TYPES, true)) {
            throw new \InvalidArgumentException("Unsupported import type: {$importType}");
        }

        $defaultOptions = [
            'auto_create_classes' => (bool) ($options['auto_create_classes'] ?? true),
            'create_parent_logins' => (bool) ($options['create_parent_logins'] ?? true),
            'default_password' => (string) ($options['default_password'] ?? 'Password@123'),
        ];

        $ext = strtolower(pathinfo($originalFileName, PATHINFO_EXTENSION));
        $parsed = $this->readSpreadsheet($storedFilePath, $ext);

        $validationResult = $this->validateRows($tenant, $importType, $parsed['rows'], $defaultOptions);

        $totalRows = count($parsed['rows']);
        $validCount = count($validationResult['valid_rows']);
        $errorCount = count($validationResult['error_rows']);

        $status = $validCount > 0 ? 'validated' : 'validation_failed';
        if (!empty($validationResult['plan_limit_error'])) {
            $defaultOptions['plan_limit_error'] = $validationResult['plan_limit_error'];
            if ($validCount === 0) {
                $status = 'validation_failed';
            }
        }

        $batch = ImportBatch::create([
            'tenant_id' => $tenant->id,
            'uploaded_by' => $user->id,
            'import_type' => $importType,
            'file_name' => $originalFileName,
            'file_path' => $storedFilePath,
            'status' => $status,
            'total_rows' => $totalRows,
            'valid_rows' => $validCount,
            'error_rows' => $errorCount,
            'imported_count' => 0,
            'options' => $defaultOptions,
        ]);

        foreach ($validationResult['error_rows'] as $errRow) {
            ImportRowError::create([
                'tenant_id' => $tenant->id,
                'import_batch_id' => $batch->id,
                'row_number' => $errRow['row_number'],
                'identifier' => $errRow['identifier'],
                'raw_data' => $errRow['raw_data'],
                'errors' => $errRow['errors'],
            ]);
        }

        return [
            'batch' => $batch->fresh('rowErrors'),
            'preview_rows' => $validationResult['preview_rows'],
            'valid_rows' => $validationResult['valid_rows'],
            'error_rows' => $validationResult['error_rows'],
            'plan_limit_error' => $validationResult['plan_limit_error'],
        ];
    }

    /**
     * Step 2: Atomic Commit of validated rows in an ImportBatch.
     *
     * @return array{imported_count: int, batch: ImportBatch}
     */
    public function commitBatch(ImportBatch $batch): array
    {
        if ($batch->status === 'completed') {
            throw ValidationException::withMessages([
                'batch' => 'This import batch has already been committed.',
            ]);
        }

        $tenant = $batch->tenant ?? Tenant::findOrFail($batch->tenant_id);
        $options = $batch->options ?? [];
        $ext = strtolower(pathinfo($batch->file_name, PATHINFO_EXTENSION));
        $parsed = $this->readSpreadsheet($batch->file_path, $ext);

        $validation = $this->validateRows($tenant, $batch->import_type, $parsed['rows'], $options);

        if (!empty($validation['plan_limit_error'])) {
            throw ValidationException::withMessages([
                'plan_limit' => $validation['plan_limit_error'],
            ]);
        }

        $validRows = $validation['valid_rows'];
        if (empty($validRows)) {
            $batch->update(['status' => 'validation_failed']);
            throw ValidationException::withMessages([
                'batch' => 'No valid rows available to import.',
            ]);
        }

        $batch->update(['status' => 'processing']);

        $importedCount = 0;

        try {
            DB::transaction(function () use ($tenant, $batch, $validRows, $options, &$importedCount) {
                $importedCount = match ($batch->import_type) {
                    'students_and_parents' => $this->commitStudentsAndParents($tenant, $validRows, $options),
                    'staff' => $this->commitStaff($tenant, $validRows, $options),
                    'fee_structures' => $this->commitFeeStructures($tenant, $validRows),
                    'opening_fee_dues' => $this->commitOpeningFeeDues($tenant, $batch, $validRows),
                };
            });

            $batch->update([
                'status' => 'completed',
                'imported_count' => $importedCount,
                'committed_at' => now(),
            ]);
        } catch (\Throwable $e) {
            $batch->update(['status' => 'failed']);
            throw $e;
        }

        return [
            'imported_count' => $importedCount,
            'batch' => $batch->fresh(),
        ];
    }

    /**
     * Parse .xlsx or .csv file into normalized associative rows.
     *
     * @return array{headers: array, rows: array<int, array{row_number: int, data: array}>}
     */
    public function readSpreadsheet(string $filePath, ?string $extension = null): array
    {
        if (!file_exists($filePath)) {
            throw new \RuntimeException("Import file not found: {$filePath}");
        }

        $ext = strtolower($extension ?: pathinfo($filePath, PATHINFO_EXTENSION));
        $reader = $ext === 'csv' ? new CsvReader() : new XlsxReader();
        $reader->open($filePath);

        $headers = [];
        $rows = [];
        $rowIndex = 0;

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rowIndex++;
                $cells = array_map(fn ($v) => $this->normalizeCellValue($v), $row->toArray());

                if ($rowIndex === 1) {
                    $headers = array_map(fn ($h) => strtolower(trim((string) $h)), $cells);
                    continue;
                }

                // Skip completely empty rows
                $nonEmpty = array_filter($cells, fn ($v) => $v !== '');
                if (empty($nonEmpty)) {
                    continue;
                }

                $assoc = [];
                foreach ($headers as $colIdx => $colName) {
                    if ($colName === '') {
                        continue;
                    }
                    $assoc[$colName] = $cells[$colIdx] ?? '';
                }

                $rows[] = [
                    'row_number' => $rowIndex,
                    'data' => $assoc,
                ];
            }
            break; // First sheet only
        }

        $reader->close();

        return [
            'headers' => $headers,
            'rows' => $rows,
        ];
    }

    protected function normalizeCellValue(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }
        if (is_bool($value)) {
            return $value ? 'yes' : 'no';
        }
        if ($value === null) {
            return '';
        }

        return trim((string) $value);
    }

    /**
     * Validate all rows for a given import type without writing to business tables.
     */
    protected function validateRows(Tenant $tenant, string $importType, array $rows, array $options): array
    {
        $validRows = [];
        $errorRows = [];
        $previewRows = [];
        $planLimitError = null;

        if ($importType === 'students_and_parents') {
            $existingAdm = Student::where('tenant_id', $tenant->id)
                ->pluck('admission_number')
                ->map(fn ($v) => strtolower(trim((string) $v)))
                ->flip()
                ->toArray();
            $seenAdm = [];

            $existingClasses = SchoolClass::where('tenant_id', $tenant->id)
                ->with('sections')
                ->get()
                ->keyBy(fn ($c) => strtolower(trim($c->name)));

            $autoCreateClasses = (bool) ($options['auto_create_classes'] ?? true);

            foreach ($rows as $row) {
                $rNum = $row['row_number'];
                $d = $row['data'];
                $errors = [];

                $adm = trim((string) ($d['admission_number'] ?? ''));
                $admKey = strtolower($adm);

                if ($adm === '') {
                    $errors[] = 'admission_number is required.';
                } elseif (isset($existingAdm[$admKey])) {
                    $errors[] = "Duplicate admission_number '{$adm}' already exists in school.";
                } elseif (isset($seenAdm[$admKey])) {
                    $errors[] = "Duplicate admission_number '{$adm}' within uploaded file.";
                } else {
                    $seenAdm[$admKey] = true;
                }

                if (empty($d['first_name'])) {
                    $errors[] = 'first_name is required.';
                }

                if (!$this->isValidDate($d['dob'] ?? '')) {
                    $errors[] = 'dob must be a valid YYYY-MM-DD date.';
                }

                $gender = strtolower((string) ($d['gender'] ?? ''));
                if (!in_array($gender, ['male', 'female', 'other'], true)) {
                    $errors[] = 'gender must be male, female, or other.';
                }

                if (!$this->isValidDate($d['admission_date'] ?? '')) {
                    $errors[] = 'admission_date must be a valid YYYY-MM-DD date.';
                }

                $className = trim((string) ($d['class_name'] ?? ''));
                $sectionName = trim((string) ($d['section_name'] ?? ''));
                if ($className === '') {
                    $errors[] = 'class_name is required.';
                }
                if ($sectionName === '') {
                    $errors[] = 'section_name is required.';
                }

                if (!$autoCreateClasses && $className !== '' && $sectionName !== '') {
                    $cls = $existingClasses->get(strtolower($className));
                    if (!$cls) {
                        $errors[] = "Class '{$className}' does not exist and auto-create is disabled.";
                    } elseif (!$cls->sections->first(fn ($s) => strtolower(trim($s->name)) === strtolower($sectionName))) {
                        $errors[] = "Section '{$sectionName}' in '{$className}' does not exist.";
                    }
                }

                if (empty($d['guardian_name'])) {
                    $errors[] = 'guardian_name is required.';
                }

                $rel = strtolower((string) ($d['relationship'] ?? ''));
                if (!in_array($rel, ['father', 'mother', 'guardian'], true)) {
                    $errors[] = 'relationship must be father, mother, or guardian.';
                }

                if (empty($d['guardian_phone'])) {
                    $errors[] = 'guardian_phone is required.';
                }

                if (!empty($d['guardian_email']) && !filter_var($d['guardian_email'], FILTER_VALIDATE_EMAIL)) {
                    $errors[] = 'guardian_email is not a valid email address.';
                }

                $entry = [
                    'row_number' => $rNum,
                    'identifier' => $adm ?: ($d['first_name'] ?? "Row {$rNum}"),
                    'raw_data' => $d,
                    'errors' => $errors,
                    'valid' => empty($errors),
                ];

                $previewRows[] = $entry;
                if (empty($errors)) {
                    $validRows[] = $entry;
                } else {
                    $errorRows[] = $entry;
                }
            }

            // Plan max_students check
            $plan = $tenant->plan;
            if ($plan && $plan->max_students > 0) {
                $currentActiveCount = Student::where('tenant_id', $tenant->id)
                    ->where('status', 'active')
                    ->count();
                $projectedTotal = $currentActiveCount + count($validRows);
                if ($projectedTotal > $plan->max_students) {
                    $overBy = $projectedTotal - $plan->max_students;
                    $planLimitError = "Plan limit exceeded: Your '{$plan->name}' plan allows up to {$plan->max_students} active students (currently {$currentActiveCount}, importing " . count($validRows) . "). Upgrade your plan by at least {$overBy} student slot(s) to commit this import.";
                }
            }
        } elseif ($importType === 'staff') {
            $existingEmails = User::where('tenant_id', $tenant->id)
                ->pluck('email')
                ->map(fn ($v) => strtolower(trim((string) $v)))
                ->flip()
                ->toArray();
            $seenEmails = [];

            $validRoles = Role::where('tenant_id', $tenant->id)
                ->pluck('slug')
                ->map(fn ($v) => strtolower(trim((string) $v)))
                ->flip()
                ->toArray();

            foreach ($rows as $row) {
                $rNum = $row['row_number'];
                $d = $row['data'];
                $errors = [];

                if (empty($d['name'])) {
                    $errors[] = 'name is required.';
                }

                $email = strtolower(trim((string) ($d['email'] ?? '')));
                if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $errors[] = 'A valid email is required.';
                } elseif (isset($existingEmails[$email])) {
                    $errors[] = "Email '{$email}' already exists in this school.";
                } elseif (isset($seenEmails[$email])) {
                    $errors[] = "Duplicate email '{$email}' within uploaded file.";
                } else {
                    $seenEmails[$email] = true;
                }

                $roleSlug = strtolower(trim((string) ($d['role_slug'] ?? '')));
                if ($roleSlug === '' || !isset($validRoles[$roleSlug])) {
                    $errors[] = "Invalid role_slug '{$roleSlug}'. Must match an existing tenant role slug.";
                }

                $entry = [
                    'row_number' => $rNum,
                    'identifier' => $email ?: ($d['name'] ?? "Row {$rNum}"),
                    'raw_data' => $d,
                    'errors' => $errors,
                    'valid' => empty($errors),
                ];

                $previewRows[] = $entry;
                if (empty($errors)) {
                    $validRows[] = $entry;
                } else {
                    $errorRows[] = $entry;
                }
            }
        } elseif ($importType === 'fee_structures') {
            $currentYear = AcademicYear::where('tenant_id', $tenant->id)->where('is_current', true)->first();
            $taxRates = TaxRate::where('tenant_id', $tenant->id)->get()->keyBy(fn ($t) => strtolower(trim($t->name)));
            $classes = SchoolClass::where('tenant_id', $tenant->id)->get()->keyBy(fn ($c) => strtolower(trim($c->name)));

            foreach ($rows as $row) {
                $rNum = $row['row_number'];
                $d = $row['data'];
                $errors = [];

                if (!$currentYear) {
                    $errors[] = 'No current academic year configured for school.';
                }
                if (empty($d['fee_head_code'])) {
                    $errors[] = 'fee_head_code is required.';
                }
                if (empty($d['fee_head_name'])) {
                    $errors[] = 'fee_head_name is required.';
                }

                $category = strtolower((string) ($d['category'] ?? ''));
                if (!in_array($category, ['tuition', 'transport', 'boarding', 'activity', 'deposit', 'other'], true)) {
                    $errors[] = 'category must be one of tuition, transport, boarding, activity, deposit, other.';
                }

                if (!empty($d['tax_rate_name']) && !$taxRates->has(strtolower(trim($d['tax_rate_name'])))) {
                    $errors[] = "Tax rate '{$d['tax_rate_name']}' not found.";
                }

                if (!empty($d['class_name']) && !$classes->has(strtolower(trim($d['class_name'])))) {
                    $errors[] = "Class '{$d['class_name']}' not found.";
                }

                if (empty($d['structure_name'])) {
                    $errors[] = 'structure_name is required.';
                }

                $cycle = strtolower((string) ($d['billing_cycle'] ?? ''));
                if (!in_array($cycle, ['one_time', 'monthly', 'quarterly', 'termly', 'annual'], true)) {
                    $errors[] = 'billing_cycle must be one_time, monthly, quarterly, termly, or annual.';
                }

                $amount = $d['amount'] ?? '';
                if ($amount === '' || !is_numeric($amount) || (float) $amount < 0) {
                    $errors[] = 'amount must be a non-negative number.';
                }

                if (!$this->isValidDate($d['due_date'] ?? '')) {
                    $errors[] = 'due_date must be a valid YYYY-MM-DD date.';
                }

                $entry = [
                    'row_number' => $rNum,
                    'identifier' => $d['structure_name'] ?: ($d['fee_head_code'] ?? "Row {$rNum}"),
                    'raw_data' => $d,
                    'errors' => $errors,
                    'valid' => empty($errors),
                ];

                $previewRows[] = $entry;
                if (empty($errors)) {
                    $validRows[] = $entry;
                } else {
                    $errorRows[] = $entry;
                }
            }
        } elseif ($importType === 'opening_fee_dues') {
            $currentYear = AcademicYear::where('tenant_id', $tenant->id)->where('is_current', true)->first();
            $studentsByAdm = Student::where('tenant_id', $tenant->id)
                ->get()
                ->keyBy(fn ($s) => strtolower(trim($s->admission_number)));
            $headsByCode = FeeHead::where('tenant_id', $tenant->id)
                ->get()
                ->keyBy(fn ($h) => strtoupper(trim($h->code)));

            foreach ($rows as $row) {
                $rNum = $row['row_number'];
                $d = $row['data'];
                $errors = [];

                if (!$currentYear) {
                    $errors[] = 'No current academic year configured for school.';
                }

                $adm = trim((string) ($d['admission_number'] ?? ''));
                if ($adm === '' || !$studentsByAdm->has(strtolower($adm))) {
                    $errors[] = "Student with admission_number '{$adm}' not found.";
                }

                $code = strtoupper(trim((string) ($d['fee_head_code'] ?? '')));
                if ($code === '' || !$headsByCode->has($code)) {
                    $errors[] = "Fee head code '{$code}' not found.";
                }

                $total = $d['total_amount'] ?? '';
                $paid = $d['paid_amount'] ?? '0';
                if ($total === '' || !is_numeric($total) || (float) $total <= 0) {
                    $errors[] = 'total_amount must be greater than 0.';
                }
                if ($paid !== '' && (!is_numeric($paid) || (float) $paid < 0)) {
                    $errors[] = 'paid_amount must be a non-negative number.';
                } elseif (is_numeric($total) && is_numeric($paid) && (float) $paid > (float) $total) {
                    $errors[] = 'paid_amount cannot exceed total_amount.';
                }

                if (!$this->isValidDate($d['due_date'] ?? '')) {
                    $errors[] = 'due_date must be a valid YYYY-MM-DD date.';
                }

                $entry = [
                    'row_number' => $rNum,
                    'identifier' => $adm ?: "Row {$rNum}",
                    'raw_data' => $d,
                    'errors' => $errors,
                    'valid' => empty($errors),
                ];

                $previewRows[] = $entry;
                if (empty($errors)) {
                    $validRows[] = $entry;
                } else {
                    $errorRows[] = $entry;
                }
            }
        }

        return [
            'preview_rows' => $previewRows,
            'valid_rows' => $validRows,
            'error_rows' => $errorRows,
            'plan_limit_error' => $planLimitError,
        ];
    }

    protected function isValidDate(string $value): bool
    {
        $value = trim($value);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return false;
        }
        $dt = \DateTime::createFromFormat('Y-m-d', $value);

        return $dt && $dt->format('Y-m-d') === $value;
    }

    protected function commitStudentsAndParents(Tenant $tenant, array $validRows, array $options): int
    {
        $currentYear = AcademicYear::where('tenant_id', $tenant->id)->where('is_current', true)->first();
        if (!$currentYear) {
            throw ValidationException::withMessages([
                'academic_year' => 'No active academic year found for this school.',
            ]);
        }

        $autoCreateClasses = (bool) ($options['auto_create_classes'] ?? true);
        $createParentLogins = (bool) ($options['create_parent_logins'] ?? true);
        $defaultPassword = (string) ($options['default_password'] ?? 'Password@123');
        $hashedPassword = Hash::make($defaultPassword);

        $parentRbacRole = Role::where('tenant_id', $tenant->id)
            ->where('slug', 'parent')
            ->first();

        // Preload existing classes & sections keyed by lowercase name
        $classCache = [];
        $sectionCache = [];
        foreach (SchoolClass::where('tenant_id', $tenant->id)->with('sections')->get() as $cls) {
            $cKey = strtolower(trim($cls->name));
            $classCache[$cKey] = $cls;
            foreach ($cls->sections as $sec) {
                $sectionCache[$cls->id . '|' . strtolower(trim($sec->name))] = $sec;
            }
        }
        $nextClassOrder = (int) SchoolClass::where('tenant_id', $tenant->id)->max('numeric_order') + 1;

        // Preload existing guardians keyed by normalized phone
        $guardianCache = [];
        foreach (Guardian::where('tenant_id', $tenant->id)->get() as $g) {
            $guardianCache[$this->normalizePhoneKey($g->phone)] = $g;
        }

        $count = 0;

        foreach ($validRows as $row) {
            $d = $row['raw_data'];

            // 1. Resolve or create SchoolClass & Section
            $className = trim((string) $d['class_name']);
            $sectionName = trim((string) $d['section_name']);
            $cKey = strtolower($className);

            if (!isset($classCache[$cKey])) {
                if (!$autoCreateClasses) {
                    continue;
                }
                $classCache[$cKey] = SchoolClass::create([
                    'tenant_id' => $tenant->id,
                    'name' => $className,
                    'numeric_order' => $nextClassOrder++,
                ]);
            }
            $schoolClass = $classCache[$cKey];

            $sKey = $schoolClass->id . '|' . strtolower($sectionName);
            if (!isset($sectionCache[$sKey])) {
                if (!$autoCreateClasses) {
                    continue;
                }
                $sectionCache[$sKey] = Section::create([
                    'tenant_id' => $tenant->id,
                    'school_class_id' => $schoolClass->id,
                    'name' => $sectionName,
                    'capacity' => 40,
                ]);
            }
            $section = $sectionCache[$sKey];

            // 2. Deduplicate Guardian by (tenant_id, guardian_phone)
            $phone = trim((string) $d['guardian_phone']);
            $phoneKey = $this->normalizePhoneKey($phone);

            if (isset($guardianCache[$phoneKey])) {
                $guardian = $guardianCache[$phoneKey];
            } else {
                $parentUserId = null;
                if ($createParentLogins) {
                    $guardianEmail = trim((string) ($d['guardian_email'] ?? ''));
                    $loginEmail = $guardianEmail !== ''
                        ? strtolower($guardianEmail)
                        : 'parent.' . preg_replace('/\D+/', '', $phone) . "@{$tenant->subdomain}.schoolsaas.test";

                    $parentUser = User::where('tenant_id', $tenant->id)
                        ->where('email', $loginEmail)
                        ->first();

                    if (!$parentUser) {
                        $parentUser = User::create([
                            'tenant_id' => $tenant->id,
                            'name' => trim((string) $d['guardian_name']),
                            'email' => $loginEmail,
                            'phone' => $phone,
                            'password' => $hashedPassword,
                            'role' => 'parent',
                            'email_verified_at' => now(),
                            'is_active' => true,
                        ]);
                    }

                    if ($parentRbacRole) {
                        $parentUser->roles()->syncWithoutDetaching([$parentRbacRole->id]);
                        $parentUser->flushPermissionCache();
                    }

                    $parentUserId = $parentUser->id;
                }

                $guardian = Guardian::create([
                    'tenant_id' => $tenant->id,
                    'user_id' => $parentUserId,
                    'full_name' => trim((string) $d['guardian_name']),
                    'relationship' => strtolower(trim((string) $d['relationship'])),
                    'phone' => $phone,
                    'email' => !empty($d['guardian_email']) ? strtolower(trim((string) $d['guardian_email'])) : null,
                    'occupation' => !empty($d['guardian_occupation']) ? trim((string) $d['guardian_occupation']) : null,
                    'address' => !empty($d['guardian_address']) ? trim((string) $d['guardian_address']) : null,
                ]);

                $guardianCache[$phoneKey] = $guardian;
            }

            // 3. Create Student
            $student = Student::create([
                'tenant_id' => $tenant->id,
                'admission_number' => trim((string) $d['admission_number']),
                'first_name' => trim((string) $d['first_name']),
                'last_name' => trim((string) ($d['last_name'] ?? '')),
                'dob' => trim((string) $d['dob']),
                'gender' => strtolower(trim((string) $d['gender'])),
                'blood_group' => !empty($d['blood_group']) ? trim((string) $d['blood_group']) : null,
                'admission_date' => trim((string) $d['admission_date']),
                'status' => 'active',
            ]);

            // 4. Link Guardian & Enroll in Current Academic Year
            $student->guardians()->attach($guardian->id, ['is_primary_payer' => true]);

            Enrollment::create([
                'tenant_id' => $tenant->id,
                'student_id' => $student->id,
                'academic_year_id' => $currentYear->id,
                'school_class_id' => $schoolClass->id,
                'section_id' => $section->id,
                'roll_number' => !empty($d['roll_number']) ? trim((string) $d['roll_number']) : null,
                'status' => 'active',
            ]);

            $count++;
        }

        return $count;
    }

    protected function commitStaff(Tenant $tenant, array $validRows, array $options): int
    {
        $defaultPassword = (string) ($options['default_password'] ?? 'Password@123');
        $rolesBySlug = Role::where('tenant_id', $tenant->id)
            ->get()
            ->keyBy(fn ($r) => strtolower(trim($r->slug)));

        $count = 0;

        foreach ($validRows as $row) {
            $d = $row['raw_data'];
            $roleSlug = strtolower(trim((string) $d['role_slug']));
            $role = $rolesBySlug->get($roleSlug);

            $rawPassword = !empty($d['initial_password']) ? (string) $d['initial_password'] : $defaultPassword;

            // Map legacy enum column 'role' safely
            $legacyRole = in_array($roleSlug, ['school_admin', 'accountant', 'teacher', 'parent'], true)
                ? $roleSlug
                : 'teacher';

            $user = User::create([
                'tenant_id' => $tenant->id,
                'name' => trim((string) $d['name']),
                'email' => strtolower(trim((string) $d['email'])),
                'phone' => !empty($d['phone']) ? trim((string) $d['phone']) : null,
                'password' => Hash::make($rawPassword),
                'role' => $legacyRole,
                'email_verified_at' => now(),
                'is_active' => true,
            ]);

            if ($role) {
                $user->roles()->syncWithoutDetaching([$role->id]);
                $user->flushPermissionCache();
            }

            $count++;
        }

        return $count;
    }

    protected function commitFeeStructures(Tenant $tenant, array $validRows): int
    {
        $currentYear = AcademicYear::where('tenant_id', $tenant->id)->where('is_current', true)->firstOrFail();
        $taxRates = TaxRate::where('tenant_id', $tenant->id)->get()->keyBy(fn ($t) => strtolower(trim($t->name)));
        $classes = SchoolClass::where('tenant_id', $tenant->id)->get()->keyBy(fn ($c) => strtolower(trim($c->name)));
        $minorUnits = $tenant->currencyMinorUnits();

        $count = 0;

        foreach ($validRows as $row) {
            $d = $row['raw_data'];

            $code = strtoupper(trim((string) $d['fee_head_code']));
            $taxRate = !empty($d['tax_rate_name']) ? $taxRates->get(strtolower(trim((string) $d['tax_rate_name']))) : null;
            $schoolClass = !empty($d['class_name']) ? $classes->get(strtolower(trim((string) $d['class_name']))) : null;

            $feeHead = FeeHead::firstOrCreate(
                ['tenant_id' => $tenant->id, 'code' => $code],
                [
                    'name' => trim((string) $d['fee_head_name']),
                    'type' => 'fee',
                    'category' => strtolower(trim((string) $d['category'])),
                    'tax_rate_id' => $taxRate?->id,
                    'is_refundable' => strtolower(trim((string) $d['category'])) === 'deposit',
                ]
            );

            $cycle = strtolower(trim((string) $d['billing_cycle']));
            $isOptional = in_array(strtolower(trim((string) ($d['is_optional'] ?? 'no'))), ['yes', '1', 'true'], true);
            $isOneTime = $cycle === 'one_time';
            $isAdmission = $isOneTime && (
                stripos($feeHead->name, 'admission') !== false
                || stripos((string) $d['structure_name'], 'admission') !== false
                || strtolower($feeHead->code) === 'adm'
            );

            FeeStructure::create([
                'tenant_id' => $tenant->id,
                'academic_year_id' => $currentYear->id,
                'school_class_id' => $schoolClass?->id,
                'fee_head_id' => $feeHead->id,
                'name' => trim((string) $d['structure_name']),
                'billing_cycle' => $cycle,
                'amount' => MoneyFormatter::toMinor($d['amount'], $minorUnits),
                'due_date' => trim((string) $d['due_date']),
                'is_optional' => $isOptional,
                'is_admission_fee' => $isAdmission,
                'is_one_time' => $isOneTime,
            ]);

            $count++;
        }

        return $count;
    }

    protected function commitOpeningFeeDues(Tenant $tenant, ImportBatch $batch, array $validRows): int
    {
        $currentYear = AcademicYear::where('tenant_id', $tenant->id)->where('is_current', true)->firstOrFail();
        $studentsByAdm = Student::where('tenant_id', $tenant->id)
            ->get()
            ->keyBy(fn ($s) => strtolower(trim($s->admission_number)));
        $headsByCode = FeeHead::where('tenant_id', $tenant->id)
            ->get()
            ->keyBy(fn ($h) => strtoupper(trim($h->code)));
        $minorUnits = $tenant->currencyMinorUnits();

        $count = 0;

        foreach ($validRows as $row) {
            $d = $row['raw_data'];

            $student = $studentsByAdm->get(strtolower(trim((string) $d['admission_number'])));
            $feeHead = $headsByCode->get(strtoupper(trim((string) $d['fee_head_code'])));

            if (!$student || !$feeHead) {
                continue;
            }

            $totalMinor = MoneyFormatter::toMinor($d['total_amount'], $minorUnits);
            $paidMinor = MoneyFormatter::toMinor($d['paid_amount'] !== '' ? $d['paid_amount'] : '0', $minorUnits);
            $paidMinor = min($paidMinor, $totalMinor);

            $status = $paidMinor >= $totalMinor ? 'paid' : ($paidMinor > 0 ? 'partial' : 'unpaid');
            $invoiceNumber = $this->feeService->generateInvoiceNumber($tenant);

            $ledger = StudentFeeLedger::create([
                'tenant_id' => $tenant->id,
                'invoice_number' => $invoiceNumber,
                'student_id' => $student->id,
                'academic_year_id' => $currentYear->id,
                'fee_structure_id' => null,
                'fee_head_id' => $feeHead->id,
                'payer_split_id' => null,
                'base_amount' => $totalMinor,
                'discount_amount' => 0,
                'tax_amount' => 0,
                'fine_amount' => 0,
                'adjustment_net_amount' => 0,
                'net_payable_amount' => $totalMinor,
                'paid_amount' => $paidMinor,
                'due_date' => trim((string) $d['due_date']),
                'status' => $status,
            ]);

            AuditLog::log(
                event: 'fee.opening_due_imported',
                auditable: $ledger,
                oldValues: null,
                newValues: [
                    'import_batch_id' => $batch->id,
                    'student_name' => $student->full_name,
                    'admission_number' => $student->admission_number,
                    'fee_head' => $feeHead->name,
                    'description' => $d['description'] ?? 'Opening Balance',
                    'net_payable_amount' => $totalMinor,
                    'paid_amount' => $paidMinor,
                    'status' => $status,
                ],
                tenantId: $tenant->id,
                userId: $batch->uploaded_by
            );

            $count++;
        }

        return $count;
    }

    protected function normalizePhoneKey(string $phone): string
    {
        return trim($phone);
    }
}
