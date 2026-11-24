<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\CountryHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StaffController extends Controller
{
    public function index(): View
    {
        $tenant = app('currentTenant');
        $staffMembers = $tenant->users()
            ->whereIn('role', ['teacher', 'accountant', 'school_admin'])
            ->latest()
            ->paginate(15);
        $dialCodes = CountryHelper::dialCodes();

        return view('tenant.staff.index', compact('staffMembers', 'tenant', 'dialCodes'));
    }

    public function store(Request $request): RedirectResponse
    {
        $tenant = app('currentTenant');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->where('tenant_id', $tenant->id),
            ],
            'phone_dial_code' => ['nullable', 'string', 'max:10'],
            'phone' => ['nullable', 'string', 'max:30'],
            'role' => ['required', 'in:teacher,accountant,school_admin'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        $normalizedPhone = CountryHelper::normalizePhone(
            $validated['phone_dial_code'] ?? null,
            $validated['phone'] ?? null
        );

        User::create([
            'tenant_id' => $tenant->id,
            'name' => $validated['name'],
            'email' => strtolower($validated['email']),
            'phone' => $normalizedPhone,
            'role' => $validated['role'],
            'password' => Hash::make($validated['password']),
            'email_verified_at' => now(),
            'is_active' => true,
        ]);

        return back()->with('status', "Staff member {$validated['name']} registered successfully.");
    }
}
