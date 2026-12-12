<div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6">
    <div class="flex items-center justify-between mb-4">
        <div>
            <h2 class="text-lg font-bold text-gray-900">📅 My Today's Schedule</h2>
            <p class="text-xs text-gray-500">{{ now()->format('l, d M Y') }}</p>
        </div>
    </div>

    @if(!isset($todaySchedule) || $todaySchedule->isEmpty())
        <p class="text-sm text-gray-500">No periods scheduled for today.</p>
    @else
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
            @foreach($todaySchedule as $item)
                @php
                    $isProxy = $item->is_proxy ?? false;
                    $isSubstituted = $item->is_substituted ?? false;
                    $isSubstitutedOut = $item->is_substituted_out ?? false;
                @endphp
                <div class="p-4 rounded-xl border {{ ($isProxy || $isSubstituted) ? 'border-amber-300 bg-amber-50/70' : ($isSubstitutedOut ? 'border-gray-200 bg-gray-100 opacity-75' : 'border-gray-200 bg-gray-50') }}">
                    <div class="flex items-center justify-between text-xs font-semibold">
                        <span class="text-indigo-700">{{ $item->period?->name }} ({{ \Illuminate\Support\Str::substr($item->period?->start_time, 0, 5) }} - {{ \Illuminate\Support\Str::substr($item->period?->end_time, 0, 5) }})</span>
                        @if($isProxy)
                            <span class="px-2 py-0.5 rounded-full bg-amber-200 text-amber-900">Proxy Assigned</span>
                        @elseif($isSubstituted)
                            <span class="px-2 py-0.5 rounded-full bg-amber-200 text-amber-900">Proxy Teacher</span>
                        @elseif($isSubstitutedOut)
                            <span class="px-2 py-0.5 rounded-full bg-gray-200 text-gray-700">Covered</span>
                        @endif
                    </div>
                    <div class="font-bold text-gray-900 mt-1">{{ $item->slot->subject?->name }}</div>
                    <div class="text-xs text-gray-600 mt-0.5">
                        {{ $item->slot->schoolClass?->name }} {{ $item->slot->section?->name }}
                        @if($item->slot->room_number) · Room {{ $item->slot->room_number }} @endif
                    </div>
                    @if(isset($item->effective_teacher))
                        <div class="text-xs text-gray-700 mt-1">
                            Teacher: <strong>{{ $item->effective_teacher?->name }}</strong>
                            @if($isSubstituted)
                                <span class="text-amber-800">(for {{ $item->regular_teacher?->name }})</span>
                            @endif
                        </div>
                    @elseif($isProxy && $item->absent_teacher)
                        <div class="text-xs text-amber-800 mt-1">Covering for {{ $item->absent_teacher->name }}</div>
                    @elseif($isSubstitutedOut && $item->substitute_teacher)
                        <div class="text-xs text-gray-600 mt-1">Covered by {{ $item->substitute_teacher->name }}</div>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
</div>
