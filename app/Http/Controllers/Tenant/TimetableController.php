<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Subject;
use App\Models\TeacherLeave;
use App\Models\TeacherWorkload;
use App\Models\TimetablePeriod;
use App\Models\TimetableSlot;
use App\Models\User;
use App\Services\Academics\AutoTimetableGeneratorService;
use App\Services\Academics\TimetableSubstitutionService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TimetableController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless(auth()->user()->hasPermission('timetable.manage'), 403);
        $tenant = app('currentTenant');

        $academicYears = AcademicYear::where('tenant_id', $tenant->id)->orderByDesc('is_current')->get();
        $classes = SchoolClass::where('tenant_id', $tenant->id)->orderBy('numeric_order')->orderBy('name')->get();
        $sections = Section::where('tenant_id', $tenant->id)->orderBy('name')->get();
        $subjects = Subject::where('tenant_id', $tenant->id)->orderBy('name')->get();
        $teachers = User::where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->where(function ($q) {
                $q->where('role', 'teacher')
                    ->orWhereHas('roles', fn ($r) => $r->where('slug', 'teacher'));
            })
            ->orderBy('name')
            ->get();

        $selectedYearId = $request->string('academic_year_id')->toString() ?: $academicYears->first()?->id;
        $selectedSectionId = $request->string('section_id')->toString() ?: $sections->first()?->id;

        $periods = TimetablePeriod::where('tenant_id', $tenant->id)
            ->orderBy('period_number')
            ->get();

        $slots = collect();
        $busyTeacherSlots = collect();
        $teacherDailyCounts = collect();
        $workloads = TeacherWorkload::where('tenant_id', $tenant->id)->get()->keyBy('teacher_id');

        if ($selectedYearId && $selectedSectionId) {
            $allYearSlots = TimetableSlot::where('tenant_id', $tenant->id)
                ->where('academic_year_id', $selectedYearId)
                ->with(['schoolClass', 'section'])
                ->get();

            $busyTeacherSlots = $allYearSlots->whereNotNull('teacher_id')
                ->groupBy(fn ($s) => $s->teacher_id . ':' . $s->day_of_week . ':' . $s->timetable_period_id);

            $teacherDailyCounts = $allYearSlots->whereNotNull('teacher_id')
                ->groupBy(fn ($s) => $s->teacher_id . ':' . $s->day_of_week)
                ->map->count();

            $slots = TimetableSlot::where('tenant_id', $tenant->id)
                ->where('academic_year_id', $selectedYearId)
                ->where('section_id', $selectedSectionId)
                ->with(['subject', 'teacher', 'period'])
                ->get()
                ->groupBy(fn ($s) => $s->day_of_week . ':' . $s->timetable_period_id);
        }

        return view('tenant.academics.timetable', [
            'academicYears' => $academicYears,
            'classes' => $classes,
            'sections' => $sections,
            'subjects' => $subjects,
            'teachers' => $teachers,
            'periods' => $periods,
            'slots' => $slots,
            'busyTeacherSlots' => $busyTeacherSlots,
            'teacherDailyCounts' => $teacherDailyCounts,
            'workloads' => $workloads,
            'selectedYearId' => $selectedYearId,
            'selectedSectionId' => $selectedSectionId,
            'days' => [
                1 => 'Monday',
                2 => 'Tuesday',
                3 => 'Wednesday',
                4 => 'Thursday',
                5 => 'Friday',
                6 => 'Saturday',
            ],
        ]);
    }

    public function storePeriod(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()->hasPermission('timetable.manage'), 403);
        $tenant = app('currentTenant');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'period_number' => ['required', 'integer', 'min:1', 'max:20'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'is_break' => ['nullable', 'boolean'],
        ]);

        TimetablePeriod::updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'period_number' => $validated['period_number'],
            ],
            [
                'name' => $validated['name'],
                'start_time' => $validated['start_time'],
                'end_time' => $validated['end_time'],
                'is_break' => $request->boolean('is_break'),
            ]
        );

        return back()->with('success', 'Bell schedule period saved.');
    }

    public function storeSlot(Request $request, TimetableSubstitutionService $service): RedirectResponse
    {
        abort_unless(auth()->user()->hasPermission('timetable.manage'), 403);
        $tenant = app('currentTenant');

        $validated = $request->validate([
            'academic_year_id' => ['required', 'uuid', Rule::exists('academic_years', 'id')->where('tenant_id', $tenant->id)],
            'section_id' => ['required', 'uuid', Rule::exists('sections', 'id')->where('tenant_id', $tenant->id)],
            'day_of_week' => ['required', 'integer', 'between:1,7'],
            'timetable_period_id' => ['required', 'uuid', Rule::exists('timetable_periods', 'id')->where('tenant_id', $tenant->id)],
            'subject_id' => ['required', 'uuid', Rule::exists('subjects', 'id')->where('tenant_id', $tenant->id)],
            'teacher_id' => ['nullable', 'uuid', Rule::exists('users', 'id')->where('tenant_id', $tenant->id)],
            'room_number' => ['nullable', 'string', 'max:50'],
        ]);

        $section = Section::where('tenant_id', $tenant->id)->findOrFail($validated['section_id']);
        $validated['school_class_id'] = $section->school_class_id;

        $service->saveSlot($tenant->id, $validated);

        return back()->with('success', 'Timetable slot assigned successfully.');
    }

    public function destroySlot(TimetableSlot $slot): RedirectResponse
    {
        abort_unless(auth()->user()->hasPermission('timetable.manage'), 403);
        $tenant = app('currentTenant');
        abort_unless($slot->tenant_id === $tenant->id, 403);

        $slot->delete();

        return back()->with('success', 'Timetable slot removed.');
    }

    public function updateSlot(Request $request, TimetableSlot $slot, TimetableSubstitutionService $service): RedirectResponse
    {
        $user = auth()->user();
        $tenant = app('currentTenant');
        abort_unless($slot->tenant_id === $tenant->id, 403);

        $canManage = $user->hasPermission('timetable.manage');
        $canEditOwn = $user->hasPermission('timetable.edit_own') && $slot->teacher_id === $user->id;
        abort_unless($canManage || $canEditOwn, 403);

        $validated = $request->validate([
            'subject_id' => ['required', 'uuid', Rule::exists('subjects', 'id')->where('tenant_id', $tenant->id)],
            'teacher_id' => ['nullable', 'uuid', Rule::exists('users', 'id')->where('tenant_id', $tenant->id)],
            'room_number' => ['nullable', 'string', 'max:50'],
        ]);

        $service->saveSlot($tenant->id, [
            'academic_year_id' => $slot->academic_year_id,
            'school_class_id' => $slot->school_class_id,
            'section_id' => $slot->section_id,
            'day_of_week' => $slot->day_of_week,
            'timetable_period_id' => $slot->timetable_period_id,
            'subject_id' => $validated['subject_id'],
            'teacher_id' => $canManage ? ($validated['teacher_id'] ?? null) : $slot->teacher_id,
            'room_number' => $validated['room_number'] ?? null,
        ], $slot->id);

        return back()->with('success', 'Timetable slot updated.');
    }

    public function autoGenerate(Request $request, AutoTimetableGeneratorService $generator): RedirectResponse
    {
        abort_unless(auth()->user()->hasPermission('timetable.manage'), 403);
        $tenant = app('currentTenant');

        $validated = $request->validate([
            'academic_year_id' => ['required', 'uuid', Rule::exists('academic_years', 'id')->where('tenant_id', $tenant->id)],
            'scope' => ['required', Rule::in(['section', 'class', 'school'])],
            'section_id' => ['nullable', 'uuid', Rule::exists('sections', 'id')->where('tenant_id', $tenant->id)],
            'school_class_id' => ['nullable', 'uuid', Rule::exists('school_classes', 'id')->where('tenant_id', $tenant->id)],
            'working_days' => ['required', 'array', 'min:1'],
            'working_days.*' => ['integer', 'between:1,7'],
            'overwrite_existing' => ['nullable', 'boolean'],
        ]);

        $sectionId = $validated['scope'] === 'section' ? ($validated['section_id'] ?? null) : null;
        $classId = $validated['scope'] === 'class' ? ($validated['school_class_id'] ?? null) : null;

        $result = $generator->generateForScope(
            $tenant,
            $validated['academic_year_id'],
            $sectionId,
            $validated['working_days'],
            $request->boolean('overwrite_existing'),
            $classId
        );

        return back()
            ->with('success', "Auto-generated {$result['created_count']} slot(s): {$result['assigned_count']} assigned, {$result['unassigned_count']} unassigned.")
            ->with('generator_conflicts', $result['conflicts']);
    }

    public function myTimetable(Request $request): View
    {
        $user = auth()->user();
        $tenant = app('currentTenant');
        abort_unless($user->isTeacher() || $user->hasAnyPermission(['timetable.edit_own', 'timetable.manage']), 403);

        $academicYearId = $request->string('academic_year_id')->toString()
            ?: AcademicYear::where('tenant_id', $tenant->id)->where('is_current', true)->value('id');

        $periods = TimetablePeriod::where('tenant_id', $tenant->id)->orderBy('period_number')->get();
        $slots = TimetableSlot::where('tenant_id', $tenant->id)
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->where('teacher_id', $user->id)
            ->with(['schoolClass', 'section', 'subject', 'period'])
            ->get()
            ->groupBy(fn ($s) => $s->day_of_week . ':' . $s->timetable_period_id);

        return view('tenant.classroom.my_timetable', [
            'periods' => $periods,
            'slots' => $slots,
            'subjects' => Subject::where('tenant_id', $tenant->id)->orderBy('name')->get(),
            'canEditOwn' => $user->hasAnyPermission(['timetable.edit_own', 'timetable.manage']),
            'days' => [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday'],
        ]);
    }

    public function print(Request $request): View
    {
        abort_unless(auth()->user()->hasPermission('timetable.manage'), 403);
        $tenant = app('currentTenant');

        $periods = TimetablePeriod::where('tenant_id', $tenant->id)->orderBy('period_number')->get();
        $academicYearId = $request->string('academic_year_id')->toString()
            ?: AcademicYear::where('tenant_id', $tenant->id)->where('is_current', true)->value('id');

        $section = null;
        $teacher = null;

        $slotsQuery = TimetableSlot::where('tenant_id', $tenant->id)
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->with(['subject', 'teacher', 'schoolClass', 'section', 'period']);

        if ($request->filled('teacher_id')) {
            $teacher = User::where('tenant_id', $tenant->id)->findOrFail($request->string('teacher_id'));
            $slotsQuery->where('teacher_id', $teacher->id);
        } elseif ($request->filled('section_id')) {
            $section = Section::where('tenant_id', $tenant->id)->with('schoolClass')->findOrFail($request->string('section_id'));
            $slotsQuery->where('section_id', $section->id);
        }

        $slots = $slotsQuery->get()->groupBy(fn ($s) => $s->day_of_week . ':' . $s->timetable_period_id);

        return view('tenant.academics.timetable_print', [
            'tenant' => $tenant,
            'periods' => $periods,
            'slots' => $slots,
            'section' => $section,
            'teacher' => $teacher,
            'days' => [
                1 => 'Monday',
                2 => 'Tuesday',
                3 => 'Wednesday',
                4 => 'Thursday',
                5 => 'Friday',
                6 => 'Saturday',
            ],
        ]);
    }

    public function substitutions(Request $request, TimetableSubstitutionService $service): View
    {
        abort_unless(auth()->user()->hasPermission('timetable.manage'), 403);
        $tenant = app('currentTenant');

        $date = $request->string('date')->toString() ?: now()->toDateString();
        $dateString = Carbon::parse($date)->toDateString();

        $teachers = User::where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->where(function ($q) {
                $q->where('role', 'teacher')
                    ->orWhereHas('roles', fn ($r) => $r->where('slug', 'teacher'));
            })
            ->orderBy('name')
            ->get();

        $leaves = TeacherLeave::where('tenant_id', $tenant->id)
            ->whereDate('leave_date', $dateString)
            ->where('status', 'approved')
            ->with('teacher')
            ->get();

        $uncoveredSlots = $service->autoSuggestSubstitutions($tenant->id, $dateString);

        return view('tenant.academics.substitutions', [
            'date' => $dateString,
            'teachers' => $teachers,
            'leaves' => $leaves,
            'uncoveredSlots' => $uncoveredSlots,
        ]);
    }

    public function storeLeave(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()->hasPermission('timetable.manage'), 403);
        $tenant = app('currentTenant');

        $validated = $request->validate([
            'teacher_id' => ['required', 'uuid', Rule::exists('users', 'id')->where('tenant_id', $tenant->id)],
            'leave_date' => ['required', 'date'],
            'leave_type' => ['nullable', Rule::in(['full_day', 'first_half', 'second_half'])],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        TeacherLeave::updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'teacher_id' => $validated['teacher_id'],
                'leave_date' => Carbon::parse($validated['leave_date'])->toDateString(),
            ],
            [
                'leave_type' => $validated['leave_type'] ?? 'full_day',
                'reason' => $validated['reason'] ?? null,
                'status' => 'approved',
                'approved_by' => auth()->id(),
            ]
        );

        return back()->with('success', 'Teacher marked absent for ' . Carbon::parse($validated['leave_date'])->format('d M Y') . '.');
    }

    public function cancelLeave(TeacherLeave $leave): RedirectResponse
    {
        abort_unless(auth()->user()->hasPermission('timetable.manage'), 403);
        $tenant = app('currentTenant');
        abort_unless($leave->tenant_id === $tenant->id, 403);

        $leave->update(['status' => 'cancelled']);

        return back()->with('success', 'Teacher leave cancelled.');
    }

    public function publishSubstitutions(Request $request, TimetableSubstitutionService $service): RedirectResponse
    {
        abort_unless(auth()->user()->hasPermission('timetable.manage'), 403);
        $tenant = app('currentTenant');

        $validated = $request->validate([
            'substitution_date' => ['required', 'date'],
            'assignments' => ['required', 'array'],
            'assignments.*.timetable_slot_id' => ['required', 'uuid', Rule::exists('timetable_slots', 'id')->where('tenant_id', $tenant->id)],
            'assignments.*.substitute_teacher_id' => ['nullable', 'uuid', Rule::exists('users', 'id')->where('tenant_id', $tenant->id)],
            'assignments.*.notes' => ['nullable', 'string', 'max:255'],
        ]);

        $service->publishSubstitutions($tenant->id, $validated['substitution_date'], $validated['assignments'], auth()->user());

        return back()->with('success', 'Daily proxy substitutions published and substitute teachers notified.');
    }

    public function workloads(): View
    {
        abort_unless(auth()->user()->hasPermission('timetable.manage'), 403);
        $tenant = app('currentTenant');

        $teachers = User::where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->where(function ($q) {
                $q->where('role', 'teacher')
                    ->orWhereHas('roles', fn ($r) => $r->where('slug', 'teacher'));
            })
            ->orderBy('name')
            ->get();

        $workloads = TeacherWorkload::where('tenant_id', $tenant->id)
            ->get()
            ->keyBy('teacher_id');

        $subjects = Subject::where('tenant_id', $tenant->id)->orderBy('name')->get();

        return view('tenant.academics.workloads', [
            'teachers' => $teachers,
            'workloads' => $workloads,
            'subjects' => $subjects,
        ]);
    }

    public function saveWorkloads(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()->hasPermission('timetable.manage'), 403);
        $tenant = app('currentTenant');

        $validated = $request->validate([
            'workloads' => ['required', 'array'],
            'workloads.*.teacher_id' => ['required', 'uuid', Rule::exists('users', 'id')->where('tenant_id', $tenant->id)],
            'workloads.*.employee_code' => ['nullable', 'string', 'max:50'],
            'workloads.*.designation' => ['nullable', 'string', 'max:100'],
            'workloads.*.max_periods_per_day' => ['required', 'integer', 'min:1', 'max:15'],
            'workloads.*.max_periods_per_week' => ['required', 'integer', 'min:1', 'max:80'],
            'workloads.*.qualified_subject_ids' => ['nullable', 'array'],
            'workloads.*.qualified_subject_ids.*' => ['uuid', Rule::exists('subjects', 'id')->where('tenant_id', $tenant->id)],
        ]);

        foreach ($validated['workloads'] as $row) {
            TeacherWorkload::updateOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'teacher_id' => $row['teacher_id'],
                ],
                [
                    'employee_code' => $row['employee_code'] ?? null,
                    'designation' => $row['designation'] ?? null,
                    'max_periods_per_day' => (int) $row['max_periods_per_day'],
                    'max_periods_per_week' => (int) $row['max_periods_per_week'],
                    'qualified_subject_ids' => array_values($row['qualified_subject_ids'] ?? []),
                ]
            );
        }

        return back()->with('success', 'Teacher workload quotas and qualifications saved.');
    }

    public function teachersMatrix(Request $request, TimetableSubstitutionService $service): View
    {
        abort_unless(auth()->user()->hasPermission('timetable.manage'), 403);
        $tenant = app('currentTenant');

        $date = $request->string('date')->toString() ?: now()->toDateString();
        $academicYears = AcademicYear::where('tenant_id', $tenant->id)->orderByDesc('is_current')->get();
        $selectedYearId = $request->string('academic_year_id')->toString() ?: $academicYears->first()?->id;

        $matrix = $service->getTeacherDailyMatrix($tenant->id, $date, $selectedYearId);

        return view('tenant.academics.teachers_matrix', [
            'matrix' => $matrix,
            'academicYears' => $academicYears,
            'selectedYearId' => $selectedYearId,
        ]);
    }
}
