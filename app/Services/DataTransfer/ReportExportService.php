<?php

namespace App\Services\DataTransfer;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\FeeAdjustment;
use App\Models\Payment;
use App\Models\Student;
use App\Models\StudentFeeLedger;
use App\Models\Tenant;
use App\Models\User;
use App\Support\MoneyFormatter;
use Carbon\Carbon;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

class ReportExportService
{
    /**
     * 1. Student & Parent Master Directory data
     */
    public function getStudentsDirectory(Tenant $tenant, array $filters = []): array
    {
        $query = Student::where('tenant_id', $tenant->id)
            ->with([
                'guardians',
                'enrollments.academicYear',
                'enrollments.schoolClass',
                'enrollments.section',
                'currentEnrollment.schoolClass',
                'currentEnrollment.section',
            ])
            ->orderBy('admission_number');

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (!empty($filters['academic_year_id']) || !empty($filters['school_class_id']) || !empty($filters['section_id'])) {
            $query->whereHas('enrollments', function ($q) use ($filters) {
                if (!empty($filters['academic_year_id'])) {
                    $q->where('academic_year_id', $filters['academic_year_id']);
                }
                if (!empty($filters['school_class_id'])) {
                    $q->where('school_class_id', $filters['school_class_id']);
                }
                if (!empty($filters['section_id'])) {
                    $q->where('section_id', $filters['section_id']);
                }
            });
        }

        $students = $query->get();

        return $students->map(function (Student $s) use ($filters) {
            $enrollment = !empty($filters['academic_year_id'])
                ? $s->enrollments->firstWhere('academic_year_id', $filters['academic_year_id'])
                : ($s->currentEnrollment ?? $s->enrollments->first());

            $primaryGuardian = $s->guardians->firstWhere('pivot.is_primary_payer', true)
                ?? $s->guardians->first();

            return [
                'admission_number' => $s->admission_number,
                'student_name' => $s->full_name,
                'class_name' => $enrollment?->schoolClass?->name ?? 'Unassigned',
                'section_name' => $enrollment?->section?->name ?? '-',
                'roll_number' => $enrollment?->roll_number ?? '-',
                'dob' => $s->dob?->format('Y-m-d') ?? '-',
                'gender' => ucfirst((string) $s->gender),
                'blood_group' => $s->blood_group ?? '-',
                'guardian_name' => $primaryGuardian?->full_name ?? '-',
                'relationship' => $primaryGuardian ? ucfirst((string) $primaryGuardian->relationship) : '-',
                'guardian_phone' => $primaryGuardian?->phone ?? '-',
                'guardian_email' => $primaryGuardian?->email ?? '-',
                'address' => $primaryGuardian?->address ?? '-',
                'status' => ucfirst((string) $s->status),
            ];
        })->all();
    }

    /**
     * 2. Staff & Roles Roster data
     */
    public function getStaffRoster(Tenant $tenant): array
    {
        $staff = User::where('tenant_id', $tenant->id)
            ->where('role', '!=', 'parent')
            ->with('roles')
            ->orderBy('name')
            ->get();

        return $staff->map(function (User $u) {
            $roleNames = $u->roles->pluck('name')->implode(', ');
            if ($roleNames === '') {
                $roleNames = ucfirst(str_replace('_', ' ', (string) $u->role));
            }

            return [
                'name' => $u->name,
                'email' => $u->email,
                'phone' => $u->phone ?? '-',
                'assigned_roles' => $roleNames,
                'status' => $u->is_active ? 'Active' : 'Inactive',
                'last_login_at' => $u->last_login_at?->format('Y-m-d H:i') ?? 'Never',
            ];
        })->all();
    }

