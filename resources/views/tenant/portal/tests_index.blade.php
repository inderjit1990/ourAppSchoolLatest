@extends('layouts.tenant')

@section('title', 'Online Tests')

@section('content')
<div class="max-w-6xl mx-auto space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-gray-900">Online Tests &amp; Assessments</h1>
        <p class="text-sm text-gray-500">View scheduled exams, start active tests, and review your scorecards.</p>
    </div>

    @if(session('error'))
        <div class="p-4 rounded-xl bg-red-50 border border-red-200 text-red-800 text-sm font-medium">{{ session('error') }}</div>
    @endif
    @if(session('success'))
        <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-medium">{{ session('success') }}</div>
    @endif

    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
        @forelse($tests as $test)
            @php
                $studentAttempts = $attemptsByTest->get($test->id, collect());
                $latestAttempt = $studentAttempts->first();
                $inProgress = $studentAttempts->firstWhere('status', 'in_progress');
                $isActiveWindow = now()->between($test->starts_at, $test->ends_at);
            @endphp
            <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 flex flex-col justify-between space-y-4">
                <div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-indigo-50 text-indigo-700">
                            {{ str_replace('_', ' ', ucfirst($test->test_category)) }}
                        </span>
                        @if($test->proctoring_enabled)
                            <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-amber-50 text-amber-700">Proctored</span>
                        @endif
                    </div>
                    <h2 class="text-lg font-bold text-gray-900 mt-3">{{ $test->title }}</h2>
                    <p class="text-xs text-gray-500 mt-1">{{ $test->subject?->name }} · {{ $test->test_questions_count }} Questions · {{ $test->total_marks }} Marks · {{ $test->duration_minutes }} mins</p>
                    <p class="text-xs text-gray-500 mt-1">Window: {{ $test->starts_at?->format('d M, H:i') }} &ndash; {{ $test->ends_at?->format('d M, H:i') }}</p>
                </div>

                <div class="pt-3 border-t border-gray-100 flex items-center justify-between gap-3">
                    <div class="text-xs text-gray-600">
                        Attempts: {{ $studentAttempts->count() }} / {{ $test->max_attempts }}
                        @if($latestAttempt && $latestAttempt->isFinished())
                            <div class="font-semibold text-gray-900">
                                Last Score: {{ $latestAttempt->status === 'evaluated' ? $latestAttempt->total_score . '/' . $test->total_marks : 'Pending Evaluation' }}
                            </div>
                        @endif
                    </div>

                    <div class="flex gap-2">
                        @if($latestAttempt && $latestAttempt->isFinished())
                            <a href="{{ route('tenant.portal.student.tests.result', $latestAttempt->id) }}"
                               class="px-3 py-2 rounded-xl border border-gray-300 text-xs font-semibold text-gray-700 hover:bg-gray-50">
                                View Result
                            </a>
                        @endif

                        @if($inProgress)
                            <form method="POST" action="{{ route('tenant.portal.student.tests.start', $test->id) }}">
                                @csrf
                                <button type="submit" class="px-4 py-2 rounded-xl bg-amber-600 text-white text-xs font-semibold hover:bg-amber-700">Resume Test</button>
                            </form>
                        @elseif($isActiveWindow && $studentAttempts->count() < $test->max_attempts)
                            <form method="POST" action="{{ route('tenant.portal.student.tests.start', $test->id) }}">
                                @csrf
                                <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 text-white text-xs font-semibold hover:bg-indigo-700">Start Test</button>
                            </form>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="md:col-span-2 bg-white rounded-2xl border border-gray-200 p-8 text-center text-gray-500">
                No online tests are published for your class right now.
            </div>
        @endforelse
    </div>
</div>
@endsection
