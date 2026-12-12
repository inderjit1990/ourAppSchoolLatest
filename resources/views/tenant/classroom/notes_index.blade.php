@extends('layouts.tenant')

@section('title', 'Lecture Notes Vault — ' . $tenant->school_name)

@section('content')
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">Persistent Lecture Notes Vault</h1>
            <p class="text-xs sm:text-sm text-gray-500 mt-1">
                Daily class summaries, whiteboard photos, PDFs, and homework preserved across academic years.
            </p>
        </div>
        @if(auth()->user()->hasPermission('classroom.manage_notes'))
            <a href="{{ route('tenant.classroom.notes.create') }}" class="px-4 py-2.5 text-xs font-bold text-white bg-tenant-primary rounded-xl shadow hover:opacity-95 transition">
                + Publish Lecture Note
            </a>
        @endif
    </div>

    <div class="space-y-4">
        @forelse($notes as $note)
            <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-3">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <div class="flex items-center gap-2 text-xs font-bold text-blue-700">
                            <span>{{ $note->schoolClass?->name }} - {{ $note->section?->name }}</span>
                            <span>&bull;</span>
                            <span>{{ $note->subject?->name }}</span>
                            @if($note->chapter)
                                <span>&bull; Ch {{ $note->chapter->chapter_number }}: {{ $note->chapter->title }}</span>
                            @endif
                        </div>
                        <h3 class="text-lg font-extrabold text-gray-900 mt-1">{{ $note->topic_title }}</h3>
                    </div>
                    <div class="text-right text-xs text-gray-500">
                        <div class="font-mono font-bold text-gray-800">{{ $note->lecture_date->format('M d, Y') }}</div>
                        <div>By {{ $note->teacher?->name }}</div>
                    </div>
                </div>

                <div class="text-sm text-gray-700 whitespace-pre-line bg-gray-50 rounded-xl p-4 border border-gray-100">{{ $note->summary_markdown }}</div>

                @if($note->homework_text)
                    <div class="p-3 bg-amber-50 border border-amber-200 rounded-xl text-xs text-amber-900">
                        <strong>Homework:</strong> {{ $note->homework_text }}
                        @if($note->homework_due_date)
                            <span class="ml-2 font-mono font-bold">(Due: {{ $note->homework_due_date->format('M d, Y') }})</span>
                        @endif
                    </div>
                @endif

                @if($note->attachments->isNotEmpty())
                    <div class="flex flex-wrap gap-2 pt-1">
                        @foreach($note->attachments as $att)
                            <a href="{{ route('tenant.classroom.attachments.download', $att) }}"
                               class="px-3 py-1.5 rounded-lg bg-blue-50 border border-blue-200 text-xs font-bold text-blue-800 hover:bg-blue-100 transition">
                                📎 {{ $att->original_name }}
                            </a>
                        @endforeach
                    </div>
                @endif

                <div class="flex items-center justify-between pt-2 border-t border-gray-100 text-xs">
                    @if(($note->note_chunks_count ?? 0) > 0)
                        <span class="px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-700 font-semibold">✨ AI Indexed ({{ $note->note_chunks_count }} chunks)</span>
                    @else
                        <span class="px-2.5 py-0.5 rounded-full bg-gray-100 text-gray-500 font-semibold">Not Indexed</span>
                    @endif
                    @if(auth()->user()->hasPermission('classroom.manage_notes'))
                        <form method="POST" action="{{ route('tenant.classroom.notes.reindex', $note) }}">
                            @csrf
                            <button type="submit" class="text-indigo-600 font-semibold hover:underline">Re-index for AI</button>
                        </form>
                    @endif
                </div>
            </div>
        @empty
            <div class="bg-white rounded-2xl border border-gray-200 p-10 text-center text-sm text-gray-400">
                No lecture notes published yet.
            </div>
        @endforelse
    </div>

    {{ $notes->links() }}
</div>
@endsection
