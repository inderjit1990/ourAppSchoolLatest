@extends('layouts.tenant')

@section('title', 'Subjects & Teacher Mapping')

@section('content')
<div class="max-w-7xl mx-auto space-y-6" x-data="{ tab: 'matrix' }">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Subjects &amp; Teacher Mapping</h1>
            <p class="text-sm text-gray-500">Configure your school subject catalog, weekly period quotas per class, and section-wise subject teachers.</p>
        </div>
        <div class="flex gap-2">
            <button type="button" @click="tab = 'matrix'"
                    :class="tab === 'matrix' ? 'bg-indigo-600 text-white' : 'bg-white text-gray-700 border'"
                    class="px-4 py-2 rounded-xl text-sm font-semibold">
                Class Curriculum &amp; Mapping
            </button>
            <button type="button" @click="tab = 'catalog'"
                    :class="tab === 'catalog' ? 'bg-indigo-600 text-white' : 'bg-white text-gray-700 border'"
                    class="px-4 py-2 rounded-xl text-sm font-semibold">
                Subject Catalog ({{ $subjects->count() }})
            </button>
        </div>
    </div>

    @if(session('status'))
        <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-medium">{{ session('status') }}</div>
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

    {{-- TAB B: CLASS CURRICULUM & TEACHER ASSIGNMENT MATRIX --}}
    <div x-show="tab === 'matrix'" class="space-y-6">
        <form method="GET" action="{{ route('tenant.academics.subjects') }}" class="bg-white rounded-2xl border border-gray-200 p-4 flex flex-wrap items-end gap-4">
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Academic Year</label>
                <select name="academic_year_id" class="rounded-xl border-gray-300 text-sm">
                    @foreach($academicYears as $ay)
                        <option value="{{ $ay->id }}" @selected($selectedYearId === $ay->id)>{{ $ay->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Class</label>
                <select name="school_class_id" class="rounded-xl border-gray-300 text-sm">
                    @foreach($classes as $cls)
                        <option value="{{ $cls->id }}" @selected($selectedClassId === $cls->id)>{{ $cls->name }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="px-4 py-2 rounded-xl bg-gray-900 text-white text-sm font-semibold">Load Class</button>
        </form>

        @if($selectedClass && $selectedYearId)
        <form method="POST" action="{{ route('tenant.academics.subjects.curriculum') }}" class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
            @csrf
            <input type="hidden" name="academic_year_id" value="{{ $selectedYearId }}">
            <input type="hidden" name="school_class_id" value="{{ $selectedClass->id }}">

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
                        <tr>
                            <th class="px-4 py-3 text-left">Teach?</th>
                            <th class="px-4 py-3 text-left">Subject</th>
                            <th class="px-4 py-3 text-left">Periods / Week</th>
                            <th class="px-4 py-3 text-left">Double Period</th>
                            @foreach($selectedClass->sections as $sec)
                                <th class="px-4 py-3 text-left">Section {{ $sec->name }} Teacher</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($subjects as $sub)
                            @php
                                $alloc = $allocations->get($sub->id);
                            @endphp
                            <tr>
                                <td class="px-4 py-3">
                                    <input type="checkbox" name="subjects[{{ $sub->id }}][enabled]" value="1" @checked((bool) $alloc) class="rounded text-indigo-600">
                                </td>
                                <td class="px-4 py-3">
                                    <span class="inline-block w-2.5 h-2.5 rounded-full mr-1.5" style="background-color: {{ $sub->color_hex ?? '#2563EB' }}"></span>
                                    <span class="font-semibold text-gray-900">{{ $sub->name }}</span>
                                    <span class="text-xs text-gray-500">({{ $sub->code }})</span>
                                </td>
                                <td class="px-4 py-3">
                                    <input type="number" name="subjects[{{ $sub->id }}][periods_per_week]" value="{{ $alloc?->periods_per_week ?? 5 }}" min="1" max="20" class="w-20 rounded-lg border-gray-300 text-sm">
                                </td>
                                <td class="px-4 py-3">
                                    <input type="checkbox" name="subjects[{{ $sub->id }}][requires_double_period]" value="1" @checked($alloc?->requires_double_period) class="rounded text-indigo-600">
                                </td>
                                @foreach($selectedClass->sections as $sec)
                                    @php
                                        $mapped = $sectionTeacherMap->get($sub->id . ':' . $sec->id);
                                    @endphp
                                    <td class="px-4 py-3">
                                        <select name="subjects[{{ $sub->id }}][teachers][{{ $sec->id }}]" class="w-56 rounded-lg border-gray-300 text-xs">
                                            <option value="">-- Unassigned --</option>
                                            @foreach($teachers as $t)
                                                @php
                                                    $used = (int) ($weeklySlotCounts->get($t->id, 0));
                                                    $maxWeek = $workloads->get($t->id)?->max_periods_per_week ?? 30;
                                                @endphp
                                                <option value="{{ $t->id }}" @selected($mapped?->teacher_id === $t->id)>
                                                    {{ $t->name }} ({{ $used }}/{{ $maxWeek }} periods)
                                                </option>
                                            @endforeach
                                        </select>
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-4 bg-gray-50 border-t border-gray-100 flex justify-end">
                <button type="submit" class="px-6 py-2.5 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700">
                    Save Class Curriculum &amp; Teacher Mappings
                </button>
            </div>
        </form>
        @endif
    </div>

    {{-- TAB A: SUBJECT CATALOG --}}
    <div x-show="tab === 'catalog'" x-cloak class="space-y-6">
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6">
            <h2 class="text-lg font-bold text-gray-900 mb-4">Add New Subject</h2>
            <form method="POST" action="{{ route('tenant.academics.subjects.store') }}" class="grid grid-cols-1 md:grid-cols-5 gap-4 items-end">
                @csrf
                <div class="md:col-span-2">
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Subject Name</label>
                    <input type="text" name="name" required placeholder="e.g., Physics Lab" class="w-full rounded-xl border-gray-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Subject Code</label>
                    <input type="text" name="code" required placeholder="PHY-101" class="w-full rounded-xl border-gray-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Type</label>
                    <select name="type" class="w-full rounded-xl border-gray-300 text-sm">
                        <option value="core">Core</option>
                        <option value="elective">Elective</option>
                        <option value="lab">Lab</option>
                        <option value="activity">Activity</option>
                    </select>
                </div>
                <div class="flex items-end gap-2">
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Badge</label>
                        <input type="color" name="color_hex" value="#2563EB" class="h-10 w-12 rounded-lg border-gray-300">
                    </div>
                    <button type="submit" class="flex-1 py-2.5 px-4 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700">Add</button>
                </div>
            </form>
        </div>

        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm divide-y divide-gray-100">
            @foreach($subjects as $sub)
                <div class="p-4 flex flex-wrap items-center justify-between gap-4">
                    <div class="flex items-center gap-3">
                        <span class="w-4 h-4 rounded-full" style="background-color: {{ $sub->color_hex ?? '#2563EB' }}"></span>
                        <div>
                            <div class="font-bold text-gray-900">{{ $sub->name }} <span class="text-xs font-mono text-gray-500">({{ $sub->code }})</span></div>
                            <div class="text-xs text-gray-500 uppercase">{{ $sub->type }}</div>
                        </div>
                    </div>
                    <form method="POST" action="{{ route('tenant.academics.subjects.destroy', $sub) }}" onsubmit="return confirm('Delete this subject?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="px-3 py-1.5 rounded-lg bg-red-50 text-red-700 text-xs font-semibold hover:bg-red-100">Delete</button>
                    </form>
                </div>
            @endforeach
        </div>
    </div>
</div>
@endsection
