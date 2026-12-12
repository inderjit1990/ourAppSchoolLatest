@extends('layouts.tenant')

@section('title', 'Online Tests & Question Bank')

@section('content')
<div class="max-w-7xl mx-auto space-y-6" x-data="{ tab: 'tests' }">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Online Tests &amp; Question Bank</h1>
            <p class="text-sm text-gray-500">Create reusable questions, assemble timed exams, and grade submissions.</p>
        </div>
        <div class="flex gap-2">
            <button type="button" @click="tab = 'tests'"
                    :class="tab === 'tests' ? 'bg-indigo-600 text-white' : 'bg-white text-gray-700 border'"
                    class="px-4 py-2 rounded-xl text-sm font-semibold">
                Online Tests ({{ $tests->count() }})
            </button>
            <button type="button" @click="tab = 'bank'"
                    :class="tab === 'bank' ? 'bg-indigo-600 text-white' : 'bg-white text-gray-700 border'"
                    class="px-4 py-2 rounded-xl text-sm font-semibold">
                Question Bank ({{ $questions->count() }})
            </button>
        </div>
    </div>

    @if(session('success'))
        <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-medium">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="p-4 rounded-xl bg-red-50 border border-red-200 text-red-800 text-sm font-medium">{{ session('error') }}</div>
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

    {{-- TAB 1: ONLINE TESTS & TEST BUILDER --}}
    <div x-show="tab === 'tests'" class="space-y-6">
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
                <h2 class="font-bold text-gray-900">All Assessments</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-gray-600 uppercase text-xs">
                        <tr>
                            <th class="px-6 py-3 text-left">Title &amp; Category</th>
                            <th class="px-6 py-3 text-left">Class / Subject</th>
                            <th class="px-6 py-3 text-left">Window &amp; Duration</th>
                            <th class="px-6 py-3 text-left">Marks</th>
                            <th class="px-6 py-3 text-left">Status</th>
                            <th class="px-6 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($tests as $test)
                            <tr>
                                <td class="px-6 py-4">
                                    <div class="font-semibold text-gray-900">{{ $test->title }}</div>
                                    <div class="text-xs text-gray-500">{{ str_replace('_', ' ', ucfirst($test->test_category)) }} · {{ $test->attempts_count }} attempts</div>
                                </td>
                                <td class="px-6 py-4 text-gray-700">
                                    {{ $test->schoolClass?->name }} {{ $test->section ? '(' . $test->section->name . ')' : '(All Sections)' }}
                                    <div class="text-xs text-gray-500">{{ $test->subject?->name }}</div>
                                </td>
                                <td class="px-6 py-4 text-gray-700 text-xs">
                                    <div>{{ $test->starts_at?->format('d M Y, H:i') }} &rarr; {{ $test->ends_at?->format('d M Y, H:i') }}</div>
                                    <div class="text-gray-500">{{ $test->duration_minutes }} mins · Max {{ $test->max_attempts }} attempt(s)</div>
                                </td>
                                <td class="px-6 py-4 text-gray-700">
                                    {{ $test->total_marks }} <span class="text-xs text-gray-400">(Pass: {{ $test->passing_marks }})</span>
                                </td>
                                <td class="px-6 py-4">
                                    <span class="px-2.5 py-1 rounded-full text-xs font-semibold {{ $test->status === 'published' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' }}">
                                        {{ ucfirst($test->status) }}
                                    </span>
                                    @if($test->pending_grading_count > 0)
                                        <span class="ml-1 px-2 py-0.5 rounded-full text-xs bg-indigo-100 text-indigo-700 font-semibold">
                                            {{ $test->pending_grading_count }} to grade
                                        </span>
                                    @endif
                                </td>
                                <td class="px-6 py-4 text-right space-x-2">
                                    @if($test->status === 'draft' && auth()->user()->hasPermission('tests.manage'))
                                        <form method="POST" action="{{ route('tenant.classroom.tests.publish', $test) }}" class="inline">
                                            @csrf
                                            <button type="submit" class="px-3 py-1.5 rounded-lg bg-emerald-600 text-white text-xs font-semibold hover:bg-emerald-700">Publish</button>
                                        </form>
                                    @endif
                                    @if(auth()->user()->hasPermission('tests.grade'))
                                        <a href="{{ route('tenant.classroom.tests.grade', $test) }}" class="px-3 py-1.5 rounded-lg bg-indigo-50 text-indigo-700 text-xs font-semibold hover:bg-indigo-100">Grade / Analytics</a>
                                    @endif
                                    @if(auth()->user()->hasPermission('tests.manage'))
                                        <form method="POST" action="{{ route('tenant.classroom.tests.destroy', $test) }}" class="inline" onsubmit="return confirm('Move this online test to trash?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="px-3 py-1.5 rounded-lg bg-red-50 text-red-700 text-xs font-semibold hover:bg-red-100">Delete</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-6 py-8 text-center text-gray-500">No online tests created yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if(auth()->user()->hasPermission('tests.manage'))
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6">
            <h2 class="text-lg font-bold text-gray-900 mb-4">Build New Online Test</h2>
            <form method="POST" action="{{ route('tenant.classroom.tests.store') }}" class="space-y-4">
                @csrf
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Academic Year</label>
                        <select name="academic_year_id" required class="w-full rounded-xl border-gray-300 text-sm">
                            @foreach($academicYears as $ay)
                                <option value="{{ $ay->id }}">{{ $ay->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Class</label>
                        <select name="school_class_id" required class="w-full rounded-xl border-gray-300 text-sm">
                            @foreach($classes as $cls)
                                <option value="{{ $cls->id }}">{{ $cls->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Section (Optional)</label>
                        <select name="section_id" class="w-full rounded-xl border-gray-300 text-sm">
                            <option value="">All Sections</option>
                            @foreach($sections as $sec)
                                <option value="{{ $sec->id }}">{{ $sec->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Subject</label>
                        <select name="subject_id" required class="w-full rounded-xl border-gray-300 text-sm">
                            @foreach($subjects as $sub)
                                <option value="{{ $sub->id }}">{{ $sub->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div class="md:col-span-2">
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Test Title</label>
                        <input type="text" name="title" required class="w-full rounded-xl border-gray-300 text-sm" placeholder="e.g., Mid-Term Mathematics Exam">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Category</label>
                        <select name="test_category" class="w-full rounded-xl border-gray-300 text-sm">
                            <option value="practice_quiz">Practice Quiz</option>
                            <option value="class_test" selected>Class Test</option>
                            <option value="mid_term">Mid Term</option>
                            <option value="final_exam">Final Exam</option>
                            <option value="olympiad_mock">Olympiad Mock</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Passing Marks</label>
                        <input type="number" step="0.5" name="passing_marks" value="0" required class="w-full rounded-xl border-gray-300 text-sm">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Duration (Minutes)</label>
                        <input type="number" name="duration_minutes" value="30" min="1" required class="w-full rounded-xl border-gray-300 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Starts At</label>
                        <input type="datetime-local" name="starts_at" required class="w-full rounded-xl border-gray-300 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Ends At</label>
                        <input type="datetime-local" name="ends_at" required class="w-full rounded-xl border-gray-300 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Max Attempts</label>
                        <input type="number" name="max_attempts" value="1" min="1" required class="w-full rounded-xl border-gray-300 text-sm">
                    </div>
                </div>

                <div class="flex flex-wrap gap-6 text-sm text-gray-700 pt-2">
                    <label class="inline-flex items-center gap-2"><input type="checkbox" name="shuffle_questions" value="1" class="rounded"> Shuffle Questions</label>
                    <label class="inline-flex items-center gap-2"><input type="checkbox" name="shuffle_options" value="1" class="rounded"> Shuffle Options</label>
                    <label class="inline-flex items-center gap-2"><input type="checkbox" name="show_results_immediately" value="1" checked class="rounded"> Show Results Immediately</label>
                    <label class="inline-flex items-center gap-2"><input type="checkbox" name="proctoring_enabled" value="1" class="rounded"> Enable Tab-Switch Proctoring</label>
                    <div class="inline-flex items-center gap-2">
                        <span>Max Tab Switches:</span>
                        <input type="number" name="max_tab_switches" value="3" min="1" class="w-16 rounded-lg border-gray-300 text-sm">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-2">Select Questions from Question Bank</label>
                    <div class="max-h-60 overflow-y-auto border border-gray-200 rounded-xl divide-y divide-gray-100">
                        @forelse($questions as $q)
                            <label class="flex items-start gap-3 p-3 hover:bg-gray-50 cursor-pointer">
                                <input type="checkbox" name="question_ids[]" value="{{ $q->id }}" class="mt-1 rounded text-indigo-600">
                                <div class="text-sm">
                                    <div class="font-medium text-gray-900">{{ \Illuminate\Support\Str::limit($q->question_text, 120) }}</div>
                                    <div class="text-xs text-gray-500">{{ $q->subject?->name }} · {{ strtoupper($q->question_type) }} · {{ $q->default_marks }} marks ({{ $q->negative_marks }} neg)</div>
                                </div>
                            </label>
                        @empty
                            <div class="p-4 text-sm text-gray-500">No questions in bank yet. Switch to the Question Bank tab to add questions first.</div>
                        @endforelse
                    </div>
                </div>

                <div class="flex justify-end gap-3">
                    <button type="submit" name="status" value="draft" class="px-4 py-2 rounded-xl border border-gray-300 text-sm font-semibold text-gray-700 hover:bg-gray-50">Save as Draft</button>
                    <button type="submit" name="status" value="published" class="px-5 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700">Create &amp; Publish</button>
                </div>
            </form>
        </div>
        @endif
    </div>

    {{-- TAB 2: QUESTION BANK --}}
    <div x-show="tab === 'bank'" class="space-y-6">
        @if(auth()->user()->hasPermission('tests.manage'))
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6" x-data="{ qType: 'single_mcq' }">
            <h2 class="text-lg font-bold text-gray-900 mb-4">Add Question to Bank</h2>
            <form method="POST" action="{{ route('tenant.classroom.tests.questions.store') }}" enctype="multipart/form-data" class="space-y-4">
                @csrf
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Class</label>
                        <select name="school_class_id" required class="w-full rounded-xl border-gray-300 text-sm">
                            @foreach($classes as $cls)
                                <option value="{{ $cls->id }}">{{ $cls->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Subject</label>
                        <select name="subject_id" required class="w-full rounded-xl border-gray-300 text-sm">
                            @foreach($subjects as $sub)
                                <option value="{{ $sub->id }}">{{ $sub->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Question Type</label>
                        <select name="question_type" x-model="qType" class="w-full rounded-xl border-gray-300 text-sm">
                            <option value="single_mcq">Single MCQ</option>
                            <option value="multiple_mcq">Multiple MCQ</option>
                            <option value="true_false">True / False</option>
                            <option value="fill_blank">Fill in the Blank</option>
                            <option value="short_answer">Short Answer</option>
                            <option value="long_descriptive">Long Descriptive</option>
                            <option value="file_upload">File Upload (PDF/Image)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Difficulty</label>
                        <select name="difficulty" class="w-full rounded-xl border-gray-300 text-sm">
                            <option value="easy">Easy</option>
                            <option value="medium" selected>Medium</option>
                            <option value="hard">Hard</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Question Prompt</label>
                    <textarea name="question_text" rows="3" required class="w-full rounded-xl border-gray-300 text-sm"></textarea>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Default Marks</label>
                        <input type="number" step="0.25" name="default_marks" value="1" required class="w-full rounded-xl border-gray-300 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Negative Marks</label>
                        <input type="number" step="0.25" name="negative_marks" value="0" class="w-full rounded-xl border-gray-300 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Question Image (Optional)</label>
                        <input type="file" name="question_image" accept="image/*" class="w-full text-xs">
                    </div>
                </div>

                <div x-show="qType === 'single_mcq' || qType === 'multiple_mcq'" class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <input type="text" name="options[]" placeholder="Option A" class="rounded-xl border-gray-300 text-sm">
                    <input type="text" name="options[]" placeholder="Option B" class="rounded-xl border-gray-300 text-sm">
                    <input type="text" name="options[]" placeholder="Option C" class="rounded-xl border-gray-300 text-sm">
                    <input type="text" name="options[]" placeholder="Option D" class="rounded-xl border-gray-300 text-sm">
                    <div class="md:col-span-2">
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Correct Answer(s) — exact option text</label>
                        <input type="text" name="correct_answers[]" placeholder="Exact correct option text" class="w-full rounded-xl border-gray-300 text-sm">
                    </div>
                </div>

                <div x-show="qType === 'true_false'">
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Correct Answer</label>
                    <select name="correct_answers[]" class="rounded-xl border-gray-300 text-sm">
                        <option value="True">True</option>
                        <option value="False">False</option>
                    </select>
                </div>

                <div x-show="qType === 'fill_blank'">
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Accepted Answers (comma-separated)</label>
                    <input type="text" name="correct_answer_text" placeholder="e.g., Newton, Isaac Newton" class="w-full rounded-xl border-gray-300 text-sm">
                </div>

                <div class="flex justify-end">
                    <button type="submit" class="px-5 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700">Save Question</button>
                </div>
            </form>
        </div>
        @endif

        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm divide-y divide-gray-100">
            @foreach($questions as $q)
                <div class="p-4 flex items-start justify-between gap-4">
                    <div>
                        <div class="font-semibold text-gray-900">{{ $q->question_text }}</div>
                        <div class="text-xs text-gray-500 mt-1">
                            {{ $q->schoolClass?->name }} · {{ $q->subject?->name }} · {{ strtoupper($q->question_type) }} · {{ ucfirst($q->difficulty) }} · +{{ $q->default_marks }} / -{{ $q->negative_marks }}
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</div>
@endsection
