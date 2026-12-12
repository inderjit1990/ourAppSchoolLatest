@extends('layouts.tenant')

@section('title', 'Teacher Workload & Qualifications')

@section('content')
<div class="max-w-7xl mx-auto space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Teacher Workload Quotas &amp; Qualifications</h1>
            <p class="text-sm text-gray-500">Set daily/weekly period limits and qualified subjects for smart proxy suggestions.</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('tenant.academics.timetable.matrix') }}" class="px-4 py-2 rounded-xl border border-gray-300 bg-white text-sm font-semibold text-gray-700 hover:bg-gray-50">📊 Teacher Matrix</a>
            <a href="{{ route('tenant.academics.timetable') }}" class="px-4 py-2 rounded-xl bg-gray-900 text-white text-sm font-semibold">🗓️ Timetable Builder</a>
        </div>
    </div>

    @if(session('success'))
        <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-medium">{{ session('success') }}</div>
    @endif

    <form method="POST" action="{{ route('tenant.academics.timetable.workloads.save') }}" class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        @csrf
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
                    <tr>
                        <th class="px-4 py-3 text-left">Teacher</th>
                        <th class="px-4 py-3 text-left">Employee Code</th>
                        <th class="px-4 py-3 text-left">Designation</th>
                        <th class="px-4 py-3 text-left">Max / Day</th>
                        <th class="px-4 py-3 text-left">Max / Week</th>
                        <th class="px-4 py-3 text-left">Qualified Subjects</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($teachers as $idx => $teacher)
                        @php
                            $wl = $workloads->get($teacher->id);
                            $qualified = (array) ($wl?->qualified_subject_ids ?? []);
                        @endphp
                        <tr>
                            <td class="px-4 py-3 font-semibold text-gray-900 whitespace-nowrap">
                                {{ $teacher->name }}
                                <input type="hidden" name="workloads[{{ $idx }}][teacher_id]" value="{{ $teacher->id }}">
                            </td>
                            <td class="px-4 py-3">
                                <input type="text" name="workloads[{{ $idx }}][employee_code]" value="{{ $wl?->employee_code }}" placeholder="EMP-01" class="w-28 rounded-lg border-gray-300 text-sm">
                            </td>
                            <td class="px-4 py-3">
                                <input type="text" name="workloads[{{ $idx }}][designation]" value="{{ $wl?->designation }}" placeholder="e.g. PGT Math" class="w-40 rounded-lg border-gray-300 text-sm">
                            </td>
                            <td class="px-4 py-3">
                                <input type="number" name="workloads[{{ $idx }}][max_periods_per_day]" value="{{ $wl?->max_periods_per_day ?? 6 }}" min="1" max="15" required class="w-20 rounded-lg border-gray-300 text-sm">
                            </td>
                            <td class="px-4 py-3">
                                <input type="number" name="workloads[{{ $idx }}][max_periods_per_week]" value="{{ $wl?->max_periods_per_week ?? 30 }}" min="1" max="80" required class="w-20 rounded-lg border-gray-300 text-sm">
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap gap-2">
                                    @foreach($subjects as $sub)
                                        <label class="inline-flex items-center gap-1 text-xs bg-gray-50 px-2 py-1 rounded-lg border border-gray-200">
                                            <input type="checkbox" name="workloads[{{ $idx }}][qualified_subject_ids][]" value="{{ $sub->id }}" @checked(in_array($sub->id, $qualified, true)) class="rounded text-indigo-600">
                                            <span>{{ $sub->name }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="p-4 bg-gray-50 border-t border-gray-100 flex justify-end">
            <button type="submit" class="px-6 py-2.5 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700">Save Workload Settings</button>
        </div>
    </form>
</div>
@endsection
