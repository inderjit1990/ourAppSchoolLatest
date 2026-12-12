@extends('layouts.tenant')

@section('title', 'Mark Daily Attendance — ' . $tenant->school_name)

@section('content')
<div class="space-y-6" x-data="{
    markAllPresent() {
        document.querySelectorAll('input[type=radio][value=present]').forEach(el => {
            el.checked = true;
            el.dispatchEvent(new Event('change'));
        });
    }
}">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">Daily Attendance</h1>
            <p class="text-xs sm:text-sm text-gray-500 mt-1">
                Fast mobile-friendly roll call. Automated email &amp; SMS alerts are queued for newly marked absent students.
            </p>
        </div>
        @if(auth()->user()->hasPermission('attendance.view_reports'))
            <a href="{{ route('tenant.attendance.reports') }}" class="px-4 py-2 text-xs font-bold text-gray-700 bg-white border border-gray-300 rounded-xl hover:bg-gray-50 shadow-sm transition">
                🗓️ Monthly Attendance Register
            </a>
        @endif
    </div>

    @if ($errors->any())
        <div class="p-4 bg-red-50 border border-red-200 rounded-xl text-sm text-red-700">
            <ul class="list-disc list-inside">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- Filter Bar -->
    <form method="GET" action="{{ route('tenant.attendance.mark') }}" class="bg-white rounded-2xl border border-gray-200 shadow-sm p-4 flex flex-wrap items-end gap-4">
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
            <label class="block text-xs font-semibold text-gray-700 mb-1">Date</label>
            <input type="date" name="date" value="{{ $attendanceDate }}" max="{{ date('Y-m-d') }}" onchange="this.form.submit()"
                   class="rounded-xl border border-gray-300 px-3 py-2 text-xs bg-white font-mono">
        </div>

        <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-gray-800 rounded-xl hover:bg-gray-900">
            Load Register
        </button>
    </form>

    @if($selectedSection)
        <form method="POST" action="{{ route('tenant.attendance.store') }}" class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5 sm:p-6 space-y-5">
            @csrf
            <input type="hidden" name="section_id" value="{{ $selectedSection->id }}">
            <input type="hidden" name="attendance_date" value="{{ $attendanceDate }}">

            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-gray-100 pb-4">
                <div>
                    <h2 class="text-base font-bold text-gray-900">
                        {{ $selectedSection->schoolClass?->name }} — Section {{ $selectedSection->name }}
                        <span class="text-gray-400 font-mono text-xs ml-2">({{ $attendanceDate }})</span>
                    </h2>
                    @if($existingSession)
                        <span class="inline-flex items-center gap-1 mt-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-blue-100 text-blue-800">
                            ✓ Previously Submitted at {{ $existingSession->submitted_at->format('H:i') }} — Editing Mode
                        </span>
                    @endif
                </div>
                <button type="button" @click="markAllPresent()" class="px-4 py-2 text-xs font-bold text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-xl hover:bg-emerald-100 transition">
                    ✓ Mark All Present
                </button>
            </div>

            @if($enrollments->isEmpty())
                <div class="py-10 text-center text-sm text-gray-400">
                    No active students enrolled in this section for the current academic year.
                </div>
            @else
                <div class="divide-y divide-gray-100">
                    @foreach($enrollments as $enr)
                        @php
                            $st = $enr->student;
                            $rec = $existingRecordsByStudent->get($st->id);
                            $currentStatus = $rec?->status ?? 'present';
                        @endphp
                        <div class="py-4 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                            <div class="flex items-center gap-3 min-w-[220px]">
                                <div class="w-9 h-9 rounded-xl bg-gray-100 text-gray-700 font-mono font-bold text-xs flex items-center justify-center">
                                    {{ $enr->roll_number ?: '#' }}
                                </div>
                                <div>
                                    <div class="font-bold text-sm text-gray-900 flex items-center gap-2">
                                        <span>{{ $st->full_name }}</span>
                                        @if($rec && $rec->notified_at)
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800" title="Sent at {{ $rec->notified_at->format('Y-m-d H:i') }}">
                                                🔔 Parent Alert Sent
                                            </span>
                                        @endif
                                    </div>
                                    <div class="text-[11px] font-mono text-gray-500">{{ $st->admission_number }}</div>
                                </div>
                            </div>

                            <!-- Large One-Tap Status Pills -->
                            <div class="flex flex-wrap gap-2">
                                @foreach([
                                    'present' => ['label' => 'Present', 'cls' => 'peer-checked:bg-emerald-600 peer-checked:text-white peer-checked:border-emerald-600'],
                                    'absent' => ['label' => 'Absent', 'cls' => 'peer-checked:bg-red-600 peer-checked:text-white peer-checked:border-red-600'],
                                    'late' => ['label' => 'Late', 'cls' => 'peer-checked:bg-amber-500 peer-checked:text-white peer-checked:border-amber-500'],
                                    'half_day' => ['label' => 'Half-Day', 'cls' => 'peer-checked:bg-blue-600 peer-checked:text-white peer-checked:border-blue-600'],
                                    'excused' => ['label' => 'Excused', 'cls' => 'peer-checked:bg-purple-600 peer-checked:text-white peer-checked:border-purple-600'],
                                ] as $sVal => $sMeta)
                                    <label class="cursor-pointer">
                                        <input type="radio" name="attendance[{{ $st->id }}][status]" value="{{ $sVal }}"
                                               class="sr-only peer" @checked($currentStatus === $sVal)>
                                        <span class="inline-block px-3.5 py-2 rounded-xl border border-gray-200 bg-gray-50 text-gray-700 text-xs font-bold transition hover:bg-gray-100 {{ $sMeta['cls'] }}">
                                            {{ $sMeta['label'] }}
                                        </span>
                                    </label>
                                @endforeach
                            </div>

                            <!-- Inline Remarks -->
                            <div class="lg:w-56">
                                <input type="text" name="attendance[{{ $st->id }}][remarks]" value="{{ $rec?->remarks ?? '' }}"
                                       placeholder="Optional remark (e.g. Medical leave)"
                                       class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs focus:border-blue-400 outline-none">
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="pt-4 border-t border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <input type="text" name="notes" value="{{ $existingSession?->notes ?? '' }}"
                           placeholder="Session note (optional)"
                           class="sm:w-80 rounded-xl border border-gray-200 px-3 py-2 text-xs outline-none">

                    <button type="submit" class="px-6 py-2.5 text-xs font-bold text-white bg-tenant-primary rounded-xl shadow hover:opacity-95 transition">
                        {{ $existingSession ? '💾 Update Attendance' : '✓ Submit Attendance & Send Alerts' }}
                    </button>
                </div>
            @endif
        </form>
    @endif
</div>
@endsection
