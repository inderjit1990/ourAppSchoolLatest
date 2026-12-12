@extends('layouts.tenant')

@section('title', 'Ask My Class Notes — AI Tutor')

@section('content')
<div class="max-w-7xl mx-auto grid grid-cols-1 lg:grid-cols-4 gap-6">
    {{-- Conversations Sidebar --}}
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-4 space-y-4 h-fit">
        <div class="flex items-center justify-between">
            <h2 class="text-sm font-bold text-gray-900">🤖 Study Sessions</h2>
            <a href="{{ route('tenant.portal.student.ai-tutor') }}" class="text-xs font-semibold text-indigo-600 hover:underline">+ New</a>
        </div>
        <div class="space-y-1.5">
            @forelse($conversations as $conv)
                <a href="{{ route('tenant.portal.student.ai-tutor', ['conversation_id' => $conv->id]) }}"
                   class="block p-2.5 rounded-xl text-xs transition {{ $activeConversation?->id === $conv->id ? 'bg-indigo-50 text-indigo-900 font-bold' : 'text-gray-600 hover:bg-gray-50' }}">
                    <div class="truncate">{{ $conv->title }}</div>
                    <div class="text-[11px] text-gray-400">{{ $conv->subject?->name }}</div>
                </a>
            @empty
                <p class="text-xs text-gray-400">Ask a question to start a revision chat.</p>
            @endforelse
        </div>
    </div>

    {{-- Chat Workspace --}}
    <div class="lg:col-span-3 bg-white rounded-2xl border border-gray-200 shadow-sm flex flex-col min-h-[540px]">
        <div class="px-6 py-4 border-b border-gray-100">
            <h1 class="text-lg font-bold text-gray-900">Ask My Class Notes (AI Tutor)</h1>
            <p class="text-xs text-gray-500">Answers are strictly grounded in your class teachers' published lecture notes with source citations.</p>
        </div>

        <div class="flex-1 p-6 space-y-4 overflow-y-auto">
            @if($activeConversation)
                @foreach($activeConversation->messages as $msg)
                    <div class="flex {{ $msg->role === 'user' ? 'justify-end' : 'justify-start' }}">
                        <div class="max-w-2xl rounded-2xl px-4 py-3 text-sm {{ $msg->role === 'user' ? 'bg-indigo-600 text-white' : 'bg-gray-50 border border-gray-200 text-gray-900' }}">
                            <div class="whitespace-pre-line">{{ $msg->content }}</div>
                            @if($msg->role === 'assistant' && !empty($msg->citations))
                                <div class="mt-3 pt-2 border-t border-gray-200 flex flex-wrap gap-1.5">
                                    @foreach($msg->citations as $cite)
                                        <a href="{{ route('tenant.portal.student.notes') }}#note-{{ $cite['lecture_note_id'] }}"
                                           class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-indigo-50 text-indigo-700 text-[11px] font-semibold hover:bg-indigo-100">
                                            📎 {{ $cite['source_label'] }}
                                        </a>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>
                @endforeach
            @else
                <div class="text-center py-12 text-gray-400 text-sm">
                    Select a subject below and ask any question from your class notes!
                </div>
            @endif
        </div>

        <form method="POST" action="{{ route('tenant.portal.student.ai-tutor.ask') }}" class="p-4 border-t border-gray-100 bg-gray-50 rounded-b-2xl space-y-3" x-data="{ q: '' }">
            @csrf
            @if($activeConversation)
                <input type="hidden" name="conversation_id" value="{{ $activeConversation->id }}">
            @endif
            <div class="flex flex-wrap gap-2">
                <button type="button" @click="q = 'Summarize the key concepts from our recent lectures'" class="px-3 py-1 rounded-full bg-white border border-gray-200 text-xs text-gray-600 hover:bg-gray-100">✨ Summarize key concepts</button>
                <button type="button" @click="q = 'Give me 3 practice questions based on my notes'" class="px-3 py-1 rounded-full bg-white border border-gray-200 text-xs text-gray-600 hover:bg-gray-100">📝 Generate practice questions</button>
            </div>
            <div class="flex flex-col sm:flex-row gap-3">
                <select name="subject_id" required class="rounded-xl border-gray-300 text-sm sm:w-48">
                    @foreach($subjects as $sub)
                        <option value="{{ $sub->id }}" @selected($activeConversation?->subject_id === $sub->id)>{{ $sub->name }}</option>
                    @endforeach
                </select>
                <input type="text" name="question" x-model="q" required placeholder="Ask a question about your class notes..." class="flex-1 rounded-xl border-gray-300 text-sm">
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700">Ask Tutor</button>
            </div>
        </form>
    </div>
</div>
@endsection
