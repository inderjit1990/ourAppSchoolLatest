<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Support\CountryHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StudentController extends Controller
{
    public function index(Request $request): View
    {
        if (!auth()->user()?->hasPermission('students.view')) {
            abort(403, 'Missing permission: students.view');
        }

        $tenant = app('currentTenant');

        $query = Student::with([
            'currentEnrollment.schoolClass',
            'currentEnrollment.section',
            'guardians'
        ]);

        if ($request->filled('school_class_id')) {
            $query->whereHas('currentEnrollment', fn ($q) => $q->where('school_class_id', $request->school_class_id));
        }

        if ($request->filled('section_id')) {
            $query->whereHas('currentEnrollment', fn ($q) => $q->where('section_id', $request->section_id));
        }

        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $search = '%' . strtolower(trim($request->search)) . '%';
            $query->where(function ($q) use ($search) {
                $q->whereRaw('LOWER(admission_number) LIKE ?', [$search])
                  ->orWhereRaw('LOWER(first_name) LIKE ?', [$search])
                  ->orWhereRaw('LOWER(last_name) LIKE ?', [$search])
                  ->orWhereHas('guardians', function ($g) use ($search) {
                      $g->whereRaw('LOWER(full_name) LIKE ?', [$search])
                        ->orWhere('phone', 'LIKE', $search);
                  });
            });
        }

        $students = $query->latest('admission_date')->paginate(20)->withQueryString();
        $classes = SchoolClass::with('sections')->orderBy('numeric_order')->get();

        return view('tenant.students.index', compact('students', 'classes', 'tenant'));
    }

    public function create(): View
    {
        if (!auth()->user()?->hasPermission('students.create')) {
            abort(403, 'Missing permission: students.create');
        }

        $tenant = app('currentTenant');
        $classes = SchoolClass::with('sections')->orderBy('numeric_order')->get();
        $currentYear = $tenant->currentAcademicYear()->first() ?? AcademicYear::latest()->first();
        $dialCodes = CountryHelper::dialCodes();

        $feeStructures = collect();
        if ($tenant->plan?->hasFeature('fees') && $currentYear) {
            $feeStructures = \App\Models\FeeStructure::with(['feeHead', 'schoolClass'])
                ->where('tenant_id', $tenant->id)
                ->where('academic_year_id', $currentYear->id)
                ->latest('due_date')
                ->get();
        }

        return view('tenant.students.create', compact('classes', 'currentYear', 'tenant', 'dialCodes', 'feeStructures'));
    }

    public function store(Request $request): RedirectResponse
    {
        if (!auth()->user()?->hasPermission('students.create')) {
            abort(403, 'Missing permission: students.create');
        }

        $tenant = app('currentTenant');

        // 1. Plan Limit Enforcement
        $activeStudentsCount = $tenant->students()->where('status', 'active')->count();
        if ($activeStudentsCount >= $tenant->plan->max_students) {
            throw ValidationException::withMessages([
                'plan' => "Plan limit reached! Your {$tenant->plan->name} plan allows a maximum of {$tenant->plan->max_students} active students. Please upgrade your plan in Super-Admin.",
            ]);
        }

        // 2. Validation
        $validated = $request->validate([
            'admission_number' => [
                'required',
                'string',
                'max:50',
                Rule::unique('students', 'admission_number')->where('tenant_id', $tenant->id),
            ],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'dob' => ['required', 'date', 'before:today'],
            'gender' => ['required', 'in:male,female,other'],
            'blood_group' => ['nullable', 'string', 'max:10'],
            'admission_date' => ['required', 'date'],
            'school_class_id' => [
                'required',
                Rule::exists('school_classes', 'id')->where('tenant_id', $tenant->id),
            ],
            'section_id' => [
                'required',
                Rule::exists('sections', 'id')->where('tenant_id', $tenant->id),
            ],
            'roll_number' => ['nullable', 'string', 'max:50'],

            // Guardian fields
            'existing_guardian_id' => [
                'nullable',
                Rule::exists('guardians', 'id')->where('tenant_id', $tenant->id),
            ],
            'guardian_phone_dial_code' => ['nullable', 'string', 'max:10'],
            'guardian_phone' => ['required', 'string', 'max:30'],
            'guardian_name' => ['required', 'string', 'max:255'],
            'guardian_relationship' => ['required', 'in:father,mother,guardian'],
            'guardian_email' => ['nullable', 'email', 'max:255'],
            'guardian_occupation' => ['nullable', 'string', 'max:255'],
            'guardian_address' => ['nullable', 'string'],
            'photo' => ['nullable', 'image', 'max:2048'],
        ]);

        $normalizedGuardianPhone = CountryHelper::normalizePhone(
            $validated['guardian_phone_dial_code'] ?? null,
            $validated['guardian_phone']
        );

        $student = null;
        $appliedFeesCount = 0;

        DB::transaction(function () use ($validated, $request, $tenant, $normalizedGuardianPhone, &$student, &$appliedFeesCount) {
            // A. Guardian Resolution (Deduplication / Sibling link)
            $guardian = null;

            if (!empty($validated['existing_guardian_id'])) {
                $guardian = Guardian::find($validated['existing_guardian_id']);
            }

            if (!$guardian) {
                // Check if guardian with this phone number already exists for this tenant
                $guardian = Guardian::where('phone', $normalizedGuardianPhone)
                    ->orWhere('phone', $validated['guardian_phone'])
                    ->first();

                if (!$guardian) {
                    // Optional parent portal user account creation
                    $parentUser = null;
                    if (!empty($validated['guardian_email'])) {
                        $parentUser = User::firstOrCreate(
                            [
                                'email' => strtolower($validated['guardian_email']),
                                'tenant_id' => $tenant->id,
                            ],
                            [
                                'name' => $validated['guardian_name'],
                                'phone' => $normalizedGuardianPhone,
                                'role' => 'parent',
                                'password' => Hash::make(Str::random(12)),
                                'is_active' => true,
                            ]
                        );
                    }

                    $guardian = Guardian::create([
                        'user_id' => $parentUser?->id,
                        'full_name' => $validated['guardian_name'],
                        'relationship' => $validated['guardian_relationship'],
                        'phone' => $normalizedGuardianPhone,
                        'email' => $validated['guardian_email'] ?? null,
                        'occupation' => $validated['guardian_occupation'] ?? null,
                        'address' => $validated['guardian_address'] ?? null,
                    ]);
                }
            }

            // B. Photo upload if present
            $photoPath = null;
            if ($request->hasFile('photo')) {
                $path = $request->file('photo')->store('students', 'public');
                $photoPath = '/storage/' . $path;
            }

            // C. Create Student
            $student = Student::create([
                'admission_number' => $validated['admission_number'],
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'],
                'dob' => $validated['dob'],
                'gender' => $validated['gender'],
                'blood_group' => $validated['blood_group'] ?? null,
                'status' => 'active',
                'admission_date' => $validated['admission_date'],
                'photo_path' => $photoPath,
            ]);

            // D. Attach Guardian with pivot
            $student->guardians()->attach($guardian->id, [
                'is_primary_payer' => true,
            ]);

            // E. Current Academic Year Enrollment
            $academicYear = $tenant->currentAcademicYear()->first() ?? AcademicYear::latest()->first();

            if ($academicYear) {
                Enrollment::create([
                    'student_id' => $student->id,
                    'academic_year_id' => $academicYear->id,
                    'school_class_id' => $validated['school_class_id'],
                    'section_id' => $validated['section_id'],
                    'roll_number' => $validated['roll_number'] ?? null,
                    'status' => 'enrolled',
                ]);
            }

            // F. Optional Mid-Session Fee Auto-Assignment
            $appliedFeesCount = 0;
            if ($request->boolean('apply_fees') && $tenant->plan?->hasFeature('fees') && $academicYear) {
                $feeService = app(\App\Services\UniversalFeeService::class);
                $structuresQuery = \App\Models\FeeStructure::where('tenant_id', $tenant->id)
                    ->where('academic_year_id', $academicYear->id)
                    ->where(function ($q) use ($validated) {
                        $q->whereNull('school_class_id')
                          ->orWhere('school_class_id', $validated['school_class_id']);
                    });

                if ($request->filled('selected_fee_structures') && is_array($request->input('selected_fee_structures'))) {
                    $structuresQuery->whereIn('id', $request->input('selected_fee_structures'));
                }

                $structuresToApply = $structuresQuery->get();
                foreach ($structuresToApply as $struct) {
                    $validation = $feeService->canAssignToStudent($student, $struct);
                    if ($validation['allowed']) {
                        $feeService->generateStudentFeeLedger($student, $struct, createdBy: auth()->user());
                        $appliedFeesCount++;
                    }
                }
            }

            // G. Audit Logging
            AuditLog::log(
                event: 'student.admitted',
                auditable: $student,
                oldValues: null,
                newValues: [
                    'admission_number' => $student->admission_number,
                    'name' => $student->full_name,
                    'school_class_id' => $validated['school_class_id'],
                    'section_id' => $validated['section_id'],
                    'guardian' => $guardian->full_name,
                    'applied_fees_count' => $appliedFeesCount,
                ],
                tenantId: $tenant->id,
                userId: auth()->id()
            );
        });

        $statusMsg = "Student {$student->full_name} admitted successfully.";
        if ($appliedFeesCount > 0) {
            $statusMsg .= " {$appliedFeesCount} fee schedule(s) assigned.";
        }

        return redirect()->route('tenant.students.show', $student)
            ->with('status', $statusMsg);
    }

    public function show(Student $student): View
    {
        $tenant = app('currentTenant');
        $user = auth()->user();

        if (!$tenant || $student->tenant_id !== $tenant->id) {
            abort(404);
        }

        if ($user->isParent()) {
            if (!$user->children()->contains('id', $student->id)) {
                abort(403, 'You are not authorized to view this student profile.');
            }
        } elseif (!$user->hasPermission('students.view')) {
            abort(403, 'Missing permission: students.view');
        }

        $student->load([
            'guardians',
            'enrollments.academicYear',
            'enrollments.schoolClass',
            'enrollments.section'
        ]);

        $siblings = $student->siblings();

        return view('tenant.students.show', compact('student', 'siblings', 'tenant'));
    }
}
