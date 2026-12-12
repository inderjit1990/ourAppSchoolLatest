<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\ClassSubjectAllocation;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\SectionSubjectTeacher;
use App\Models\Subject;
use App\Models\TeacherWorkload;
use App\Models\TimetableSlot;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SubjectController extends Controller
{
    public function index(Request $request): View
    {
        if (! auth()->user()?->hasPermission('academics.manage_subjects')) {
            abort(403, 'Missing permission: academics.manage_subjects');
        }

        $tenant = app('currentTenant');
        $subjects = Subject::where('tenant_id', $tenant->id)->orderBy('name')->get();
        $classes = SchoolClass::where('tenant_id', $tenant->id)->with('sections')->orderBy('numeric_order')->get();
        $academicYears = AcademicYear::where('tenant_id', $tenant->id)->orderByDesc('is_current')->get();

        $selectedYearId = $request->string('academic_year_id')->toString() ?: $academicYears->first()?->id;
        $selectedClassId = $request->string('school_class_id')->toString() ?: $classes->first()?->id;

        $teachers = User::where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->where(function ($q) {
                $q->where('role', 'teacher')
                    ->orWhereHas('roles', fn ($r) => $r->where('slug', 'teacher'));
            })
            ->orderBy('name')
            ->get();

        $workloads = TeacherWorkload::where('tenant_id', $tenant->id)->get()->keyBy('teacher_id');
        $weeklySlotCounts = $selectedYearId
            ? TimetableSlot::where('tenant_id', $tenant->id)
                ->where('academic_year_id', $selectedYearId)
                ->whereNotNull('teacher_id')
                ->selectRaw('teacher_id, COUNT(*) as total')
                ->groupBy('teacher_id')
                ->pluck('total', 'teacher_id')
            : collect();

        $allocations = ($selectedYearId && $selectedClassId)
            ? ClassSubjectAllocation::where('tenant_id', $tenant->id)
                ->where('academic_year_id', $selectedYearId)
                ->where('school_class_id', $selectedClassId)
                ->get()
                ->keyBy('subject_id')
            : collect();

        $sectionTeacherMap = ($selectedYearId && $selectedClassId)
            ? SectionSubjectTeacher::where('tenant_id', $tenant->id)
                ->where('academic_year_id', $selectedYearId)
                ->where('school_class_id', $selectedClassId)
                ->get()
                ->keyBy(fn ($m) => $m->subject_id . ':' . $m->section_id)
            : collect();

        $selectedClass = $classes->firstWhere('id', $selectedClassId);

        return view('tenant.academics.subjects', [
            'tenant' => $tenant,
            'subjects' => $subjects,
            'classes' => $classes,
            'academicYears' => $academicYears,
            'selectedYearId' => $selectedYearId,
            'selectedClassId' => $selectedClassId,
            'selectedClass' => $selectedClass,
            'teachers' => $teachers,
            'workloads' => $workloads,
            'weeklySlotCounts' => $weeklySlotCounts,
            'allocations' => $allocations,
            'sectionTeacherMap' => $sectionTeacherMap,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        if (! auth()->user()?->hasPermission('academics.manage_subjects')) {
            abort(403, 'Missing permission: academics.manage_subjects');
        }

        $tenant = app('currentTenant');
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('subjects', 'code')->where('tenant_id', $tenant->id),
            ],
            'type' => ['required', 'in:core,elective,lab,activity'],
            'color_hex' => ['nullable', 'string', 'max:20'],
        ]);

        Subject::create([
            'tenant_id' => $tenant->id,
            'name' => $validated['name'],
            'code' => strtoupper(trim($validated['code'])),
            'type' => $validated['type'],
            'color_hex' => $validated['color_hex'] ?? '#2563EB',
        ]);

        return back()->with('status', "Subject '{$validated['name']}' created.");
    }

    public function update(Request $request, Subject $subject): RedirectResponse
    {
        if (! auth()->user()?->hasPermission('academics.manage_subjects')) {
            abort(403, 'Missing permission: academics.manage_subjects');
        }

        $tenant = app('currentTenant');
        abort_unless($subject->tenant_id === $tenant->id, 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('subjects', 'code')->where('tenant_id', $tenant->id)->ignore($subject->id),
            ],
            'type' => ['required', 'in:core,elective,lab,activity'],
            'color_hex' => ['nullable', 'string', 'max:20'],
        ]);

        $subject->update([
            'name' => $validated['name'],
            'code' => strtoupper(trim($validated['code'])),
            'type' => $validated['type'],
            'color_hex' => $validated['color_hex'] ?? $subject->color_hex,
        ]);

        return back()->with('status', "Subject '{$subject->name}' updated.");
    }

    public function destroy(Subject $subject): RedirectResponse
    {
        if (! auth()->user()?->hasPermission('academics.manage_subjects')) {
            abort(403, 'Missing permission: academics.manage_subjects');
        }

        $tenant = app('currentTenant');
        abort_unless($subject->tenant_id === $tenant->id, 403);

        $subject->delete();

        return back()->with('status', 'Subject removed.');
    }

    public function assignTeacher(Request $request): RedirectResponse
    {
        if (! auth()->user()?->hasPermission('academics.manage_subjects')) {
            abort(403, 'Missing permission: academics.manage_subjects');
        }

        $tenant = app('currentTenant');
        $validated = $request->validate([
            'academic_year_id' => ['required', Rule::exists('academic_years', 'id')->where('tenant_id', $tenant->id)],
            'section_id' => ['required', Rule::exists('sections', 'id')->where('tenant_id', $tenant->id)],
            'subject_id' => ['required', Rule::exists('subjects', 'id')->where('tenant_id', $tenant->id)],
            'teacher_id' => ['required', Rule::exists('users', 'id')->where('tenant_id', $tenant->id)],
        ]);

        $section = Section::where('tenant_id', $tenant->id)->findOrFail($validated['section_id']);

        SectionSubjectTeacher::updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'academic_year_id' => $validated['academic_year_id'],
                'section_id' => $section->id,
                'subject_id' => $validated['subject_id'],
            ],
            [
                'school_class_id' => $section->school_class_id,
                'teacher_id' => $validated['teacher_id'],
            ]
        );

        return back()->with('status', 'Subject teacher assignment saved.');
    }

    public function saveCurriculumMatrix(Request $request): RedirectResponse
    {
        if (! auth()->user()?->hasPermission('academics.manage_subjects')) {
            abort(403, 'Missing permission: academics.manage_subjects');
        }

        $tenant = app('currentTenant');
        $validated = $request->validate([
            'academic_year_id' => ['required', 'uuid', Rule::exists('academic_years', 'id')->where('tenant_id', $tenant->id)],
            'school_class_id' => ['required', 'uuid', Rule::exists('school_classes', 'id')->where('tenant_id', $tenant->id)],
            'subjects' => ['required', 'array'],
            'subjects.*.enabled' => ['nullable', 'boolean'],
            'subjects.*.periods_per_week' => ['nullable', 'integer', 'min:1', 'max:20'],
            'subjects.*.requires_double_period' => ['nullable', 'boolean'],
            'subjects.*.teachers' => ['nullable', 'array'],
            'subjects.*.teachers.*' => ['nullable', 'uuid', Rule::exists('users', 'id')->where('tenant_id', $tenant->id)],
        ]);

        $yearId = $validated['academic_year_id'];
        $classId = $validated['school_class_id'];

        DB::transaction(function () use ($tenant, $yearId, $classId, $validated) {
            foreach ($validated['subjects'] as $subjectId => $row) {
                $subjectExists = Subject::where('tenant_id', $tenant->id)->where('id', $subjectId)->exists();
                if (! $subjectExists) {
                    continue;
                }

                $enabled = ! empty($row['enabled']);
                if (! $enabled) {
                    ClassSubjectAllocation::where('tenant_id', $tenant->id)
                        ->where('academic_year_id', $yearId)
                        ->where('school_class_id', $classId)
                        ->where('subject_id', $subjectId)
                        ->delete();
                    continue;
                }

                ClassSubjectAllocation::updateOrCreate(
                    [
                        'tenant_id' => $tenant->id,
                        'academic_year_id' => $yearId,
                        'school_class_id' => $classId,
                        'subject_id' => $subjectId,
                    ],
                    [
                        'periods_per_week' => (int) ($row['periods_per_week'] ?? 5),
                        'requires_double_period' => ! empty($row['requires_double_period']),
                    ]
                );

                foreach (($row['teachers'] ?? []) as $sectionId => $teacherId) {
                    $section = Section::where('tenant_id', $tenant->id)
                        ->where('school_class_id', $classId)
                        ->find($sectionId);
                    if (! $section) {
                        continue;
                    }

                    if (empty($teacherId)) {
                        SectionSubjectTeacher::where('tenant_id', $tenant->id)
                            ->where('academic_year_id', $yearId)
                            ->where('section_id', $section->id)
                            ->where('subject_id', $subjectId)
                            ->delete();
                        continue;
                    }

                    SectionSubjectTeacher::updateOrCreate(
                        [
                            'tenant_id' => $tenant->id,
                            'academic_year_id' => $yearId,
                            'section_id' => $section->id,
                            'subject_id' => $subjectId,
                        ],
                        [
                            'school_class_id' => $classId,
                            'teacher_id' => $teacherId,
                        ]
                    );
                }
            }
        });

        return back()->with('status', 'Class curriculum & section teacher mappings saved.');
    }
}
