<?php

namespace App\Services\Classroom;

use App\Models\OnlineTest;
use App\Models\QuestionBank;
use App\Models\TestAttempt;
use App\Models\TestAttemptAnswer;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class TestEvaluationService
{
    /**
     * Submit an attempt, enforce server-side timer, and auto-grade all objective questions.
     */
    public function submitAttempt(TestAttempt $attempt, string $submissionStatus = 'submitted'): TestAttempt
    {
        if ($attempt->isFinished()) {
            return $attempt;
        }

        return DB::transaction(function () use ($attempt, $submissionStatus) {
            $attempt->load(['test.testQuestions.question', 'answers']);
            $test = $attempt->test;

            // Server-side timer enforcement with 15-second grace period
            if ($submissionStatus === 'submitted' && $attempt->expires_at && now()->gt($attempt->expires_at->copy()->addSeconds(15))) {
                $submissionStatus = 'auto_submitted_timeout';
            }

            $existingAnswers = $attempt->answers->keyBy('question_bank_id');
            $hasSubjective = false;
            $totalScore = 0.0;

            foreach ($test->testQuestions as $tq) {
                $question = $tq->question;
                if (! $question) {
                    continue;
                }

                $answer = $existingAnswers->get($question->id);
                if (! $answer) {
                    $answer = new TestAttemptAnswer([
                        'tenant_id' => $attempt->tenant_id,
                        'test_attempt_id' => $attempt->id,
                        'question_bank_id' => $question->id,
                    ]);
                }

                if ($question->isObjective()) {
                    [$isCorrect, $marksAwarded] = $this->evaluateObjectiveAnswer(
                        $question,
                        $answer,
                        (float) $tq->marks,
                        (float) $tq->negative_marks
                    );

                    $answer->is_correct = $isCorrect;
                    $answer->marks_awarded = $marksAwarded;
                    $answer->save();

                    $totalScore += $marksAwarded;
                } else {
                    $hasSubjective = true;
                    if (! $answer->exists) {
                        $answer->save();
                    } elseif ($answer->marks_awarded !== null) {
                        $totalScore += (float) $answer->marks_awarded;
                    }
                }
            }

            $totalScore = round($totalScore, 2);
            $testTotalMarks = (float) $test->total_marks;
            $percentage = $testTotalMarks > 0 ? round(($totalScore / $testTotalMarks) * 100, 2) : 0.00;
            $isPassed = $totalScore >= (float) $test->passing_marks;

            $finalStatus = $submissionStatus;
            if (! $hasSubjective && $submissionStatus === 'submitted') {
                $finalStatus = 'evaluated';
            }

            $attempt->update([
                'submitted_at' => $attempt->submitted_at ?? now(),
                'status' => $finalStatus,
                'total_score' => $totalScore,
                'percentage' => $percentage,
                'is_passed' => $isPassed,
                'evaluated_at' => ! $hasSubjective ? now() : $attempt->evaluated_at,
            ]);

            return $attempt->fresh(['answers', 'test']);
        });
    }

    /**
     * Evaluate a single objective answer.
     *
     * @return array{0: bool, 1: float}
     */
    protected function evaluateObjectiveAnswer(
        QuestionBank $question,
        TestAttemptAnswer $answer,
        float $maxMarks,
        float $negativeMarks
    ): array {
        $correct = array_values((array) ($question->correct_answers ?? []));

        if ($question->question_type === 'fill_blank') {
            $text = trim((string) ($answer->text_answer ?? ''));
            if ($text === '') {
                return [false, 0.0];
            }

            $normalizedInput = mb_strtolower($text);
            foreach ($correct as $accepted) {
                if ($normalizedInput === mb_strtolower(trim((string) $accepted))) {
                    return [true, $maxMarks];
                }
            }

            return [false, -$negativeMarks];
        }

        $selected = array_values((array) ($answer->selected_options ?? []));
        if (empty($selected)) {
            return [false, 0.0];
        }

        if ($question->question_type === 'multiple_mcq') {
            $selectedSet = array_values(array_unique(array_map('strval', $selected)));
            $correctSet = array_values(array_unique(array_map('strval', $correct)));
            sort($selectedSet);
            sort($correctSet);

            if ($selectedSet === $correctSet && ! empty($correctSet)) {
                return [true, $maxMarks];
            }

            return [false, -$negativeMarks];
        }

        // single_mcq or true_false
        $selectedVal = trim((string) ($selected[0] ?? ''));
        $correctVal = trim((string) ($correct[0] ?? ''));

        if ($selectedVal !== '' && $selectedVal === $correctVal) {
            return [true, $maxMarks];
        }

        return [false, -$negativeMarks];
    }

    /**
     * Enforce server-side timer expiration when a student reloads or saves after expires_at + 15s grace.
     */
    public function enforceTimerIfExpired(TestAttempt $attempt): TestAttempt
    {
        if (
            $attempt->status === 'in_progress'
            && $attempt->expires_at
            && now()->gt($attempt->expires_at->copy()->addSeconds(15))
        ) {
            return $this->submitAttempt($attempt, 'auto_submitted_timeout');
        }

        return $attempt;
    }

    /**
     * Record a proctoring tab-switch violation and auto-submit if threshold is reached.
     */
    public function recordViolation(TestAttempt $attempt): TestAttempt
    {
        if ($attempt->isFinished()) {
            return $attempt;
        }

        $attempt->increment('tab_switch_count');
        $attempt->refresh();

        $test = $attempt->test;
        if ($test && $test->proctoring_enabled && $attempt->tab_switch_count >= $test->max_tab_switches) {
            return $this->submitAttempt($attempt, 'auto_submitted_violation');
        }

        return $attempt;
    }

    /**
     * Apply teacher manual grades for subjective/hybrid answers and finalize evaluation.
     *
     * @param  array<string, array{marks_awarded: float|int|string, teacher_remarks?: string|null}>  $grades
     */
    public function gradeAttempt(TestAttempt $attempt, array $grades, User $evaluator): TestAttempt
    {
        return DB::transaction(function () use ($attempt, $grades, $evaluator) {
            $attempt->load(['test.testQuestions.question', 'answers']);
            $test = $attempt->test;
            $answersByQuestion = $attempt->answers->keyBy('question_bank_id');

            $totalScore = 0.0;

            foreach ($test->testQuestions as $tq) {
                $question = $tq->question;
                if (! $question) {
                    continue;
                }

                $answer = $answersByQuestion->get($question->id);
                if (! $answer) {
                    $answer = TestAttemptAnswer::create([
                        'tenant_id' => $attempt->tenant_id,
                        'test_attempt_id' => $attempt->id,
                        'question_bank_id' => $question->id,
                        'marks_awarded' => 0.00,
                        'is_correct' => false,
                    ]);
                }

                if (array_key_exists($question->id, $grades)) {
                    $input = $grades[$question->id];
                    $rawMarks = (float) ($input['marks_awarded'] ?? 0);
                    $minMarks = -((float) $tq->negative_marks);
                    $maxMarks = (float) $tq->marks;
                    $clampedMarks = round(max($minMarks, min($maxMarks, $rawMarks)), 2);

                    $answer->marks_awarded = $clampedMarks;
                    $answer->is_correct = $clampedMarks > 0;
                    if (array_key_exists('teacher_remarks', $input)) {
                        $answer->teacher_remarks = $input['teacher_remarks'];
                    }
                    $answer->save();
                }

                $totalScore += (float) ($answer->marks_awarded ?? 0);
            }

            $totalScore = round($totalScore, 2);
            $testTotalMarks = (float) $test->total_marks;
            $percentage = $testTotalMarks > 0 ? round(($totalScore / $testTotalMarks) * 100, 2) : 0.00;
            $isPassed = $totalScore >= (float) $test->passing_marks;

            $attempt->update([
                'status' => 'evaluated',
                'total_score' => $totalScore,
                'percentage' => $percentage,
                'is_passed' => $isPassed,
                'evaluated_by' => $evaluator->id,
                'evaluated_at' => now(),
            ]);

            return $attempt->fresh(['answers', 'test', 'student']);
        });
    }

    /**
     * Compute per-question accuracy heatmap for a test across finished attempts.
     *
     * @return array<int, array{question_id: string, question_text: string, question_type: string, total_attempts: int, correct_count: int, accuracy_percent: float}>
     */
    public function questionAccuracyHeatmap(OnlineTest $test): array
    {
        $test->loadMissing(['testQuestions.question']);
        $finishedAttemptIds = $test->attempts()
            ->where('status', '!=', 'in_progress')
            ->pluck('id');

        $answersByQuestion = TestAttemptAnswer::whereIn('test_attempt_id', $finishedAttemptIds)
            ->get()
            ->groupBy('question_bank_id');

        $heatmap = [];
        foreach ($test->testQuestions as $tq) {
            $q = $tq->question;
            if (! $q) {
                continue;
            }

            $qAnswers = $answersByQuestion->get($q->id, collect());
            $total = $finishedAttemptIds->count();
            $correct = $qAnswers->where('is_correct', true)->count();
            $accuracy = $total > 0 ? round(($correct / $total) * 100, 1) : 0.0;

            $heatmap[] = [
                'question_id' => $q->id,
                'question_text' => $q->question_text,
                'question_type' => $q->question_type,
                'total_attempts' => $total,
                'correct_count' => $correct,
                'accuracy_percent' => $accuracy,
            ];
        }

        return $heatmap;
    }
}
