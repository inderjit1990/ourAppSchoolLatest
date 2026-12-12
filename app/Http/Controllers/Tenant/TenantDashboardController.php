<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Student;
use App\Models\StudentFeeLedger;
use App\Services\Academics\TimetableSubstitutionService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class TenantDashboardController extends Controller
{
    public function index(Request $request): View
    {
        $tenant = app('currentTenant');
        $user = auth()->user();

        if ($user && $user->isParent()) {
            return $this->parentDashboard($request, $tenant, $user);
        }

        if ($user && $user->isStudent()) {
            return app(StudentPortalController::class)->index($request);
        }

        $todaySchedule = $user
            ? app(TimetableSubstitutionService::class)->getDailyScheduleForTeacher($tenant->id, $user, now())
            : collect();

        return view('tenant.dashboard', compact('tenant', 'todaySchedule'));
    }

    /**
     * Dedicated dashboard view for Parents displaying only their child/children.
     */
    protected function parentDashboard(Request $request, $tenant, $user): View
    {
        $children = $user->children();

        $selectedChild = null;
        if ($children->isNotEmpty()) {
            $childId = $request->query('child_id', session('active_child_id', $children->first()->id));
            $selectedChild = $children->firstWhere('id', $childId) ?? $children->first();
            session(['active_child_id' => $selectedChild->id]);

            $selectedChild->load([
                'currentEnrollment.schoolClass',
                'currentEnrollment.section.classTeacher',
                'guardians',
                'advanceWallet',
            ]);
        }

        $ledgers = collect();
        $payments = collect();
        $totalBilled = 0;
        $totalNetPayable = 0;
        $totalPaid = 0;
        $totalNetDue = 0;
        $advanceBalance = 0;

        if ($selectedChild) {
            $ledgers = StudentFeeLedger::with(['feeHead.taxRate', 'feeStructure', 'adjustments'])
                ->where('tenant_id', $tenant->id)
                ->where('student_id', $selectedChild->id)
                ->latest('due_date')
                ->get();

            $payments = Payment::with(['collector', 'allocations.ledger.feeHead'])
                ->where('tenant_id', $tenant->id)
                ->where('student_id', $selectedChild->id)
                ->latest('paid_at')
                ->get();

            $totalBilled = $ledgers->sum('base_amount');
            $totalNetPayable = $ledgers->sum('net_payable_amount');
            $totalPaid = $ledgers->sum('paid_amount');
            $totalNetDue = max(0, $totalNetPayable - $totalPaid);
            $advanceBalance = $selectedChild->advanceBalance();
        }

        return view('tenant.parent.dashboard', compact(
            'tenant',
            'user',
            'children',
            'selectedChild',
            'ledgers',
            'payments',
            'totalBilled',
            'totalNetPayable',
            'totalPaid',
            'totalNetDue',
            'advanceBalance'
        ));
    }

    public function subscriptionExpired(): View
    {
        $tenant = app('currentTenant');
        return view('tenant.subscription_expired', compact('tenant'));
    }

    // Step 1B verification feature test stubs
    public function fees(): Response
    {
        return response('Fees Module Workspace', 200);
    }

    public function bulkImport(): Response
    {
        return response('Bulk Import Module Workspace', 200);
    }

    public function attendance(): Response
    {
        return response('Attendance Module Workspace', 200);
    }

    public function smsAlerts(): View
    {
        if (!auth()->user()?->hasAnyPermission(['settings.manage', 'notices.manage'])) {
            abort(403, 'Unauthorized to access SMS & Notification Alerts.');
        }

        $tenant = app('currentTenant');
        $settings = \App\Models\TenantNotificationSetting::forTenant($tenant);
        $recentAlerts = \App\Models\AttendanceRecord::where('tenant_id', $tenant->id)
            ->where('status', 'absent')
            ->with(['student', 'session.schoolClass', 'session.section'])
            ->latest('updated_at')
            ->limit(25)
            ->get();

        return view('tenant.sms_alerts.index', compact('tenant', 'settings', 'recentAlerts'));
    }
}
