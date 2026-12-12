<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\ImportBatch;
use App\Models\Tenant;
use App\Services\DataTransfer\BulkImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BulkImportController extends Controller
{
    public function __construct(
        protected BulkImportService $importService
    ) {}

    public function index(Request $request): View
    {
        $tenant = app('currentTenant');
        $user = auth()->user();

        if (!$this->userCanAccessAnyImport($user)) {
            abort(403, 'You do not have permission to access the Bulk Import Center.');
        }

        $activeType = $request->query('type', 'students_and_parents');
        if (!in_array($activeType, BulkImportService::TYPES, true)) {
            $activeType = 'students_and_parents';
        }

        $batches = ImportBatch::where('tenant_id', $tenant->id)
            ->with('uploader')
            ->latest()
            ->limit(25)
            ->get();

        $stagedBatch = null;
        $previewRows = [];
        $planLimitError = null;

        if ($request->query('batch_id')) {
            $stagedBatch = ImportBatch::where('tenant_id', $tenant->id)
                ->with('rowErrors')
                ->find($request->query('batch_id'));

            if ($stagedBatch && file_exists($stagedBatch->file_path)) {
                $ext = strtolower(pathinfo($stagedBatch->file_name, PATHINFO_EXTENSION));
                $parsed = $this->importService->readSpreadsheet($stagedBatch->file_path, $ext);
                $errorsByRow = $stagedBatch->rowErrors->keyBy('row_number');

                foreach ($parsed['rows'] as $r) {
                    $err = $errorsByRow->get($r['row_number']);
                    $previewRows[] = [
                        'row_number' => $r['row_number'],
                        'raw_data' => $r['data'],
                        'errors' => $err ? $err->errors : [],
                        'valid' => !$err,
                    ];
                }

                $planLimitError = $stagedBatch->options['plan_limit_error'] ?? null;
            }
        }

        $allowedTypes = $this->getAllowedTypesForUser($tenant, $user);

        return view('tenant.data-center.imports', compact(
            'tenant',
            'activeType',
            'allowedTypes',
            'batches',
            'stagedBatch',
            'previewRows',
            'planLimitError'
        ));
    }

    public function downloadTemplate(Request $request, string $importType): StreamedResponse
    {
        $tenant = app('currentTenant');
        if (!in_array($importType, BulkImportService::TYPES, true)) {
            abort(404);
        }

        $this->authorizeImportType($tenant, auth()->user(), $importType);

        $format = strtolower((string) $request->query('format', 'xlsx')) === 'csv' ? 'csv' : 'xlsx';
        $tempPath = $this->importService->generateTemplate($importType, $format);
        $filename = "{$importType}_template.{$format}";

        $contentType = $format === 'csv'
            ? 'text/csv; charset=UTF-8'
            : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

        return response()->streamDownload(function () use ($tempPath) {
            readfile($tempPath);
            @unlink($tempPath);
        }, $filename, ['Content-Type' => $contentType]);
    }

    public function preview(Request $request): RedirectResponse
    {
        $tenant = app('currentTenant');
        $user = auth()->user();

        $validated = $request->validate([
            'import_type' => ['required', 'in:students_and_parents,staff,fee_structures,opening_fee_dues'],
            'file' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:10240'],
            'auto_create_classes' => ['nullable', 'boolean'],
            'create_parent_logins' => ['nullable', 'boolean'],
            'default_password' => ['nullable', 'string', 'min:6', 'max:100'],
        ]);

        $importType = $validated['import_type'];
        $this->authorizeImportType($tenant, $user, $importType);

        $uploadedFile = $request->file('file');
        $originalName = $uploadedFile->getClientOriginalName();
        $storedRelative = $uploadedFile->store("imports/{$tenant->id}");
        $storedFullPath = Storage::path($storedRelative);

        $result = $this->importService->validateAndStage(
            tenant: $tenant,
            user: $user,
            importType: $importType,
            storedFilePath: $storedFullPath,
            originalFileName: $originalName,
            options: [
                'auto_create_classes' => $request->boolean('auto_create_classes', true),
                'create_parent_logins' => $request->boolean('create_parent_logins', true),
                'default_password' => $validated['default_password'] ?? 'Password@123',
            ]
        );

        $batch = $result['batch'];

        return redirect()
            ->route('tenant.data-center.imports', ['type' => $importType, 'batch_id' => $batch->id])
            ->with('status', "Dry-run completed: {$batch->valid_rows} valid row(s), {$batch->error_rows} error row(s).");
    }

    public function commit(ImportBatch $batch): RedirectResponse
    {
        $tenant = app('currentTenant');
        if (!$tenant || $batch->tenant_id !== $tenant->id) {
            abort(404);
        }

        $this->authorizeImportType($tenant, auth()->user(), $batch->import_type);

        try {
            $result = $this->importService->commitBatch($batch);

            return redirect()
                ->route('tenant.data-center.imports', ['type' => $batch->import_type])
                ->with('status', "Successfully imported {$result['imported_count']} record(s) from {$batch->file_name}.");
        } catch (ValidationException $e) {
            return redirect()
                ->route('tenant.data-center.imports', ['type' => $batch->import_type, 'batch_id' => $batch->id])
                ->withErrors($e->errors());
        }
    }

    public function downloadErrors(ImportBatch $batch): StreamedResponse
    {
        $tenant = app('currentTenant');
        if (!$tenant || $batch->tenant_id !== $tenant->id) {
            abort(404);
        }

        $this->authorizeImportType($tenant, auth()->user(), $batch->import_type);

        $tempPath = $this->importService->generateErrorReport($batch);
        $filename = "import_errors_{$batch->import_type}_{$batch->id}.xlsx";

        return response()->streamDownload(function () use ($tempPath) {
            readfile($tempPath);
            @unlink($tempPath);
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    protected function authorizeImportType(Tenant $tenant, $user, string $importType): void
    {
        $plan = $tenant->plan;

        if ($importType === 'students_and_parents') {
            if ($plan && !$plan->hasFeature('bulk_import')) {
                abort(403, "Your school's plan does not include the Bulk Import feature.");
            }
            if (!$user->hasPermission('students.bulk_import')) {
                abort(403, 'Missing permission: students.bulk_import');
            }
        } elseif ($importType === 'staff') {
            if (!$user->hasAnyPermission(['settings.manage', 'roles.manage'])) {
                abort(403, 'Missing permission: settings.manage or roles.manage');
            }
        } elseif ($importType === 'fee_structures' || $importType === 'opening_fee_dues') {
            if ($plan && !$plan->hasFeature('fees')) {
                abort(403, "Your school's plan does not include the Fees Management feature.");
            }
            if (!$user->hasPermission('fees.manage_structures')) {
                abort(403, 'Missing permission: fees.manage_structures');
            }
        }
    }

    protected function userCanAccessAnyImport($user): bool
    {
        return $user->hasAnyPermission([
            'students.bulk_import',
            'settings.manage',
            'roles.manage',
            'fees.manage_structures',
        ]);
    }

    protected function getAllowedTypesForUser(Tenant $tenant, $user): array
    {
        $allowed = [];
        $plan = $tenant->plan;

        if ($user->hasPermission('students.bulk_import') && (!$plan || $plan->hasFeature('bulk_import'))) {
            $allowed[] = 'students_and_parents';
        }
        if ($user->hasAnyPermission(['settings.manage', 'roles.manage'])) {
            $allowed[] = 'staff';
        }
        if ($user->hasPermission('fees.manage_structures') && (!$plan || $plan->hasFeature('fees'))) {
            $allowed[] = 'fee_structures';
            $allowed[] = 'opening_fee_dues';
        }

        return $allowed;
    }
}
