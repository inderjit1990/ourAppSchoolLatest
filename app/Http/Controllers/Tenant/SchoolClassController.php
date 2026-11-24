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
    public function index(): View
    {
        $tenant = app('currentTenant');
        $classes = SchoolClass::with(['sections.classTeacher'])->orderBy('numeric_order')->get();
        $teachers = $tenant->users()->where('role', 'teacher')->orderBy('name')->get();

        return view('tenant.classes.index', compact('classes', 'teachers', 'tenant'));
    }

    public function store(Request $request): RedirectResponse
    {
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
}
