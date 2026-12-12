<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Notice;
use App\Models\SchoolClass;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class NoticeController extends Controller
{
    public function index(): View
    {
        $tenant = app('currentTenant');
        $notices = Notice::where('tenant_id', $tenant->id)
            ->with(['schoolClass', 'publisher'])
            ->latest()
            ->paginate(20);
        $classes = SchoolClass::where('tenant_id', $tenant->id)->orderBy('numeric_order')->get();

        return view('tenant.notices.index', compact('tenant', 'notices', 'classes'));
    }

    public function store(Request $request): RedirectResponse
    {
        if (!auth()->user()?->hasPermission('notices.manage')) {
            abort(403, 'Missing permission: notices.manage');
        }

        $tenant = app('currentTenant');
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'content' => ['required', 'string', 'max:5000'],
            'audience' => ['nullable', 'in:all,teachers,parents_and_students,specific_class'],
            'school_class_id' => ['nullable', Rule::exists('school_classes', 'id')->where('tenant_id', $tenant->id)],
        ]);

        $audience = $validated['audience'] ?? 'all';
        $notice = Notice::create([
            'tenant_id' => $tenant->id,
            'title' => $validated['title'],
            'content' => $validated['content'],
            'body' => $validated['content'],
            'audience' => $audience,
            'school_class_id' => $audience === 'specific_class' ? ($validated['school_class_id'] ?? null) : null,
            'published_by' => auth()->id(),
            'published_at' => now(),
        ]);

        AuditLog::log(
            event: 'notice.published',
            auditable: $notice,
            oldValues: null,
            newValues: ['title' => $notice->title, 'audience' => $audience],
            tenantId: $tenant->id,
            userId: auth()->id()
        );

        return back()->with('status', "Notice '{$notice->title}' published.");
    }

    public function destroy(Notice $notice): RedirectResponse
    {
        if (!auth()->user()?->hasPermission('notices.manage')) {
            abort(403, 'Missing permission: notices.manage');
        }

        $tenant = app('currentTenant');
        if (!$tenant || $notice->tenant_id !== $tenant->id) {
            abort(404);
        }

        $title = $notice->title;
        $notice->delete();

        return back()->with('status', "Notice '{$title}' deleted.");
    }
}
