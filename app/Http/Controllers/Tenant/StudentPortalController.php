<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\AbsenteeCatchupPack;
use App\Models\AcademicYear;
use App\Models\LectureNote;
use App\Models\Notice;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SyllabusChapter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StudentPortalController extends Controller
{
    protected function resolveAuthorizedStudent(Request $request): Student
    {
        $tenant = app('currentTenant');
        $user = auth()->user();

        if ($user->isStudent()) {
            $student = $user->student;
            if (!$student || $student->tenant_id !== $tenant->id) {
                abort(403, 'No student profile linked to this account.');
            }
            return $student;
        }

        if ($user->isParent()) {
            $children = $user->children();
            $requestedId = $request->query('student_id', session('active_child_id', $children->first()?->id));
            $child = $children->firstWhere('id', $requestedId);
            if (!$child) {
                abort(403, 'Unauthorized student access.');
            }
            return $child;
        }

        abort(403, 'Student or Parent account required.');
    }

    public function index(Request $request): View
    {
        $tenant = app('currentTenant');
        $student = $this->resolveAuthorizedStudent($request);
        $student->load(['currentEnrollment.schoolClass', 'currentEnrollment.section']);

        $catchupPacks = AbsenteeCatchupPack::where('tenant_id', $tenant->id)
            ->where('student_id', $student->id)
            ->latest('catchup_date')
            ->limit(10)
            ->get();

        $classId = $student->currentEnrollment?->school_class_id;
        $notices = Notice::where('tenant_id', $tenant->id)
            ->where(function ($q) use ($classId) {
                $q->whereIn('audience', ['all', 'parents_and_students'])
                  ->orWhereNull('audience');
                if ($classId) {
                    $q->orWhere(function ($cq) use ($classId) {
                        $cq->where('audience', 'specific_class')
                           ->where('school_class_id', $classId);
                    });
                }
            })
            ->latest()
            ->limit(10)
            ->get();

        $todaySchedule = $student->currentEnrollment?->section_id
            ? app(\App\Services\Academics\TimetableSubstitutionService::class)->getDailyScheduleForSection(
                $tenant->id,
                $student->currentEnrollment->section_id,
                now(),
                $student->currentEnrollment->academic_year_id
            )
            : collect();

        return view('tenant.portal.student', compact('tenant', 'student', 'catchupPacks', 'notices', 'todaySchedule'));
    }

    /**
     * Time-Travel Notebook: Browse & search lecture notes across ALL historical & current enrollments.
     */
    public function notes(Request $request): View
    {
        $tenant = app('currentTenant');
        $student = $this->resolveAuthorizedStudent($request);

        $enrollments = $student->enrollments()
            ->with(['academicYear', 'schoolClass', 'section'])
            ->get();

        $notesQuery = LectureNote::where('tenant_id', $tenant->id)
            ->where('is_published', true)
            ->with(['academicYear', 'schoolClass', 'section', 'subject', 'chapter', 'teacher', 'attachments'])
            ->latest('lecture_date');

        if ($enrollments->isEmpty()) {
            $notesQuery->whereRaw('1 = 0');
        } else {
            $notesQuery->where(function ($q) use ($enrollments) {
                foreach ($enrollments as $enr) {
                    $q->orWhere(function ($eq) use ($enr) {
                        $eq->where('academic_year_id', $enr->academic_year_id)
                           ->where('school_class_id', $enr->school_class_id);
                    });
                }
            });
        }

        if ($request->filled('academic_year_id')) {
            $notesQuery->where('academic_year_id', $request->query('academic_year_id'));
        }
        if ($request->filled('subject_id')) {
            $notesQuery->where('subject_id', $request->query('subject_id'));
        }
        if ($request->filled('syllabus_chapter_id')) {
            $notesQuery->where('syllabus_chapter_id', $request->query('syllabus_chapter_id'));
        }
        if ($request->filled('search')) {
            $kw = '%' . strtolower(trim((string) $request->query('search'))) . '%';
            $notesQuery->where(function ($q) use ($kw) {
                $q->whereRaw('LOWER(topic_title) LIKE ?', [$kw])
                  ->orWhereRaw('LOWER(summary_markdown) LIKE ?', [$kw]);
            });
        }

        $notes = $notesQuery->paginate(15)->withQueryString();

        $academicYears = AcademicYear::where('tenant_id', $tenant->id)
            ->whereIn('id', $enrollments->pluck('academic_year_id')->unique())
            ->orderByDesc('start_date')
            ->get();
        $subjects = Subject::where('tenant_id', $tenant->id)->orderBy('name')->get();
        $chapters = SyllabusChapter::where('tenant_id', $tenant->id)
            ->whereIn('school_class_id', $enrollments->pluck('school_class_id')->unique())
            ->orderBy('chapter_number')
            ->get();

        return view('tenant.portal.student_notes', compact(
            'tenant',
            'student',
            'enrollments',
            'notes',
            'academicYears',
            'subjects',
            'chapters'
        ));
    }

    public function completeCatchup(Request $request, AbsenteeCatchupPack $pack): RedirectResponse
    {
        $tenant = app('currentTenant');
        $student = $this->resolveAuthorizedStudent($request);

        if ($pack->tenant_id !== $tenant->id || $pack->student_id !== $student->id) {
            abort(403, 'Unauthorized catchup pack access.');
        }

        $pack->update([
            'status' => 'completed',
            'viewed_at' => $pack->viewed_at ?? now(),
        ]);

        return back()->with('status', "Catchup pack for {$pack->catchup_date->format('M d, Y')} marked as completed.");
    }
}
