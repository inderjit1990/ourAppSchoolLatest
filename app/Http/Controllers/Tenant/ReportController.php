<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\FeeHead;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Services\DataTransfer\ReportExportService;
use App\Support\MoneyFormatter;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(
        protected ReportExportService $exportService
    ) {}

    public function index(Request $request): View
    {
        $tenant = app('currentTenant');
        $user = auth()->user();

        if (!$user->hasAnyPermission(['students.view', 'fees.view_reports', 'settings.manage'])) {
            abort(403, 'You do not have permission to view reports.');
        }

        $activeTab = $request->query('tab', $user->hasPermission('fees.view_reports') ? 'defaulters' : 'students');
        $filters = $request->only([
            'academic_year_id',
            'school_class_id',
            'section_id',
            'status',
            'fee_head_id',
            'overdue_only',
            'from_date',
            'to_date',
            'payment_mode',
            'adjustment_type',
        ]);

        $academicYears = AcademicYear::where('tenant_id', $tenant->id)->orderByDesc('is_current')->get();
        $classes = SchoolClass::where('tenant_id', $tenant->id)->orderBy('numeric_order')->get();
        $sections = Section::where('tenant_id', $tenant->id)->orderBy('name')->get();
        $feeHeads = FeeHead::where('tenant_id', $tenant->id)->orderBy('name')->get();

        $studentsData = $user->hasPermission('students.view')
            ? $this->exportService->getStudentsDirectory($tenant, $filters)
            : [];

        $defaultersData = $user->hasPermission('fees.view_reports')
            ? $this->exportService->getFeeDefaulters($tenant, $filters)
            : [];

        $collectionsData = $user->hasPermission('fees.view_reports')
            ? $this->exportService->getFeeCollections($tenant, $filters)
            : [];

        $adjustmentsData = $user->hasPermission('fees.view_reports')
            ? $this->exportService->getFeeAdjustments($tenant, $filters)
            : [];

        $summaryData = $user->hasPermission('fees.view_reports')
            ? $this->exportService->getStudentFeeSummary($tenant, $filters)
            : [];

        // Payment mode totals summary bar for Fee Collection Register
        $collectionModeTotals = [];
        $collectionGrandTotalMinor = 0;
        foreach ($collectionsData as $row) {
            if ($row['status_raw'] !== 'completed') {
                continue;
            }
            $mode = $row['payment_mode'];
            $collectionModeTotals[$mode] = ($collectionModeTotals[$mode] ?? 0) + $row['total_amount_minor'];
            $collectionGrandTotalMinor += $row['total_amount_minor'];
        }

        $formattedModeTotals = [];
        foreach ($collectionModeTotals as $mode => $minor) {
            $formattedModeTotals[$mode] = MoneyFormatter::format($minor, $tenant);
        }
        $collectionGrandTotal = MoneyFormatter::format($collectionGrandTotalMinor, $tenant);

        return view('tenant.reports.index', compact(
            'tenant',
            'activeTab',
            'filters',
            'academicYears',
            'classes',
            'sections',
            'feeHeads',
            'studentsData',
            'defaultersData',
            'collectionsData',
            'adjustmentsData',
            'summaryData',
            'formattedModeTotals',
            'collectionGrandTotal'
        ));
    }

    public function exportStudents(Request $request): StreamedResponse
    {
        if (!auth()->user()->hasPermission('students.view')) {
            abort(403, 'Missing permission: students.view');
        }

        $tenant = app('currentTenant');
        $rows = $this->exportService->getStudentsDirectory($tenant, $request->only([
            'academic_year_id', 'school_class_id', 'section_id', 'status',
        ]));

        $headers = [
            'Admission No', 'Student Name', 'Class', 'Section', 'Roll No', 'DOB',
            'Gender', 'Blood Group', 'Primary Guardian Name', 'Relationship',
            'Guardian Phone', 'Guardian Email', 'Address', 'Status',
        ];

        return $this->streamExport($tenant, 'Student & Parent Master Directory', 'students_directory', $headers, $rows, $request);
    }

    public function exportStaff(Request $request): StreamedResponse
    {
        if (!auth()->user()->hasPermission('settings.manage')) {
            abort(403, 'Missing permission: settings.manage');
        }

        $tenant = app('currentTenant');
        $rows = $this->exportService->getStaffRoster($tenant);

        $headers = ['Name', 'Email', 'Phone', 'Assigned Roles', 'Status', 'Last Login At'];

        return $this->streamExport($tenant, 'Staff & Roles Roster', 'staff_roster', $headers, $rows, $request);
    }

    public function exportFeeDefaulters(Request $request): StreamedResponse
    {
        if (!auth()->user()->hasPermission('fees.view_reports')) {
            abort(403, 'Missing permission: fees.view_reports');
        }

        $tenant = app('currentTenant');
        $data = $this->exportService->getFeeDefaulters($tenant, $request->only([
            'school_class_id', 'section_id', 'fee_head_id', 'overdue_only',
        ]));

        $headers = [
            'Admission No', 'Student Name', 'Class-Section', 'Guardian Name', 'Guardian Phone',
            'Invoice No', 'Fee Head', 'Due Date', 'Days Overdue', 'Net Payable', 'Paid Amount', 'Balance Due',
        ];

        $rows = array_map(fn ($r) => [
            $r['admission_number'],
            $r['student_name'],
            $r['class_section'],
            $r['guardian_name'],
            $r['guardian_phone'],
            $r['invoice_number'],
            $r['fee_head'],
            $r['due_date'],
            $r['days_overdue'],
            $r['net_payable'],
            $r['paid_amount'],
            $r['balance_due'],
        ], $data);

        return $this->streamExport($tenant, 'Fee Defaulters & Outstanding Dues', 'fee_defaulters', $headers, $rows, $request);
    }

    public function exportFeeCollections(Request $request): StreamedResponse
    {
        if (!auth()->user()->hasPermission('fees.view_reports')) {
            abort(403, 'Missing permission: fees.view_reports');
        }

        $tenant = app('currentTenant');
        $data = $this->exportService->getFeeCollections($tenant, $request->only([
            'from_date', 'to_date', 'payment_mode', 'status',
        ]));

        $headers = [
            'Receipt No', 'Paid Date', 'Admission No', 'Student Name', 'Class-Section',
            'Payment Mode', 'Reference/Cheque No', 'Collected By', 'Total Amount', 'Status',
        ];

        $rows = array_map(fn ($r) => [
            $r['receipt_number'],
            $r['paid_date'],
            $r['admission_number'],
            $r['student_name'],
            $r['class_section'],
            $r['payment_mode'],
            $r['reference_no'],
            $r['collected_by'],
            $r['total_amount'],
            $r['status'],
        ], $data);

        return $this->streamExport($tenant, 'Fee Collection Register', 'fee_collections', $headers, $rows, $request);
    }

    public function exportFeeAdjustments(Request $request): StreamedResponse
    {
        if (!auth()->user()->hasPermission('fees.view_reports')) {
            abort(403, 'Missing permission: fees.view_reports');
        }

        $tenant = app('currentTenant');
        $data = $this->exportService->getFeeAdjustments($tenant, $request->only([
            'from_date', 'to_date', 'adjustment_type',
        ]));

        $headers = [
            'Reference No', 'Date', 'Invoice No', 'Student Name', 'Adjustment Type',
            'Direction', 'Amount', 'Reason', 'Created By', 'Approved By',
        ];

        $rows = array_map(fn ($r) => [
            $r['reference_number'],
            $r['date'],
            $r['invoice_number'],
            $r['student_name'],
            $r['adjustment_type'],
            $r['direction'],
            $r['amount'],
            $r['reason'],
            $r['created_by'],
            $r['approved_by'],
        ], $data);

        return $this->streamExport($tenant, 'Fee Adjustments & Credit/Debit Notes', 'fee_adjustments', $headers, $rows, $request);
    }

    public function exportStudentFeeSummary(Request $request): StreamedResponse
    {
        if (!auth()->user()->hasPermission('fees.view_reports')) {
            abort(403, 'Missing permission: fees.view_reports');
        }

        $tenant = app('currentTenant');
        $data = $this->exportService->getStudentFeeSummary($tenant, $request->only(['school_class_id']));

        $headers = [
            'Admission No', 'Student Name', 'Class-Section', 'Total Billed',
            'Total Discounts/Credit Notes', 'Total Fines/Debit Notes', 'Net Payable',
            'Total Paid', 'Advance Wallet Balance', 'Net Balance Due',
        ];

        $rows = array_map(fn ($r) => [
            $r['admission_number'],
            $r['student_name'],
            $r['class_section'],
            $r['total_billed'],
            $r['total_discounts'],
            $r['total_fines'],
            $r['net_payable'],
            $r['total_paid'],
            $r['advance_wallet'],
            $r['net_balance_due'],
        ], $data);

        return $this->streamExport($tenant, 'Student Fee Summary Statement', 'student_fee_summary', $headers, $rows, $request);
    }

    protected function streamExport($tenant, string $title, string $slug, array $headers, array $rows, Request $request): StreamedResponse
    {
        $format = strtolower((string) $request->query('format', 'xlsx')) === 'csv' ? 'csv' : 'xlsx';
        $tempPath = $this->exportService->exportToFile($tenant, $title, $headers, $rows, $format);
        $filename = "{$slug}_" . date('Ymd_His') . ".{$format}";

        $contentType = $format === 'csv'
            ? 'text/csv; charset=UTF-8'
            : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

        return response()->streamDownload(function () use ($tempPath) {
            readfile($tempPath);
            @unlink($tempPath);
        }, $filename, ['Content-Type' => $contentType]);
    }
}
