<?php

namespace App\Services\Academics;

use App\Models\AcademicYear;
use App\Models\SectionSubjectTeacher;
use App\Models\TeacherLeave;
use App\Models\TeacherSubstitution;
use App\Models\TeacherWorkload;
use App\Models\TimetablePeriod;
use App\Models\TimetableSlot;
use App\Models\User;
use App\Notifications\TeacherSubstitutionAssignedNotification;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TimetableSubstitutionService
{
    /**
     * Save or update a weekly timetable slot with strict section and teacher conflict checks.
     * Supports nullable teacher_id for vacant/unassigned slots.
     *
     * @throws ValidationException
     */
    public function saveSlot(string $tenantId, array $data, ?string $ignoreSlotId = null): TimetableSlot
    {
        $sectionConflict = TimetableSlot::where('tenant_id', $tenantId)
            ->where('academic_year_id', $data['academic_year_id'])
            ->where('section_id', $data['section_id'])
            ->where('day_of_week', $data['day_of_week'])
            ->where('timetable_period_id', $data['timetable_period_id'])
            ->when($ignoreSlotId, fn ($q) => $q->where('id', '!=', $ignoreSlotId))
            ->exists();

        if ($sectionConflict) {
            throw ValidationException::withMessages([
                'section_id' => 'This section already has a subject scheduled in the selected period.',
            ]);
        }

        $teacherId = ! empty($data['teacher_id']) ? $data['teacher_id'] : null;

        if ($teacherId !== null) {
            $teacherConflict = TimetableSlot::where('tenant_id', $tenantId)
                ->where('academic_year_id', $data['academic_year_id'])
                ->where('teacher_id', $teacherId)
                ->where('day_of_week', $data['day_of_week'])
                ->where('timetable_period_id', $data['timetable_period_id'])
                ->when($ignoreSlotId, fn ($q) => $q->where('id', '!=', $ignoreSlotId))
                ->exists();

            if ($teacherConflict) {
                throw ValidationException::withMessages([
                    'teacher_id' => 'The selected teacher is already scheduled to teach another section in this period.',
                ]);
            }
        }

        $attributes = [
            'tenant_id' => $tenantId,
            'academic_year_id' => $data['academic_year_id'],
            'school_class_id' => $data['school_class_id'],
            'section_id' => $data['section_id'],
            'day_of_week' => (int) $data['day_of_week'],
            'timetable_period_id' => $data['timetable_period_id'],
            'subject_id' => $data['subject_id'],
            'teacher_id' => $teacherId,
            'room_number' => $data['room_number'] ?? null,
        ];

        if ($ignoreSlotId) {
            $slot = TimetableSlot::where('tenant_id', $tenantId)->findOrFail($ignoreSlotId);
            $slot->update($attributes);

            return $slot->fresh();
        }

        return TimetableSlot::create($attributes);
    }

    /**
     * Determine whether an approved TeacherLeave covers a specific TimetablePeriod.
     */
    public function isLeaveCoveringPeriod(TeacherLeave $leave, TimetablePeriod $period, Collection $orderedNonBreakPeriods): bool
    {
        $type = $leave->leave_type ?? 'full_day';
        if ($type === 'full_day') {
            return true;
        }

        $total = $orderedNonBreakPeriods->count();
        if ($total === 0) {
            return true;
        }

        $index = $orderedNonBreakPeriods->search(fn (TimetablePeriod $p) => $p->id === $period->id);
        if ($index === false) {
            return true;
        }

        $firstHalfCount = (int) ceil($total / 2);

        if ($type === 'first_half') {
            return $index < $firstHalfCount;
        }

        if ($type === 'second_half') {
            return $index >= $firstHalfCount;
        }

        return true;
    }

    /**
     * Find available teachers for a specific date & period, excluding teachers on leave (respecting half-day)
     * or already busy, and ranking by daily quota headroom, subject fit, class fit, and lowest daily workload.
     */
    public function findAvailableTeachers(
        string $tenantId,
        CarbonInterface|string $date,
        string $timetablePeriodId,
        ?string $subjectId = null,
        ?string $schoolClassId = null,
        ?string $academicYearId = null
    ): Collection {
        $dateObj = $date instanceof CarbonInterface ? $date->copy() : Carbon::parse($date);
        $dateString = $dateObj->toDateString();
        $dayOfWeek = $dateObj->dayOfWeekIso;

        if (! $academicYearId) {
            $academicYearId = AcademicYear::where('tenant_id', $tenantId)
                ->where('is_current', true)
                ->value('id');
        }

        $teachers = User::where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->where(function ($q) {
                $q->where('role', 'teacher')
                    ->orWhereHas('roles', fn ($r) => $r->where('slug', 'teacher'));
            })
            ->orderBy('name')
            ->get();

        $nonBreakPeriods = TimetablePeriod::where('tenant_id', $tenantId)
            ->where('is_break', false)
            ->orderBy('period_number')
            ->get()
            ->values();
        $targetPeriod = $nonBreakPeriods->firstWhere('id', $timetablePeriodId);

        // 1. Teachers on approved leave covering $targetPeriod on $date
        $leaves = TeacherLeave::where('tenant_id', $tenantId)
            ->whereDate('leave_date', $dateString)
            ->where('status', 'approved')
            ->get();

        $absentTeacherIds = $leaves->filter(function (TeacherLeave $leave) use ($targetPeriod, $nonBreakPeriods) {
            if (! $targetPeriod) {
                return true;
            }

            return $this->isLeaveCoveringPeriod($leave, $targetPeriod, $nonBreakPeriods);
        })->pluck('teacher_id')->all();

        // 2. Teachers busy in a regular TimetableSlot for that day_of_week & period
        $busyInSlotTeacherIds = TimetableSlot::where('tenant_id', $tenantId)
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->where('day_of_week', $dayOfWeek)
            ->where('timetable_period_id', $timetablePeriodId)
            ->whereNotNull('teacher_id')
            ->pluck('teacher_id')
            ->all();

        // 3. Teachers already assigned a substitution for that date & period
        $busyInSubTeacherIds = TeacherSubstitution::where('tenant_id', $tenantId)
            ->whereDate('substitution_date', $dateString)
            ->whereHas('slot', fn ($q) => $q->where('timetable_period_id', $timetablePeriodId))
            ->pluck('substitute_teacher_id')
            ->all();

        $excludedIds = array_unique(array_merge($absentTeacherIds, $busyInSlotTeacherIds, $busyInSubTeacherIds));

        $available = $teachers->reject(fn (User $t) => in_array($t->id, $excludedIds, true))->values();

        if ($available->isEmpty()) {
            return $available;
        }

        $availableIds = $available->pluck('id')->all();

        $workloads = TeacherWorkload::where('tenant_id', $tenantId)
            ->whereIn('teacher_id', $availableIds)
            ->get()
            ->keyBy('teacher_id');

        $subjectQualifiedIds = collect();
        $classQualifiedIds = collect();

        if ($subjectId) {
            $sstSubject = SectionSubjectTeacher::where('tenant_id', $tenantId)
                ->where('subject_id', $subjectId)
                ->whereIn('teacher_id', $availableIds)
                ->pluck('teacher_id');
            $slotSubject = TimetableSlot::where('tenant_id', $tenantId)
                ->where('subject_id', $subjectId)
                ->whereIn('teacher_id', $availableIds)
                ->pluck('teacher_id');
            $workloadSubject = $workloads->filter(function (TeacherWorkload $w) use ($subjectId) {
                return in_array($subjectId, (array) ($w->qualified_subject_ids ?? []), true);
            })->keys();

            $subjectQualifiedIds = $sstSubject->merge($slotSubject)->merge($workloadSubject)->unique();
        }

        if ($schoolClassId) {
            $sstClass = SectionSubjectTeacher::where('tenant_id', $tenantId)
                ->where('school_class_id', $schoolClassId)
                ->whereIn('teacher_id', $availableIds)
                ->pluck('teacher_id');
            $slotClass = TimetableSlot::where('tenant_id', $tenantId)
                ->where('school_class_id', $schoolClassId)
                ->whereIn('teacher_id', $availableIds)
                ->pluck('teacher_id');
            $classQualifiedIds = $sstClass->merge($slotClass)->unique();
        }

        $regularCounts = TimetableSlot::where('tenant_id', $tenantId)
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->where('day_of_week', $dayOfWeek)
            ->whereIn('teacher_id', $availableIds)
            ->selectRaw('teacher_id, COUNT(*) as total')
            ->groupBy('teacher_id')
            ->pluck('total', 'teacher_id');

        $subCounts = TeacherSubstitution::where('tenant_id', $tenantId)
            ->whereDate('substitution_date', $dateString)
            ->whereIn('substitute_teacher_id', $availableIds)
            ->selectRaw('substitute_teacher_id, COUNT(*) as total')
            ->groupBy('substitute_teacher_id')
            ->pluck('total', 'substitute_teacher_id');

        return $available->map(function (User $teacher) use ($subjectQualifiedIds, $classQualifiedIds, $regularCounts, $subCounts, $workloads) {
            $wl = $workloads->get($teacher->id);
            $maxPerDay = $wl?->max_periods_per_day ?? 6;
            $dailyLoad = (int) ($regularCounts->get($teacher->id, 0)) + (int) ($subCounts->get($teacher->id, 0));

            $teacher->same_subject = $subjectQualifiedIds->contains($teacher->id);
            $teacher->same_class = $classQualifiedIds->contains($teacher->id);
            $teacher->daily_load = $dailyLoad;
            $teacher->max_periods_per_day = $maxPerDay;
            $teacher->at_daily_limit = $dailyLoad >= $maxPerDay;

            return $teacher;
        })->sort(function (User $a, User $b) {
            if ($a->at_daily_limit !== $b->at_daily_limit) {
                return $a->at_daily_limit ? 1 : -1;
            }
            if ($a->same_subject !== $b->same_subject) {
                return $a->same_subject ? -1 : 1;
            }
            if ($a->same_class !== $b->same_class) {
                return $a->same_class ? -1 : 1;
            }
            if ($a->daily_load !== $b->daily_load) {
                return $a->daily_load <=> $b->daily_load;
            }

            return strcmp($a->name, $b->name);
        })->values();
    }

    /**
     * Build uncovered slots for absent teachers on a date (respecting half-day leaves) with 1-click auto-suggestions.
     *
     * @return array<int, array{slot: TimetableSlot, existing_substitution: ?TeacherSubstitution, suggested_teacher: ?User, available_teachers: Collection}>
     */
    public function autoSuggestSubstitutions(string $tenantId, CarbonInterface|string $date): array
    {
        $dateObj = $date instanceof CarbonInterface ? $date->copy() : Carbon::parse($date);
        $dateString = $dateObj->toDateString();
        $dayOfWeek = $dateObj->dayOfWeekIso;

        $leaves = TeacherLeave::where('tenant_id', $tenantId)
            ->whereDate('leave_date', $dateString)
            ->where('status', 'approved')
            ->get()
            ->groupBy('teacher_id');

        if ($leaves->isEmpty()) {
            return [];
        }

        $nonBreakPeriods = TimetablePeriod::where('tenant_id', $tenantId)
            ->where('is_break', false)
            ->orderBy('period_number')
            ->get()
            ->values();

        $slots = TimetableSlot::where('tenant_id', $tenantId)
            ->where('day_of_week', $dayOfWeek)
            ->whereIn('teacher_id', $leaves->keys())
            ->with(['schoolClass', 'section', 'period', 'subject', 'teacher'])
            ->get()
            ->filter(function (TimetableSlot $slot) use ($leaves, $nonBreakPeriods) {
                $teacherLeaves = $leaves->get($slot->teacher_id, collect());
                $period = $slot->period;
                if (! $period) {
                    return false;
                }

                return $teacherLeaves->contains(fn (TeacherLeave $l) => $this->isLeaveCoveringPeriod($l, $period, $nonBreakPeriods));
            })
            ->sortBy(fn (TimetableSlot $s) => $s->period?->period_number ?? 0)
            ->values();

        $existingSubs = TeacherSubstitution::where('tenant_id', $tenantId)
            ->whereDate('substitution_date', $dateString)
            ->with('substituteTeacher')
            ->get()
            ->keyBy('timetable_slot_id');

        $alreadySuggestedInPeriod = [];
        $results = [];

        foreach ($slots as $slot) {
            $existing = $existingSubs->get($slot->id);
            $available = $this->findAvailableTeachers(
                $tenantId,
                $dateObj,
                $slot->timetable_period_id,
                $slot->subject_id,
                $slot->school_class_id,
                $slot->academic_year_id
            );

            $periodKey = $slot->timetable_period_id;
            $takenInPeriod = $alreadySuggestedInPeriod[$periodKey] ?? [];
            $suggested = $available->first(fn (User $t) => ! in_array($t->id, $takenInPeriod, true));

            if ($suggested && ! $existing) {
                $alreadySuggestedInPeriod[$periodKey][] = $suggested->id;
            }

            $results[] = [
                'slot' => $slot,
                'existing_substitution' => $existing,
                'suggested_teacher' => $existing?->substituteTeacher ?? $suggested,
                'available_teachers' => $available,
            ];
        }

        return $results;
    }

    /**
     * Save confirmed daily proxy assignments and notify substitute teachers.
     */
    public function publishSubstitutions(string $tenantId, string $date, array $assignments, User $assignedBy): Collection
    {
        $dateString = Carbon::parse($date)->toDateString();

        return DB::transaction(function () use ($tenantId, $dateString, $assignments, $assignedBy) {
            $saved = collect();

            foreach ($assignments as $item) {
                if (empty($item['timetable_slot_id']) || empty($item['substitute_teacher_id'])) {
                    continue;
                }

                $slot = TimetableSlot::where('tenant_id', $tenantId)
                    ->with(['schoolClass', 'section', 'period', 'subject'])
                    ->findOrFail($item['timetable_slot_id']);

                $substitution = TeacherSubstitution::updateOrCreate(
                    [
                        'tenant_id' => $tenantId,
                        'timetable_slot_id' => $slot->id,
                        'substitution_date' => $dateString,
                    ],
                    [
                        'absent_teacher_id' => $slot->teacher_id,
                        'substitute_teacher_id' => $item['substitute_teacher_id'],
                        'assigned_by' => $assignedBy->id,
                        'notes' => $item['notes'] ?? null,
                    ]
                );

                $substitution->load(['slot.schoolClass', 'slot.section', 'slot.period', 'slot.subject', 'absentTeacher', 'substituteTeacher']);
                $substitution->substituteTeacher?->notify(new TeacherSubstitutionAssignedNotification($substitution));

                $saved->push($substitution);
            }

            return $saved;
        });
    }

    /**
     * Get today's effective schedule for a teacher (regular periods + assigned proxy periods).
     */
    public function getDailyScheduleForTeacher(string $tenantId, User $teacher, CarbonInterface|string $date): Collection
    {
        $dateObj = $date instanceof CarbonInterface ? $date->copy() : Carbon::parse($date);
        $dateString = $dateObj->toDateString();
        $dayOfWeek = $dateObj->dayOfWeekIso;

        $regularSlots = TimetableSlot::where('tenant_id', $tenantId)
            ->where('day_of_week', $dayOfWeek)
            ->where('teacher_id', $teacher->id)
            ->with(['schoolClass', 'section', 'period', 'subject'])
            ->get();

        $substitutionsOut = TeacherSubstitution::where('tenant_id', $tenantId)
            ->whereDate('substitution_date', $dateString)
            ->whereIn('timetable_slot_id', $regularSlots->pluck('id'))
            ->with('substituteTeacher')
            ->get()
            ->keyBy('timetable_slot_id');

        $proxyAssignments = TeacherSubstitution::where('tenant_id', $tenantId)
            ->whereDate('substitution_date', $dateString)
            ->where('substitute_teacher_id', $teacher->id)
            ->with(['slot.schoolClass', 'slot.section', 'slot.period', 'slot.subject', 'absentTeacher'])
            ->get();

        $schedule = collect();

        foreach ($regularSlots as $slot) {
            $subOut = $substitutionsOut->get($slot->id);
            $schedule->push((object) [
                'period' => $slot->period,
                'slot' => $slot,
                'is_proxy' => false,
                'is_substituted_out' => (bool) $subOut,
                'substitute_teacher' => $subOut?->substituteTeacher,
                'absent_teacher' => null,
            ]);
        }

        foreach ($proxyAssignments as $proxy) {
            if (! $proxy->slot) {
                continue;
            }
            $schedule->push((object) [
                'period' => $proxy->slot->period,
                'slot' => $proxy->slot,
                'is_proxy' => true,
                'is_substituted_out' => false,
                'substitute_teacher' => $teacher,
                'absent_teacher' => $proxy->absentTeacher,
            ]);
        }

        return $schedule->sortBy(fn ($item) => $item->period?->period_number ?? 0)->values();
    }

    /**
     * Get today's effective schedule for a class section, overlaying active proxy teachers without altering master TimetableSlot.
     */
    public function getDailyScheduleForSection(string $tenantId, string $sectionId, CarbonInterface|string $date, ?string $academicYearId = null): Collection
    {
        $dateObj = $date instanceof CarbonInterface ? $date->copy() : Carbon::parse($date);
        $dateString = $dateObj->toDateString();
        $dayOfWeek = $dateObj->dayOfWeekIso;

        $slots = TimetableSlot::where('tenant_id', $tenantId)
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->where('section_id', $sectionId)
            ->where('day_of_week', $dayOfWeek)
            ->with(['period', 'subject', 'teacher', 'schoolClass', 'section'])
            ->get()
            ->sortBy(fn (TimetableSlot $s) => $s->period?->period_number ?? 0)
            ->values();

        $substitutions = TeacherSubstitution::where('tenant_id', $tenantId)
            ->whereDate('substitution_date', $dateString)
            ->whereIn('timetable_slot_id', $slots->pluck('id'))
            ->with(['substituteTeacher', 'absentTeacher'])
            ->get()
            ->keyBy('timetable_slot_id');

        return $slots->map(function (TimetableSlot $slot) use ($substitutions) {
            $sub = $substitutions->get($slot->id);

            return (object) [
                'period' => $slot->period,
                'slot' => $slot,
                'is_substituted' => (bool) $sub,
                'effective_teacher' => $sub?->substituteTeacher ?? $slot->teacher,
                'regular_teacher' => $slot->teacher,
                'substitution' => $sub,
            ];
        });
    }

    /**
     * Build the Live Teacher Master Status Matrix for a given date.
     *
     * @return array{
     *     date: string,
     *     periods: Collection,
     *     rows: array<int, array<string, mixed>>,
     *     unassigned_slots: Collection,
     *     unassigned_teachers: Collection,
     *     kpis: array{total_teachers: int, unassigned_teachers_count: int, unassigned_slots_count: int, teachers_on_leave_today: int}
     * }
     */
    public function getTeacherDailyMatrix(string $tenantId, CarbonInterface|string $date, ?string $academicYearId = null): array
    {
        $dateObj = $date instanceof CarbonInterface ? $date->copy() : Carbon::parse($date);
        $dateString = $dateObj->toDateString();
        $dayOfWeek = $dateObj->dayOfWeekIso;

        if (! $academicYearId) {
            $academicYearId = AcademicYear::where('tenant_id', $tenantId)
                ->where('is_current', true)
                ->value('id');
        }

        $periods = TimetablePeriod::where('tenant_id', $tenantId)
            ->where('is_break', false)
            ->orderBy('period_number')
            ->get()
            ->values();

        $teachers = User::where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->where(function ($q) {
                $q->where('role', 'teacher')
                    ->orWhereHas('roles', fn ($r) => $r->where('slug', 'teacher'));
            })
            ->orderBy('name')
            ->get();

        $workloads = TeacherWorkload::where('tenant_id', $tenantId)
            ->get()
            ->keyBy('teacher_id');

        $leavesByTeacher = TeacherLeave::where('tenant_id', $tenantId)
            ->whereDate('leave_date', $dateString)
            ->where('status', 'approved')
            ->get()
            ->groupBy('teacher_id');

        $todaySlotsByTeacher = TimetableSlot::where('tenant_id', $tenantId)
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->where('day_of_week', $dayOfWeek)
            ->whereNotNull('teacher_id')
            ->with(['schoolClass', 'section', 'subject', 'period'])
            ->get()
            ->groupBy('teacher_id');

        $weeklyCounts = TimetableSlot::where('tenant_id', $tenantId)
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->whereNotNull('teacher_id')
            ->selectRaw('teacher_id, COUNT(*) as total')
            ->groupBy('teacher_id')
            ->pluck('total', 'teacher_id');

        $proxySubsByTeacher = TeacherSubstitution::where('tenant_id', $tenantId)
            ->whereDate('substitution_date', $dateString)
            ->with(['slot.schoolClass', 'slot.section', 'slot.subject', 'slot.period', 'absentTeacher'])
            ->get()
            ->groupBy('substitute_teacher_id');

        $unassignedSlots = TimetableSlot::where('tenant_id', $tenantId)
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->whereNull('teacher_id')
            ->with(['schoolClass', 'section', 'subject', 'period'])
            ->orderBy('day_of_week')
            ->get();

        $rows = [];
        $unassignedTeachers = collect();

        foreach ($teachers as $teacher) {
            $wl = $workloads->get($teacher->id);
            $maxPerDay = $wl?->max_periods_per_day ?? 6;
            $maxPerWeek = $wl?->max_periods_per_week ?? 30;
            $weeklyAssigned = (int) ($weeklyCounts->get($teacher->id, 0));

            $teacherLeaves = $leavesByTeacher->get($teacher->id, collect());
            $teacherSlots = $todaySlotsByTeacher->get($teacher->id, collect())->keyBy('timetable_period_id');
            $teacherProxies = $proxySubsByTeacher->get($teacher->id, collect())->keyBy(fn (TeacherSubstitution $s) => $s->slot?->timetable_period_id);

            $cells = [];
            $assignedToday = 0;
            $freeToday = 0;

            foreach ($periods as $period) {
                $onLeave = $teacherLeaves->contains(fn (TeacherLeave $l) => $this->isLeaveCoveringPeriod($l, $period, $periods));

                if ($onLeave) {
                    $cells[$period->id] = [
                        'status' => 'on_leave',
                        'label' => 'ON LEAVE',
                        'slot' => $teacherSlots->get($period->id),
                        'substitution' => null,
                    ];
                    continue;
                }

                $proxy = $teacherProxies->get($period->id);
                if ($proxy && $proxy->slot) {
                    $assignedToday++;
                    $cells[$period->id] = [
                        'status' => 'proxy_covering',
                        'label' => 'PROXY',
                        'slot' => $proxy->slot,
                        'substitution' => $proxy,
                    ];
                    continue;
                }

                $slot = $teacherSlots->get($period->id);
                if ($slot) {
                    $assignedToday++;
                    $cells[$period->id] = [
                        'status' => 'assigned',
                        'label' => trim(($slot->schoolClass?->name ?? '') . '-' . ($slot->section?->name ?? '')),
                        'slot' => $slot,
                        'substitution' => null,
                    ];
                    continue;
                }

                $freeToday++;
                $cells[$period->id] = [
                    'status' => 'free',
                    'label' => 'FREE',
                    'slot' => null,
                    'substitution' => null,
                ];
            }

            if ($weeklyAssigned === 0) {
                $unassignedTeachers->push($teacher);
            }

            $rows[] = [
                'teacher' => $teacher,
                'workload' => $wl,
                'cells' => $cells,
                'assigned_periods_today' => $assignedToday,
                'max_periods_per_day' => $maxPerDay,
                'weekly_assigned_periods' => $weeklyAssigned,
                'max_periods_per_week' => $maxPerWeek,
                'free_periods_today' => $freeToday,
                'is_unassigned_teacher' => $weeklyAssigned === 0,
                'is_on_leave_today' => $teacherLeaves->isNotEmpty(),
            ];
        }

        return [
            'date' => $dateString,
            'periods' => $periods,
            'rows' => $rows,
            'unassigned_slots' => $unassignedSlots,
            'unassigned_teachers' => $unassignedTeachers,
            'kpis' => [
                'total_teachers' => $teachers->count(),
                'unassigned_teachers_count' => $unassignedTeachers->count(),
                'unassigned_slots_count' => $unassignedSlots->count(),
                'teachers_on_leave_today' => $leavesByTeacher->count(),
            ],
        ];
    }
}