    /**
     * 3. Fee Defaulters & Outstanding Dues data
     */
    public function getFeeDefaulters(Tenant $tenant, array $filters = []): array
    {
        $query = StudentFeeLedger::where('tenant_id', $tenant->id)
            ->whereIn('status', ['unpaid', 'partial'])
            ->whereRaw('net_payable_amount > paid_amount')
            ->with([
                'student.guardians',
                'student.currentEnrollment.schoolClass',
                'student.currentEnrollment.section',
                'feeHead',
            ])
            ->orderBy('due_date');

        if (!empty($filters['fee_head_id'])) {
            $query->where('fee_head_id', $filters['fee_head_id']);
        }

        if (!empty($filters['overdue_only']) && filter_var($filters['overdue_only'], FILTER_VALIDATE_BOOLEAN)) {
            $query->whereDate('due_date', '<', Carbon::today()->toDateString());
        }

        if (!empty($filters['school_class_id']) || !empty($filters['section_id'])) {
            $query->whereHas('student.currentEnrollment', function ($q) use ($filters) {
                if (!empty($filters['school_class_id'])) {
                    $q->where('school_class_id', $filters['school_class_id']);
                }
                if (!empty($filters['section_id'])) {
                    $q->where('section_id', $filters['section_id']);
                }
            });
        }

        $today = Carbon::today();

        return $query->get()->map(function (StudentFeeLedger $l) use ($tenant, $today) {
            $student = $l->student;
            $enrollment = $student?->currentEnrollment;
            $classSection = $enrollment
                ? trim(($enrollment->schoolClass?->name ?? '') . ($enrollment->section ? ' - ' . $enrollment->section->name : ''))
                : 'Unassigned';

            $primaryGuardian = $student?->guardians->firstWhere('pivot.is_primary_payer', true)
                ?? $student?->guardians->first();

            $daysOverdue = ($l->due_date && $l->due_date->lt($today))
                ? (int) $l->due_date->diffInDays($today)
                : 0;

            $balanceDue = $l->remainingDue();

            return [
                'admission_number' => $student?->admission_number ?? '-',
                'student_name' => $student?->full_name ?? '-',
                'class_section' => $classSection,
                'guardian_name' => $primaryGuardian?->full_name ?? '-',
                'guardian_phone' => $primaryGuardian?->phone ?? '-',
                'invoice_number' => $l->invoice_number,
                'fee_head' => $l->feeHead?->name ?? '-',
                'due_date' => $l->due_date?->format('Y-m-d') ?? '-',
                'days_overdue' => $daysOverdue,
                'net_payable' => MoneyFormatter::format($l->net_payable_amount, $tenant),
                'paid_amount' => MoneyFormatter::format($l->paid_amount, $tenant),
                'balance_due' => MoneyFormatter::format($balanceDue, $tenant),
                'net_payable_minor' => $l->net_payable_amount,
                'paid_amount_minor' => $l->paid_amount,
                'balance_due_minor' => $balanceDue,
            ];
        })->all();
    }

    /**
     * 4. Daily / Date-Range Fee Collection Register data
     */
    public function getFeeCollections(Tenant $tenant, array $filters = []): array
    {
        $query = Payment::where('tenant_id', $tenant->id)
            ->with([
                'student.currentEnrollment.schoolClass',
                'student.currentEnrollment.section',
                'collector',
            ])
            ->latest('paid_at');

        if (!empty($filters['from_date'])) {
            $query->whereDate('paid_at', '>=', $filters['from_date']);
        }
        if (!empty($filters['to_date'])) {
            $query->whereDate('paid_at', '<=', $filters['to_date']);
        }
        if (!empty($filters['payment_mode'])) {
            $query->where('payment_mode', $filters['payment_mode']);
        }
        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return $query->get()->map(function (Payment $p) use ($tenant) {
            $student = $p->student;
            $enrollment = $student?->currentEnrollment;
            $classSection = $enrollment
                ? trim(($enrollment->schoolClass?->name ?? '') . ($enrollment->section ? ' - ' . $enrollment->section->name : ''))
                : 'Unassigned';

            $reference = $p->cheque_number ?: ($p->gateway_transaction_id ?: '-');

            return [
                'receipt_number' => $p->receipt_number,
                'paid_date' => $p->paid_at?->format('Y-m-d H:i') ?? '-',
                'admission_number' => $student?->admission_number ?? '-',
                'student_name' => $student?->full_name ?? '-',
                'class_section' => $classSection,
                'payment_mode' => ucfirst(str_replace('_', ' ', (string) $p->payment_mode)),
                'payment_mode_raw' => $p->payment_mode,
                'reference_no' => $reference,
                'collected_by' => $p->collector?->name ?? 'System',
                'total_amount' => MoneyFormatter::format($p->total_amount, $tenant),
                'total_amount_minor' => $p->total_amount,
                'status' => ucfirst((string) $p->status),
                'status_raw' => $p->status,
            ];
        })->all();
    }

