@extends('layouts.tenant')

@section('title', 'Subjects & Teacher Mapping — ' . $tenant->school_name)

@section('content')
<div class="space-y-6">
    <div>
        <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">Subjects &amp; Teacher Assignments</h1>
        <p class="text-xs sm:text-sm text-gray-500 mt-1">
            Register school subjects and map teachers to sections for the current academic year.
        </p>
    </div>

    @if ($errors->any())
        <div class="p-4 bg-red-50 border border-red-200 rounded-xl text-sm text-red-700">
            <ul class="list-disc list-inside">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Create Subject -->
        <form method="POST" action="{{ route('tenant.classroom.subjects.store') }}" class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-4">
            @csrf
            <h2 class="text-base font-bold text-gray-900">Register Subject</h2>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Subject Name *</label>
                    <input type="text" name="name" required placeholder="Mathematics" class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Code *</label>
                    <input type="text" name="code" required placeholder="MATH-101" class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs uppercase font-mono">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Type *</label>
                    <select name="type" class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs bg-white">
                        <option value="core">Core</option>
                        <option value="elective">Elective</option>
                        <option value="activity">Activity</option>
                    </select>
                </div>
            </div>
            <div class="flex justify-end">
                <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-tenant-primary rounded-xl shadow">+ Add Subject</button>
            </div>
        </form>

        <!-- Assign Subject Teacher -->
        @if($currentYear)
        <form method="POST" action="{{ route('tenant.classroom.subjects.assign') }}" class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-4">
            @csrf
            <input type="hidden" name="academic_year_id" value="{{ $currentYear->id }}">
            <h2 class="text-base font-bold text-gray-900">Assign Subject Teacher ({{ $currentYear->name }})</h2>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Class &amp; Section *</label>
                    <select name="section_id" required class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs bg-white">
                        @foreach($classes as $cls)
                            @foreach($cls->sections as $sec)
                                <option value="{{ $sec->id }}">{{ $cls->name }} — {{ $sec->name }}</option>
                            @endforeach
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Subject *</label>
                    <select name="subject_id" required class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs bg-white">
                        @foreach($subjects as $sub)
                            <option value="{{ $sub->id }}">{{ $sub->name }} ({{ $sub->code }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1">Teacher *</label>
                    <select name="teacher_id" required class="w-full rounded-xl border border-gray-300 px-3 py-2 text-xs bg-white">
                        @foreach($teachers as $t)
                            <option value="{{ $t->id }}">{{ $t->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="flex justify-end">
                <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-emerald-600 rounded-xl shadow hover:bg-emerald-700">Save Assignment</button>
            </div>
        </form>
        @endif
    </div>

    <!-- Assignments Table -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-4">
        <h2 class="text-base font-bold text-gray-900">Active Section-Subject-Teacher Mappings</h2>
        <div class="overflow-x-auto">
            <table class="min-w-full text-xs text-left">
                <thead class="bg-gray-50 text-gray-500 uppercase text-[11px]">
                    <tr>
                        <th class="px-4 py-2.5">Academic Year</th>
                        <th class="px-4 py-2.5">Class / Section</th>
                        <th class="px-4 py-2.5">Subject</th>
                        <th class="px-4 py-2.5">Teacher</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($assignments as $a)
                        <tr>
                            <td class="px-4 py-2.5 font-mono">{{ $a->academicYear?->name }}</td>
                            <td class="px-4 py-2.5 font-semibold">{{ $a->schoolClass?->name }} — {{ $a->section?->name }}</td>
                            <td class="px-4 py-2.5">{{ $a->subject?->name }} <span class="text-gray-400 font-mono">({{ $a->subject?->code }})</span></td>
                            <td class="px-4 py-2.5">{{ $a->teacher?->name }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-8 text-center text-gray-400">No subject teachers assigned yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
