<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\LectureAttachment;
use App\Models\LectureNote;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Subject;
use App\Models\SyllabusChapter;
use App\Services\Classroom\CatchupSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LectureNoteController extends Controller
{
    public function __construct(
        protected CatchupSyncService $catchupSync
    ) {}

    public function index(Request $request): View
    {
        if (!auth()->user()?->hasAnyPermission(['classroom.manage_notes', 'classroom.view_notes'])) {
            abort(403, 'Missing permission to view lecture notes.');
        }

        $tenant = app('currentTenant');
        $notes = LectureNote::where('tenant_id', $tenant->id)
            ->with(['schoolClass', 'section', 'subject', 'chapter', 'teacher', 'attachments'])
            ->withCount('noteChunks')
            ->latest('lecture_date')
            ->paginate(20);

        return view('tenant.classroom.notes_index', compact('tenant', 'notes'));
    }

    public function create(): View
    {
        if (!auth()->user()?->hasPermission('classroom.manage_notes')) {
            abort(403, 'Missing permission: classroom.manage_notes');
        }

        $tenant = app('currentTenant');
        $classes = SchoolClass::where('tenant_id', $tenant->id)->with('sections')->orderBy('numeric_order')->get();
        $subjects = Subject::where('tenant_id', $tenant->id)->orderBy('name')->get();
        $chapters = SyllabusChapter::where('tenant_id', $tenant->id)->orderBy('chapter_number')->get();
        $currentYear = AcademicYear::where('tenant_id', $tenant->id)->where('is_current', true)->first();

        return view('tenant.classroom.notes_create', compact('tenant', 'classes', 'subjects', 'chapters', 'currentYear'));
    }

    public function store(Request $request): RedirectResponse
    {
        if (!auth()->user()?->hasPermission('classroom.manage_notes')) {
            abort(403, 'Missing permission: classroom.manage_notes');
        }

        $tenant = app('currentTenant');
        $user = auth()->user();

        $validated = $request->validate([
            'section_id' => ['required', Rule::exists('sections', 'id')->where('tenant_id', $tenant->id)],
            'subject_id' => ['required', Rule::exists('subjects', 'id')->where('tenant_id', $tenant->id)],
            'syllabus_chapter_id' => ['nullable', Rule::exists('syllabus_chapters', 'id')->where('tenant_id', $tenant->id)],
            'new_chapter_number' => ['nullable', 'integer', 'min:1', 'max:999'],
            'new_chapter_title' => ['nullable', 'string', 'max:255'],
            'lecture_date' => ['required', 'date'],
            'topic_title' => ['required', 'string', 'max:255'],
            'summary_markdown' => ['required', 'string', 'max:50000'],
            'homework_text' => ['nullable', 'string', 'max:5000'],
            'homework_due_date' => ['nullable', 'date'],
            'is_published' => ['nullable', 'boolean'],
            'attachments' => ['nullable', 'array', 'max:10'],
            'attachments.*' => ['file', 'mimes:pdf,jpg,jpeg,png,webp,ppt,pptx,mp3,wav,m4a,txt,doc,docx', 'max:10240'],
        ]);

        $section = Section::where('tenant_id', $tenant->id)->findOrFail($validated['section_id']);
        $currentYear = AcademicYear::where('tenant_id', $tenant->id)->where('is_current', true)->firstOrFail();

        $note = null;
        DB::transaction(function () use ($tenant, $user, $section, $currentYear, $validated, $request, &$note) {
            $chapterId = $validated['syllabus_chapter_id'] ?? null;

            if (!$chapterId && !empty($validated['new_chapter_title'])) {
                $nextNum = $validated['new_chapter_number'] ?? ((int) SyllabusChapter::where('tenant_id', $tenant->id)
                    ->where('school_class_id', $section->school_class_id)
                    ->where('subject_id', $validated['subject_id'])
                    ->max('chapter_number') + 1);

                $chapter = SyllabusChapter::create([
                    'tenant_id' => $tenant->id,
                    'school_class_id' => $section->school_class_id,
                    'subject_id' => $validated['subject_id'],
                    'chapter_number' => $nextNum,
                    'title' => $validated['new_chapter_title'],
                ]);
                $chapterId = $chapter->id;
            }

            $note = LectureNote::create([
                'tenant_id' => $tenant->id,
                'academic_year_id' => $currentYear->id,
                'school_class_id' => $section->school_class_id,
                'section_id' => $section->id,
                'subject_id' => $validated['subject_id'],
                'syllabus_chapter_id' => $chapterId,
                'teacher_id' => $user->id,
                'lecture_date' => $validated['lecture_date'],
                'topic_title' => $validated['topic_title'],
                'summary_markdown' => $validated['summary_markdown'],
                'homework_text' => $validated['homework_text'] ?? null,
                'homework_due_date' => $validated['homework_due_date'] ?? null,
                'is_published' => $request->boolean('is_published', true),
            ]);

            if ($request->hasFile('attachments')) {
                foreach ($request->file('attachments') as $file) {
                    $ext = strtolower($file->getClientOriginalExtension());
                    $fileType = match (true) {
                        $ext === 'pdf' => 'pdf',
                        in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) => 'whiteboard_image',
                        in_array($ext, ['ppt', 'pptx'], true) => 'slides',
                        in_array($ext, ['mp3', 'wav', 'm4a'], true) => 'audio_recap',
                        default => 'other',
                    };

                    $path = $file->store("tenants/{$tenant->id}/notes/{$note->id}");

                    LectureAttachment::create([
                        'tenant_id' => $tenant->id,
                        'lecture_note_id' => $note->id,
                        'file_type' => $fileType,
                        'original_name' => $file->getClientOriginalName(),
                        'file_path' => $path,
                        'file_size_bytes' => $file->getSize() ?: 0,
                    ]);
                }
            }

            AuditLog::log(
                event: 'classroom.note_published',
                auditable: $note,
                oldValues: null,
                newValues: ['topic_title' => $note->topic_title, 'lecture_date' => $note->lecture_date->toDateString()],
                tenantId: $tenant->id,
                userId: $user->id
            );
        });

        $packsCreated = $this->catchupSync->syncForLectureNote($note);
        if ($note->is_published) {
            \App\Jobs\IndexLectureNoteJob::dispatch($note);
        }

        $msg = "Lecture note '{$note->topic_title}' published.";
        if ($packsCreated > 0) {
            $msg .= " Auto-generated {$packsCreated} absentee catchup pack(s).";
        }

        return redirect()->route('tenant.classroom.notes.index')->with('status', $msg);
    }

    public function reindex(LectureNote $note): RedirectResponse
    {
        $tenant = app('currentTenant');
        abort_unless($note->tenant_id === $tenant->id && auth()->user()->hasPermission('classroom.manage_notes'), 403);

        \App\Jobs\IndexLectureNoteJob::dispatch($note);

        return back()->with('status', "AI indexing queued for '{$note->topic_title}'.");
    }

    public function downloadAttachment(LectureAttachment $attachment): StreamedResponse
    {
        $tenant = app('currentTenant');
        $user = auth()->user();

        if (!$tenant || $attachment->tenant_id !== $tenant->id) {
            abort(404);
        }

        if (!$user->hasPermission('classroom.view_notes') && !$user->hasPermission('classroom.manage_notes')) {
            abort(403, 'Missing permission: classroom.view_notes');
        }

        $note = $attachment->lectureNote;
        if ($user->isStudent()) {
            $student = $user->student;
            $enrolled = $student && $student->enrollments()
                ->where('academic_year_id', $note->academic_year_id)
                ->where('school_class_id', $note->school_class_id)
                ->exists();
            if (!$enrolled) {
                abort(403, 'You are not enrolled in this class.');
            }
        } elseif ($user->isParent()) {
            $childIds = $user->children()->pluck('id');
            $enrolled = \App\Models\Enrollment::whereIn('student_id', $childIds)
                ->where('academic_year_id', $note->academic_year_id)
                ->where('school_class_id', $note->school_class_id)
                ->exists();
            if (!$enrolled) {
                abort(403, 'None of your linked children are enrolled in this class.');
            }
        }

        if (!Storage::exists($attachment->file_path)) {
            abort(404, 'Attachment file not found.');
        }

        return Storage::download($attachment->file_path, $attachment->original_name);
    }
}
