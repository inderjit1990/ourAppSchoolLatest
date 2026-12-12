@extends('layouts.tenant')

@section('title', 'Test Result — ' . $test->title)

@section('content')
<div class="max-w-4xl mx-auto space-y-6">
    <div>
        <a href="{{ route('tenant.portal.student.tests.index') }}" class="text-xs font-semibold text-indigo-600 hover:underline">&larr; Back to Online Tests</a>
        <h1 class="text-2xl font-bold text-gray-900 mt-1">{{ $test->title }} — Scorecard</h1>
        <p class="text-sm text-gray-500">{{ $test->subject?->name }} · Attempt #{{ $attempt->attempt_number }} · Status: {{ str_replace('_', ' ', ucfirst($attempt->status)) }}</p>
    </div>

    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 grid grid-cols-2 md:grid-cols-4 gap-4 text-center">
        <div>
            <div class="text-xs text-gray-500 uppercase font-semibold">Score</div>
            <div class="text-2xl font-bold text-gray-900 mt-1">
                @if($attempt->status === 'evaluated' || $test->show_results_immediately)
                    {{ $attempt->total_score }} / {{ $test->total_marks }}
                @else
                    Pending
                @endif
            </div>
        </div>
        <div>
            <div class="text-xs text-gray-500 uppercase font-semibold">Percentage</div>
            <div class="text-2xl font-bold text-indigo-600 mt-1">
                @if($attempt->status === 'evaluated' || $test->show_results_immediately)
                    {{ $attempt->percentage }}%
                @else
                    —
                @endif
            </div>
        </div>
        <div>
            <div class="text-xs text-gray-500 uppercase font-semibold">Outcome</div>
            <div class="mt-2">
                @if($attempt->status === 'submitted')
                    <span class="px-3 py-1 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">Pending Evaluation</span>
                @elseif($attempt->is_passed)
                    <span class="px-3 py-1 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-700">Passed</span>
                @else
                    <span class="px-3 py-1 rounded-full text-xs font-semibold bg-red-100 text-red-700">Needs Improvement</span>
                @endif
            </div>
        </div>
        <div>
            <div class="text-xs text-gray-500 uppercase font-semibold">Tab Switches</div>
            <div class="text-2xl font-bold text-gray-900 mt-1">{{ $attempt->tab_switch_count }}</div>
        </div>
    </div>

    @if($attempt->status === 'evaluated' || $test->show_results_immediately)
        <div class="space-y-4">
            <h2 class="text-lg font-bold text-gray-900">Detailed Answer Review</h2>
            @foreach($test->testQuestions as $idx => $tq)
                @php
                    $q = $tq->question;
                    $ans = $answersByQuestion->get($q->id);
                @endphp
                <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5 space-y-2">
                    <div class="flex justify-between text-xs font-semibold text-gray-500">
                        <span>Question {{ $idx + 1 }}</span>
                        <span>Marks: {{ $ans?->marks_awarded ?? 'Pending' }} / {{ $tq->marks }}</span>
                    </div>
                    <div class="font-medium text-gray-900">{{ $q->question_text }}</div>
                    <div class="text-sm text-gray-700">
                        <strong>Your Answer:</strong>
                        @if(!empty($ans?->selected_options))
                            {{ implode(', ', $ans->selected_options) }}
                        @elseif(!empty($ans?->text_answer))
                            {{ $ans->text_answer }}
                        @elseif(!empty($ans?->uploaded_file_path))
                            {{ basename($ans->uploaded_file_path) }}
                        @else
                            <span class="italic text-gray-400">Skipped</span>
                        @endif
                    </div>
                    @if($q->isObjective() && !empty($q->correct_answers))
                        <div class="text-sm text-emerald-700"><strong>Correct Answer:</strong> {{ implode(', ', $q->correct_answers) }}</div>
                    @endif
                    @if($ans?->teacher_remarks)
                        <div class="text-sm text-indigo-700"><strong>Teacher Remarks:</strong> {{ $ans->teacher_remarks }}</div>
                    @endif
                    @if($q->explanation)
                        <div class="text-xs text-gray-500 bg-gray-50 p-3 rounded-lg"><strong>Explanation:</strong> {{ $q->explanation }}</div>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
</div>
@endsection
