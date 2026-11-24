<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use Illuminate\View\View;

class SuperAdminDashboardController extends Controller
{
    public function index(): View
    {
        $kpis = [
            'total_schools' => Tenant::count(),
            'active_trials' => Tenant::where('status', 'trial')->count(),
            'paid_subscriptions' => Tenant::where('status', 'active')->count(),
            'suspended_schools' => Tenant::where('status', 'suspended')->count(),
            'expiring_trials' => Tenant::where('status', 'trial')
                ->whereBetween('trial_ends_at', [now(), now()->addDays(7)])
                ->count(),
            'total_students' => 0, // SIS tables added in Step 2
        ];

        $recentTenants = Tenant::with('plan')->latest()->take(6)->get();

        return view('super_admin.dashboard', compact('kpis', 'recentTenants'));
    }
}