    /**
     * 5. Fee Adjustments, Credit/Debit Notes & Waivers Audit data
     */
    public function getFeeAdjustments(Tenant $tenant, array $filters = []): array
    {
        $query = FeeAdjustment::where('tenant_id', $tenant->id)
            ->with(['ledger.student', 'creator', 'approver'])
            ->latest('created_at');

        if (!empty($filters['from_date'])) {
            $query->whereDate('created_at', '>=', $filters['from_date']);
        }
        if (!empty($filters['to_date'])) {
            $query->whereDate('created_at', '<=', $filters['to_date']);
        }
        if (!empty($filters['adjustment_type'])) {
            $query->where('adjustment_type', $filters['adjustment_type']);
        }

        return $query->get()->map(function (FeeAdjustment $adj) use ($tenant) {
            return [
                'reference_number' => $adj->reference_number,
                'date' => $adj->created_at?->format('Y-m-d H:i') ?? '-',
                'invoice_number' => $adj->ledger?->invoice_number ?? '-',
                'student_name' => $adj->ledger?->student?->full_name ?? '-',
                'adjustment_type' => $adj->adjustment_type,
                'direction' => ucfirst((string) $adj->direction),
                'amount' => MoneyFormatter::format($adj->amount, $tenant),
                'amount_minor' => $adj->amount,
                'reason' => $adj->reason,
                'created_by' => $adj->creator?->name ?? 'System',
                'approved_by' => $adj->approver?->name ?? '-',
            ];
        })->all();
    }

    /**
     * 6. Student Fee Summary Statement data (one row per active student)
     */
    public function getStudentFeeSummary(Tenant $tenant, array $filters = []): array
    {
        $query = Student::where('tenant_id', $tenant->id)
            ->where('status', 'active')
            ->with([
                'currentEnrollment.schoolClass',
                'currentEnrollment.section',
                'feeLedgers' => fn ($q) => $q->where('status', '!=', 'cancelled'),
                'feeLedgers.adjustments',
                'advanceWallet',
            ])
            ->orderBy('admission_number');

        if (!empty($filters['school_class_id'])) {
            $query->whereHas('currentEnrollment', fn ($q) => $q->where('school_class_id', $filters['school_class_id']));
        }

        return $query->get()->map(function (Student $s) use ($tenant) {
            $enrollment = $s->currentEnrollment;
            $classSection = $enrollment
                ? trim(($enrollment->schoolClass?->name ?? '') . ($enrollment->section ? ' - ' . $enrollment->section->name : ''))
                : 'Unassigned';

            $ledgers = $s->feeLedgers;
            $totalBilled = $ledgers->sum('base_amount') + $ledgers->sum('tax_amount');

            $creditAdj = 0;
            $debitAdj = 0;
            foreach ($ledgers as $l) {
                $creditAdj += $l->discount_amount;
                $debitAdj += $l->fine_amount;
                foreach ($l->adjustments as $adj) {
                    if ($adj->adjustment_type === 'discount') {
                        continue; // Initial discount already counted in discount_amount
                    }
                    if ($adj->direction === 'credit') {
                        $creditAdj += $adj->amount;
                    } else {
                        $debitAdj += $adj->amount;
                    }
                }
            }

            $netPayable = $ledgers->sum('net_payable_amount');
            $totalPaid = $ledgers->sum('paid_amount');
            $advanceBalance = (int) ($s->advanceWallet?->balance ?? 0);
            $netBalanceDue = max(0, $netPayable - $totalPaid);

            return [
                'admission_number' => $s->admission_number,
                'student_name' => $s->full_name,
                'class_section' => $classSection,
                'total_billed' => MoneyFormatter::format($totalBilled, $tenant),
                'total_discounts' => MoneyFormatter::format($creditAdj, $tenant),
                'total_fines' => MoneyFormatter::format($debitAdj, $tenant),
                'net_payable' => MoneyFormatter::format($netPayable, $tenant),
                'total_paid' => MoneyFormatter::format($totalPaid, $tenant),
                'advance_wallet' => MoneyFormatter::format($advanceBalance, $tenant),
                'net_balance_due' => MoneyFormatter::format($netBalanceDue, $tenant),
                'net_payable_minor' => $netPayable,
                'total_paid_minor' => $totalPaid,
                'net_balance_due_minor' => $netBalanceDue,
            ];
        })->all();
    }

