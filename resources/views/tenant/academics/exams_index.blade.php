@extends('layouts.tenant')

@section('title', 'Exams & Grading Setup')

@section('content')
<div class="max-w-7xl mx-auto space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-gray-900">Examinations, Grading Scales &amp; Report Cards</h1>
        <p class="text-sm text-gray-500">Configure grading scales, create exam terms and weighted assessments, enter marks, and publish PDF report cards.</p>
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

    {{-- Exam Terms & Components --}}
    <div class="space-y-4">
        @foreach($terms as $term)
            <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-4 border-b border-gray-100 pb-3">
                    <div>
                        <h2 class="text-lg font-bold text-gray-900">{{ $term->name }}</h2>
                        <p class="text-xs text-gray-500">{{ $term->academicYear?->name }} · Scale: {{ $term->gradingScale?->name }}</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="px-3 py-1 rounded-full text-xs font-semibold {{ $term->is_published ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' }}">
                            {{ $term->is_published ? 'Published' : 'Draft' }}
                        </span>
                        @if(auth()->user()->hasPermission('exams.publish_results'))
                            <a href="{{ route('tenant.academics.exams.compile', $term) }}" class="px-4 py-2 rounded-xl bg-indigo-600 text-white text-xs font-semibold hover:bg-indigo-700">
                                Compile &amp; Publish Results
                            </a>
                        @endif
                    </div>
                </div>

                <div class="space-y-3">
                    @forelse($term->exams as $exam)
                        <div class="p-4 rounded-xl bg-gray-50 border border-gray-200 flex flex-wrap items-center justify-between gap-4">
                            <div>
                                <div class="font-bold text-gray-900">{{ $exam->name }} <span class="text-xs font-semibold text-indigo-600">({{ $exam->weightage_percentage }}% weightage)</span></div>
                                <div class="text-xs text-gray-500">{{ strtoupper($exam->exam_type) }} · {{ $exam->start_date?->format('d M') }} – {{ $exam->end_date?->format('d M Y') }} · {{ $exam->subjectConfigs->count() }} subjects configured</div>
                            </div>
                            @if(auth()->user()->hasPermission('exams.enter_marks'))
                                <a href="{{ route('tenant.academics.exams.marks', $exam) }}" class="px-3.5 py-2 rounded-xl bg-white border border-gray-300 text-xs font-semibold text-gray-800 hover:bg-gray-100">
                                    Enter Bulk Marks
                                </a>
                            @endif
                        </div>
                    @empty
                        <p class="text-xs text-gray-500">No exam components added to this term yet.</p>
                    @endforelse
                </div>
            </div>
        @endforeach
    </div>

    @if(auth()->user()->hasPermission('exams.manage'))
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {{-- Create Exam Term --}}
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6">
            <h3 class="text-base font-bold text-gray-900 mb-4">Create Exam Term</h3>
            <form method="POST" action="{{ route('tenant.academics.exams.terms.store') }}" class="space-y-3">
                @csrf
                <input type="text" name="name" required placeholder="e.g., Term 1 (Half-Yearly)" class="w-full rounded-xl border-gray-300 text-sm">
                <div class="grid grid-cols-2 gap-3">
                    <select name="academic_year_id" required class="rounded-xl border-gray-300 text-sm">
                        @foreach($academicYears as $ay)
                            <option value="{{ $ay->id }}">{{ $ay->name }}</option>
                        @endforeach
                    </select>
                    <select name="grading_scale_id" required class="rounded-xl border-gray-300 text-sm">
                        @foreach($scales as $sc)
                            <option value="{{ $sc->id }}">{{ $sc->name }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold">Create Term</button>
            </form>
        </div>

        {{-- Add Exam Component --}}
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6">
            <h3 class="text-base font-bold text-gray-900 mb-4">Add Exam Component to Term</h3>
            <form method="POST" action="{{ route('tenant.academics.exams.store') }}" class="space-y-3">
                @csrf
                <select name="exam_term_id" required class="w-full rounded-xl border-gray-300 text-sm">
                    @foreach($terms as $t)
                        <option value="{{ $t->id }}">{{ $t->name }}</option>
                    @endforeach
                </select>
                <div class="grid grid-cols-2 gap-3">
                    <input type="text" name="name" required placeholder="e.g., Unit Test 1" class="rounded-xl border-gray-300 text-sm">
                    <select name="exam_type" class="rounded-xl border-gray-300 text-sm">
                        <option value="written">Written</option>
                        <option value="practical">Practical</option>
                        <option value="oral">Oral</option>
                        <option value="internal_assessment">Internal Assessment</option>
                        <option value="online_test_sync">Online Test Sync</option>
                    </select>
                </div>
                <div class="grid grid-cols-3 gap-3">
                    <input type="number" step="0.5" name="weightage_percentage" value="100" required placeholder="Weight %" class="rounded-xl border-gray-300 text-sm">
                    <input type="date" name="start_date" required class="rounded-xl border-gray-300 text-sm">
                    <input type="date" name="end_date" required class="rounded-xl border-gray-300 text-sm">
                </div>
                <button type="submit" class="px-4 py-2 rounded-xl bg-gray-900 text-white text-sm font-semibold">Add Exam</button>
            </form>
        </div>
    </div>

    {{-- Configure Subject Marks --}}
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6">
        <h3 class="text-base font-bold text-gray-900 mb-4">Configure Class &amp; Subject Max Marks</h3>
        <form method="POST" action="{{ route('tenant.academics.exams.configs.store') }}" class="grid grid-cols-2 md:grid-cols-6 gap-3 items-end">
            @csrf
            <div>
                <label class="block text-xs text-gray-600 mb-1">Exam</label>
                <select name="exam_id" required class="w-full rounded-xl border-gray-300 text-sm">
                    @foreach($terms as $t)
                        @foreach($t->exams as $ex)
                            <option value="{{ $ex->id }}">{{ $t->name }} — {{ $ex->name }}</option>
                        @endforeach
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs text-gray-600 mb-1">Class</label>
                <select name="school_class_id" required class="w-full rounded-xl border-gray-300 text-sm">
                    @foreach($classes as $cls)
                        <option value="{{ $cls->id }}">{{ $cls->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs text-gray-600 mb-1">Subject</label>
                <select name="subject_id" required class="w-full rounded-xl border-gray-300 text-sm">
                    @foreach($subjects as $sub)
                        <option value="{{ $sub->id }}">{{ $sub->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs text-gray-600 mb-1">Max Theory</label>
                <input type="number" step="0.5" name="max_theory_marks" value="80" required class="w-full rounded-xl border-gray-300 text-sm">
            </div>
            <div>
                <label class="block text-xs text-gray-600 mb-1">Max Practical</label>
                <input type="number" step="0.5" name="max_practical_marks" value="20" required class="w-full rounded-xl border-gray-300 text-sm">
            </div>
            <div>
                <label class="block text-xs text-gray-600 mb-1">Passing Marks</label>
                <input type="number" step="0.5" name="passing_marks" value="33" required class="w-full rounded-xl border-gray-300 text-sm">
            </div>
            <div class="col-span-2 md:col-span-6 flex justify-end">
                <button type="submit" class="px-5 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold">Save Subject Config</button>
            </div>
        </form>
    </div>
    @endif
</div>
@endsection
