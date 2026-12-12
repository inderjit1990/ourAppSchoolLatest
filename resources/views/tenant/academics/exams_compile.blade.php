@extends('layouts.tenant')

@section('title', 'Compile & Publish Results — ' . $term->name)

@section('content')
<div class="max-w-7xl mx-auto space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <a href="{{ route('tenant.academics.exams.index') }}" class="text-xs font-semibold text-indigo-600 hover:underline">&larr; Back to Exams</a>
            <h1 class="text-2xl font-bold text-gray-900 mt-1">{{ $term->name }} — Result Compilation</h1>
        </div>
        @if(!$term->is_published)
            <form method="POST" action="{{ route('tenant.academics.exams.terms.publish', $term) }}">
                @csrf
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-emerald-600 text-white text-sm font-semibold hover:bg-emerald-700">
                    Publish Results to Parent &amp; Student Portals
                </button>
            </form>
        @else
            <span class="px-4 py-2 rounded-xl bg-emerald-100 text-emerald-800 text-sm font-bold">Published</span>
        @endif
    </div>

    @if(session('success'))
        <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-medium">{{ session('success') }}</div>
    @endif

    <div class="bg-white rounded-2xl border border-gray-200 p-4 flex flex-wrap items-end justify-between gap-4">
        <form method="GET" action="{{ route('tenant.academics.exams.compile', $term) }}" class="flex items-end gap-3">
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Section</label>
                <select name="section_id" class="rounded-xl border-gray-300 text-sm">
                    @foreach($sections as $sec)
                        <option value="{{ $sec->id }}" @selected($selectedSectionId === $sec->id)>{{ $sec->schoolClass?->name }} — {{ $sec->name }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="px-4 py-2 rounded-xl bg-gray-900 text-white text-sm font-semibold">Load</button>
        </form>

        @if($selectedSectionId)
            <form method="POST" action="{{ route('tenant.academics.exams.compile.run', $term) }}">
                @csrf
                <input type="hidden" name="section_id" value="{{ $selectedSectionId }}">
                <button type="submit" class="px-5 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700">
                    Compile Ranks &amp; Grades
                </button>
            </form>
        @endif
    </div>

    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
                <tr>
                    <th class="px-4 py-3 text-left">Rank</th>
                    <th class="px-4 py-3 text-left">Student</th>
                    <th class="px-4 py-3 text-left">Score</th>
                    <th class="px-4 py-3 text-left">Grade / Status</th>
                    <th class="px-4 py-3 text-left">Remarks</th>
                    <th class="px-4 py-3 text-right">PDF</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($results as $res)
                    <tr>
                        <td class="px-4 py-3 font-bold text-indigo-700">{{ $res->class_rank ? '#' . $res->class_rank : '—' }}</td>
                        <td class="px-4 py-3 font-semibold text-gray-900">{{ $res->student?->full_name }}</td>
                        <td class="px-4 py-3">{{ $res->total_obtained_marks }} / {{ $res->total_max_marks }} ({{ $res->overall_percentage }}%)</td>
                        <td class="px-4 py-3">{{ $res->overall_grade }} · {{ strtoupper($res->result_status) }}</td>
                        <td class="px-4 py-3">
                            <form method="POST" action="{{ route('tenant.academics.exams.results.remarks', $res) }}" class="flex gap-2">
                                @csrf
                                <input type="text" name="class_teacher_remark" value="{{ $res->class_teacher_remark }}" placeholder="Teacher remark" class="rounded-lg border-gray-300 text-xs w-40">
                                <button type="submit" class="px-2.5 py-1 rounded-lg bg-gray-100 text-xs font-semibold">Save</button>
                            </form>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('tenant.academics.exams.results.pdf', $res) }}" class="px-3 py-1.5 rounded-lg bg-indigo-50 text-indigo-700 text-xs font-semibold hover:bg-indigo-100">Download PDF</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-6 py-8 text-center text-gray-500">Click "Compile Ranks &amp; Grades" to generate results for this section.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
