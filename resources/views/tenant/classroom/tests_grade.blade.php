@extends('layouts.tenant')

@section('title', 'Grade Online Test — ' . $test->title)

@section('content')
<div class="max-w-7xl mx-auto space-y-6">
    <div class="flex items-center justify-between">
        <div>
            <a href="{{ route('tenant.classroom.tests.index') }}" class="text-xs font-semibold text-indigo-600 hover:underline">&larr; Back to Online Tests</a>
            <h1 class="text-2xl font-bold text-gray-900 mt-1">{{ $test->title }} — Grading &amp; Analytics</h1>
            <p class="text-sm text-gray-500">{{ $test->schoolClass?->name }} · {{ $test->subject?->name }} · Total Marks: {{ $test->total_marks }} (Passing: {{ $test->passing_marks }})</p>
        </div>
    </div>

    @if(session('success'))
        <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-medium">{{ session('success') }}</div>
    @endif

    {{-- Question Accuracy Heatmap --}}
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6">
        <h2 class="text-lg font-bold text-gray-900 mb-4">Question Accuracy Heatmap</h2>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach($heatmap as $idx => $item)
                <div class="p-4 rounded-xl border border-gray-200 bg-gray-50">
                    <div class="flex items-center justify-between text-xs font-semibold text-gray-500 mb-1">
                        <span>Q{{ $idx + 1 }} · {{ strtoupper($item['question_type']) }}</span>
                        <span>{{ $item['correct_count'] }}/{{ $item['total_attempts'] }} correct</span>
                    </div>
                    <div class="text-sm font-medium text-gray-900 line-clamp-2 mb-2">{{ $item['question_text'] }}</div>
                    <div class="w-full bg-gray-200 rounded-full h-2">
                        <div class="h-2 rounded-full {{ $item['accuracy_percent'] >= 60 ? 'bg-emerald-500' : ($item['accuracy_percent'] >= 30 ? 'bg-amber-500' : 'bg-red-500') }}"
                             style="width: {{ min(100, $item['accuracy_percent']) }}%"></div>
                    </div>
                    <div class="text-xs text-gray-600 mt-1 font-semibold">{{ $item['accuracy_percent'] }}% accuracy</div>
                </div>
            @endforeach
        </div>
    </div>

    {{-- Student Attempts Grading Workbench --}}
    <div class="space-y-4">
        <h2 class="text-lg font-bold text-gray-900">Student Attempts ({{ $attempts->count() }})</h2>
        @forelse($attempts as $attempt)
            <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-4 border-b border-gray-100 pb-3">
                    <div>
                        <div class="font-bold text-gray-900">{{ $attempt->student?->full_name ?? 'Student' }} (Attempt #{{ $attempt->attempt_number }})</div>
                        <div class="text-xs text-gray-500">
                            Submitted: {{ $attempt->submitted_at?->format('d M Y, H:i') ?? 'In Progress' }} · Tab Switches: {{ $attempt->tab_switch_count }}
                        </div>
                    </div>
                    <div class="flex items-center gap-3">
                        <span class="px-3 py-1 rounded-full text-xs font-semibold bg-indigo-50 text-indigo-700">{{ str_replace('_', ' ', ucfirst($attempt->status)) }}</span>
                        @if($attempt->total_score !== null)
                            <span class="text-sm font-bold text-gray-900">{{ $attempt->total_score }} / {{ $test->total_marks }} ({{ $attempt->percentage }}%)</span>
                        @endif
                    </div>
                </div>

                <form method="POST" action="{{ route('tenant.classroom.tests.attempts.grade', ['test' => $test->id, 'attempt' => $attempt->id]) }}" class="space-y-3">
                    @csrf
                    @foreach($test->testQuestions as $tq)
                        @php
                            $q = $tq->question;
                            $ans = $attempt->answers->firstWhere('question_bank_id', $q->id);
                        @endphp
                        <div class="p-4 rounded-xl border border-gray-100 bg-gray-50 space-y-2">
                            <div class="flex justify-between text-xs font-semibold text-gray-500">
                                <span>{{ strtoupper($q->question_type) }} (Max: {{ $tq->marks }})</span>
                                <span>Current: {{ $ans?->marks_awarded ?? 'Pending' }}</span>
                            </div>
                            <div class="text-sm font-medium text-gray-900">{{ $q->question_text }}</div>
                            <div class="text-sm text-gray-700 bg-white p-3 rounded-lg border border-gray-200">
                                <strong>Student Answer:</strong>
                                @if(!empty($ans?->selected_options))
                                    {{ implode(', ', $ans->selected_options) }}
                                @elseif(!empty($ans?->text_answer))
                                    {{ $ans->text_answer }}
                                @elseif(!empty($ans?->uploaded_file_path))
                                    Uploaded file: {{ basename($ans->uploaded_file_path) }}
                                @else
                                    <span class="text-gray-400 italic">No answer provided</span>
                                @endif
                            </div>
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                                <div>
                                    <label class="block text-xs text-gray-600 mb-1">Marks Awarded</label>
                                    <input type="number" step="0.25" name="grades[{{ $q->id }}][marks_awarded]"
                                           value="{{ $ans?->marks_awarded ?? 0 }}"
                                           min="-{{ $tq->negative_marks }}" max="{{ $tq->marks }}"
                                           class="w-full rounded-lg border-gray-300 text-sm">
                                </div>
                                <div class="md:col-span-2">
                                    <label class="block text-xs text-gray-600 mb-1">Teacher Remarks</label>
                                    <input type="text" name="grades[{{ $q->id }}][teacher_remarks]"
                                           value="{{ $ans?->teacher_remarks }}"
                                           placeholder="Optional feedback..."
                                           class="w-full rounded-lg border-gray-300 text-sm">
                                </div>
                            </div>
                        </div>
                    @endforeach
                    <div class="flex justify-end">
                        <button type="submit" class="px-5 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700">Save &amp; Finalize Evaluation</button>
                    </div>
                </form>
            </div>
        @empty
            <div class="bg-white rounded-2xl border border-gray-200 p-8 text-center text-gray-500">No student attempts recorded yet.</div>
        @endforelse
    </div>
</div>
@endsection