    /**
     * Stream/write any report dataset into a formatted .xlsx or .csv file and return its temp path.
     */
    public function exportToFile(
        Tenant $tenant,
        string $reportTitle,
        array $headers,
        array $rows,
        string $format = 'xlsx'
    ): string {
        $ext = strtolower($format) === 'csv' ? 'csv' : 'xlsx';
        $tempPath = tempnam(sys_get_temp_dir(), 'exp_') . '.' . $ext;

        $writer = $ext === 'csv' ? new CsvWriter() : new XlsxWriter();
        $writer->openToFile($tempPath);

        $titleStyle = (new Style())->withFontBold(true)->withFontSize(12);
        $metaStyle = (new Style())->withFontColor(Color::rgb(100, 116, 139));
        $headerStyle = (new Style())->withFontBold(true)->withBackgroundColor(Color::rgb(226, 232, 240));

        // Metadata banner row
        $metaBanner = [
            $tenant->school_name,
            $reportTitle,
            'Exported: ' . now()->format('Y-m-d H:i:s'),
            'Currency: ' . $tenant->currency() . ' (' . $tenant->currencySymbol() . ')',
        ];
        $writer->addRow($ext === 'xlsx' ? Row::fromValuesWithStyle($metaBanner, $titleStyle) : Row::fromValues($metaBanner));

        // Blank separator
        $writer->addRow($ext === 'xlsx' ? Row::fromValuesWithStyle([''], $metaStyle) : Row::fromValues(['']));

        // Column headers
        $writer->addRow($ext === 'xlsx' ? Row::fromValuesWithStyle($headers, $headerStyle) : Row::fromValues($headers));

        // Data rows
        foreach ($rows as $rowValues) {
            $writer->addRow(Row::fromValues(array_values($rowValues)));
        }

        $writer->close();

        return $tempPath;
    }

    /**
     * 7. Monthly Attendance Register Matrix
     *
     * @return array{days_in_month: int, working_days: int, session_dates: array, rows: array}
     */
    public function getMonthlyAttendanceRegister(
        Tenant $tenant,
        string $sectionId,
        string $month
    ): array {
        $start = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $daysInMonth = $start->daysInMonth;

        $sessions = AttendanceSession::where('tenant_id', $tenant->id)
            ->where('section_id', $sectionId)
            ->whereBetween('attendance_date', [$start->toDateString(), $end->toDateString()])
            ->with('records')
            ->orderBy('attendance_date')
            ->get();

        $sessionsByDay = [];
        foreach ($sessions as $session) {
            $day = (int) $session->attendance_date->format('j');
            $sessionsByDay[$day] = $session;
        }

        $workingDays = count($sessionsByDay);

        $enrollments = \App\Models\Enrollment::where('tenant_id', $tenant->id)
            ->where('section_id', $sectionId)
            ->where('status', 'active')
            ->whereHas('student', fn ($q) => $q->where('status', 'active'))
            ->with('student')
            ->orderBy('roll_number')
            ->get();

        $rows = [];
        foreach ($enrollments as $enrollment) {
            $student = $enrollment->student;
            if (!$student) {
                continue;
            }

            $daily = [];
            $presentUnits = 0.0;
            $absentCount = 0;

            for ($d = 1; $d <= $daysInMonth; $d++) {
                $session = $sessionsByDay[$d] ?? null;
                $rec = $session ? $session->records->firstWhere('student_id', $student->id) : null;

                if ($rec) {
                    $code = match ($rec->status) {
                        'present' => 'P',
                        'absent' => 'A',
                        'late' => 'L',
                        'half_day' => 'H',
                        'excused' => 'E',
                        default => '-',
                    };
                    $daily[$d] = [
                        'status' => $rec->status,
                        'code' => $code,
                    ];

                    if (in_array($rec->status, ['present', 'late', 'excused'], true)) {
                        $presentUnits += 1.0;
                    } elseif ($rec->status === 'half_day') {
                        $presentUnits += 0.5;
                    } elseif ($rec->status === 'absent') {
                        $absentCount++;
                    }
                } else {
                    $daily[$d] = [
                        'status' => null,
                        'code' => '-',
                    ];
                }
            }

            $percentage = $workingDays > 0
                ? round(($presentUnits / $workingDays) * 100, 1)
                : 100.0;

            $rows[] = [
                'student_id' => $student->id,
                'admission_number' => $student->admission_number,
                'student_name' => $student->full_name,
                'roll_number' => $enrollment->roll_number ?? '-',
                'daily' => $daily,
                'working_days' => $workingDays,
                'days_present' => $presentUnits,
                'days_absent' => $absentCount,
                'attendance_percentage' => $percentage,
                'below_threshold' => $workingDays > 0 && $percentage < 75.0,
            ];
        }

        return [
            'days_in_month' => $daysInMonth,
            'working_days' => $workingDays,
            'session_days' => array_keys($sessionsByDay),
            'rows' => $rows,
        ];
    }
}
