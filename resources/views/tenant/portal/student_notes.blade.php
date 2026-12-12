@extends('layouts.tenant')

@section('title', 'Time-Travel Notebook — ' . $tenant->school_name)

@section('content')
<div class="space-y-6">
    <div>
        <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">📓 Time-Travel Notebook — {{ $student->full_name }}</h1>
        <p class="text-xs sm:text-sm text-gray-500 mt-1">
            Search and revise lecture notes from your current class and all previous academic years you were enrolled in.
        </p>
    </div>

    <!-- Filter Bar -->
    <form method="GET" action="{{ route('tenant.portal.student.notes') }}" class="bg-white rounded-2xl border border-gray-200 shadow-sm p-4 flex flex-wrap items-end gap-3">
        @if(request()->filled('student_id'))
            <input type="hidden" name="student_id" value="{{ request('student_id') }}">
        @endif
        <div>
            <label class="block text-xs font-semibold text-gray-700 mb-1">Academic Year</label>
            <select name="academic_year_id" class="rounded-xl border border-gray-300 px-3 py-2 text-xs bg-white">
                <option value="">All Enrolled Years</option>
                @foreach($academicYears as $ay)
                    <option value="{{ $ay->id }}" @selected(request('academic_year_id') === $ay->id)>{{ $ay->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-700 mb-1">Subject</label>
            <select name="subject_id" class="rounded-xl border border-gray-300 px-3 py-2 text-xs bg-white">
                <option value="">All Subjects</option>
                @foreach($subjects as $sub)
                    <option value="{{ $sub->id }}" @selected(request('subject_id') === $sub->id)>{{ $sub->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-700 mb-1">Chapter</label>
            <select name="syllabus_chapter_id" class="rounded-xl border border-gray-300 px-3 py-2 text-xs bg-white">
                <option value="">All Chapters</option>
                @foreach($chapters as $ch)
                    <option value="{{ $ch->id }}" @selected(request('syllabus_chapter_id') === $ch->id)>Ch {{ $ch->chapter_number }}: {{ $ch->title }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex-1 min-w-[180px]">
            <label class="block text-xs font-semibold text-gray-700 mb-1">Keyword Search</label>
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Search topic or formula..." class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs">
        </div>
        <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-tenant-primary rounded-xl">Search Vault</button>
    </form>

    <!-- Notes List -->
    <div class="space-y-4">
        @forelse($notes as $note)
            <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-3">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <div class="flex items-center gap-2 text-xs font-bold text-blue-700">
                            <span class="px-2 py-0.5 rounded bg-blue-50 border border-blue-200">{{ $note->academicYear?->name }}</span>
                            <span>{{ $note->schoolClass?->name }} - {{ $note->section?->name }}</span>
                            <span>&bull;</span>
                            <span>{{ $note->subject?->name }}</span>
                            @if($note->chapter)
                                <span>&bull; Ch {{ $note->chapter->chapter_number }}: {{ $note->chapter->title }}</span>
                            @endif
                        </div>
                        <h3 class="text-lg font-extrabold text-gray-900 mt-1">{{ $note->topic_title }}</h3>
                    </div>
                    <span class="text-xs font-mono font-bold text-gray-500">{{ $note->lecture_date->format('M d, Y') }}</span>
                </div>

                <div class="text-sm text-gray-700 whitespace-pre-line bg-gray-50 rounded-xl p-4 border border-gray-100">{{ $note->summary_markdown }}</div>

                @if($note->homework_text)
                    <div class="p-3 bg-amber-50 border border-amber-200 rounded-xl text-xs text-amber-900">
                        <strong>Homework:</strong> {{ $note->homework_text }}
                    </div>
                @endif

                @if($note->attachments->isNotEmpty())
                    <div class="flex flex-wrap gap-2">
                        @foreach($note->attachments as $att)
                            <a href="{{ route('tenant.classroom.attachments.download', $att) }}"
                               class="px-3 py-1.5 rounded-lg bg-blue-50 border border-blue-200 text-xs font-bold text-blue-800 hover:bg-blue-100">
                                📎 {{ $att->original_name }}
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>
        @empty
            <div class="bg-white rounded-2xl border border-gray-200 p-10 text-center text-sm text-gray-400">
                No matching lecture notes found in your notebook vault.
            </div>
        @endforelse
    </div>

    {{ $notes->links() }}
</div>
@endsection
