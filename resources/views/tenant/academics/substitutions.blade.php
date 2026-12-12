@extends('layouts.tenant')

@section('title', 'Morning Substitution Desk')

@section('content')
<div class="max-w-7xl mx-auto space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Morning Substitution (Proxy) Desk</h1>
            <p class="text-sm text-gray-500">Mark absent teachers, auto-suggest free teachers by subject &amp; workload, and publish the daily proxy board.</p>
        </div>
        <form method="GET" action="{{ route('tenant.academics.substitutions') }}" class="flex items-center gap-2">
            <input type="date" name="date" value="{{ $date }}" class="rounded-xl border-gray-300 text-sm">
            <button type="submit" class="px-4 py-2 rounded-xl bg-gray-900 text-white text-sm font-semibold">Load Date</button>
        </form>
    </div>

    @if(session('success'))
        <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-medium">{{ session('success') }}</div>
    @endif

    {{-- Mark Teacher Absent --}}
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-4">
        <h2 class="text-lg font-bold text-gray-900">Mark Teacher Absent ({{ \Carbon\Carbon::parse($date)->format('d M Y') }})</h2>
        <form method="POST" action="{{ route('tenant.academics.substitutions.leave') }}" class="grid grid-cols-1 md:grid-cols-5 gap-4 items-end">
            @csrf
            <input type="hidden" name="leave_date" value="{{ $date }}">
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Teacher</label>
                <select name="teacher_id" required class="w-full rounded-xl border-gray-300 text-sm">
                    @foreach($teachers as $t)
                        <option value="{{ $t->id }}">{{ $t->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Leave Type</label>
                <select name="leave_type" class="w-full rounded-xl border-gray-300 text-sm">
                    <option value="full_day">Full Day</option>
                    <option value="first_half">First Half</option>
                    <option value="second_half">Second Half</option>
                </select>
            </div>
            <div class="md:col-span-2">
                <label class="block text-xs font-semibold text-gray-600 mb-1">Reason (Optional)</label>
                <input type="text" name="reason" placeholder="e.g., Medical leave" class="w-full rounded-xl border-gray-300 text-sm">
            </div>
            <button type="submit" class="px-4 py-2.5 rounded-xl bg-amber-600 text-white text-sm font-semibold hover:bg-amber-700">Mark Absent</button>
        </form>

        @if($leaves->isNotEmpty())
            <div class="flex flex-wrap gap-2 pt-2">
                @foreach($leaves as $leave)
                    <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full bg-red-50 border border-red-200 text-xs font-semibold text-red-800">
                        <span>{{ $leave->teacher?->name }} @if($leave->reason) ({{ $leave->reason }}) @endif</span>
                        <form method="POST" action="{{ route('tenant.academics.substitutions.leave.cancel', $leave) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-red-600 hover:text-red-900">&times;</button>
                        </form>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    {{-- Uncovered Periods & 1-Click Auto-Suggest --}}
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-4">
        <div class="flex items-center justify-between">
            <h2 class="text-lg font-bold text-gray-900">Uncovered Periods &amp; Auto-Suggested Proxies</h2>
            <span class="text-xs font-semibold text-indigo-600">Ranked by Subject Match &rarr; Class Match &rarr; Lowest Daily Load</span>
        </div>

        @if(empty($uncoveredSlots))
            <p class="text-sm text-gray-500 py-4">No uncovered periods found for absent teachers on this date.</p>
        @else
            <form method="POST" action="{{ route('tenant.academics.substitutions.publish') }}" class="space-y-4">
                @csrf
                <input type="hidden" name="substitution_date" value="{{ $date }}">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
                            <tr>
                                <th class="px-4 py-3 text-left">Period</th>
                                <th class="px-4 py-3 text-left">Class &amp; Subject</th>
                                <th class="px-4 py-3 text-left">Absent Teacher</th>
                                <th class="px-4 py-3 text-left">Substitute Teacher (Auto-Suggested)</th>
                                <th class="px-4 py-3 text-left">Notes</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($uncoveredSlots as $idx => $row)
                                @php
                                    $slot = $row['slot'];
                                    $suggested = $row['suggested_teacher'];
                                    $existing = $row['existing_substitution'];
                                @endphp
                                <tr>
                                    <td class="px-4 py-3 font-semibold text-gray-900">{{ $slot->period?->name }}</td>
                                    <td class="px-4 py-3">
                                        <div class="font-semibold text-gray-900">{{ $slot->schoolClass?->name }} {{ $slot->section?->name }}</div>
                                        <div class="text-xs text-gray-500">{{ $slot->subject?->name }}</div>
                                    </td>
                                    <td class="px-4 py-3 text-red-700 font-medium">{{ $slot->teacher?->name }}</td>
                                    <td class="px-4 py-3">
                                        <input type="hidden" name="assignments[{{ $idx }}][timetable_slot_id]" value="{{ $slot->id }}">
                                        <select name="assignments[{{ $idx }}][substitute_teacher_id]" class="w-full rounded-xl border-gray-300 text-sm">
                                            <option value="">-- Unassigned --</option>
                                            @foreach($row['available_teachers'] as $avail)
                                                <option value="{{ $avail->id }}" @selected($suggested?->id === $avail->id)>
                                                    {{ $avail->name }}
                                                    ({{ $avail->same_subject ? 'Same Subject · ' : '' }}Load: {{ $avail->daily_load }}/{{ $avail->max_periods_per_day ?? 6 }}{{ $avail->at_daily_limit ? ' · Daily Limit Reached' : '' }})
                                                </option>
                                            @endforeach
                                        </select>
                                        @if($existing)
                                            <span class="text-[11px] text-emerald-700 font-semibold">Published</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3">
                                        <input type="text" name="assignments[{{ $idx }}][notes]" value="{{ $existing?->notes }}" placeholder="Optional note" class="w-full rounded-xl border-gray-300 text-sm">
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="flex justify-end">
                    <button type="submit" class="px-6 py-2.5 rounded-xl bg-emerald-600 text-white text-sm font-semibold hover:bg-emerald-700">
                        Confirm &amp; Publish Daily Proxy Board
                    </button>
                </div>
            </form>
        @endif
    </div>
</div>
@endsection
