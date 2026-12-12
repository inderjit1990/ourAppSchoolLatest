@extends('layouts.tenant')

@section('title', 'My Timetable')

@section('content')
<div class="max-w-7xl mx-auto space-y-6" x-data="{ editSlot: null }">
    <div>
        <h1 class="text-2xl font-bold text-gray-900">My Weekly Timetable</h1>
        <p class="text-sm text-gray-500">Your scheduled classes across the week.@if($canEditOwn) Click any slot to update room number.@endif</p>
    </div>

    @if(session('success'))
        <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-medium">{{ session('success') }}</div>
    @endif

    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-gray-600 text-xs uppercase">
                <tr>
                    <th class="px-4 py-3 text-left">Period</th>
                    @foreach($days as $dayName)
                        <th class="px-4 py-3 text-left">{{ $dayName }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach($periods as $period)
                    <tr class="{{ $period->is_break ? 'bg-amber-50/50' : '' }}">
                        <td class="px-4 py-3 font-semibold text-gray-900 whitespace-nowrap">
                            {{ $period->name }}
                            <div class="text-xs text-gray-500">{{ \Illuminate\Support\Str::substr($period->start_time, 0, 5) }} - {{ \Illuminate\Support\Str::substr($period->end_time, 0, 5) }}</div>
                        </td>
                        @foreach($days as $dayNum => $dayName)
                            @php $slot = $slots->get($dayNum . ':' . $period->id)?->first(); @endphp
                            <td class="px-4 py-3">
                                @if($period->is_break)
                                    <span class="text-xs text-amber-700 font-semibold">Break</span>
                                @elseif($slot)
                                    <div class="p-2.5 rounded-xl bg-indigo-50 border border-indigo-100 space-y-1">
                                        <div class="font-bold text-indigo-900 text-xs">{{ $slot->subject?->name }}</div>
                                        <div class="text-xs text-indigo-700">{{ $slot->schoolClass?->name }} {{ $slot->section?->name }}</div>
                                        @if($slot->room_number)
                                            <div class="text-[11px] text-indigo-500">Room {{ $slot->room_number }}</div>
                                        @endif
                                        @if($canEditOwn)
                                            <button type="button"
                                                    @click="editSlot = { id: '{{ $slot->id }}', subject_id: '{{ $slot->subject_id }}', room_number: '{{ $slot->room_number }}' }"
                                                    class="text-[11px] font-semibold text-indigo-600 hover:underline">
                                                Edit Room
                                            </button>
                                        @endif
                                    </div>
                                @else
                                    <span class="text-xs text-emerald-700 font-medium">Free</span>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div x-show="editSlot" x-cloak class="fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 space-y-4">
            <h3 class="text-lg font-bold text-gray-900">Update Slot</h3>
            <form method="POST" :action="'/academics/timetable/slots/' + editSlot?.id" class="space-y-4">
                @csrf
                @method('PUT')
                <input type="hidden" name="subject_id" :value="editSlot?.subject_id">
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Room Number</label>
                    <input type="text" name="room_number" x-model="editSlot.room_number" class="w-full rounded-xl border-gray-300 text-sm">
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" @click="editSlot = null" class="px-4 py-2 rounded-xl border text-sm">Cancel</button>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold">Save</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
