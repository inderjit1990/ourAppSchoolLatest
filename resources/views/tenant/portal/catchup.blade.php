@extends('layouts.tenant')

@section('title', 'What You Missed — Absentee Catch-Up Portal')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-white rounded-2xl border border-gray-200 p-5 shadow-sm">
        <div>
            <h1 class="text-xl sm:text-2xl font-extrabold text-gray-900">📦 What You Missed — Absentee Catch-Up</h1>
            <p class="text-xs text-gray-500 mt-1">
                Review missed class notes, download board photos/PDFs, mark subjects reviewed, and ask teachers doubts.
            </p>
        </div>

        @if($user->isParent() && $children->count() > 1)
            <div class="flex flex-wrap gap-2">
                @foreach($children as $ch)
                    <a href="{{ route('tenant.portal.parent.catchup', ['student_id' => $ch->id]) }}"
                       class="px-3 py-1.5 rounded-xl text-xs font-bold {{ $student->id === $ch->id ? 'bg-tenant-primary text-white' : 'bg-gray-100 text-gray-700' }}">
                        {{ $ch->full_name }}
                    </a>
                @endforeach
            </div>
        @endif
    </div>

    @forelse($packs as $pack)
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-3">
                <div>
                    <h2 class="text-base font-extrabold text-gray-900">Missed Date: {{ $pack->catchup_date->format('l, M d, Y') }}</h2>
                    <span class="text-xs text-gray-500">{{ $pack->items->where('is_acknowledged', true)->count() }} / {{ $pack->items->count() }} subject(s) reviewed</span>
                </div>
                @php
                    $statusCls = match($pack->status) {
                        'completed' => 'bg-emerald-100 text-emerald-800',
                        'in_progress' => 'bg-blue-100 text-blue-800',
                        default => 'bg-amber-100 text-amber-800',
                    };
                @endphp
                <span class="px-3 py-1 rounded-full text-xs font-bold uppercase {{ $statusCls }}">
                    {{ str_replace('_', ' ', $pack->status) }}
                </span>
            </div>

            <div class="space-y-4">
                @foreach($pack->items as $item)
                    @php $note = $item->lectureNote; @endphp
                    <div class="p-4 rounded-xl border {{ $item->is_acknowledged ? 'border-emerald-200 bg-emerald-50/30' : 'border-gray-200 bg-gray-50/60' }} space-y-3">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <span class="text-[11px] font-bold uppercase text-blue-700">{{ $item->subject?->name ?? 'Subject' }}</span>
                                <h3 class="text-sm font-bold text-gray-900">{{ $item->title }}</h3>
                                @if($note?->teacher)
                                    <span class="text-[11px] text-gray-500">By {{ $note->teacher->name }}</span>
                                @endif
                            </div>

                            @if($item->is_acknowledged)
                                <span class="px-3 py-1 rounded-lg bg-emerald-100 text-emerald-800 text-xs font-bold">
                                    ✓ Reviewed {{ $item->acknowledged_at?->format('M d') }}
                                </span>
                            @else
                                <form method="POST" action="{{ route('tenant.portal.catchup.item.acknowledge', $item) }}">
                                    @csrf
                                    <input type="hidden" name="student_id" value="{{ $student->id }}">
                                    <button type="submit" class="px-3.5 py-1.5 text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 rounded-lg shadow-sm transition">
                                        ✓ Mark Reviewed
                                    </button>
                                </form>
                            @endif
                        </div>

                        @if($note)
                            <div class="text-xs text-gray-700 whitespace-pre-line bg-white p-3 rounded-lg border border-gray-100">{{ $note->summary_markdown }}</div>

                            @if($note->homework_text)
                                <div class="p-2.5 bg-amber-50 border border-amber-200 rounded-lg text-xs text-amber-900">
                                    <strong>Homework:</strong> {{ $note->homework_text }}
                                    @if($note->homework_due_date)
                                        <span class="ml-2 font-mono font-bold">(Due: {{ $note->homework_due_date->format('M d, Y') }})</span>
                                    @endif
                                </div>
                            @endif

                            @if($note->attachments->isNotEmpty())
                                <div class="flex flex-wrap gap-2">
                                    @foreach($note->attachments as $att)
                                        <a href="{{ route('tenant.classroom.attachments.download', $att) }}"
                                           class="px-3 py-1 rounded-lg bg-blue-50 border border-blue-200 text-xs font-bold text-blue-800 hover:bg-blue-100">
                                            📎 {{ $att->original_name }}
                                        </a>
                                    @endforeach
                                </div>
                            @endif
                        @endif

                        <!-- Inline Doubts & Ask Teacher Form -->
                        <div class="pt-2 border-t border-gray-200/70 space-y-2">
                            @foreach($item->doubts as $doubt)
                                <div class="bg-white rounded-lg p-3 border border-gray-200 text-xs space-y-1">
                                    <div class="font-semibold text-gray-900">Q ({{ $doubt->askedBy?->name }}): {{ $doubt->question }}</div>
                                    @if($doubt->teacher_reply)
                                        <div class="text-emerald-800 bg-emerald-50 p-2 rounded">
                                            <strong>Teacher ({{ $doubt->repliedBy?->name }}):</strong> {{ $doubt->teacher_reply }}
                                        </div>
                                    @else
                                        <span class="text-[11px] text-amber-600 italic">Awaiting teacher reply...</span>
                                    @endif
                                </div>
                            @endforeach

                            <form method="POST" action="{{ route('tenant.portal.catchup.item.doubt', $item) }}" class="flex gap-2">
                                @csrf
                                <input type="hidden" name="student_id" value="{{ $student->id }}">
                                <input type="text" name="question" required placeholder="Ask teacher a doubt about this missed topic..."
                                       class="flex-1 rounded-lg border border-gray-300 px-3 py-1.5 text-xs bg-white outline-none">
                                <button type="submit" class="px-3 py-1.5 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-lg">
                                    Ask Teacher
                                </button>
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @empty
        <div class="bg-white rounded-2xl border border-gray-200 p-10 text-center text-sm text-gray-400">
            No missed-class catch-up packs found. Great attendance!
        </div>
    @endforelse
</div>
@endsection
