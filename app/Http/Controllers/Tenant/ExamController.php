<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\ExamSubjectConfig;
use App\Models\ExamTerm;
use App\Models\GradingScale;
use App\Models\GradingScaleBand;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\StudentTermResult;
use App\Models\Subject;
use App\Services\Academics\ReportCardService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ExamController extends Controller
{
    public function index(): View
    {
        abort_unless(auth()->user()->hasAnyPermission(['exams.manage', 'exams.enter_marks', 'exams.publish_results']), 403);
        $tenant = app('currentTenant');

        return view('tenant.academics.exams_index', [
            'scales' => GradingScale::where('tenant_id', $tenant->id)->with('bands')->get(),
            'terms' => ExamTerm::where('tenant_id', $tenant->id)->with(['academicYear', 'gradingScale', 'exams.subjectConfigs.subject', 'exams.subjectConfigs.schoolClass'])->latest()->get(),
            'academicYears' => AcademicYear::where('tenant_id', $tenant->id)->orderByDesc('is_current')->get(),
            'classes' => SchoolClass::where('tenant_id', $tenant->id)->orderBy('numeric_order')->get(),
            'subjects' => Subject::where('tenant_id', $tenant->id)->orderBy('name')->get(),
        ]);
    }

    public function storeScale(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()->hasPermission('exams.manage'), 403);
        $tenant = app('currentTenant');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'is_default' => ['nullable', 'boolean'],
            'bands' => ['required', 'array', 'min:1'],
            'bands.*.min_percentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'bands.*.max_percentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'bands.*.grade_label' => ['required', 'string', 'max:20'],
            'bands.*.grade_point' => ['nullable', 'numeric', 'min:0', 'max:20'],
            'bands.*.remark' => ['nullable', 'string', 'max:100'],
        ]);

        DB::transaction(function () use ($request, $tenant, $validated) {
            if ($request->boolean('is_default')) {
                GradingScale::where('tenant_id', $tenant->id)->update(['is_default' => false]);
            }

            $scale = GradingScale::create([
                'tenant_id' => $tenant->id,
                'name' => $validated['name'],
                'is_default' => $request->boolean('is_default'),
            ]);

            foreach ($validated['bands'] as $band) {
                GradingScaleBand::create([
                    'tenant_id' => $tenant->id,
                    'grading_scale_id' => $scale->id,
                    'min_percentage' => $band['min_percentage'],
                    'max_percentage' => $band['max_percentage'],
                    'grade_label' => $band['grade_label'],
                    'grade_point' => $band['grade_point'] ?? null,
                    'remark' => $band['remark'] ?? null,
                ]);
            }
        });

        return back()->with('success', 'Grading scale created.');
    }

    public function storeTerm(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()->hasPermission('exams.manage'), 403);
        $tenant = app('currentTenant');

        $validated = $request->validate([
            'academic_year_id' => ['required', 'uuid', Rule::exists('academic_years', 'id')->where('tenant_id', $tenant->id)],
            'grading_scale_id' => ['required', 'uuid', Rule::exists('grading_scales', 'id')->where('tenant_id', $tenant->id)],
            'name' => ['required', 'string', 'max:255'],
        ]);

        ExamTerm::create([
            'tenant_id' => $tenant->id,
            'academic_year_id' => $validated['academic_year_id'],
            'grading_scale_id' => $validated['grading_scale_id'],
            'name' => $validated['name'],
            'is_published' => false,
        ]);

        return back()->with('success', 'Exam term created.');
    }

    public function storeExam(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()->hasPermission('exams.manage'), 403);
        $tenant = app('currentTenant');

        $validated = $request->validate([
            'exam_term_id' => ['required', 'uuid', Rule::exists('exam_terms', 'id')->where('tenant_id', $tenant->id)],
            'name' => ['required', 'string', 'max:255'],
            'exam_type' => ['required', Rule::in(['written', 'practical', 'oral', 'internal_assessment', 'online_test_sync'])],
            'weightage_percentage' => ['required', 'numeric', 'min:0.01', 'max:100'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
        ]);

        Exam::create([
            'tenant_id' => $tenant->id,
            'exam_term_id' => $validated['exam_term_id'],
            'name' => $validated['name'],
            'exam_type' => $validated['exam_type'],
            'weightage_percentage' => $validated['weightage_percentage'],
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
        ]);

        return back()->with('success', 'Exam component added to term.');
    }

    public function storeSubjectConfig(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()->hasPermission('exams.manage'), 403);
        $tenant = app('currentTenant');

        $validated = $request->validate([
            'exam_id' => ['required', 'uuid', Rule::exists('exams', 'id')->where('tenant_id', $tenant->id)],
            'school_class_id' => ['required', 'uuid', Rule::exists('school_classes', 'id')->where('tenant_id', $tenant->id)],
            'subject_id' => ['required', 'uuid', Rule::exists('subjects', 'id')->where('tenant_id', $tenant->id)],
            'max_theory_marks' => ['required', 'numeric', 'min:0', 'max:1000'],
            'max_practical_marks' => ['required', 'numeric', 'min:0', 'max:1000'],
            'passing_marks' => ['required', 'numeric', 'min:0'],
            'exam_date' => ['nullable', 'date'],
        ]);

        $totalMax = round((float) $validated['max_theory_marks'] + (float) $validated['max_practical_marks'], 2);

        ExamSubjectConfig::updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'exam_id' => $validated['exam_id'],
                'school_class_id' => $validated['school_class_id'],
                'subject_id' => $validated['subject_id'],
            ],
            [
                'max_theory_marks' => $validated['max_theory_marks'],
                'max_practical_marks' => $validated['max_practical_marks'],
                'total_max_marks' => $totalMax,
                'passing_marks' => $validated['passing_marks'],
                'exam_date' => $validated['exam_date'] ?? null,
            ]
        );

        return back()->with('success', 'Subject marks configuration saved.');
    }

    public function marksIndex(Request $request, Exam $exam): View
    {
        abort_unless(auth()->user()->hasPermission('exams.enter_marks'), 403);
        $tenant = app('currentTenant');
        abort_unless($exam->tenant_id === $tenant->id, 403);

        $exam->load('term');
        $configs = ExamSubjectConfig::where('tenant_id', $tenant->id)
            ->where('exam_id', $exam->id)
            ->with(['schoolClass', 'subject'])
            ->get();

        $selectedConfigId = $request->string('config_id')->toString() ?: $configs->first()?->id;
        $selectedConfig = $configs->firstWhere('id', $selectedConfigId);

        $sections = $selectedConfig
            ? Section::where('tenant_id', $tenant->id)->where('school_class_id', $selectedConfig->school_class_id)->orderBy('name')->get()
            : collect();
        $selectedSectionId = $request->string('section_id')->toString() ?: $sections->first()?->id;

        $enrollments = ($selectedConfig && $selectedSectionId)
            ? Enrollment::where('tenant_id', $tenant->id)
                ->where('academic_year_id', $exam->term->academic_year_id)
                ->where('section_id', $selectedSectionId)
                ->where('status', 'active')
                ->with('student')
                ->get()
            : collect();

        $existingMarks = $selectedConfig
            ? ExamMark::where('tenant_id', $tenant->id)
                ->where('exam_subject_config_id', $selectedConfig->id)
                ->get()
                ->keyBy('student_id')
            : collect();

        return view('tenant.academics.exams_marks', [
            'exam' => $exam,
            'configs' => $configs,
            'selectedConfig' => $selectedConfig,
            'sections' => $sections,
            'selectedSectionId' => $selectedSectionId,
            'enrollments' => $enrollments,
            'existingMarks' => $existingMarks,
        ]);
    }

    public function saveMarks(Request $request, Exam $exam, ReportCardService $service): RedirectResponse
    {
        abort_unless(auth()->user()->hasPermission('exams.enter_marks'), 403);
        $tenant = app('currentTenant');
        abort_unless($exam->tenant_id === $tenant->id, 403);

        $validated = $request->validate([
            'exam_subject_config_id' => ['required', 'uuid', Rule::exists('exam_subject_configs', 'id')->where('tenant_id', $tenant->id)->where('exam_id', $exam->id)],
            'marks' => ['required', 'array'],
            'marks.*.student_id' => ['required', 'uuid', Rule::exists('students', 'id')->where('tenant_id', $tenant->id)],
            'marks.*.attendance_status' => ['required', Rule::in(['present', 'absent', 'medical_exempt'])],
            'marks.*.theory_marks_obtained' => ['nullable', 'numeric', 'min:0'],
            'marks.*.practical_marks_obtained' => ['nullable', 'numeric', 'min:0'],
            'marks.*.teacher_remark' => ['nullable', 'string', 'max:255'],
        ]);

        $config = ExamSubjectConfig::where('tenant_id', $tenant->id)->findOrFail($validated['exam_subject_config_id']);
        $service->saveBulkMarks($config, $validated['marks'], auth()->user());

        return back()->with('success', 'Marks saved successfully.');
    }

    public function compileIndex(Request $request, ExamTerm $term): View
    {
        abort_unless(auth()->user()->hasPermission('exams.publish_results'), 403);
        $tenant = app('currentTenant');
        abort_unless($term->tenant_id === $tenant->id, 403);

        $sections = Section::where('tenant_id', $tenant->id)->with('schoolClass')->orderBy('name')->get();
        $selectedSectionId = $request->string('section_id')->toString() ?: $sections->first()?->id;

        $results = $selectedSectionId
            ? StudentTermResult::where('tenant_id', $tenant->id)
                ->where('exam_term_id', $term->id)
                ->where('section_id', $selectedSectionId)
                ->with('student')
                ->orderByRaw('CASE WHEN class_rank IS NULL THEN 1 ELSE 0 END, class_rank ASC')
                ->get()
            : collect();

        return view('tenant.academics.exams_compile', [
            'term' => $term,
            'sections' => $sections,
            'selectedSectionId' => $selectedSectionId,
            'results' => $results,
        ]);
    }

    public function compile(Request $request, ExamTerm $term, ReportCardService $service): RedirectResponse
    {
        abort_unless(auth()->user()->hasPermission('exams.publish_results'), 403);
        $tenant = app('currentTenant');
        abort_unless($term->tenant_id === $tenant->id, 403);

        $validated = $request->validate([
            'section_id' => ['required', 'uuid', Rule::exists('sections', 'id')->where('tenant_id', $tenant->id)],
        ]);

        $service->compileTermResults($term, $validated['section_id']);

        return back()->with('success', 'Term results, grades, and class ranks compiled.');
    }

    public function updateRemarks(Request $request, StudentTermResult $result): RedirectResponse
    {
        abort_unless(auth()->user()->hasPermission('exams.publish_results'), 403);
        $tenant = app('currentTenant');
        abort_unless($result->tenant_id === $tenant->id, 403);

        $validated = $request->validate([
            'class_teacher_remark' => ['nullable', 'string', 'max:500'],
            'principal_remark' => ['nullable', 'string', 'max:500'],
        ]);

        $result->update($validated);

        return back()->with('success', 'Remarks updated.');
    }

    public function publishTerm(ExamTerm $term): RedirectResponse
    {
        abort_unless(auth()->user()->hasPermission('exams.publish_results'), 403);
        $tenant = app('currentTenant');
        abort_unless($term->tenant_id === $tenant->id, 403);

        $term->update([
            'is_published' => true,
            'result_published_at' => now(),
        ]);

        return back()->with('success', 'Results published to Parent & Student Portals.');
    }

    public function downloadPdf(StudentTermResult $result, ReportCardService $service): Response
    {
        abort_unless(auth()->user()->hasAnyPermission(['exams.publish_results', 'exams.manage']), 403);
        $tenant = app('currentTenant');
        abort_unless($result->tenant_id === $tenant->id, 403);

        $data = $service->buildReportCardData($result);
        $pdf = Pdf::loadView('tenant.academics.pdf.report_card', $data)->setPaper('a4', 'portrait');

        return $pdf->download("report-card-{$result->student->admission_number}.pdf");
    }
}
