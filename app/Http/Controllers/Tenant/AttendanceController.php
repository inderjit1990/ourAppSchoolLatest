<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AuditLog;
use App\Models\Enrollment;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Services\DataTransfer\ReportExportService;
use App\Services\Notifications\AbsenceNotificationDispatcher;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttendanceController extends Controller
{
    public function __construct(
        protected AbsenceNotificationDispatcher $dispatcher,
        protected ReportExportService $exportService
    ) {}

    public function mark(Request $request): View
    {
        $tenant = app('currentTenant');
        $user = auth()->user();

        if (!$user->hasPermission('attendance.mark')) {
            abort(403, 'Missing permission: attendance.mark');
        }

        $isRestricted = $user->isRestrictedToAssignedSections();
        $sectionsQuery = Section::where('tenant_id', $tenant->id)
            ->with('schoolClass')
            ->orderBy('name');

        if ($isRestricted) {
            $sectionsQuery->where('class_teacher_id', $user->id);
        }

        $availableSections = $sectionsQuery->get();
        $classes = SchoolClass::where('tenant_id', $tenant->id)
            ->whereIn('id', $availableSections->pluck('school_class_id')->unique())
            ->orderBy('numeric_order')
            ->get();

        $selectedSectionId = $request->query('section_id');
        if ($selectedSectionId && !$availableSections->contains('id', $selectedSectionId)) {
            abort(403, 'You are not authorized to mark attendance for this section.');
        }

        if (!$selectedSectionId) {
            $selectedSectionId = $availableSections->first()?->id;
        }

        $selectedSection = $selectedSectionId ? $availableSections->firstWhere('id', $selectedSectionId) : null;
        $selectedClassId = $request->query('school_class_id') ?: $selectedSection?->school_class_id;

        $attendanceDate = $request->query('date', Carbon::today()->toDateString());
        if ($attendanceDate > Carbon::today()->toDateString()) {
            $attendanceDate = Carbon::today()->toDateString();
        }

        $existingSession = null;
        $enrollments = collect();
        $existingRecordsByStudent = collect();

        if ($selectedSection) {
            $currentYear = AcademicYear::where('tenant_id', $tenant->id)->where('is_current', true)->first();

            $enrollmentsQuery = Enrollment::where('tenant_id', $tenant->id)
                ->where('section_id', $selectedSection->id)
                ->where('status', 'active')
                ->whereHas('student', fn ($q) => $q->where('status', 'active'))
                ->with('student')
                ->orderBy('roll_number');

            if ($currentYear) {
                $enrollmentsQuery->where('academic_year_id', $currentYear->id);
            }

            $enrollments = $enrollmentsQuery->get();

            $existingSession = AttendanceSession::where('tenant_id', $tenant->id)
                ->where('section_id', $selectedSection->id)
                ->whereDate('attendance_date', $attendanceDate)
                ->with('records')
                ->first();

            if ($existingSession) {
                $existingRecordsByStudent = $existingSession->records->keyBy('student_id');
            }
        }

        return view('tenant.attendance.mark', compact(
            'tenant',
            'classes',
            'availableSections',
            'selectedClassId',
            'selectedSection',
            'attendanceDate',
            'enrollments',
            'existingSession',
            'existingRecordsByStudent'
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $tenant = app('currentTenant');
        $user = auth()->user();

        if (!$user->hasPermission('attendance.mark')) {
            abort(403, 'Missing permission: attendance.mark');
        }

        $validated = $request->validate([
            'section_id' => ['required', Rule::exists('sections', 'id')->where('tenant_id', $tenant->id)],
            'attendance_date' => ['required', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:255'],
            'attendance' => ['required', 'array'],
            'attendance.*.status' => ['required', 'in:present,absent,late,half_day,excused'],
            'attendance.*.remarks' => ['nullable', 'string', 'max:255'],
        ]);

        $section = Section::where('tenant_id', $tenant->id)->findOrFail($validated['section_id']);

        if ($user->isRestrictedToAssignedSections() && $section->class_teacher_id !== $user->id) {
            abort(403, 'You are only authorized to mark attendance for your assigned section(s).');
        }

        $currentYear = AcademicYear::where('tenant_id', $tenant->id)->where('is_current', true)->firstOrFail();

        $session = null;
        $wasRecentlyCreated = false;

        DB::transaction(function () use ($tenant, $user, $section, $currentYear, $validated, &$session, &$wasRecentlyCreated) {
            $session = AttendanceSession::where('tenant_id', $tenant->id)
                ->where('section_id', $section->id)
                ->whereDate('attendance_date', $validated['attendance_date'])
                ->first();

            $wasRecentlyCreated = !$session;

            if ($session) {
                $session->update([
                    'academic_year_id' => $currentYear->id,
                    'school_class_id' => $section->school_class_id,
                    'taken_by' => $user->id,
                    'submitted_at' => now(),
                    'notes' => $validated['notes'] ?? null,
                ]);
            } else {
                $session = AttendanceSession::create([
                    'tenant_id' => $tenant->id,
                    'academic_year_id' => $currentYear->id,
                    'school_class_id' => $section->school_class_id,
                    'section_id' => $section->id,
                    'attendance_date' => $validated['attendance_date'],
                    'taken_by' => $user->id,
                    'submitted_at' => now(),
                    'notes' => $validated['notes'] ?? null,
                ]);
            }

            foreach ($validated['attendance'] as $studentId => $entry) {
                $existingRec = AttendanceRecord::where('attendance_session_id', $session->id)
                    ->where('student_id', $studentId)
                    ->first();

                if ($existingRec) {
                    $existingRec->update([
                        'status' => $entry['status'],
                        'remarks' => $entry['remarks'] ?? null,
                    ]);
                } else {
                    AttendanceRecord::create([
                        'tenant_id' => $tenant->id,
                        'attendance_session_id' => $session->id,
                        'student_id' => $studentId,
                        'status' => $entry['status'],
                        'remarks' => $entry['remarks'] ?? null,
                        'notification_status' => 'skipped',
                    ]);
                }
            }

            AuditLog::log(
                event: $wasRecentlyCreated ? 'attendance.submitted' : 'attendance.updated',
                auditable: $session,
                oldValues: null,
                newValues: [
                    'section_id' => $section->id,
                    'attendance_date' => $validated['attendance_date'],
                    'student_count' => count($validated['attendance']),
                ],
                tenantId: $tenant->id,
                userId: $user->id
            );
        });

        $notifiedCount = $this->dispatcher->dispatchForSession($session);
        app(\App\Services\Classroom\CatchupSyncService::class)->syncForAttendanceSession($session);

        $msg = $wasRecentlyCreated
            ? 'Attendance submitted successfully.'
            : 'Attendance updated successfully.';
        if ($notifiedCount > 0) {
            $msg .= " Queued absence alert(s) for {$notifiedCount} student(s).";
        }

        return redirect()
            ->route('tenant.attendance.mark', [
                'section_id' => $section->id,
                'date' => $validated['attendance_date'],
            ])
            ->with('status', $msg);
    }

    public function reports(Request $request): View
    {
        $tenant = app('currentTenant');
        $user = auth()->user();

        if (!$user->hasPermission('attendance.view_reports')) {
            abort(403, 'Missing permission: attendance.view_reports');
        }

        $isRestricted = $user->isRestrictedToAssignedSections();
        $sectionsQuery = Section::where('tenant_id', $tenant->id)
            ->with('schoolClass')
            ->orderBy('name');

        if ($isRestricted) {
            $sectionsQuery->where('class_teacher_id', $user->id);
        }

        $availableSections = $sectionsQuery->get();
        $selectedSectionId = $request->query('section_id');

        if ($selectedSectionId && !$availableSections->contains('id', $selectedSectionId)) {
            abort(403, 'You are not authorized to view attendance reports for this section.');
        }

        if (!$selectedSectionId) {
            $selectedSectionId = $availableSections->first()?->id;
        }

        $selectedSection = $selectedSectionId ? $availableSections->firstWhere('id', $selectedSectionId) : null;
        $month = $request->query('month', Carbon::today()->format('Y-m'));
        if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = Carbon::today()->format('Y-m');
        }

        $register = $selectedSection
            ? $this->exportService->getMonthlyAttendanceRegister($tenant, $selectedSection->id, $month)
            : ['days_in_month' => 30, 'working_days' => 0, 'session_days' => [], 'rows' => []];

        return view('tenant.attendance.reports', compact(
            'tenant',
            'availableSections',
            'selectedSection',
            'month',
            'register'
        ));
    }

    public function exportMonthly(Request $request): StreamedResponse
    {
        $tenant = app('currentTenant');
        $user = auth()->user();

        if (!$user->hasPermission('attendance.view_reports')) {
            abort(403, 'Missing permission: attendance.view_reports');
        }

        $sectionId = $request->query('section_id');
        $section = Section::where('tenant_id', $tenant->id)->with('schoolClass')->findOrFail($sectionId);

        if ($user->isRestrictedToAssignedSections() && $section->class_teacher_id !== $user->id) {
            abort(403, 'You are not authorized to export attendance for this section.');
        }

        $month = $request->query('month', Carbon::today()->format('Y-m'));
        if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = Carbon::today()->format('Y-m');
        }

        $register = $this->exportService->getMonthlyAttendanceRegister($tenant, $section->id, $month);

        $headers = ['Admission No', 'Roll No', 'Student Name'];
        for ($d = 1; $d <= $register['days_in_month']; $d++) {
            $headers[] = (string) $d;
        }
        $headers[] = 'Working Days';
        $headers[] = 'Days Present';
        $headers[] = 'Attendance %';

        $rows = [];
        foreach ($register['rows'] as $r) {
            $rowVals = [
                $r['admission_number'],
                $r['roll_number'],
                $r['student_name'],
            ];
            for ($d = 1; $d <= $register['days_in_month']; $d++) {
                $rowVals[] = $r['daily'][$d]['code'] ?? '-';
            }
            $rowVals[] = $r['working_days'];
            $rowVals[] = $r['days_present'];
            $rowVals[] = $r['attendance_percentage'] . '%';
            $rows[] = $rowVals;
        }

        $format = strtolower((string) $request->query('format', 'xlsx')) === 'csv' ? 'csv' : 'xlsx';
        $classSec = trim(($section->schoolClass?->name ?? '') . ' - ' . $section->name);
        $tempPath = $this->exportService->exportToFile($tenant, "Monthly Attendance Register ({$classSec} — {$month})", $headers, $rows, $format);
        $filename = "attendance_register_{$month}.{$format}";
        $contentType = $format === 'csv'
            ? 'text/csv; charset=UTF-8'
            : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

        return response()->streamDownload(function () use ($tempPath) {
            readfile($tempPath);
            @unlink($tempPath);
        }, $filename, ['Content-Type' => $contentType]);
    }
}
