<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AcademicYearController extends Controller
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
        $academicYears = AcademicYear::latest('start_date')->get();

        return view('tenant.academic_years.index', compact('academicYears', 'tenant'));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeAcademics();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
            'is_current' => ['nullable', 'boolean'],
        ]);

        $academicYear = AcademicYear::create([
            'name' => $validated['name'],
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
            'is_current' => $request->boolean('is_current'),
        ]);

        return back()->with('status', "Academic year {$academicYear->name} created successfully.");
    }

    public function update(Request $request, AcademicYear $academicYear): RedirectResponse
    {
        $this->authorizeAcademics();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
            'is_current' => ['nullable', 'boolean'],
        ]);

        $academicYear->update([
            'name' => $validated['name'],
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
            'is_current' => $request->boolean('is_current'),
        ]);

        return back()->with('status', "Academic year {$academicYear->name} updated successfully.");
    }

    public function setCurrent(AcademicYear $academicYear): RedirectResponse
    {
        $this->authorizeAcademics();
        $academicYear->update(['is_current' => true]);

        return back()->with('status', "Academic year {$academicYear->name} is now set as the current active session.");
    }
}
