<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\OnlineTest;
use App\Models\OnlineTestQuestion;
use App\Models\QuestionBank;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Subject;
use App\Models\SyllabusChapter;
use App\Models\TestAttempt;
use App\Services\Classroom\TestEvaluationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OnlineTestController extends Controller
{
    public function index(Request $request): View
    {
        $user = auth()->user();
        abort_unless($user->hasAnyPermission(['tests.manage', 'tests.grade']), 403);

        $tenant = app('currentTenant');

        $tests = OnlineTest::where('tenant_id', $tenant->id)
            ->with(['schoolClass', 'section', 'subject', 'academicYear'])
            ->withCount('attempts')
            ->withCount(['attempts as pending_grading_count' => fn ($q) => $q->whereIn('status', ['submitted', 'auto_submitted_timeout', 'auto_submitted_violation'])])
            ->latest()
            ->get();

        $questionsQuery = QuestionBank::where('tenant_id', $tenant->id)
            ->with(['schoolClass', 'subject', 'syllabusChapter'])
            ->latest();

        if ($request->filled('school_class_id')) {
            $questionsQuery->where('school_class_id', $request->string('school_class_id'));
        }
        if ($request->filled('subject_id')) {
            $questionsQuery->where('subject_id', $request->string('subject_id'));
        }
        if ($request->filled('question_type')) {
            $questionsQuery->where('question_type', $request->string('question_type'));
        }
        if ($request->filled('difficulty')) {
            $questionsQuery->where('difficulty', $request->string('difficulty'));
        }

        $questions = $questionsQuery->limit(100)->get();

        return view('tenant.classroom.tests_index', [
            'tests' => $tests,
            'questions' => $questions,
            'classes' => SchoolClass::where('tenant_id', $tenant->id)->orderBy('name')->get(),
            'sections' => Section::where('tenant_id', $tenant->id)->orderBy('name')->get(),
            'subjects' => Subject::where('tenant_id', $tenant->id)->orderBy('name')->get(),
            'chapters' => SyllabusChapter::where('tenant_id', $tenant->id)->orderBy('chapter_number')->get(),
            'academicYears' => AcademicYear::where('tenant_id', $tenant->id)->orderByDesc('is_current')->get(),
        ]);
    }

    public function storeQuestion(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()->hasPermission('tests.manage'), 403);
        $tenant = app('currentTenant');

        $validated = $request->validate([
            'school_class_id' => ['required', 'uuid', Rule::exists('school_classes', 'id')->where('tenant_id', $tenant->id)],
            'subject_id' => ['required', 'uuid', Rule::exists('subjects', 'id')->where('tenant_id', $tenant->id)],
            'syllabus_chapter_id' => ['nullable', 'uuid', Rule::exists('syllabus_chapters', 'id')->where('tenant_id', $tenant->id)],
            'question_type' => ['required', Rule::in(array_merge(QuestionBank::OBJECTIVE_TYPES, QuestionBank::SUBJECTIVE_TYPES))],
            'difficulty' => ['required', Rule::in(['easy', 'medium', 'hard'])],
            'question_text' => ['required', 'string'],
            'question_image' => ['nullable', 'image', 'max:4096'],
            'options' => ['nullable', 'array'],
            'options.*' => ['nullable', 'string', 'max:1000'],
            'correct_answers' => ['nullable', 'array'],
            'correct_answers.*' => ['nullable', 'string', 'max:1000'],
            'correct_answer_text' => ['nullable', 'string', 'max:1000'],
            'explanation' => ['nullable', 'string'],
            'default_marks' => ['required', 'numeric', 'min:0.25', 'max:100'],
            'negative_marks' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        $imagePath = null;
        if ($request->hasFile('question_image')) {
            $imagePath = $request->file('question_image')->store("tenants/{$tenant->id}/question_images", 'public');
        }

        $options = collect($validated['options'] ?? [])
            ->map(fn ($v) => trim((string) $v))
            ->filter(fn ($v) => $v !== '')
            ->values()
            ->all();

        $correctAnswers = collect($validated['correct_answers'] ?? [])
            ->map(fn ($v) => trim((string) $v))
            ->filter(fn ($v) => $v !== '')
            ->values()
            ->all();

        if ($validated['question_type'] === 'fill_blank' && ! empty($validated['correct_answer_text'])) {
            $correctAnswers = array_values(array_filter(array_map('trim', explode(',', $validated['correct_answer_text']))));
        }

        if ($validated['question_type'] === 'true_false' && empty($options)) {
            $options = ['True', 'False'];
        }

        QuestionBank::create([
            'tenant_id' => $tenant->id,
            'school_class_id' => $validated['school_class_id'],
            'subject_id' => $validated['subject_id'],
            'syllabus_chapter_id' => $validated['syllabus_chapter_id'] ?? null,
            'created_by' => auth()->id(),
            'question_type' => $validated['question_type'],
            'difficulty' => $validated['difficulty'],
            'question_text' => $validated['question_text'],
            'question_image_path' => $imagePath,
            'options' => ! empty($options) ? $options : null,
            'correct_answers' => ! empty($correctAnswers) ? $correctAnswers : null,
            'explanation' => $validated['explanation'] ?? null,
            'default_marks' => $validated['default_marks'],
            'negative_marks' => $validated['negative_marks'] ?? 0,
        ]);

        return back()->with('success', 'Question added to Question Bank.');
    }

    public function storeTest(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()->hasPermission('tests.manage'), 403);
        $tenant = app('currentTenant');

        $validated = $request->validate([
            'academic_year_id' => ['required', 'uuid', Rule::exists('academic_years', 'id')->where('tenant_id', $tenant->id)],
            'school_class_id' => ['required', 'uuid', Rule::exists('school_classes', 'id')->where('tenant_id', $tenant->id)],
            'section_id' => ['nullable', 'uuid', Rule::exists('sections', 'id')->where('tenant_id', $tenant->id)],
            'subject_id' => ['required', 'uuid', Rule::exists('subjects', 'id')->where('tenant_id', $tenant->id)],
            'title' => ['required', 'string', 'max:255'],
            'test_category' => ['required', Rule::in(['practice_quiz', 'class_test', 'mid_term', 'final_exam', 'olympiad_mock'])],
            'instructions' => ['nullable', 'string'],
            'passing_marks' => ['required', 'numeric', 'min:0'],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:600'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'max_attempts' => ['required', 'integer', 'min:1', 'max:20'],
            'max_tab_switches' => ['nullable', 'integer', 'min:1', 'max:50'],
            'question_ids' => ['required', 'array', 'min:1'],
            'question_ids.*' => ['uuid', Rule::exists('question_bank', 'id')->where('tenant_id', $tenant->id)],
            'status' => ['nullable', Rule::in(['draft', 'published'])],
        ]);

        DB::transaction(function () use ($request, $tenant, $validated) {
            $questions = QuestionBank::where('tenant_id', $tenant->id)
                ->whereIn('id', $validated['question_ids'])
                ->get()
                ->keyBy('id');

            $test = OnlineTest::create([
                'tenant_id' => $tenant->id,
                'academic_year_id' => $validated['academic_year_id'],
                'school_class_id' => $validated['school_class_id'],
                'section_id' => $validated['section_id'] ?? null,
                'subject_id' => $validated['subject_id'],
                'created_by' => auth()->id(),
                'title' => $validated['title'],
                'test_category' => $validated['test_category'],
                'instructions' => $validated['instructions'] ?? null,
                'total_marks' => 0,
                'passing_marks' => $validated['passing_marks'],
                'duration_minutes' => $validated['duration_minutes'],
                'starts_at' => $validated['starts_at'],
                'ends_at' => $validated['ends_at'],
                'max_attempts' => $validated['max_attempts'],
                'shuffle_questions' => $request->boolean('shuffle_questions'),
                'shuffle_options' => $request->boolean('shuffle_options'),
                'show_results_immediately' => $request->boolean('show_results_immediately', true),
                'proctoring_enabled' => $request->boolean('proctoring_enabled'),
                'max_tab_switches' => $validated['max_tab_switches'] ?? 3,
                'status' => $validated['status'] ?? 'draft',
            ]);

            $totalMarks = 0.0;
            $order = 1;
            foreach ($validated['question_ids'] as $qId) {
                $q = $questions->get($qId);
                if (! $q) {
                    continue;
                }
                $marks = (float) $q->default_marks;
                $neg = (float) $q->negative_marks;

                OnlineTestQuestion::create([
                    'tenant_id' => $tenant->id,
                    'online_test_id' => $test->id,
                    'question_bank_id' => $q->id,
                    'order_index' => $order++,
                    'marks' => $marks,
                    'negative_marks' => $neg,
                ]);
                $totalMarks += $marks;
            }

            $test->update(['total_marks' => round($totalMarks, 2)]);
        });

        return back()->with('success', 'Online test created successfully.');
    }

    public function publish(OnlineTest $test): RedirectResponse
    {
        abort_unless(auth()->user()->hasPermission('tests.manage'), 403);
        $tenant = app('currentTenant');
        abort_unless($test->tenant_id === $tenant->id, 403);

        if ($test->testQuestions()->count() === 0) {
            return back()->with('error', 'Cannot publish a test with no questions.');
        }

        $test->update(['status' => 'published']);

        return back()->with('success', 'Online test published to students.');
    }

    public function destroy(OnlineTest $test): RedirectResponse
    {
        abort_unless(auth()->user()->hasPermission('tests.manage'), 403);
        $tenant = app('currentTenant');
        abort_unless($test->tenant_id === $tenant->id, 403);

        $test->delete();

        return back()->with('success', 'Online test moved to trash.');
    }

    public function gradingIndex(OnlineTest $test, TestEvaluationService $evaluationService): View
    {
        abort_unless(auth()->user()->hasPermission('tests.grade'), 403);
        $tenant = app('currentTenant');
        abort_unless($test->tenant_id === $tenant->id, 403);

        $test->load(['schoolClass', 'subject', 'testQuestions.question']);
        $attempts = $test->attempts()
            ->with(['student', 'answers.question'])
            ->latest('submitted_at')
            ->get();

        $heatmap = $evaluationService->questionAccuracyHeatmap($test);

        return view('tenant.classroom.tests_grade', [
            'test' => $test,
            'attempts' => $attempts,
            'heatmap' => $heatmap,
        ]);
    }

    public function gradeAttempt(
        Request $request,
        OnlineTest $test,
        TestAttempt $attempt,
        TestEvaluationService $evaluationService
    ): RedirectResponse {
        abort_unless(auth()->user()->hasPermission('tests.grade'), 403);
        $tenant = app('currentTenant');
        abort_unless($test->tenant_id === $tenant->id && $attempt->tenant_id === $tenant->id && $attempt->online_test_id === $test->id, 403);

        $validated = $request->validate([
            'grades' => ['required', 'array'],
            'grades.*.marks_awarded' => ['required', 'numeric'],
            'grades.*.teacher_remarks' => ['nullable', 'string', 'max:2000'],
        ]);

        $evaluationService->gradeAttempt($attempt, $validated['grades'], auth()->user());

        return back()->with('success', 'Attempt graded and finalized.');
    }
}
