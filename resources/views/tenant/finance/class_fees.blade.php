@extends('layouts.tenant')

@section('title', 'Class Student Fee Management — ' . $tenant->school_name)

@section('content')
<div class="space-y-6" x-data="{
    showAdjustModal: false,
    showAssignModal: false,
    assignStudentId: '',
    assignStudentName: '',
    assignStructureId: '{{ $feeStructures->first()?->id ?? '' }}',
    modalStudentName: '',
    modalStudentId: '',
    modalLedgerId: '',
    modalFeeHead: '',
    modalNetPayable: '',
    actionUrl: '',
    openAdjust(ledgerId, studentId, studentName, headName, netPayableFormatted) {
        this.modalStudentName = studentName;
        this.modalStudentId = studentId;
        this.modalLedgerId = ledgerId;
        this.modalFeeHead = headName;
        this.modalNetPayable = netPayableFormatted;
        this.actionUrl = '{{ url('/students') }}/' + studentId + '/fees/' + ledgerId + '/adjust';
        this.showAdjustModal = true;
    },
    openAssign(studentId, studentName) {
        this.assignStudentId = studentId || '';
        this.assignStudentName = studentName || '';
        this.showAssignModal = true;
    }
}">
    <!-- Top Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">Class Student Fees</h1>
            <p class="text-xs sm:text-sm text-gray-500 mt-1">
                Itemized quarterly billing schedules, fee heads, and adjustments organized student-by-student.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" @click="openAssign('', '')" class="px-3.5 py-2 text-xs font-bold text-white bg-purple-600 hover:bg-purple-700 rounded-xl shadow-sm transition">
                👤 + Assign Fee to Student
            </button>
            <a href="{{ route('tenant.finance.structures') }}" class="px-3.5 py-2 text-xs font-bold text-gray-700 bg-white border border-gray-300 rounded-xl hover:bg-gray-50 shadow-sm transition">
                ⚡ Fee Structures &amp; Heads
            </a>
            <a href="{{ route('tenant.finance.settings') }}" class="px-3.5 py-2 text-xs font-bold text-gray-700 bg-white border border-gray-300 rounded-xl hover:bg-gray-50 shadow-sm transition">
                ⚙️ Finance Settings
            </a>
        </div>
    </div>

    @if (session('status'))
        <div class="p-4 bg-green-50 border border-green-200 rounded-xl text-sm text-green-700 font-semibold">
            ✓ {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="p-4 bg-red-50 border border-red-200 rounded-xl text-sm text-red-700">
            <ul class="list-disc list-inside">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- Global Financial KPI Summary Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
        <div class="bg-white rounded-2xl p-4 sm:p-5 border border-gray-200 shadow-sm">
            <span class="text-[11px] font-bold text-gray-400 uppercase tracking-wider block">Total Billed</span>
            <div class="text-lg sm:text-xl font-extrabold text-gray-900 font-mono mt-1">
                {{ \App\Support\MoneyFormatter::format($totalBilled, $tenant) }}
            </div>
            <span class="text-[11px] text-gray-400">Curriculum fee schedules</span>
        </div>

        <div class="bg-white rounded-2xl p-4 sm:p-5 border border-gray-200 shadow-sm">
            <span class="text-[11px] font-bold text-indigo-500 uppercase tracking-wider block">Discounts</span>
            <div class="text-lg sm:text-xl font-extrabold text-indigo-700 font-mono mt-1">
                {{ \App\Support\MoneyFormatter::format($totalDiscount, $tenant) }}
            </div>
            <span class="text-[11px] text-gray-400">Scholarships &amp; concessions</span>
        </div>

        <div class="bg-white rounded-2xl p-4 sm:p-5 border border-gray-200 shadow-sm">
            <span class="text-[11px] font-bold text-blue-500 uppercase tracking-wider block">Net Payable</span>
            <div class="text-lg sm:text-xl font-extrabold text-blue-900 font-mono mt-1">
                {{ \App\Support\MoneyFormatter::format($totalNetPayable, $tenant) }}
            </div>
            <span class="text-[11px] text-gray-400">After policy adjustments</span>
        </div>

        <div class="bg-white rounded-2xl p-4 sm:p-5 border border-gray-200 shadow-sm">
            <span class="text-[11px] font-bold text-green-600 uppercase tracking-wider block">Collected</span>
            <div class="text-lg sm:text-xl font-extrabold text-green-700 font-mono mt-1">
                {{ \App\Support\MoneyFormatter::format($totalPaid, $tenant) }}
            </div>
            <span class="text-[11px] text-gray-400">Settled payments</span>
        </div>

        <div class="bg-white rounded-2xl p-4 sm:p-5 border border-gray-200 shadow-sm col-span-2 lg:col-span-1">
            <span class="text-[11px] font-bold text-red-500 uppercase tracking-wider block">Outstanding Due</span>
            <div class="text-lg sm:text-xl font-extrabold text-red-600 font-mono mt-1">
                {{ \App\Support\MoneyFormatter::format($totalDue, $tenant) }}
            </div>
            <span class="text-[11px] text-gray-400">{{ $totalStudents }} student(s) billed</span>
        </div>
    </div>

    <!-- Filter & Search Bar -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-4 sm:p-5">
        <form method="GET" action="{{ route('tenant.finance.class-fees') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
            <!-- Filter: Class -->
            <div>
                <label class="block text-[11px] font-bold text-gray-600 uppercase mb-1">Class</label>
                <select name="school_class_id" class="w-full rounded-xl border border-gray-300 p-2 text-xs outline-none bg-white font-medium">
                    <option value="">All Classes</option>
                    @foreach($classes as $c)
                        <option value="{{ $c->id }}" {{ request('school_class_id') == $c->id ? 'selected' : '' }}>
                            {{ $c->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <!-- Filter: Section -->
            <div>
                <label class="block text-[11px] font-bold text-gray-600 uppercase mb-1">Section</label>
                <select name="section_id" class="w-full rounded-xl border border-gray-300 p-2 text-xs outline-none bg-white font-medium">
                    <option value="">All Sections</option>
                    @foreach($classes as $c)
                        @foreach($c->sections as $sec)
                            <option value="{{ $sec->id }}" {{ request('section_id') == $sec->id ? 'selected' : '' }}>
                                {{ $c->name }} - {{ $sec->name }}
                            </option>
                        @endforeach
                    @endforeach
                </select>
            </div>

            <!-- Filter: Fee Structure -->
            <div>
                <label class="block text-[11px] font-bold text-gray-600 uppercase mb-1">Fee Schedule</label>
                <select name="fee_structure_id" class="w-full rounded-xl border border-gray-300 p-2 text-xs outline-none bg-white font-medium">
                    <option value="">All Schedules</option>
                    @foreach($feeStructures as $st)
                        <option value="{{ $st->id }}" {{ request('fee_structure_id') == $st->id ? 'selected' : '' }}>
                            {{ $st->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <!-- Filter: Status -->
            <div>
                <label class="block text-[11px] font-bold text-gray-600 uppercase mb-1">Status</label>
                <select name="status" class="w-full rounded-xl border border-gray-300 p-2 text-xs outline-none bg-white font-medium">
                    <option value="">All Statuses</option>
                    <option value="unpaid" {{ request('status') === 'unpaid' ? 'selected' : '' }}>Unpaid</option>
                    <option value="partial" {{ request('status') === 'partial' ? 'selected' : '' }}>Partial</option>
                    <option value="paid" {{ request('status') === 'paid' ? 'selected' : '' }}>Paid</option>
                    <option value="waived" {{ request('status') === 'waived' ? 'selected' : '' }}>Waived</option>
                </select>
            </div>

            <!-- Search: Student / Admission -->
            <div>
                <label class="block text-[11px] font-bold text-gray-600 uppercase mb-1">Search Student</label>
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Name or Adm No..."
                       class="w-full rounded-xl border border-gray-300 p-2 text-xs outline-none">
            </div>

            <!-- Action Buttons -->
            <div class="flex items-end gap-2">
                <button type="submit" class="flex-1 py-2 px-3 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-xl shadow-sm transition">
                    Filter
                </button>
                <a href="{{ route('tenant.finance.class-fees') }}" class="py-2 px-3 text-xs font-bold text-gray-600 bg-gray-100 hover:bg-gray-200 rounded-xl transition">
                    Reset
                </a>
            </div>
        </form>
    </div>

    <!-- Student by Student Fee Container -->
    <div class="space-y-6">
        @forelse($students as $student)
            @php
                $enrollment = $student->currentEnrollment;
                $studentTotalBase = $student->feeLedgers->sum('base_amount');
                $studentTotalDiscount = $student->feeLedgers->sum('discount_amount');
                $studentTotalNet = $student->feeLedgers->sum('net_payable_amount');
                $studentTotalPaid = $student->feeLedgers->sum('paid_amount');
                $studentTotalDue = max(0, $studentTotalNet - $studentTotalPaid);
                $walletBalance = $student->advanceBalance();
            @endphp

            <!-- 1 STUDENT SECTION -->
            <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
                <!-- Student Header Bar -->
                <div class="bg-gradient-to-r from-gray-50 to-blue-50/40 p-4 sm:p-5 border-b border-gray-200 flex flex-col md:flex-row md:items-center justify-between gap-4">
                    <div class="flex items-center gap-3">
                        <div class="w-11 h-11 rounded-2xl bg-blue-600 text-white font-extrabold text-sm flex items-center justify-center uppercase shadow-sm">
                            {{ substr($student->first_name, 0, 1) }}{{ substr($student->last_name, 0, 1) }}
                        </div>
                        <div>
                            <div class="flex items-center gap-2">
                                <a href="{{ route('tenant.students.fees.index', $student->id) }}" class="text-base font-extrabold text-gray-900 hover:text-blue-600 transition">
                                    {{ $student->full_name }}
                                </a>
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase font-mono bg-blue-100 text-blue-800">
                                    {{ $student->admission_number }}
                                </span>
                            </div>
                            <div class="text-xs text-gray-500 mt-0.5 flex flex-wrap items-center gap-x-2">
                                <span>Class: <strong class="text-gray-800">{{ $enrollment?->schoolClass?->name ?? 'Unassigned' }}</strong></span>
                                @if($enrollment?->section)
                                    <span>• Section: <strong class="text-gray-800">{{ $enrollment->section->name }}</strong></span>
                                @endif
                                @if($enrollment?->roll_number)
                                    <span>• Roll: <strong class="text-gray-800">{{ $enrollment->roll_number }}</strong></span>
                                @endif
                                @if($student->guardians->isNotEmpty())
                                    <span>• Guardian: <span class="text-gray-700">{{ $student->guardians->first()->full_name }} ({{ $student->guardians->first()->relationship }})</span></span>
                                @endif
                            </div>
                        </div>
                    </div>

                    <!-- Student Overall Financial KPI Badges -->
                    <div class="flex flex-wrap items-center gap-2 sm:gap-3">
                        @if($walletBalance > 0)
                            <span class="px-2.5 py-1 rounded-xl text-xs font-bold bg-purple-50 text-purple-700 border border-purple-200">
                                Advance Credit: {{ \App\Support\MoneyFormatter::format($walletBalance, $tenant) }}
                            </span>
                        @endif

                        @if($studentTotalDue === 0 && $student->feeLedgers->isNotEmpty())
                            <span class="px-3 py-1.5 rounded-xl text-xs font-extrabold bg-green-100 text-green-800 border border-green-200 flex items-center gap-1">
                                ✓ Paid in Full
                            </span>
                        @else
                            <div class="text-right">
                                <span class="text-[10px] uppercase font-bold text-gray-400 block">Total Due</span>
                                <span class="text-sm sm:text-base font-extrabold font-mono text-red-600">
                                    {{ \App\Support\MoneyFormatter::format($studentTotalDue, $tenant) }}
                                </span>
                            </div>
                        @endif

                        <button type="button"
                                @click="openAssign('{{ $student->id }}', '{{ addslashes($student->full_name) }}')"
                                class="px-3 py-1.5 text-xs font-bold text-purple-700 bg-purple-50 hover:bg-purple-100 border border-purple-200 rounded-xl shadow-xs transition inline-flex items-center gap-1 whitespace-nowrap"
                                title="Assign a fee schedule to this student">
                            + Add Fee
                        </button>
                        <a href="{{ route('tenant.students.fees.index', $student->id) }}"
                           class="px-3.5 py-1.5 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-xl shadow-sm transition inline-flex items-center gap-1 whitespace-nowrap">
                            💳 Collect / View
                        </a>
                    </div>
                </div>

                <!-- ALL QUARTER SECTIONS FOR THIS STUDENT -->
                <div class="p-4 sm:p-5 space-y-6">
                    @if(empty($student->quarterGroups))
                        <div class="p-6 text-center text-gray-400 text-xs bg-gray-50 rounded-xl border border-dashed border-gray-200">
                            No fee schedules assigned to {{ $student->first_name }} yet.
                            <a href="{{ route('tenant.finance.structures') }}" class="text-blue-600 font-bold hover:underline ml-1">
                                Assign Class Fees
                            </a>
                        </div>
                    @else
                        @foreach($student->quarterGroups as $quarterKey => $quarter)
                            <!-- 1 QUARTER SECTION -->
                            <div class="rounded-xl border border-gray-200 bg-white overflow-hidden shadow-xs">
                                <!-- Quarter Header -->
                                <div class="bg-gray-100/70 px-4 py-2.5 border-b border-gray-200 flex items-center justify-between">
                                    <div class="flex items-center gap-2">
                                        <span class="text-xs font-bold text-gray-800 uppercase tracking-wide">
                                            📅 {{ $quarter['name'] }}
                                        </span>
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-white text-gray-600 border border-gray-200">
                                            {{ $quarter['ledgers']->count() }} Item(s)
                                        </span>
                                    </div>
                                    <div class="text-xs text-gray-500 font-medium">
                                        Quarter Balance: <span class="font-mono font-bold {{ $quarter['total_due'] > 0 ? 'text-red-600' : 'text-green-700' }}">{{ \App\Support\MoneyFormatter::format($quarter['total_due'], $tenant) }}</span>
                                    </div>
                                </div>

                                <!-- Fee Line Items Table for This Quarter -->
                                <div class="overflow-x-auto">
                                    <table class="w-full text-left text-xs text-gray-600">
                                        <thead class="bg-gray-50/50 uppercase font-bold text-gray-500 border-b border-gray-200 text-[11px]">
                                            <tr>
                                                <th class="px-4 py-2.5">Fee Head / Schedule</th>
                                                <th class="px-4 py-2.5">Due Date</th>
                                                <th class="px-4 py-2.5 text-right">Base Amount</th>
                                                <th class="px-4 py-2.5 text-right">Discount</th>
                                                <th class="px-4 py-2.5 text-right">Net Payable</th>
                                                <th class="px-4 py-2.5 text-right">Paid</th>
                                                <th class="px-4 py-2.5 text-right">Due Balance</th>
                                                <th class="px-4 py-2.5 text-center">Status</th>
                                                <th class="px-4 py-2.5 text-right">Action</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-gray-100">
                                            @foreach($quarter['ledgers'] as $ledger)
                                                @php
                                                    $itemBalanceDue = max(0, $ledger->net_payable_amount - $ledger->paid_amount);
                                                @endphp
                                                <tr class="hover:bg-gray-50/80 transition">
                                                    <!-- Fee Head / Schedule -->
                                                    <td class="px-4 py-2.5">
                                                        <div class="font-bold text-gray-900">
                                                            {{ $ledger->feeStructure?->name ?? $ledger->feeHead?->name }}
                                                        </div>
                                                        <div class="text-[11px] text-gray-400 font-mono">
                                                            {{ $ledger->feeHead?->code }} • {{ $ledger->feeHead?->name }}
                                                        </div>
                                                    </td>

                                                    <!-- Due Date -->
                                                    <td class="px-4 py-2.5 font-mono whitespace-nowrap text-gray-700">
                                                        {{ $ledger->due_date ? $ledger->due_date->format('M d, Y') : '—' }}
                                                        @if($ledger->isOverdue())
                                                            <span class="text-[10px] text-red-600 font-bold block">Overdue</span>
                                                        @endif
                                                    </td>

                                                    <!-- Base Amount -->
                                                    <td class="px-4 py-2.5 text-right font-mono font-medium text-gray-800">
                                                        {{ \App\Support\MoneyFormatter::format($ledger->base_amount, $tenant) }}
                                                    </td>

                                                    <!-- Discount -->
                                                    <td class="px-4 py-2.5 text-right font-mono text-indigo-600 font-medium">
                                                        {{ $ledger->discount_amount > 0 ? '-' . \App\Support\MoneyFormatter::format($ledger->discount_amount, $tenant) : '—' }}
                                                    </td>

                                                    <!-- Net Payable -->
                                                    <td class="px-4 py-2.5 text-right font-mono font-bold text-gray-900">
                                                        {{ \App\Support\MoneyFormatter::format($ledger->net_payable_amount, $tenant) }}
                                                    </td>

                                                    <!-- Paid -->
                                                    <td class="px-4 py-2.5 text-right font-mono font-bold text-green-700">
                                                        {{ \App\Support\MoneyFormatter::format($ledger->paid_amount, $tenant) }}
                                                    </td>

                                                    <!-- Due Balance -->
                                                    <td class="px-4 py-2.5 text-right font-mono font-bold {{ $itemBalanceDue > 0 ? 'text-red-600' : 'text-gray-400' }}">
                                                        {{ \App\Support\MoneyFormatter::format($itemBalanceDue, $tenant) }}
                                                    </td>

                                                    <!-- Status Badge -->
                                                    <td class="px-4 py-2.5 text-center whitespace-nowrap">
                                                        @if ($ledger->status === 'paid')
                                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold uppercase bg-green-100 text-green-700">Paid</span>
                                                        @elseif ($ledger->status === 'partial')
                                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold uppercase bg-yellow-100 text-yellow-800">Partial</span>
                                                        @elseif ($ledger->status === 'waived')
                                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold uppercase bg-purple-100 text-purple-700">Waived</span>
                                                        @else
                                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold uppercase bg-red-100 text-red-700">Unpaid</span>
                                                        @endif
                                                    </td>

                                                    <!-- Action: Edit / Adjust Fee Button -->
                                                    <td class="px-4 py-2.5 text-right whitespace-nowrap space-x-1">
                                                        <button type="button"
                                                                @click="openAdjust('{{ $ledger->id }}', '{{ $student->id }}', '{{ addslashes($student->full_name) }}', '{{ addslashes($ledger->feeHead?->name ?? 'Fee') }}', '{{ \App\Support\MoneyFormatter::format($ledger->net_payable_amount, $tenant) }}')"
                                                                class="px-2.5 py-1 text-xs font-bold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 rounded-lg border border-indigo-200 transition inline-flex items-center gap-1"
                                                                title="Adjust / Change fee amount for this student">
                                                            ✏️ Edit Fee
                                                        </button>
                                                        <a href="{{ route('tenant.students.fees.ledgers.invoice', [$student->id, $ledger->id]) }}"
                                                           target="_blank"
                                                           class="px-2 py-1 text-xs font-bold text-gray-700 bg-gray-50 hover:bg-gray-100 rounded-lg border border-gray-200 transition inline-flex items-center"
                                                           title="Print Invoice PDF">
                                                            📄
                                                        </a>
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>

                                        <!-- TOTAL FEE LINE BELOW DESIGN -->
                                        <tfoot class="bg-gray-100/90 font-bold border-t-2 border-gray-300 text-gray-900 text-xs">
                                            <tr>
                                                <td class="px-4 py-3 uppercase tracking-wider font-extrabold text-gray-800">
                                                    ∑ {{ $quarter['name'] }} Total
                                                </td>
                                                <td class="px-4 py-3 text-gray-400 font-normal text-[11px]">—</td>
                                                <td class="px-4 py-3 text-right font-mono font-bold text-gray-800">
                                                    {{ \App\Support\MoneyFormatter::format($quarter['total_base'], $tenant) }}
                                                </td>
                                                <td class="px-4 py-3 text-right font-mono font-bold text-indigo-700">
                                                    {{ $quarter['total_discount'] > 0 ? '-' . \App\Support\MoneyFormatter::format($quarter['total_discount'], $tenant) : '—' }}
                                                </td>
                                                <td class="px-4 py-3 text-right font-mono font-extrabold text-blue-900">
                                                    {{ \App\Support\MoneyFormatter::format($quarter['total_net'], $tenant) }}
                                                </td>
                                                <td class="px-4 py-3 text-right font-mono font-extrabold text-green-700">
                                                    {{ \App\Support\MoneyFormatter::format($quarter['total_paid'], $tenant) }}
                                                </td>
                                                <td class="px-4 py-3 text-right font-mono font-extrabold {{ $quarter['total_due'] > 0 ? 'text-red-600' : 'text-green-700' }}">
                                                    {{ \App\Support\MoneyFormatter::format($quarter['total_due'], $tenant) }}
                                                </td>
                                                <td class="px-4 py-3 text-center">
                                                    @if($quarter['total_due'] === 0)
                                                        <span class="text-[10px] font-extrabold text-green-700 uppercase bg-green-50 px-2 py-0.5 rounded">Settled</span>
                                                    @else
                                                        <span class="text-[10px] font-extrabold text-red-600 uppercase bg-red-50 px-2 py-0.5 rounded">Balance</span>
                                                    @endif
                                                </td>
                                                <td class="px-4 py-3 text-right text-gray-400">—</td>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                            </div>
                        @endforeach
                    @endif
                </div>

                <!-- Student Section Overall Summary Footer -->
                <div class="bg-gray-50 px-5 py-4 border-t border-gray-200 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs">
                    <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-gray-600">
                        <span>Total Billed: <strong class="font-mono text-gray-900">{{ \App\Support\MoneyFormatter::format($studentTotalBase, $tenant) }}</strong></span>
                        <span>• Discounts: <strong class="font-mono text-indigo-700">{{ \App\Support\MoneyFormatter::format($studentTotalDiscount, $tenant) }}</strong></span>
                        <span>• Net Payable: <strong class="font-mono text-blue-900">{{ \App\Support\MoneyFormatter::format($studentTotalNet, $tenant) }}</strong></span>
                        <span>• Paid: <strong class="font-mono text-green-700">{{ \App\Support\MoneyFormatter::format($studentTotalPaid, $tenant) }}</strong></span>
                        <span>• Outstanding Due: <strong class="font-mono text-red-600">{{ \App\Support\MoneyFormatter::format($studentTotalDue, $tenant) }}</strong></span>
                    </div>

                    <div class="flex items-center gap-2">
                        <a href="{{ route('tenant.students.fees.index', $student->id) }}"
                           class="px-3 py-1.5 font-bold text-xs text-blue-700 bg-white border border-blue-200 hover:bg-blue-50 rounded-xl shadow-xs transition">
                            📑 Student Accounting
                        </a>
                        <a href="{{ route('tenant.students.fees.index', $student->id) }}"
                           class="px-3.5 py-1.5 font-bold text-xs text-white bg-green-600 hover:bg-green-700 rounded-xl shadow-xs transition">
                            💳 Collect Payment
                        </a>
                    </div>
                </div>
            </div>
        @empty
            <div class="bg-white rounded-2xl border border-gray-200 p-12 text-center text-gray-400">
                <span class="text-3xl block mb-2">🔍</span>
                <h4 class="text-base font-bold text-gray-700">No Student Records Found</h4>
                <p class="text-xs text-gray-500 mt-1">Try clearing or adjusting your search and filter criteria.</p>
                <div class="mt-4">
                    <a href="{{ route('tenant.finance.class-fees') }}" class="px-4 py-2 text-xs font-bold text-blue-600 bg-blue-50 rounded-xl hover:bg-blue-100 transition">
                        Reset Filters
                    </a>
                </div>
            </div>
        @endforelse

        @if($students->hasPages())
            <div class="p-4 bg-white rounded-2xl border border-gray-200 shadow-sm">
                {{ $students->links() }}
            </div>
        @endif
    </div>

    <!-- Modal: Adjust / Change Student Fee -->
    <div x-show="showAdjustModal" x-cloak class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl" @click.away="showAdjustModal = false">
            <div class="flex items-center justify-between mb-3 border-b border-gray-100 pb-3">
                <div>
                    <h3 class="text-base font-bold text-gray-900">Adjust / Change Student Fee</h3>
                    <p class="text-xs text-gray-500">
                        Student: <span class="font-bold text-gray-800" x-text="modalStudentName"></span>
                    </p>
                </div>
                <button type="button" @click="showAdjustModal = false" class="text-gray-400 hover:text-gray-600 text-lg font-bold">&times;</button>
            </div>

            <div class="bg-gray-50 p-3 rounded-xl mb-4 text-xs space-y-1">
                <div class="flex justify-between">
                    <span class="text-gray-500">Fee Head:</span>
                    <span class="font-semibold text-gray-800" x-text="modalFeeHead"></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Current Net Payable:</span>
                    <span class="font-bold font-mono text-gray-900" x-text="modalNetPayable"></span>
                </div>
            </div>

            <form :action="actionUrl" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-gray-700">Adjustment Type *</label>
                    <select name="adjustment_type" required class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none bg-white">
                        <option value="discount">Scholarship / Fee Concession (Reduces Payable)</option>
                        <option value="credit_note">Credit Note (Reduces Payable / Balance)</option>
                        <option value="fine_waived">Late Fine Waiver (Reduces Payable)</option>
                        <option value="debit_note">Debit Note (Increases Payable / Extra Charge)</option>
                        <option value="fine_added">Manual Late Fine (Increases Payable)</option>
                        <option value="proration_refund">Proration Refund</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-700">Adjustment Amount ({{ $tenant->currencySymbol() }}) *</label>
                    <input type="number" step="0.01" min="0.01" name="amount_decimal" required placeholder="e.g. 500.00"
                           class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none font-mono">
                    <p class="text-[11px] text-gray-400 mt-1">Enter the amount to credit, discount, or debit.</p>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-700">Reason / Justification *</label>
                    <textarea name="reason" rows="2" required placeholder="e.g. Sibling concession approved by Principal, or fee revised"
                              class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none"></textarea>
                </div>

                <div class="flex justify-end gap-2 pt-2 border-t border-gray-100">
                    <button type="button" @click="showAdjustModal = false" class="px-4 py-2 text-xs font-semibold text-gray-600 bg-gray-100 rounded-lg hover:bg-gray-200">
                        Cancel
                    </button>
                    <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-lg shadow">
                        Apply Adjustment
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Assign Fee Structure Schedule to Single Student -->
    <div x-show="showAssignModal" x-cloak class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl" @click.away="showAssignModal = false">
            <div class="flex items-center justify-between mb-4 border-b border-gray-100 pb-3">
                <div>
                    <h3 class="text-base font-bold text-gray-900">Assign Fee to Student</h3>
                    <p class="text-xs text-gray-500">
                        <span x-show="assignStudentName">For: <strong class="text-gray-800" x-text="assignStudentName"></strong></span>
                        <span x-show="!assignStudentName">Assign an individual fee schedule directly to a student</span>
                    </p>
                </div>
                <button type="button" @click="showAssignModal = false" class="text-gray-400 hover:text-gray-600 font-bold text-lg">&times;</button>
            </div>

            <form action="{{ route('tenant.finance.assign-student-fee') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-gray-700">Select Student *</label>
                    <select name="student_id" x-model="assignStudentId" required class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none bg-white font-medium">
                        <option value="">-- Choose Student --</option>
                        @foreach($allStudents ?? $students as $stOpt)
                            <option value="{{ $stOpt->id }}">
                                {{ $stOpt->full_name }} ({{ $stOpt->admission_number }}) — {{ $stOpt->currentEnrollment?->schoolClass?->name ?? 'Unassigned' }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-700">Select Fee Schedule *</label>
                    <select name="fee_structure_id" x-model="assignStructureId" required class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none bg-white font-medium">
                        @foreach($feeStructures as $st)
                            <option value="{{ $st->id }}">
                                {{ $st->name }} ({{ \App\Support\MoneyFormatter::format($st->amount, $tenant) }}) — {{ $st->feeHead?->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-700">Scholarship / Discount Policy (Optional)</label>
                    <select name="discount_policy_id" class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none bg-white">
                        <option value="">None (Standard Base Tuition)</option>
                        @foreach($discountPolicies as $p)
                            <option value="{{ $p->id }}">{{ $p->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-700">Custom Due Date (Optional Override)</label>
                    <input type="date" name="due_date" class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                    <p class="text-[11px] text-gray-400 mt-1">Leave blank to use schedule's standard due date.</p>
                </div>

                <div class="flex justify-end gap-2 pt-2 border-t border-gray-100">
                    <button type="button" @click="showAssignModal = false" class="px-4 py-2 text-xs font-semibold text-gray-600 bg-gray-100 rounded-lg hover:bg-gray-200">
                        Cancel
                    </button>
                    <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-purple-600 hover:bg-purple-700 rounded-lg shadow">
                        Assign Fee Schedule
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
