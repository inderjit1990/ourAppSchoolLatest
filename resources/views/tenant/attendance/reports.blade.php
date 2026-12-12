@extends('layouts.tenant')

@section('title', 'Monthly Attendance Register — ' . $tenant->school_name)

@section('content')
<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">Monthly Attendance Register</h1>
            <p class="text-xs sm:text-sm text-gray-500 mt-1">
                Student-by-student attendance matrix. Students below 75% attendance are highlighted in red.
            </p>
        </div>
        @if($selectedSection)
            <div class="flex gap-2">
                <a href="{{ route('tenant.attendance.reports.export', ['section_id' => $selectedSection->id, 'month' => $month, 'format' => 'xlsx']) }}"
                   class="px-4 py-2 text-xs font-bold text-white bg-emerald-600 rounded-xl hover:bg-emerald-700 shadow-sm">
                    ⬇ Export Monthly Register (.xlsx)
                </a>
                <a href="{{ route('tenant.attendance.reports.export', ['section_id' => $selectedSection->id, 'month' => $month, 'format' => 'csv']) }}"
                   class="px-4 py-2 text-xs font-bold text-blue-700 bg-blue-50 border border-blue-200 rounded-xl hover:bg-blue-100">
                    ⬇ Export CSV
                </a>
            </div>
        @endif
    </div>

    <!-- Filter Bar -->
    <form method="GET" action="{{ route('tenant.attendance.reports') }}" class="bg-white rounded-2xl border border-gray-200 shadow-sm p-4 flex flex-wrap items-end gap-4">
        <div class="min-w-[200px] flex-1">
            <label class="block text-xs font-semibold text-gray-700 mb-1">Class &amp; Section</label>
            <select name="section_id" onchange="this.form.submit()" class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs bg-white font-semibold">
                @forelse($availableSections as $sec)
                    <option value="{{ $sec->id }}" @selected($selectedSection?->id === $sec->id)>
                        {{ $sec->schoolClass?->name }} — Section {{ $sec->name }}
                    </option>
                @empty
                    <option value="">No assigned sections available</option>
                @endforelse
            </select>
        </div>

        <div>
            <label class="block text-xs font-semibold text-gray-700 mb-1">Month</label>
            <input type="month" name="month" value="{{ $month }}" onchange="this.form.submit()"
                   class="rounded-xl border border-gray-300 px-3 py-2 text-xs bg-white font-mono">
        </div>

        <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-gray-800 rounded-xl hover:bg-gray-900">
            View Register
        </button>
    </form>

    <!-- Matrix Table -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
            <div class="font-bold text-gray-800">
                Working Days Recorded: <span class="font-mono text-blue-700">{{ $register['working_days'] }}</span>
            </div>
            <div class="flex flex-wrap gap-2 text-[11px] font-bold">
                <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800">P = Present</span>
                <span class="px-2 py-0.5 rounded bg-red-100 text-red-800">A = Absent</span>
                <span class="px-2 py-0.5 rounded bg-amber-100 text-amber-800">L = Late</span>
                <span class="px-2 py-0.5 rounded bg-blue-100 text-blue-800">H = Half-Day</span>
                <span class="px-2 py-0.5 rounded bg-purple-100 text-purple-800">E = Excused</span>
            </div>
        </div>

        <div class="overflow-x-auto border border-gray-200 rounded-xl">
            <table class="min-w-full text-[11px] text-left">
                <thead class="bg-gray-50 text-gray-600 uppercase">
                    <tr>
                        <th class="px-3 py-2.5 sticky left-0 bg-gray-50 z-10">Roll / Student</th>
                        @for($d = 1; $d <= $register['days_in_month']; $d++)
                            <th class="px-1.5 py-2.5 text-center font-mono">{{ $d }}</th>
                        @endfor
                        <th class="px-2.5 py-2.5 text-right">Present</th>
                        <th class="px-2.5 py-2.5 text-right">Attendance %</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($register['rows'] as $row)
                        <tr class="{{ $row['below_threshold'] ? 'bg-red-50/40' : 'hover:bg-gray-50' }}">
                            <td class="px-3 py-2 sticky left-0 bg-white z-10 whitespace-nowrap font-semibold text-gray-900 border-r border-gray-100">
                                <span class="font-mono text-gray-400 mr-1">{{ $row['roll_number'] }}</span>
                                {{ $row['student_name'] }}
                            </td>
                            @for($d = 1; $d <= $register['days_in_month']; $d++)
                                @php
                                    $cell = $row['daily'][$d] ?? ['code' => '-', 'status' => null];
                                    $pillCls = match($cell['code']) {
                                        'P' => 'bg-emerald-100 text-emerald-800',
                                        'A' => 'bg-red-100 text-red-800',
                                        'L' => 'bg-amber-100 text-amber-800',
                                        'H' => 'bg-blue-100 text-blue-800',
                                        'E' => 'bg-purple-100 text-purple-800',
                                        default => 'text-gray-300',
                                    };
                                @endphp
                                <td class="px-1 py-2 text-center">
                                    <span class="inline-block w-5 h-5 leading-5 rounded font-bold text-[10px] {{ $pillCls }}">
                                        {{ $cell['code'] }}
                                    </span>
                                </td>
                            @endfor
                            <td class="px-2.5 py-2 text-right font-mono font-semibold whitespace-nowrap">
                                {{ $row['days_present'] }} / {{ $row['working_days'] }}
                            </td>
                            <td class="px-2.5 py-2 text-right font-mono font-bold whitespace-nowrap">
                                <span class="px-2 py-0.5 rounded-full {{ $row['below_threshold'] ? 'bg-red-100 text-red-700' : 'bg-emerald-100 text-emerald-700' }}">
                                    {{ $row['attendance_percentage'] }}%
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $register['days_in_month'] + 3 }}" class="px-4 py-8 text-center text-gray-400">
                                No active students or attendance records found for this section and month.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
