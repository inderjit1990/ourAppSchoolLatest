<?php

namespace App\Services\Academics;

use App\Models\AuditLog;
use App\Models\ClassSubjectAllocation;
use App\Models\Section;
use App\Models\SectionSubjectTeacher;
use App\Models\TeacherWorkload;
use App\Models\Tenant;
use App\Models\TimetablePeriod;
use App\Models\TimetableSlot;
use Illuminate\Support\Facades\DB;

class AutoTimetableGeneratorService
{
    /**
     * Automatically generate a conflict-free weekly timetable for a section, class, or whole school.
     *
     * @param  array<int, int>  $workingDays
     * @return array{created_count: int, assigned_count: int, unassigned_count: int, conflicts: array<int, string>}
     */
    public function generateForScope(
        Tenant $tenant,
        string $academicYearId,
        ?string $sectionId = null,
        array $workingDays = [1, 2, 3, 4, 5, 6],
        bool $overwriteExisting = false,
        ?string $schoolClassId = null
    ): array {
        $workingDays = array_values(array_unique(array_map('intval', $workingDays)));
        sort($workingDays);

        return DB::transaction(function () use ($tenant, $academicYearId, $sectionId, $workingDays, $overwriteExisting, $schoolClassId) {
            $periods = TimetablePeriod::where('tenant_id', $tenant->id)
                ->where('is_break', false)
                ->orderBy('period_number')
                ->get()
                ->values();

            $sectionsQuery = Section::where('tenant_id', $tenant->id)
                ->with('schoolClass')
                ->orderBy('name');

            if ($sectionId) {
                $sectionsQuery->where('id', $sectionId);
            } elseif ($schoolClassId) {
                $sectionsQuery->where('school_class_id', $schoolClassId);
            }

            $sections = $sectionsQuery->get();
            $targetSectionIds = $sections->pluck('id')->all();

            if ($overwriteExisting && ! empty($targetSectionIds)) {
                TimetableSlot::where('tenant_id', $tenant->id)
                    ->where('academic_year_id', $academicYearId)
                    ->whereIn('section_id', $targetSectionIds)
                    ->delete();
            }

            $allocationsByClass = ClassSubjectAllocation::where('tenant_id', $tenant->id)
                ->where('academic_year_id', $academicYearId)
                ->with('subject')
                ->get()
                ->groupBy('school_class_id');

            $teacherMappings = SectionSubjectTeacher::where('tenant_id', $tenant->id)
                ->where('academic_year_id', $academicYearId)
                ->get()
                ->keyBy(fn (SectionSubjectTeacher $m) => $m->section_id . ':' . $m->subject_id);

            $workloads = TeacherWorkload::where('tenant_id', $tenant->id)
                ->get()
                ->keyBy('teacher_id');

            // Seed occupancy trackers from all remaining slots in this academic year
            $existingSlots = TimetableSlot::where('tenant_id', $tenant->id)
                ->where('academic_year_id', $academicYearId)
                ->get();

            $sectionOccupied = [];
            $teacherOccupied = [];
            $teacherDailyLoad = [];
            $teacherWeeklyLoad = [];
            $subjectDayCount = [];
            $existingSubjectCount = [];

            foreach ($existingSlots as $slot) {
                $sectionOccupied[$slot->section_id][$slot->day_of_week][$slot->timetable_period_id] = true;
                $subjectDayCount[$slot->section_id][$slot->subject_id][$slot->day_of_week] =
                    ($subjectDayCount[$slot->section_id][$slot->subject_id][$slot->day_of_week] ?? 0) + 1;
                $existingSubjectCount[$slot->section_id][$slot->subject_id] =
                    ($existingSubjectCount[$slot->section_id][$slot->subject_id] ?? 0) + 1;

                if ($slot->teacher_id) {
                    $teacherOccupied[$slot->teacher_id][$slot->day_of_week][$slot->timetable_period_id] = true;
                    $teacherDailyLoad[$slot->teacher_id][$slot->day_of_week] =
                        ($teacherDailyLoad[$slot->teacher_id][$slot->day_of_week] ?? 0) + 1;
                    $teacherWeeklyLoad[$slot->teacher_id] =
                        ($teacherWeeklyLoad[$slot->teacher_id] ?? 0) + 1;
                }
            }

            $createdCount = 0;
            $assignedCount = 0;
            $unassignedCount = 0;
            $conflicts = [];

            $canTeacherTakeSlot = function (?string $teacherId, int $day, string $periodId) use (
                &$teacherOccupied,
                &$teacherDailyLoad,
                &$teacherWeeklyLoad,
                $workloads
            ): bool {
                if (! $teacherId) {
                    return false;
                }
                if (! empty($teacherOccupied[$teacherId][$day][$periodId])) {
                    return false;
                }

                $wl = $workloads->get($teacherId);
                $maxDay = $wl?->max_periods_per_day ?? 6;
                $maxWeek = $wl?->max_periods_per_week ?? 30;

                if (($teacherDailyLoad[$teacherId][$day] ?? 0) >= $maxDay) {
                    return false;
                }
                if (($teacherWeeklyLoad[$teacherId] ?? 0) >= $maxWeek) {
                    return false;
                }

                return true;
            };

            $placeSlot = function (
                Section $section,
                string $subjectId,
                ?string $teacherId,
                int $day,
                TimetablePeriod $period
            ) use (
                $tenant,
                $academicYearId,
                &$sectionOccupied,
                &$teacherOccupied,
                &$teacherDailyLoad,
                &$teacherWeeklyLoad,
                &$subjectDayCount,
                &$createdCount,
                &$assignedCount,
                &$unassignedCount
            ): void {
                TimetableSlot::create([
                    'tenant_id' => $tenant->id,
                    'academic_year_id' => $academicYearId,
                    'school_class_id' => $section->school_class_id,
                    'section_id' => $section->id,
                    'day_of_week' => $day,
                    'timetable_period_id' => $period->id,
                    'subject_id' => $subjectId,
                    'teacher_id' => $teacherId,
                ]);

                $sectionOccupied[$section->id][$day][$period->id] = true;
                $subjectDayCount[$section->id][$subjectId][$day] =
                    ($subjectDayCount[$section->id][$subjectId][$day] ?? 0) + 1;
                $createdCount++;

                if ($teacherId) {
                    $teacherOccupied[$teacherId][$day][$period->id] = true;
                    $teacherDailyLoad[$teacherId][$day] = ($teacherDailyLoad[$teacherId][$day] ?? 0) + 1;
                    $teacherWeeklyLoad[$teacherId] = ($teacherWeeklyLoad[$teacherId] ?? 0) + 1;
                    $assignedCount++;
                } else {
                    $unassignedCount++;
                }
            };

            foreach ($sections as $section) {
                $allocations = $allocationsByClass->get($section->school_class_id, collect())
                    ->sortByDesc('requires_double_period')
                    ->values();

                foreach ($allocations as $alloc) {
                    $already = $existingSubjectCount[$section->id][$alloc->subject_id] ?? 0;
                    $remaining = max(0, $alloc->periods_per_week - $already);
                    if ($remaining === 0) {
                        continue;
                    }

                    $mapping = $teacherMappings->get($section->id . ':' . $alloc->subject_id);
                    $teacherId = $mapping?->teacher_id;
                    $subjectName = $alloc->subject?->name ?? 'Subject';
                    $classSectionLabel = trim(($section->schoolClass?->name ?? '') . '-' . $section->name);

                    // 1. Handle double period first if requested and >= 2 remaining
                    if ($alloc->requires_double_period && $remaining >= 2 && $periods->count() >= 2) {
                        $daysOrdered = collect($workingDays)->sortBy(fn ($d) => $subjectDayCount[$section->id][$alloc->subject_id][$d] ?? 0)->values();
                        $placedDouble = false;

                        foreach ($daysOrdered as $day) {
                            for ($i = 0; $i < $periods->count() - 1; $i++) {
                                $pA = $periods[$i];
                                $pB = $periods[$i + 1];

                                $secFreeA = empty($sectionOccupied[$section->id][$day][$pA->id]);
                                $secFreeB = empty($sectionOccupied[$section->id][$day][$pB->id]);
                                if (! $secFreeA || ! $secFreeB) {
                                    continue;
                                }

                                if ($teacherId) {
                                    $wl = $workloads->get($teacherId);
                                    $maxDay = $wl?->max_periods_per_day ?? 6;
                                    $maxWeek = $wl?->max_periods_per_week ?? 30;
                                    $tDayOk = (($teacherDailyLoad[$teacherId][$day] ?? 0) + 2) <= $maxDay;
                                    $tWeekOk = (($teacherWeeklyLoad[$teacherId] ?? 0) + 2) <= $maxWeek;
                                    $tFreeA = empty($teacherOccupied[$teacherId][$day][$pA->id]);
                                    $tFreeB = empty($teacherOccupied[$teacherId][$day][$pB->id]);

                                    if ($tDayOk && $tWeekOk && $tFreeA && $tFreeB) {
                                        $placeSlot($section, $alloc->subject_id, $teacherId, $day, $pA);
                                        $placeSlot($section, $alloc->subject_id, $teacherId, $day, $pB);
                                        $remaining -= 2;
                                        $placedDouble = true;
                                        break 2;
                                    }
                                }
                            }
                        }

                        if (! $placedDouble && ! $teacherId) {
                            // Leave for single-slot unassigned fallback below
                        }
                    }

                    // 2. Place remaining single periods evenly across working days
                    while ($remaining > 0) {
                        $daysOrdered = collect($workingDays)
                            ->sortBy(fn ($d) => $subjectDayCount[$section->id][$alloc->subject_id][$d] ?? 0)
                            ->values();

                        $placedWithTeacher = false;
                        foreach ($daysOrdered as $day) {
                            foreach ($periods as $period) {
                                if (! empty($sectionOccupied[$section->id][$day][$period->id])) {
                                    continue;
                                }
                                if ($canTeacherTakeSlot($teacherId, $day, $period->id)) {
                                    $placeSlot($section, $alloc->subject_id, $teacherId, $day, $period);
                                    $remaining--;
                                    $placedWithTeacher = true;
                                    break 2;
                                }
                            }
                        }

                        if ($placedWithTeacher) {
                            continue;
                        }

                        // Fallback: place with teacher_id = null in an open section slot & report conflict
                        $placedUnassigned = false;
                        foreach ($daysOrdered as $day) {
                            foreach ($periods as $period) {
                                if (! empty($sectionOccupied[$section->id][$day][$period->id])) {
                                    continue;
                                }
                                $placeSlot($section, $alloc->subject_id, null, $day, $period);
                                $remaining--;
                                $placedUnassigned = true;
                                $conflicts[] = $teacherId
                                    ? "{$classSectionLabel} • {$subjectName}: Teacher quota or schedule conflict — created unassigned slot on Day {$day}, {$period->name}."
                                    : "{$classSectionLabel} • {$subjectName}: No teacher mapped — created unassigned slot on Day {$day}, {$period->name}.";
                                break 2;
                            }
                        }

                        if (! $placedUnassigned) {
                            $conflicts[] = "{$classSectionLabel} • {$subjectName}: No empty periods left in the weekly grid ({$remaining} period(s) unscheduled).";
                            break;
                        }
                    }
                }
            }

            AuditLog::create([
                'tenant_id' => $tenant->id,
                'user_id' => auth()->id(),
                'event' => 'timetable.auto_generated',
                'auditable_type' => TimetableSlot::class,
                'auditable_id' => $sectionId ?? $academicYearId,
                'new_values' => [
                    'academic_year_id' => $academicYearId,
                    'section_id' => $sectionId,
                    'school_class_id' => $schoolClassId,
                    'overwrite_existing' => $overwriteExisting,
                    'created_count' => $createdCount,
                    'assigned_count' => $assignedCount,
                    'unassigned_count' => $unassignedCount,
                ],
                'ip_address' => request()?->ip(),
                'created_at' => now(),
            ]);

            return [
                'created_count' => $createdCount,
                'assigned_count' => $assignedCount,
                'unassigned_count' => $unassignedCount,
                'conflicts' => $conflicts,
            ];
        });
    }
}
