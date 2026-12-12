<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\OnlineTest;
use App\Models\Student;
use App\Models\TestAttempt;
use App\Models\TestAttemptAnswer;
use App\Services\Classroom\TestEvaluationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StudentTestController extends Controller
{
    protected function resolveAuthorizedStudent(): Student
    {
        $tenant = app('currentTenant');
        $user = auth()->user();
        abort_unless($user->hasPermission('tests.take'), 403);

        $student = $user->student;
        if (! $student || $student->tenant_id !== $tenant->id) {
            abort(403, 'No student profile linked to this account.');
        }

        return $student;
    }

    public function index(): View
    {
        $tenant = app('currentTenant');
        $student = $this->resolveAuthorizedStudent();
        $student->load('currentEnrollment');

        $classId = $student->currentEnrollment?->school_class_id;
        $sectionId = $student->currentEnrollment?->section_id;

        $tests = OnlineTest::where('tenant_id', $tenant->id)
            ->where('status', 'published')
            ->when($classId, fn ($q) => $q->where('school_class_id', $classId))
            ->where(function ($q) use ($sectionId) {
                $q->whereNull('section_id');
                if ($sectionId) {
                    $q->orWhere('section_id', $sectionId);
                }
            })
            ->with(['subject', 'schoolClass'])
            ->withCount('testQuestions')
            ->orderByDesc('starts_at')
            ->get();

        $attemptsByTest = TestAttempt::where('tenant_id', $tenant->id)
            ->where('student_id', $student->id)
            ->orderByDesc('attempt_number')
            ->get()
            ->groupBy('online_test_id');

        return view('tenant.portal.tests_index', [
            'student' => $student,
            'tests' => $tests,
            'attemptsByTest' => $attemptsByTest,
        ]);
    }

    public function startOrResume(Request $request, OnlineTest $test, TestEvaluationService $evaluationService): RedirectResponse
    {
        $tenant = app('currentTenant');
        $student = $this->resolveAuthorizedStudent();
        $student->load('currentEnrollment');

        abort_unless($test->tenant_id === $tenant->id && $test->status === 'published', 403);

        $enrollment = $student->currentEnrollment;
        if ($enrollment) {
            abort_unless($enrollment->school_class_id === $test->school_class_id, 403);
            if ($test->section_id !== null) {
                abort_unless($enrollment->section_id === $test->section_id, 403);
            }
        }

        $inProgress = TestAttempt::where('tenant_id', $tenant->id)
            ->where('online_test_id', $test->id)
            ->where('student_id', $student->id)
            ->where('status', 'in_progress')
            ->first();

        if ($inProgress) {
            $inProgress = $evaluationService->enforceTimerIfExpired($inProgress);
            if (! $inProgress->isFinished()) {
                return redirect()->route('tenant.portal.student.tests.runner', ['test' => $test->id, 'attempt' => $inProgress->id]);
            }
        }

        if (now()->lt($test->starts_at) || now()->gt($test->ends_at)) {
            return back()->with('error', 'This test is outside its scheduled availability window.');
        }

        $attemptCount = TestAttempt::where('tenant_id', $tenant->id)
            ->where('online_test_id', $test->id)
            ->where('student_id', $student->id)
            ->count();

        if ($attemptCount >= $test->max_attempts) {
            return back()->with('error', 'You have used all allowed attempts for this test.');
        }

        $startedAt = now();
        $durationExpiry = $startedAt->copy()->addMinutes($test->duration_minutes);
        $expiresAt = $durationExpiry->lt($test->ends_at) ? $durationExpiry : $test->ends_at;

        $attempt = TestAttempt::create([
            'tenant_id' => $tenant->id,
            'online_test_id' => $test->id,
            'student_id' => $student->id,
            'attempt_number' => $attemptCount + 1,
            'started_at' => $startedAt,
            'expires_at' => $expiresAt,
            'status' => 'in_progress',
            'ip_address' => $request->ip(),
        ]);

        return redirect()->route('tenant.portal.student.tests.runner', ['test' => $test->id, 'attempt' => $attempt->id]);
    }

    public function runner(OnlineTest $test, TestAttempt $attempt, TestEvaluationService $evaluationService): View|RedirectResponse
    {
        $tenant = app('currentTenant');
        $student = $this->resolveAuthorizedStudent();

        abort_unless(
            $attempt->tenant_id === $tenant->id
            && $attempt->student_id === $student->id
            && $attempt->online_test_id === $test->id,
            403
        );

        $attempt = $evaluationService->enforceTimerIfExpired($attempt);
        if ($attempt->isFinished()) {
            return redirect()->route('tenant.portal.student.tests.result', $attempt->id);
        }

        $testQuestions = $test->testQuestions()->with('question')->get();
        if ($test->shuffle_questions) {
            $testQuestions = $testQuestions->shuffle();
        }

        $answers = $attempt->answers()->get()->keyBy('question_bank_id');

        return view('tenant.portal.test_runner', [
            'test' => $test,
            'attempt' => $attempt,
            'student' => $student,
            'testQuestions' => $testQuestions,
            'answers' => $answers,
            'remainingSeconds' => max(0, (int) now()->diffInSeconds($attempt->expires_at, false)),
        ]);
    }

    public function saveAnswer(Request $request, TestAttempt $attempt, TestEvaluationService $evaluationService): JsonResponse
    {
        $tenant = app('currentTenant');
        $student = $this->resolveAuthorizedStudent();

        abort_unless($attempt->tenant_id === $tenant->id && $attempt->student_id === $student->id, 403);

        $attempt = $evaluationService->enforceTimerIfExpired($attempt);
        if ($attempt->isFinished()) {
            return response()->json([
                'saved' => false,
                'status' => $attempt->status,
                'message' => 'Time expired. Attempt has been auto-submitted.',
                'redirect_url' => route('tenant.portal.student.tests.result', $attempt->id),
            ], 409);
        }

        $validated = $request->validate([
            'question_bank_id' => ['required', 'uuid'],
            'selected_options' => ['nullable', 'array'],
            'selected_options.*' => ['nullable', 'string', 'max:1000'],
            'text_answer' => ['nullable', 'string', 'max:20000'],
            'is_marked_for_review' => ['nullable', 'boolean'],
            'uploaded_file' => ['nullable', 'file', 'max:10240'],
        ]);

        $belongsToTest = $attempt->test->testQuestions()
            ->where('question_bank_id', $validated['question_bank_id'])
            ->exists();
        abort_unless($belongsToTest, 403, 'Question does not belong to this test.');

        $existing = TestAttemptAnswer::where('tenant_id', $tenant->id)
            ->where('test_attempt_id', $attempt->id)
            ->where('question_bank_id', $validated['question_bank_id'])
            ->first();

        $uploadedPath = $existing?->uploaded_file_path;
        if ($request->hasFile('uploaded_file')) {
            $uploadedPath = $request->file('uploaded_file')->store(
                "tenants/{$tenant->id}/test_uploads/{$attempt->id}",
                'local'
            );
        }

        $answer = TestAttemptAnswer::updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'test_attempt_id' => $attempt->id,
                'question_bank_id' => $validated['question_bank_id'],
            ],
            [
                'selected_options' => $validated['selected_options'] ?? null,
                'text_answer' => $validated['text_answer'] ?? null,
                'uploaded_file_path' => $uploadedPath,
                'is_marked_for_review' => $request->boolean('is_marked_for_review'),
            ]
        );

        return response()->json([
            'saved' => true,
            'question_bank_id' => $answer->question_bank_id,
            'is_marked_for_review' => $answer->is_marked_for_review,
        ]);
    }

    public function recordViolation(TestAttempt $attempt, TestEvaluationService $evaluationService): JsonResponse
    {
        $tenant = app('currentTenant');
        $student = $this->resolveAuthorizedStudent();

        abort_unless($attempt->tenant_id === $tenant->id && $attempt->student_id === $student->id, 403);

        $attempt = $evaluationService->recordViolation($attempt);

        return response()->json([
            'tab_switch_count' => $attempt->tab_switch_count,
            'status' => $attempt->status,
            'auto_submitted' => $attempt->status === 'auto_submitted_violation',
            'redirect_url' => $attempt->isFinished() ? route('tenant.portal.student.tests.result', $attempt->id) : null,
        ]);
    }

    public function submit(Request $request, TestAttempt $attempt, TestEvaluationService $evaluationService): RedirectResponse|JsonResponse
    {
        $tenant = app('currentTenant');
        $student = $this->resolveAuthorizedStudent();

        abort_unless($attempt->tenant_id === $tenant->id && $attempt->student_id === $student->id, 403);

        $attempt = $evaluationService->submitAttempt($attempt, 'submitted');

        if ($request->expectsJson()) {
            return response()->json([
                'status' => $attempt->status,
                'redirect_url' => route('tenant.portal.student.tests.result', $attempt->id),
            ]);
        }

        return redirect()->route('tenant.portal.student.tests.result', $attempt->id)
            ->with('success', 'Your test has been submitted.');
    }

    public function result(TestAttempt $attempt): View
    {
        $tenant = app('currentTenant');
        $student = $this->resolveAuthorizedStudent();

        abort_unless($attempt->tenant_id === $tenant->id && $attempt->student_id === $student->id, 403);

        $attempt->load(['test.subject', 'test.testQuestions.question', 'answers']);

        return view('tenant.portal.test_result', [
            'attempt' => $attempt,
            'test' => $attempt->test,
            'student' => $student,
            'answersByQuestion' => $attempt->answers->keyBy('question_bank_id'),
        ]);
    }
}
