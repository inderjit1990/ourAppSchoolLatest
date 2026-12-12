@extends('layouts.tenant')

@section('title', 'Bulk Marks Entry — ' . $exam->name)

@section('content')
<div class="max-w-7xl mx-auto space-y-6">
    <div>
        <a href="{{ route('tenant.academics.exams.index') }}" class="text-xs font-semibold text-indigo-600 hover:underline">&larr; Back to Exams</a>
        <h1 class="text-2xl font-bold text-gray-900 mt-1">Bulk Marks Entry — {{ $exam->name }}</h1>
    </div>

    @if(session('success'))
        <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-medium">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="p-4 rounded-xl bg-red-50 border border-red-200 text-red-800 text-sm">
            <ul class="list-disc pl-5 space-y-1">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="GET" action="{{ route('tenant.academics.exams.marks', $exam) }}" class="bg-white rounded-2xl border border-gray-200 p-4 flex flex-wrap items-end gap-4">
        <div>
            <label class="block text-xs font-semibold text-gray-600 mb-1">Class &amp; Subject</label>
            <select name="config_id" class="rounded-xl border-gray-300 text-sm">
                @foreach($configs as $cfg)
                    <option value="{{ $cfg->id }}" @selected($selectedConfig?->id === $cfg->id)>
                        {{ $cfg->schoolClass?->name }} — {{ $cfg->subject?->name }} (Max: {{ $cfg->total_max_marks }})
                    </option>
                @endforeach
            </select>
        </div>
        @if($sections->isNotEmpty())
        <div>
            <label class="block text-xs font-semibold text-gray-600 mb-1">Section</label>
            <select name="section_id" class="rounded-xl border-gray-300 text-sm">
                @foreach($sections as $sec)
                    <option value="{{ $sec->id }}" @selected($selectedSectionId === $sec->id)>{{ $sec->name }}</option>
                @endforeach
            </select>
        </div>
        @endif
        <button type="submit" class="px-4 py-2 rounded-xl bg-gray-900 text-white text-sm font-semibold">Load Students</button>
    </form>

    @if($selectedConfig && $enrollments->isNotEmpty())
    <form method="POST" action="{{ route('tenant.academics.exams.marks.save', $exam) }}" class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        @csrf
        <input type="hidden" name="exam_subject_config_id" value="{{ $selectedConfig->id }}">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
                    <tr>
                        <th class="px-4 py-3 text-left">Student</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-left">Theory (/ {{ $selectedConfig->max_theory_marks }})</th>
                        <th class="px-4 py-3 text-left">Practical (/ {{ $selectedConfig->max_practical_marks }})</th>
                        <th class="px-4 py-3 text-left">Teacher Remark</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($enrollments as $idx => $enr)
                        @php $mark = $existingMarks->get($enr->student_id); @endphp
                        <tr>
                            <td class="px-4 py-3 font-semibold text-gray-900">
                                {{ $enr->student?->full_name }}
                                <div class="text-xs text-gray-400">{{ $enr->student?->admission_number }}</div>
                                <input type="hidden" name="marks[{{ $idx }}][student_id]" value="{{ $enr->student_id }}">
                            </td>
                            <td class="px-4 py-3">
                                <select name="marks[{{ $idx }}][attendance_status]" class="rounded-lg border-gray-300 text-xs">
                                    <option value="present" @selected(($mark?->attendance_status ?? 'present') === 'present')>Present</option>
                                    <option value="absent" @selected($mark?->attendance_status === 'absent')>Absent</option>
                                    <option value="medical_exempt" @selected($mark?->attendance_status === 'medical_exempt')>Medical Exempt</option>
                                </select>
                            </td>
                            <td class="px-4 py-3">
                                <input type="number" step="0.5" min="0" max="{{ $selectedConfig->max_theory_marks }}"
                                       name="marks[{{ $idx }}][theory_marks_obtained]"
                                       value="{{ $mark?->theory_marks_obtained ?? 0 }}"
                                       class="w-24 rounded-lg border-gray-300 text-sm">
                            </td>
                            <td class="px-4 py-3">
                                <input type="number" step="0.5" min="0" max="{{ $selectedConfig->max_practical_marks }}"
                                       name="marks[{{ $idx }}][practical_marks_obtained]"
                                       value="{{ $mark?->practical_marks_obtained ?? 0 }}"
                                       class="w-24 rounded-lg border-gray-300 text-sm">
                            </td>
                            <td class="px-4 py-3">
                                <input type="text" name="marks[{{ $idx }}][teacher_remark]" value="{{ $mark?->teacher_remark }}" placeholder="Optional remark..." class="w-full rounded-lg border-gray-300 text-sm">
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="p-4 bg-gray-50 border-t border-gray-100 flex justify-end">
            <button type="submit" class="px-6 py-2.5 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700">Save Marks</button>
        </div>
    </form>
    @endif
</div>
@endsection
