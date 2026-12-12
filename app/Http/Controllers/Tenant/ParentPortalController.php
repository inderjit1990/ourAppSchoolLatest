<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\AbsenteeCatchupPack;
use App\Models\AttendanceRecord;
use App\Models\LectureNote;
use App\Models\Notice;
use App\Models\Payment;
use App\Models\StudentFeeLedger;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ParentPortalController extends Controller
{
    public function index(Request $request): View
    {
        $tenant = app('currentTenant');
        $user = auth()->user();

        if (!$user || !$user->isParent()) {
            abort(403, 'Only parent accounts may access the Parent Portal.');
        }

        $children = $user->children();
        $selectedChild = null;

        if ($request->filled('student_id') || $request->filled('child_id')) {
            $requestedId = $request->query('student_id') ?? $request->query('child_id');
            $selectedChild = $children->firstWhere('id', $requestedId);
            if (!$selectedChild) {
                abort(403, 'Unauthorized: This student is not linked to your parent account.');
            }
            session(['active_child_id' => $selectedChild->id]);
        } elseif ($children->isNotEmpty()) {
            $sessionChildId = session('active_child_id', $children->first()->id);
            $selectedChild = $children->firstWhere('id', $sessionChildId) ?? $children->first();
            session(['active_child_id' => $selectedChild->id]);
        }

        $ledgers = collect();
        $payments = collect();
        $catchupCards = collect();
        $attendanceSummary = ['present' => 0, 'absent' => 0, 'total' => 0, 'percentage' => 100];
        $notices = collect();
        $totalBilled = 0;
        $totalNetPayable = 0;
        $totalPaid = 0;
        $totalNetDue = 0;
        $advanceBalance = 0;

        if ($selectedChild) {
            $selectedChild->load([
                'currentEnrollment.schoolClass',
                'currentEnrollment.section.classTeacher',
                'guardians',
                'advanceWallet',
            ]);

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

            // Attendance summary for current month
            $attRecords = AttendanceRecord::where('tenant_id', $tenant->id)
                ->where('student_id', $selectedChild->id)
                ->whereHas('session', fn ($q) => $q->whereMonth('attendance_date', now()->month)->whereYear('attendance_date', now()->year))
                ->get();

            $totalAtt = $attRecords->count();
            $presentAtt = $attRecords->whereIn('status', ['present', 'late', 'excused'])->count();
            $absentAtt = $attRecords->where('status', 'absent')->count();
            $attendanceSummary = [
                'present' => $presentAtt,
                'absent' => $absentAtt,
                'total' => $totalAtt,
                'percentage' => $totalAtt > 0 ? round(($presentAtt / $totalAtt) * 100, 1) : 100,
            ];

            // Absentee Catchup Packs ("What You Missed Today")
            $packs = AbsenteeCatchupPack::where('tenant_id', $tenant->id)
                ->where('student_id', $selectedChild->id)
                ->where('status', '!=', 'completed')
                ->latest('catchup_date')
                ->limit(10)
                ->get();

            $sectionId = $selectedChild->currentEnrollment?->section_id;
            foreach ($packs as $pack) {
                $notes = LectureNote::where('tenant_id', $tenant->id)
                    ->where('is_published', true)
                    ->whereDate('lecture_date', $pack->catchup_date->toDateString())
                    ->when($sectionId, fn ($q) => $q->where('section_id', $sectionId))
                    ->with(['subject', 'attachments', 'teacher'])
                    ->get();

                $catchupCards->push([
                    'pack' => $pack,
                    'notes' => $notes,
                ]);
            }

            // School Notices filtered for parents/students or child's class
            $classId = $selectedChild->currentEnrollment?->school_class_id;
            $notices = Notice::where('tenant_id', $tenant->id)
                ->where(function ($q) use ($classId) {
                    $q->whereIn('audience', ['all', 'parents_and_students'])
                      ->orWhereNull('audience');
                    if ($classId) {
                        $q->orWhere(function ($cq) use ($classId) {
                            $cq->where('audience', 'specific_class')
                               ->where('school_class_id', $classId);
                        });
                    }
                })
                ->latest()
                ->limit(10)
                ->get();
        }

        $todaySchedule = ($selectedChild && $selectedChild->currentEnrollment?->section_id)
            ? app(\App\Services\Academics\TimetableSubstitutionService::class)->getDailyScheduleForSection(
                $tenant->id,
                $selectedChild->currentEnrollment->section_id,
                now(),
                $selectedChild->currentEnrollment->academic_year_id
            )
            : collect();

        return view('tenant.portal.parent', compact(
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
            'advanceBalance',
            'attendanceSummary',
            'catchupCards',
            'notices',
            'todaySchedule'
        ));
    }
}
