@extends('layouts.tenant')

@section('title', 'Missed-Class Doubts Queue — ' . $tenant->school_name)

@section('content')
<div class="space-y-6">
    <div>
        <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">💬 Missed-Class Doubts Queue</h1>
        <p class="text-xs sm:text-sm text-gray-500 mt-1">
            Answer student and parent questions raised from Absentee Catch-Up Packs.
        </p>
    </div>

    <div class="space-y-4">
        @forelse($doubts as $doubt)
            <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <span class="text-xs font-bold text-blue-700">{{ $doubt->item?->subject?->name }} &bull; {{ $doubt->item?->title }}</span>
                        <div class="text-xs text-gray-500 mt-0.5">
                            Student: <strong class="text-gray-800">{{ $doubt->item?->pack?->student?->full_name }}</strong>
                            (Missed: {{ $doubt->item?->pack?->catchup_date?->format('M d, Y') }})
                            &bull; Asked by {{ $doubt->askedBy?->name }}
                        </div>
                    </div>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $doubt->teacher_reply ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                        {{ $doubt->teacher_reply ? 'Answered' : 'Pending Reply' }}
                    </span>
                </div>

                <div class="p-3 bg-gray-50 rounded-xl border border-gray-100 text-sm text-gray-800">
                    {{ $doubt->question }}
                </div>

                @if($doubt->teacher_reply)
                    <div class="p-3 bg-emerald-50 rounded-xl border border-emerald-200 text-xs text-emerald-900">
                        <strong>Your Reply ({{ $doubt->repliedBy?->name }}, {{ $doubt->replied_at?->format('M d, H:i') }}):</strong>
                        <p class="mt-1">{{ $doubt->teacher_reply }}</p>
                    </div>
                @else
                    <form method="POST" action="{{ route('tenant.classroom.catchup-doubts.reply', $doubt) }}" class="flex gap-2">
                        @csrf
                        <input type="text" name="teacher_reply" required placeholder="Write a helpful explanation..."
                               class="flex-1 rounded-xl border border-gray-300 px-3 py-2 text-xs outline-none">
                        <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-tenant-primary rounded-xl shadow">
                            Send Reply
                        </button>
                    </form>
                @endif
            </div>
        @empty
            <div class="bg-white rounded-2xl border border-gray-200 p-10 text-center text-sm text-gray-400">
                No missed-class doubts submitted yet.
            </div>
        @endforelse
    </div>

    {{ $doubts->links() }}
</div>
@endsection
