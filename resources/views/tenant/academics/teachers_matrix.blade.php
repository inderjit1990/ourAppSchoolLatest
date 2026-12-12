@extends('layouts.tenant')

@section('title', 'Live Teacher Master Status Matrix')

@section('content')
<div class="max-w-7xl mx-auto space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Master Teacher Status Board</h1>
            <p class="text-sm text-gray-500">Live period-by-period view of assigned classes, free teachers, active proxies, and leaves.</p>
        </div>
        <form method="GET" action="{{ route('tenant.academics.timetable.matrix') }}" class="flex flex-wrap items-center gap-2">
            <input type="date" name="date" value="{{ $matrix['date'] }}" class="rounded-xl border-gray-300 text-sm">
            <select name="academic_year_id" class="rounded-xl border-gray-300 text-sm">
                @foreach($academicYears as $ay)
                    <option value="{{ $ay->id }}" @selected($selectedYearId === $ay->id)>{{ $ay->name }}</option>
                @endforeach
            </select>
            <button type="submit" class="px-4 py-2 rounded-xl bg-gray-900 text-white text-sm font-semibold">Load Matrix</button>
        </form>
    </div>

    {{-- Top KPI Cards --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm">
            <div class="text-xs font-semibold text-gray-500 uppercase">Total Teachers</div>
            <div class="text-2xl font-extrabold text-gray-900 mt-1">{{ $matrix['kpis']['total_teachers'] }}</div>
        </div>
        <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm">
            <div class="text-xs font-semibold text-gray-500 uppercase">Unassigned Teachers (0 Periods)</div>
            <div class="text-2xl font-extrabold text-amber-600 mt-1">{{ $matrix['kpis']['unassigned_teachers_count'] }}</div>
        </div>
        <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm">
            <div class="text-xs font-semibold text-gray-500 uppercase">Unassigned Class Periods</div>
            <div class="text-2xl font-extrabold text-orange-600 mt-1">{{ $matrix['kpis']['unassigned_slots_count'] }}</div>
        </div>
        <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm">
            <div class="text-xs font-semibold text-gray-500 uppercase">Teachers on Leave Today</div>
            <div class="text-2xl font-extrabold text-red-600 mt-1">{{ $matrix['kpis']['teachers_on_leave_today'] }}</div>
        </div>
    </div>

    {{-- Color-Coded Teacher Matrix Grid --}}
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200 text-xs">
            <thead class="bg-gray-50 text-gray-600 uppercase">
                <tr>
                    <th class="px-4 py-3 text-left">Teacher &amp; Load</th>
                    @foreach($matrix['periods'] as $period)
                        <th class="px-3 py-3 text-center whitespace-nowrap">
                            {{ $period->name }}
                            <div class="text-[10px] text-gray-400 font-normal">{{ \Illuminate\Support\Str::substr($period->start_time, 0, 5) }}</div>
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach($matrix['rows'] as $row)
                    <tr>
                        <td class="px-4 py-3 whitespace-nowrap">
                            <div class="font-bold text-gray-900 text-sm">{{ $row['teacher']->name }}</div>
                            <div class="text-[11px] text-gray-500">
                                @if($row['workload']?->designation) {{ $row['workload']->designation }} · @endif
                                Today: <span class="font-semibold">{{ $row['assigned_periods_today'] }}/{{ $row['max_periods_per_day'] }}</span> ·
                                Week: <span class="font-semibold">{{ $row['weekly_assigned_periods'] }}/{{ $row['max_periods_per_week'] }}</span>
                            </div>
                            @if($row['is_unassigned_teacher'])
                                <span class="inline-block mt-1 px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[10px] font-bold">0 Weekly Periods</span>
                            @endif
                        </td>
                        @foreach($matrix['periods'] as $period)
                            @php $cell = $row['cells'][$period->id] ?? ['status' => 'free', 'label' => 'FREE']; @endphp
                            <td class="px-2 py-2 text-center align-middle">
                                @if($cell['status'] === 'assigned')
                                    <div class="p-2 rounded-xl bg-blue-50 border border-blue-200 text-blue-900">
                                        <div class="font-bold">{{ $cell['label'] }}</div>
                                        <div class="text-[11px] text-blue-700">{{ $cell['slot']->subject?->name }}</div>
                                    </div>
                                @elseif($cell['status'] === 'proxy_covering')
                                    <div class="p-2 rounded-xl bg-amber-50 border border-amber-300 text-amber-900">
                                        <div class="font-bold">PROXY</div>
                                        <div class="text-[11px]">{{ $cell['slot']->schoolClass?->name }}-{{ $cell['slot']->section?->name }} · {{ $cell['slot']->subject?->name }}</div>
                                    </div>
                                @elseif($cell['status'] === 'on_leave')
                                    <div class="p-2 rounded-xl bg-red-50 border border-red-200 text-red-700 font-bold">
                                        ON LEAVE
                                    </div>
                                @else
                                    <a href="{{ route('tenant.academics.timetable') }}"
                                       class="block p-2 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 font-bold hover:bg-emerald-100">
                                        FREE
                                    </a>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{-- Unassigned Class Periods --}}
    @if($matrix['unassigned_slots']->isNotEmpty())
        <div class="bg-white rounded-2xl border border-amber-200 shadow-sm p-6 space-y-3">
            <h2 class="text-base font-bold text-amber-900">⚠️ Unassigned Class Periods ({{ $matrix['unassigned_slots']->count() }})</h2>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3 text-sm">
                @foreach($matrix['unassigned_slots'] as $uSlot)
                    <div class="p-3 rounded-xl bg-amber-50 border border-amber-200">
                        <div class="font-bold text-gray-900">{{ $uSlot->schoolClass?->name }} {{ $uSlot->section?->name }} · {{ $uSlot->subject?->name }}</div>
                        <div class="text-xs text-amber-800">Day {{ $uSlot->day_of_week }} · {{ $uSlot->period?->name }} — Needs Teacher</div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>
@endsection
