<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SchoolClassController extends Controller
{
    protected function authorizeAcademics(): void
    {
        if (!auth()->user()?->hasPermission('academics.manage')) {
            abort(403, 'Missing permission: academics.manage');
        }
    }

    public function index(): View
    {
        $this->authorizeAcademics();
        $tenant = app('currentTenant');
        $classes = SchoolClass::with(['sections.classTeacher'])->orderBy('numeric_order')->get();
        $teachers = $tenant->users()->where('role', 'teacher')->orderBy('name')->get();

        return view('tenant.classes.index', compact('classes', 'teachers', 'tenant'));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeAcademics();
        $tenant = app('currentTenant');

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:50',
                Rule::unique('school_classes', 'name')->where('tenant_id', $tenant->id),
            ],
            'numeric_order' => ['nullable', 'integer', 'min:1'],
        ]);

        $class = SchoolClass::create([
            'name' => $validated['name'],
            'numeric_order' => $validated['numeric_order'] ?? 1,
        ]);

        // Auto-create default Section A
        Section::create([
            'school_class_id' => $class->id,
            'name' => 'A',
            'capacity' => 40,
        ]);

        return back()->with('status', "Class {$class->name} with Section A created successfully.");
    }

    public function update(Request $request, SchoolClass $schoolClass): RedirectResponse
    {
        $this->authorizeAcademics();
        $tenant = app('currentTenant');

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:50',
                Rule::unique('school_classes', 'name')->where('tenant_id', $tenant->id)->ignore($schoolClass->id),
            ],
            'numeric_order' => ['nullable', 'integer', 'min:1'],
        ]);

        $schoolClass->update($validated);

        return back()->with('status', "Class {$schoolClass->name} updated successfully.");
    }

    public function storeSection(Request $request, SchoolClass $schoolClass): RedirectResponse
    {
        $this->authorizeAcademics();
        $tenant = app('currentTenant');

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:20',
                Rule::unique('sections', 'name')
                    ->where('tenant_id', $tenant->id)
                    ->where('school_class_id', $schoolClass->id),
            ],
            'capacity' => ['nullable', 'integer', 'min:1'],
            'class_teacher_id' => [
                'nullable',
                Rule::exists('users', 'id')->where('tenant_id', $tenant->id),
            ],
        ]);

        Section::create([
            'school_class_id' => $schoolClass->id,
            'name' => strtoupper($validated['name']),
            'capacity' => $validated['capacity'] ?? 40,
            'class_teacher_id' => $validated['class_teacher_id'] ?? null,
        ]);

        return back()->with('status', "Section {$validated['name']} added to {$schoolClass->name}.");
    }

    public function updateSection(Request $request, Section $section): RedirectResponse
    {
        $this->authorizeAcademics();
        $tenant = app('currentTenant');

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:20',
                Rule::unique('sections', 'name')
                    ->where('tenant_id', $tenant->id)
                    ->where('school_class_id', $section->school_class_id)
                    ->ignore($section->id),
            ],
            'capacity' => ['nullable', 'integer', 'min:1'],
            'class_teacher_id' => [
                'nullable',
                Rule::exists('users', 'id')->where('tenant_id', $tenant->id),
            ],
        ]);

        $section->update([
            'name' => strtoupper($validated['name']),
            'capacity' => $validated['capacity'] ?? 40,
            'class_teacher_id' => $validated['class_teacher_id'] ?? null,
        ]);

        return back()->with('status', "Section {$section->name} updated.");
    }

    public function destroy(SchoolClass $schoolClass): RedirectResponse
    {
        $this->authorizeAcademics();
        $tenant = app('currentTenant');

        if (!$tenant || $schoolClass->tenant_id !== $tenant->id) {
            abort(404);
        }

        $activeEnrollments = $schoolClass->enrollments()->where('status', 'active')->count();
        if ($activeEnrollments > 0) {
            return back()->withErrors([
                'class' => "Cannot delete class '{$schoolClass->name}' because {$activeEnrollments} active student(s) are currently enrolled. Please transfer or archive those students first.",
            ]);
        }

        $name = $schoolClass->name;
        $schoolClass->sections()->delete();
        $schoolClass->delete();

        \App\Models\AuditLog::log(
            event: 'academic.class_deleted',
            auditable: $schoolClass,
            oldValues: ['name' => $name],
            newValues: null,
            tenantId: $tenant->id,
            userId: auth()->id()
        );

        return back()->with('status', "Class '{$name}' and its sections have been archived.");
    }

    public function destroySection(Section $section): RedirectResponse
    {
        $this->authorizeAcademics();
        $tenant = app('currentTenant');

        if (!$tenant || $section->tenant_id !== $tenant->id) {
            abort(404);
        }

        $activeEnrollments = $section->enrollments()->where('status', 'active')->count();
        if ($activeEnrollments > 0) {
            return back()->withErrors([
                'section' => "Cannot delete Section '{$section->name}' because {$activeEnrollments} active student(s) are currently enrolled in it.",
            ]);
        }

        $secName = $section->name;
        $section->delete();

        \App\Models\AuditLog::log(
            event: 'academic.section_deleted',
            auditable: $section,
            oldValues: ['name' => $secName, 'school_class_id' => $section->school_class_id],
            newValues: null,
            tenantId: $tenant->id,
            userId: auth()->id()
        );

        return back()->with('status', "Section '{$secName}' has been archived.");
    }
}
