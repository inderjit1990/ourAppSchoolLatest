<?php

namespace App\Services\Academics;

use App\Models\AttendanceRecord;
use App\Models\Enrollment;
use App\Models\ExamMark;
use App\Models\ExamSubjectConfig;
use App\Models\ExamTerm;
use App\Models\GradingScale;
use App\Models\OnlineTest;
use App\Models\Section;
use App\Models\StudentTermResult;
use App\Models\TestAttempt;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReportCardService
{
    /**
     * Validate and save bulk marks for a specific ExamSubjectConfig.
     *
     * @param  array<int, array<string, mixed>>  $entries
     *
     * @throws ValidationException
     */
    public function saveBulkMarks(ExamSubjectConfig $config, array $entries, User $enteredBy): Collection
    {
        $errors = [];
        $prepared = [];

        foreach ($entries as $idx => $entry) {
            $studentId = $entry['student_id'] ?? null;
            if (! $studentId) {
                continue;
            }

            $attendanceStatus = $entry['attendance_status'] ?? 'present';
            if (! in_array($attendanceStatus, ['present', 'absent', 'medical_exempt'], true)) {
                $errors["marks.{$idx}.attendance_status"] = ['Invalid attendance status.'];
                continue;
            }

            if ($attendanceStatus !== 'present') {
                $theory = 0.00;
                $practical = 0.00;
            } else {
                $theory = (float) ($entry['theory_marks_obtained'] ?? 0);
                $practical = (float) ($entry['practical_marks_obtained'] ?? 0);

                if ($theory < 0 || $theory > (float) $config->max_theory_marks) {
                    $errors["marks.{$idx}.theory_marks_obtained"] = [
                        "Theory marks ({$theory}) cannot exceed {$config->max_theory_marks}.",
                    ];
                }

                if ($practical < 0 || $practical > (float) $config->max_practical_marks) {
                    $errors["marks.{$idx}.practical_marks_obtained"] = [
                        "Practical marks ({$practical}) cannot exceed {$config->max_practical_marks}.",
                    ];
                }
            }

            $prepared[] = [
                'student_id' => $studentId,
                'attendance_status' => $attendanceStatus,
                'theory_marks_obtained' => round($theory, 2),
                'practical_marks_obtained' => round($practical, 2),
                'total_marks_obtained' => round($theory + $practical, 2),
                'teacher_remark' => $entry['teacher_remark'] ?? null,
            ];
        }

        if (! empty($errors)) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($config, $prepared, $enteredBy) {
            $saved = collect();

            foreach ($prepared as $row) {
                $mark = ExamMark::updateOrCreate(
                    [
                        'exam_subject_config_id' => $config->id,
                        'student_id' => $row['student_id'],
                    ],
                    [
                        'tenant_id' => $config->tenant_id,
                        'theory_marks_obtained' => $row['theory_marks_obtained'],
                        'practical_marks_obtained' => $row['practical_marks_obtained'],
                        'total_marks_obtained' => $row['total_marks_obtained'],
                        'attendance_status' => $row['attendance_status'],
                        'teacher_remark' => $row['teacher_remark'],
                        'entered_by' => $enteredBy->id,
                    ]
                );
                $saved->push($mark);
            }

            return $saved;
        });
    }

    /**
     * Import evaluated OnlineTest scores into an ExamSubjectConfig.
     */
    public function syncFromOnlineTest(ExamSubjectConfig $config, OnlineTest $test, User $enteredBy): int
    {
        $attempts = TestAttempt::where('tenant_id', $config->tenant_id)
            ->where('online_test_id', $test->id)
            ->where('status', '!=', 'in_progress')
            ->orderByDesc('attempt_number')
            ->get()
            ->unique('student_id');

        $count = 0;
        $testTotal = (float) $test->total_marks;
        $configTheoryMax = (float) $config->max_theory_marks;

        foreach ($attempts as $attempt) {
            $raw = (float) ($attempt->total_score ?? 0);
            $scaled = ($testTotal > 0 && $testTotal !== $configTheoryMax)
                ? round(($raw / $testTotal) * $configTheoryMax, 2)
                : min($configTheoryMax, round($raw, 2));

            ExamMark::updateOrCreate(
                [
                    'exam_subject_config_id' => $config->id,
                    'student_id' => $attempt->student_id,
                ],
                [
                    'tenant_id' => $config->tenant_id,
                    'theory_marks_obtained' => max(0, $scaled),
                    'practical_marks_obtained' => 0.00,
                    'total_marks_obtained' => max(0, $scaled),
                    'attendance_status' => 'present',
                    'entered_by' => $enteredBy->id,
                ]
            );
            $count++;
        }

        return $count;
    }

    /**
     * Compile weighted term results, grades, attendance snapshots, and dense class ranks for a section.
     */
    public function compileTermResults(ExamTerm $term, string $sectionId): Collection
    {
        $term->load(['gradingScale.bands', 'exams.subjectConfigs.subject']);
        $section = Section::where('tenant_id', $term->tenant_id)->findOrFail($sectionId);

        $enrollments = Enrollment::where('tenant_id', $term->tenant_id)
            ->where('academic_year_id', $term->academic_year_id)
            ->where('section_id', $section->id)
            ->where('status', 'active')
            ->with('student')
            ->get();

        $exams = $term->exams;
        $configsByExam = [];
        $subjectIds = collect();

        foreach ($exams as $exam) {
            $configs = $exam->subjectConfigs
                ->where('school_class_id', $section->school_class_id)
                ->keyBy('subject_id');
            $configsByExam[$exam->id] = $configs;
            $subjectIds = $subjectIds->merge($configs->keys());
        }
        $subjectIds = $subjectIds->unique()->values();

        $allConfigIds = collect($configsByExam)->flatMap(fn ($c) => $c->pluck('id'))->all();
        $marksByConfigStudent = ExamMark::where('tenant_id', $term->tenant_id)
            ->whereIn('exam_subject_config_id', $allConfigIds)
            ->get()
            ->keyBy(fn (ExamMark $m) => $m->exam_subject_config_id . ':' . $m->student_id);

        // Attendance counts per student in this academic year & section
        $studentIds = $enrollments->pluck('student_id')->all();
        $attendanceRecords = AttendanceRecord::where('tenant_id', $term->tenant_id)
            ->whereIn('student_id', $studentIds)
            ->whereHas('session', function ($q) use ($term, $section) {
                $q->where('academic_year_id', $term->academic_year_id)
                    ->where('section_id', $section->id);
            })
            ->get()
            ->groupBy('student_id');

        $compiledRows = [];

        foreach ($enrollments as $enrollment) {
            $studentId = $enrollment->student_id;
            $totalWeightedMax = 0.0;
            $totalWeightedObtained = 0.0;
            $failedSubjects = 0;

            foreach ($subjectIds as $subjectId) {
                $weightSum = 0.0;
                $weightedObtainedSum = 0.0;
                $weightedPassingSum = 0.0;

                foreach ($exams as $exam) {
                    $config = $configsByExam[$exam->id]->get($subjectId);
                    if (! $config || (float) $config->total_max_marks <= 0) {
                        continue;
                    }

                    $weight = (float) $exam->weightage_percentage;
                    $mark = $marksByConfigStudent->get($config->id . ':' . $studentId);
                    $obtained = $mark ? (float) $mark->total_marks_obtained : 0.0;

                    $weightedObtainedSum += ($obtained / (float) $config->total_max_marks) * $weight;
                    $weightedPassingSum += ((float) $config->passing_marks / (float) $config->total_max_marks) * $weight;
                    $weightSum += $weight;
                }

                if ($weightSum <= 0) {
                    continue;
                }

                $totalWeightedMax += $weightSum;
                $totalWeightedObtained += $weightedObtainedSum;

                if ($weightedObtainedSum + 0.0001 < $weightedPassingSum) {
                    $failedSubjects++;
                }
            }

            $overallPct = $totalWeightedMax > 0
                ? round(($totalWeightedObtained / $totalWeightedMax) * 100, 2)
                : 0.00;

            $band = $this->resolveBand($term->gradingScale, $overallPct);
            $resultStatus = $failedSubjects === 0 ? 'pass' : ($failedSubjects === 1 ? 'compartment' : 'fail');

            $stuAttendance = $attendanceRecords->get($studentId, collect());
            $totalDays = $stuAttendance->count();
            $presentDays = $stuAttendance->whereIn('status', ['present', 'late'])->count();

            $compiledRows[] = [
                'student_id' => $studentId,
                'total_max_marks' => round($totalWeightedMax, 2),
                'total_obtained_marks' => round($totalWeightedObtained, 2),
                'overall_percentage' => $overallPct,
                'overall_grade' => $band?->grade_label ?? 'N/A',
                'gpa' => $band?->grade_point,
                'attendance_days_present' => $presentDays,
                'attendance_total_days' => $totalDays,
                'result_status' => $resultStatus,
                'class_rank' => null,
            ];
        }

        // Dense ranking (1, 2, 2, 3...) across passing students sorted by overall_percentage desc
        $passPercentages = collect($compiledRows)
            ->where('result_status', 'pass')
            ->pluck('overall_percentage')
            ->unique()
            ->sortDesc()
            ->values();

        foreach ($compiledRows as &$row) {
            if ($row['result_status'] === 'pass') {
                $rankIndex = $passPercentages->search($row['overall_percentage']);
                $row['class_rank'] = $rankIndex !== false ? ($rankIndex + 1) : null;
            }
        }
        unset($row);

        return DB::transaction(function () use ($term, $section, $compiledRows) {
            $results = collect();
            foreach ($compiledRows as $row) {
                $res = StudentTermResult::updateOrCreate(
                    [
                        'exam_term_id' => $term->id,
                        'student_id' => $row['student_id'],
                    ],
                    [
                        'tenant_id' => $term->tenant_id,
                        'section_id' => $section->id,
                        'total_max_marks' => $row['total_max_marks'],
                        'total_obtained_marks' => $row['total_obtained_marks'],
                        'overall_percentage' => $row['overall_percentage'],
                        'overall_grade' => $row['overall_grade'],
                        'gpa' => $row['gpa'],
                        'class_rank' => $row['class_rank'],
                        'attendance_days_present' => $row['attendance_days_present'],
                        'attendance_total_days' => $row['attendance_total_days'],
                        'result_status' => $row['result_status'],
                        'compiled_at' => now(),
                    ]
                );
                $results->push($res);
            }

            return $results;
        });
    }

    public function resolveBand(?GradingScale $scale, float $percentage): mixed
    {
        if (! $scale) {
            return null;
        }

        return $scale->bands
            ->sortByDesc('min_percentage')
            ->first(fn ($b) => $percentage >= (float) $b->min_percentage && $percentage <= (float) $b->max_percentage);
    }

    /**
     * Build subject-wise breakdown and metadata for PDF Report Card rendering.
     */
    public function buildReportCardData(StudentTermResult $result): array
    {
        $result->load([
            'tenant',
            'term.academicYear',
            'term.gradingScale.bands',
            'term.exams.subjectConfigs.subject',
            'student.currentEnrollment.schoolClass',
            'student.currentEnrollment.section',
            'section.schoolClass',
        ]);

        $term = $result->term;
        $classId = $result->section?->school_class_id ?? $result->student?->currentEnrollment?->school_class_id;

        $subjectRows = [];
        $allSubjectConfigs = collect();
        foreach ($term->exams as $exam) {
            foreach ($exam->subjectConfigs->where('school_class_id', $classId) as $cfg) {
                $allSubjectConfigs->push(['exam' => $exam, 'config' => $cfg]);
            }
        }

        $marks = ExamMark::where('tenant_id', $result->tenant_id)
            ->where('student_id', $result->student_id)
            ->whereIn('exam_subject_config_id', $allSubjectConfigs->pluck('config.id')->all())
            ->get()
            ->keyBy('exam_subject_config_id');

        $bySubject = $allSubjectConfigs->groupBy(fn ($item) => $item['config']->subject_id);

        foreach ($bySubject as $items) {
            $subject = $items->first()['config']->subject;
            $theorySum = 0.0;
            $practicalSum = 0.0;
            $weightedMax = 0.0;
            $weightedObtained = 0.0;
            $remarks = [];

            foreach ($items as $item) {
                $exam = $item['exam'];
                $cfg = $item['config'];
                $mark = $marks->get($cfg->id);

                $theorySum += (float) ($mark?->theory_marks_obtained ?? 0);
                $practicalSum += (float) ($mark?->practical_marks_obtained ?? 0);
                $obtained = (float) ($mark?->total_marks_obtained ?? 0);

                if ((float) $cfg->total_max_marks > 0) {
                    $weight = (float) $exam->weightage_percentage;
                    $weightedMax += $weight;
                    $weightedObtained += ($obtained / (float) $cfg->total_max_marks) * $weight;
                }

                if (! empty($mark?->teacher_remark)) {
                    $remarks[] = $mark->teacher_remark;
                }
            }

            $pct = $weightedMax > 0 ? round(($weightedObtained / $weightedMax) * 100, 2) : 0.00;
            $band = $this->resolveBand($term->gradingScale, $pct);

            $subjectRows[] = [
                'subject_name' => $subject?->name ?? 'Subject',
                'subject_code' => $subject?->code ?? '',
                'theory_obtained' => round($theorySum, 2),
                'practical_obtained' => round($practicalSum, 2),
                'weighted_obtained' => round($weightedObtained, 2),
                'weighted_max' => round($weightedMax, 2),
                'percentage' => $pct,
                'grade' => $band?->grade_label ?? 'N/A',
                'remark' => ! empty($remarks) ? implode('; ', $remarks) : ($band?->remark ?? ''),
            ];
        }

        return [
            'result' => $result,
            'tenant' => $result->tenant,
            'term' => $term,
            'student' => $result->student,
            'section' => $result->section,
            'subjectRows' => $subjectRows,
            'bands' => $term->gradingScale?->bands ?? collect(),
        ];
    }
}
