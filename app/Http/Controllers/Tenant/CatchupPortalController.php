<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\AbsenteeCatchupItem;
use App\Models\AbsenteeCatchupPack;
use App\Models\CatchupDoubt;
use App\Models\Student;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CatchupPortalController extends Controller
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
            $requestedId = $request->query('student_id') ?? $request->input('student_id') ?? session('active_child_id', $children->first()?->id);
            $child = $children->firstWhere('id', $requestedId);
            if (!$child) {
                abort(403, 'Unauthorized: This student is not linked to your parent account.');
            }
            session(['active_child_id' => $child->id]);
            return $child;
        }

        abort(403, 'Student or Parent account required.');
    }

    protected function authorizePackAccess(AbsenteeCatchupPack $pack): void
    {
        $tenant = app('currentTenant');
        $user = auth()->user();

        if (!$tenant || $pack->tenant_id !== $tenant->id) {
            abort(404);
        }

        if ($user->isStudent()) {
            if ($user->student?->id !== $pack->student_id) {
                abort(403, 'Unauthorized catchup pack access.');
            }
            return;
        }

        if ($user->isParent()) {
            if (!$user->children()->contains('id', $pack->student_id)) {
                abort(403, 'Unauthorized: This student is not linked to your parent account.');
            }
            return;
        }

        abort(403, 'Unauthorized catchup pack access.');
    }

    public function studentIndex(Request $request): View
    {
        return $this->renderCatchupPortal($request);
    }

    public function parentIndex(Request $request): View
    {
        return $this->renderCatchupPortal($request);
    }

    protected function renderCatchupPortal(Request $request): View
    {
        $tenant = app('currentTenant');
        $user = auth()->user();
        $student = $this->resolveAuthorizedStudent($request);
        $children = $user->isParent() ? $user->children() : collect([$student]);

        $packs = AbsenteeCatchupPack::where('tenant_id', $tenant->id)
            ->where('student_id', $student->id)
            ->with([
                'items.subject',
                'items.lectureNote.attachments',
                'items.lectureNote.teacher',
                'items.doubts.askedBy',
                'items.doubts.repliedBy',
            ])
            ->latest('catchup_date')
            ->get();

        // Stamp viewed_at for unread packs when opened
        foreach ($packs as $pack) {
            if ($pack->status === 'unread' && is_null($pack->viewed_at)) {
                $pack->update([
                    'status' => $pack->items->isNotEmpty() ? 'in_progress' : 'unread',
                    'viewed_at' => now(),
                ]);
            }
        }

        return view('tenant.portal.catchup', compact('tenant', 'user', 'student', 'children', 'packs'));
    }

    public function acknowledgeItem(Request $request, AbsenteeCatchupItem $item): RedirectResponse
    {
        $pack = $item->pack;
        $this->authorizePackAccess($pack);

        $item->update([
            'is_acknowledged' => true,
            'acknowledged_at' => now(),
        ]);

        $hasPending = $pack->items()->where('is_acknowledged', false)->exists();
        if (!$hasPending) {
            $pack->update([
                'status' => 'completed',
                'viewed_at' => $pack->viewed_at ?? now(),
                'completed_at' => now(),
            ]);
        } else {
            $pack->update([
                'status' => 'in_progress',
                'viewed_at' => $pack->viewed_at ?? now(),
            ]);
        }

        return back()->with('status', "Marked '{$item->title}' as reviewed.");
    }

    public function storeDoubt(Request $request, AbsenteeCatchupItem $item): RedirectResponse
    {
        $pack = $item->pack;
        $this->authorizePackAccess($pack);

        $validated = $request->validate([
            'question' => ['required', 'string', 'min:3', 'max:2000'],
        ]);

        CatchupDoubt::create([
            'tenant_id' => $pack->tenant_id,
            'catchup_item_id' => $item->id,
            'asked_by_user_id' => auth()->id(),
            'question' => $validated['question'],
        ]);

        return back()->with('status', 'Your question has been sent to the teacher.');
    }

    public function teacherDoubts(): View
    {
        if (!auth()->user()?->hasPermission('classroom.manage_notes')) {
            abort(403, 'Missing permission: classroom.manage_notes');
        }

        $tenant = app('currentTenant');
        $doubts = CatchupDoubt::where('tenant_id', $tenant->id)
            ->with([
                'item.pack.student',
                'item.subject',
                'askedBy',
                'repliedBy',
            ])
            ->orderByRaw('CASE WHEN teacher_reply IS NULL THEN 0 ELSE 1 END')
            ->latest()
            ->paginate(20);

        return view('tenant.classroom.catchup_doubts', compact('tenant', 'doubts'));
    }

    public function replyDoubt(Request $request, CatchupDoubt $doubt): RedirectResponse
    {
        if (!auth()->user()?->hasPermission('classroom.manage_notes')) {
            abort(403, 'Missing permission: classroom.manage_notes');
        }

        $tenant = app('currentTenant');
        if (!$tenant || $doubt->tenant_id !== $tenant->id) {
            abort(404);
        }

        $validated = $request->validate([
            'teacher_reply' => ['required', 'string', 'min:2', 'max:3000'],
        ]);

        $doubt->update([
            'teacher_reply' => $validated['teacher_reply'],
            'replied_by_user_id' => auth()->id(),
            'replied_at' => now(),
        ]);

        return back()->with('status', 'Reply posted to student catch-up doubt.');
    }
}
