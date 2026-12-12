@extends('layouts.tenant')

@section('title', 'Smart Timetable Builder')

@section('content')
<div class="max-w-7xl mx-auto space-y-6" x-data="{ showAutoModal: false, editSlot: null }">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Class Timetable Builder</h1>
            <p class="text-sm text-gray-500">1-click auto-generate conflict-free timetables or click any cell to edit slots inline.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button" @click="showAutoModal = true"
                    class="px-4 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700 shadow-sm">
                ⚡ Auto-Generate Timetable
            </button>
            @if($selectedSectionId)
                <a href="{{ route('tenant.academics.timetable.print', ['section_id' => $selectedSectionId, 'academic_year_id' => $selectedYearId]) }}"
                   target="_blank"
                   class="px-4 py-2 rounded-xl border border-gray-300 bg-white text-sm font-semibold text-gray-700 hover:bg-gray-50">
                    🖨️ Print Timetable
                </a>
            @endif
        </div>
    </div>

    @if(session('success'))
        <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-medium">{{ session('success') }}</div>
    @endif
    @if(session('generator_conflicts') && count(session('generator_conflicts')) > 0)
        <div class="p-4 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-sm space-y-1">
            <div class="font-bold">⚠️ Generator Conflict &amp; Unassigned Summary:</div>
            <ul class="list-disc pl-5 text-xs space-y-0.5">
                @foreach(session('generator_conflicts') as $conflict)
                    <li>{{ $conflict }}</li>
                @endforeach
            </ul>
        </div>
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

    {{-- Section Filter --}}
    <form method="GET" action="{{ route('tenant.academics.timetable.classes') }}" class="bg-white rounded-2xl border border-gray-200 p-4 flex flex-wrap items-end gap-4">
        <div>
            <label class="block text-xs font-semibold text-gray-600 mb-1">Academic Year</label>
            <select name="academic_year_id" class="rounded-xl border-gray-300 text-sm">
                @foreach($academicYears as $ay)
                    <option value="{{ $ay->id }}" @selected($selectedYearId === $ay->id)>{{ $ay->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-600 mb-1">Class / Section</label>
            <select name="section_id" class="rounded-xl border-gray-300 text-sm">
                @foreach($sections as $sec)
                    <option value="{{ $sec->id }}" @selected($selectedSectionId === $sec->id)>{{ $sec->schoolClass?->name }} — {{ $sec->name }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="px-4 py-2 rounded-xl bg-gray-900 text-white text-sm font-semibold">Load Grid</button>
    </form>

    {{-- Weekly Timetable Grid --}}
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
                @forelse($periods as $period)
                    <tr class="{{ $period->is_break ? 'bg-amber-50/50' : '' }}">
                        <td class="px-4 py-3 font-semibold text-gray-900 whitespace-nowrap">
                            {{ $period->name }}
                            <div class="text-xs text-gray-500">{{ \Illuminate\Support\Str::substr($period->start_time, 0, 5) }} - {{ \Illuminate\Support\Str::substr($period->end_time, 0, 5) }}</div>
                        </td>
                        @foreach($days as $dayNum => $dayName)
                            @php
                                $slot = $slots->get($dayNum . ':' . $period->id)?->first();
                            @endphp
                            <td class="px-4 py-3 align-top">
                                @if($period->is_break)
                                    <span class="text-xs text-amber-700 font-semibold">Break</span>
                                @elseif($slot)
                                    <div class="p-2.5 rounded-xl {{ $slot->teacher_id ? 'bg-indigo-50 border-indigo-100' : 'bg-amber-50 border-amber-300' }} border space-y-1">
                                        <div class="font-bold {{ $slot->teacher_id ? 'text-indigo-900' : 'text-amber-900' }} text-xs">{{ $slot->subject?->name }}</div>
                                        <div class="text-xs {{ $slot->teacher_id ? 'text-indigo-700' : 'text-amber-800 font-semibold' }}">
                                            {{ $slot->teacher?->name ?? '⚠️ Unassigned' }}
                                        </div>
                                        @if($slot->room_number)
                                            <div class="text-[11px] text-indigo-500">Room {{ $slot->room_number }}</div>
                                        @endif
                                        <div class="flex items-center gap-2 pt-1">
                                            <button type="button"
                                                    @click="editSlot = { id: '{{ $slot->id }}', subject_id: '{{ $slot->subject_id }}', teacher_id: '{{ $slot->teacher_id ?? '' }}', room_number: '{{ $slot->room_number ?? '' }}', day_label: '{{ $dayName }}', period_label: '{{ $period->name }}' }"
                                                    class="text-[11px] font-semibold text-indigo-600 hover:underline">
                                                Edit
                                            </button>
                                            <form method="POST" action="{{ route('tenant.academics.timetable.slots.destroy', $slot) }}" onsubmit="return confirm('Clear this slot?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-[11px] text-red-600 hover:underline">Clear</button>
                                            </form>
                                        </div>
                                    </div>
                                @else
                                    <span class="text-xs text-gray-400">—</span>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-6 py-8 text-center text-gray-500">No bell schedule periods defined yet. Add periods below.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {{-- Assign Weekly Slot --}}
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6">
            <h2 class="text-lg font-bold text-gray-900 mb-4">Assign Weekly Slot (Conflict-Checked)</h2>
            <form method="POST" action="{{ route('tenant.academics.timetable.slots.store') }}" class="space-y-4">
                @csrf
                <input type="hidden" name="academic_year_id" value="{{ $selectedYearId }}">
                <input type="hidden" name="section_id" value="{{ $selectedSectionId }}">
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Day</label>
                        <select name="day_of_week" required class="w-full rounded-xl border-gray-300 text-sm">
                            @foreach($days as $num => $name)
                                <option value="{{ $num }}">{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Period</label>
                        <select name="timetable_period_id" required class="w-full rounded-xl border-gray-300 text-sm">
                            @foreach($periods->where('is_break', false) as $p)
                                <option value="{{ $p->id }}">{{ $p->name }}</option>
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
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Teacher</label>
                        <select name="teacher_id" class="w-full rounded-xl border-gray-300 text-sm">
                            <option value="">-- Unassigned / Assign Later --</option>
                            @foreach($teachers as $t)
                                <option value="{{ $t->id }}">{{ $t->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Room Number (Optional)</label>
                    <input type="text" name="room_number" class="w-full rounded-xl border-gray-300 text-sm" placeholder="e.g., 104">
                </div>
                <button type="submit" class="px-5 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700">Save Slot</button>
            </form>
        </div>

        {{-- Add Bell Schedule Period --}}
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6">
            <h2 class="text-lg font-bold text-gray-900 mb-4">Add / Update Bell Schedule Period</h2>
            <form method="POST" action="{{ route('tenant.academics.timetable.periods.store') }}" class="space-y-4">
                @csrf
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Period Name</label>
                        <input type="text" name="name" required placeholder="e.g., Period 1" class="w-full rounded-xl border-gray-300 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Order Number</label>
                        <input type="number" name="period_number" required min="1" value="{{ $periods->count() + 1 }}" class="w-full rounded-xl border-gray-300 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Start Time</label>
                        <input type="time" name="start_time" required class="w-full rounded-xl border-gray-300 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">End Time</label>
                        <input type="time" name="end_time" required class="w-full rounded-xl border-gray-300 text-sm">
                    </div>
                </div>
                <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="is_break" value="1" class="rounded"> This is a Break / Lunch period
                </label>
                <div>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-gray-900 text-white text-sm font-semibold hover:bg-gray-800">Save Period</button>
                </div>
            </form>
        </div>
    </div>

    {{-- 1-Click Auto-Generate Modal --}}
    <div x-show="showAutoModal" x-cloak class="fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-lg w-full p-6 space-y-4">
            <div class="flex items-center justify-between">
                <h3 class="text-lg font-bold text-gray-900">⚡ 1-Click Auto-Generate Timetable</h3>
                <button type="button" @click="showAutoModal = false" class="text-gray-400 hover:text-gray-700">&times;</button>
            </div>
            <form method="POST" action="{{ route('tenant.academics.timetable.generate') }}" class="space-y-4">
                @csrf
                <input type="hidden" name="academic_year_id" value="{{ $selectedYearId }}">
                <input type="hidden" name="section_id" value="{{ $selectedSectionId }}">
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Generation Scope</label>
                    <select name="scope" class="w-full rounded-xl border-gray-300 text-sm">
                        <option value="section">Current Section Only</option>
                        <option value="school">Whole School (All Sections)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Working Days</label>
                    <div class="flex flex-wrap gap-3 text-xs">
                        @foreach($days as $num => $name)
                            <label class="inline-flex items-center gap-1">
                                <input type="checkbox" name="working_days[]" value="{{ $num }}" checked class="rounded text-indigo-600">
                                <span>{{ $name }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
                <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="overwrite_existing" value="1" class="rounded text-indigo-600">
                    <span>Regenerate full schedule (clear existing slots in scope)</span>
                </label>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="showAutoModal = false" class="px-4 py-2 rounded-xl border text-sm">Cancel</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700">Generate Now</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Inline Click-to-Edit Slot Modal --}}
    <div x-show="editSlot" x-cloak class="fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 space-y-4">
            <div class="flex items-center justify-between">
                <h3 class="text-lg font-bold text-gray-900">Edit Slot (<span x-text="editSlot?.day_label"></span> · <span x-text="editSlot?.period_label"></span>)</h3>
                <button type="button" @click="editSlot = null" class="text-gray-400 hover:text-gray-700">&times;</button>
            </div>
            <form method="POST" :action="'/academics/timetable/slots/' + editSlot?.id" class="space-y-4">
                @csrf
                @method('PUT')
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Subject</label>
                    <select name="subject_id" x-model="editSlot.subject_id" class="w-full rounded-xl border-gray-300 text-sm">
                        @foreach($subjects as $sub)
                            <option value="{{ $sub->id }}">{{ $sub->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Teacher</label>
                    <select name="teacher_id" x-model="editSlot.teacher_id" class="w-full rounded-xl border-gray-300 text-sm">
                        <option value="">-- Unassigned --</option>
                        @foreach($teachers as $t)
                            <option value="{{ $t->id }}">{{ $t->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Room Number</label>
                    <input type="text" name="room_number" x-model="editSlot.room_number" class="w-full rounded-xl border-gray-300 text-sm">
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" @click="editSlot = null" class="px-4 py-2 rounded-xl border text-sm">Cancel</button>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
